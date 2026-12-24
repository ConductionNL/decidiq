<?php

/**
 * Tests for ProofPackageService: an empty meeting record, a met quorum,
 * related reads that fail, raw-array rows, and encoding failures.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/resolution-minutes/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MeetingFolderService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\ProofPackageService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Decidiq\Service\ProofPackageMarkdownRenderer;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge cases of the proof package.
 */
#[CoversClass(\OCA\Decidiq\Service\ProofPackageService::class)]
#[UsesClass(ProofPackageMarkdownRenderer::class)]
class ProofPackageServiceCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The participant resolver.
	 *
	 * @var ParticipantResolver&MockObject
	 */
	private ParticipantResolver&MockObject $participants;

	/**
	 * The folder service.
	 *
	 * @var MeetingFolderService&MockObject
	 */
	private MeetingFolderService&MockObject $folders;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Files written, by name.
	 *
	 * @var array<string, string>
	 */
	private array $writes = [];

	/**
	 * Build the service over meeting m-1.
	 *
	 * @param array<string, mixed> $meeting The meeting
	 *
	 * @return ProofPackageService
	 */
	private function service(array $meeting): ProofPackageService {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$entity        = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($meeting);
		$this->objects->method('find')->willReturn($entity);

		$this->participants = $this->createMock(ParticipantResolver::class);
		$this->folders      = $this->createMock(MeetingFolderService::class);
		$this->folders->method('writeMeetingFile')->willReturnCallback(
			function (array $meeting, string $subfolder, string $fileName, string $content): string {
				$this->writes[$fileName] = $content;
				return 'Minutes/' . $fileName;
			}
		);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new ProofPackageService(
			logger: $this->logger,
			participantResolver: $this->participants,
			folderService: $this->folders,
			objectService: $this->objects,
		);
	}//end service()

	/**
	 * The written Markdown.
	 *
	 * @return string
	 */
	private function markdown(): string {
		foreach ($this->writes as $name => $content) {
			if (str_ends_with($name, '.md') === true) {
				return $content;
			}
		}

		$this->fail('No Markdown written.');
	}//end markdown()

	/**
	 * Raw-array agenda rows are kept, a met quorum reads JA, and empty votes
	 * and decisions are named as unrecorded.
	 *
	 * @return void
	 */
	public function testMetQuorumAndNoVotesOrDecisions(): void {
		$service = $this->service(['id' => 'm-1', 'title' => 'ALV', 'quorumRequired' => 2]);
		$this->objects->method('findAll')->willReturnCallback(
			static fn (array $config): array => ($config['filters']['schema'] === 'agenda-item' ? [['id' => 'ai-1', 'title' => 'Opening', 'orderNumber' => 1], 'junk'] : [])
		);
		$this->participants->method('resolveMeetingParticipants')->willReturn(
			[['displayName' => 'A', 'attendanceStatus' => 'present'], ['displayName' => 'B', 'attendanceStatus' => 'remote'], ['displayName' => 'C', 'attendanceStatus' => 'absent']]
		);

		$service->assemble(meetingId: 'm-1', generatedBy: 'clerk');

		$markdown = $this->markdown();
		$this->assertStringContainsString('1. Opening', $markdown);
		$this->assertStringContainsString('Aanwezig: 2 van 3 (vereist: 2) — quorum behaald: JA', $markdown);
		$this->assertStringContainsString('_Geen stemrondes geregistreerd._', $markdown);
		$this->assertStringContainsString('_Geen besluiten geregistreerd._', $markdown);
	}//end testMetQuorumAndNoVotesOrDecisions()

	/**
	 * The readable package opens with its title block and integrity hash, then
	 * the convocation and the quorum, in that order, and warns when no
	 * attendance was recorded.
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 *
	 * @return void
	 */
	public function testTheReadablePackageListsItsSectionsInOrder(): void {
		$service = $this->service(['id' => 'm-1', 'title' => 'ALV', 'scheduledDate' => '2026-12-01']);
		$this->objects->method('findAll')->willReturn([]);
		$this->participants->method('resolveMeetingParticipants')->willReturn([]);

		$service->assemble(meetingId: 'm-1', generatedBy: 'clerk');

		$lines = explode("\n", $this->markdown());
		$this->assertSame('# Bewijs van rechtsgeldige besluitvorming / Proof of proper adoption', $lines[0]);
		$this->assertSame('**Vergadering:** ALV', $lines[2]);
		$this->assertStringStartsWith('**Gegenereerd:** ', $lines[4]);
		$this->assertStringEndsWith(' door clerk', $lines[4]);
		$this->assertMatchesRegularExpression('/^\*\*Integriteit \(SHA-256\):\*\* `[0-9a-f]{64}`$/', $lines[5]);

		$convocation = array_search('## 1. Oproeping (convocatie)', $lines, true);
		$quorum      = array_search('## 2. Quorum', $lines, true);
		$this->assertSame(7, $convocation);
		$this->assertIsInt($quorum);
		$this->assertGreaterThan($convocation, $quorum);
		$this->assertStringStartsWith('Vergadering geregistreerd: ', $lines[$convocation + 2]);
		$this->assertStringStartsWith('Aanwezig: ', $lines[$quorum + 2]);
		$this->assertSame('_Let op: er is geen aanwezigheidsregistratie vastgelegd voor deze vergadering._', $lines[$quorum + 4]);
	}//end testTheReadablePackageListsItsSectionsInOrder()

	/**
	 * A failing related read is logged per schema and the package still builds.
	 *
	 * @return void
	 */
	public function testFailingRelatedReadsAreLogged(): void {
		$service = $this->service(['id' => 'm-1', 'title' => 'ALV']);
		$this->objects->method('findAll')->willThrowException(new \RuntimeException('down'));
		$this->participants->method('resolveMeetingParticipants')->willReturn([]);
		$schemas = [];
		$this->logger->expects($this->exactly(4))->method('warning')->willReturnCallback(
			function (string $message, array $context) use (&$schemas): void {
				$this->assertSame('Decidiq: failed to fetch related objects for proof package', $message);
				$this->assertSame('down', $context['error']);
				$schemas[] = $context['schema'];
			}
		);

		$result = $service->assemble(meetingId: 'm-1', generatedBy: 'clerk');

		$this->assertSame(['agenda-item', 'voting-round', 'decision', 'minutes'], $schemas);
		$this->assertCount(2, $result['files']);
		$this->assertStringContainsString('quorum behaald: NEE / niet vastgesteld', $this->markdown());
	}//end testFailingRelatedReadsAreLogged()

	/**
	 * A package that cannot be canonicalised is a 500 and nothing is written.
	 *
	 * @return void
	 */
	public function testUncanonicalisablePackage(): void {
		$service = $this->service(['id' => 'm-1', 'title' => "\xB1\x31"]);
		$this->objects->method('findAll')->willReturn([]);
		$this->participants->method('resolveMeetingParticipants')->willReturn([]);

		try {
			$service->assemble(meetingId: 'm-1', generatedBy: 'clerk');
			$this->fail('Expected a RuntimeException.');
		} catch (RuntimeException $e) {
			$this->assertSame('Failed to canonicalise the proof package.', $e->getMessage());
			$this->assertSame(500, $e->getCode());
		}

		$this->assertSame([], $this->writes);
	}//end testUncanonicalisablePackage()

	/**
	 * An envelope that cannot be encoded (the generator name is not UTF-8) is a 500 and nothing is written.
	 *
	 * @return void
	 */
	public function testUnencodableEnvelope(): void {
		$service = $this->service(['id' => 'm-1', 'title' => 'ALV']);
		$this->objects->method('findAll')->willReturn([]);
		$this->participants->method('resolveMeetingParticipants')->willReturn([]);

		try {
			$service->assemble(meetingId: 'm-1', generatedBy: "\xB1\x31");
			$this->fail('Expected a RuntimeException.');
		} catch (RuntimeException $e) {
			$this->assertSame('Failed to encode the proof package.', $e->getMessage());
			$this->assertSame(500, $e->getCode());
		}

		$this->assertSame([], $this->writes);
	}//end testUnencodableEnvelope()
}//end class
