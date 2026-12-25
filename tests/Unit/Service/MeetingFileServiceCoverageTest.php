<?php

/**
 * Unit tests for MeetingFileService's edge paths.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\CaseSystemException;
use OCA\Decidiq\Service\DecisionListService;
use OCA\Decidiq\Service\MeetingFileService;
use OCA\Decidiq\Service\MeetingFolderService;
use OCA\Decidiq\Service\MinutesDocumentService;
use OCA\Decidiq\Service\ProofPackageService;
use OCA\Decidiq\Support\FilinqPdf;
use OCA\Decidiq\Support\OpenRegisterFiles;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Meeting file assembly: missing meeting, agenda versions, generated minutes,
 * an unreadable proof package and restrictions on items and decisions.
 */
#[CoversClass(\OCA\Decidiq\Service\MeetingFileService::class)]
#[UsesClass(\OCA\Decidiq\Exception\CaseSystemException::class)]
class MeetingFileServiceCoverageTest extends TestCase {

	/**
	 * Objects by schema, for findAll.
	 *
	 * @var array<string,list<array<string,mixed>>>
	 */
	private array $bySchema = [];

	/**
	 * Objects by id, for find.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $byId = [];

	/**
	 * Agenda HTML handed to the PDF renderer.
	 *
	 * @var list<string>
	 */
	private array $rendered = [];

	/**
	 * An entity over data.
	 *
	 * @param array<string,mixed> $data The data, with its id.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getUuid')->willReturn((string)$data['id']);
		$entity->method('getObject')->willReturn($data);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * The service under test.
	 *
	 * @param MinutesDocumentService|null $minutesDoc The minutes document service.
	 *
	 * @return MeetingFileService
	 */
	private function service(?MinutesDocumentService $minutesDoc=null): MeetingFileService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			fn (int|string $id): ?ObjectEntity => (isset($this->byId[(string)$id]) === true ? $this->entity(data: $this->byId[(string)$id]) : null)
		);
		$objects->method('findAll')->willReturnCallback(
			fn (array $config=[]): array => array_map(
				fn (array $row): ObjectEntity => $this->entity(data: $row),
				$this->bySchema[(string)$config['filters']['schema']] ?? []
			)
		);

		$decisionList = $this->createMock(DecisionListService::class);
		$decisionList->method('render')->willReturn(['content' => 'LIST']);
		$decisionList->method('decisions')->willReturn([['id' => 'd1', 'title' => 'Budget', 'text' => 'Adopted', 'agendaItem' => 'i1']]);

		$proof = $this->createMock(ProofPackageService::class);
		$proof->method('assemble')->willReturn(['files' => ['proof.json']]);

		$folders = $this->createMock(MeetingFolderService::class);
		$folders->method('readMeetingFile')->willReturnCallback(static fn (string $path): ?string => ($path === 'generated.pdf' ? 'MINUTES' : null));

		$pdf = $this->createMock(FilinqPdf::class);
		$pdf->method('fromHtml')->willReturnCallback(
			function (string $html, string $title, string $context): ?string {
				$this->rendered[] = $html;
				return null;
			}
		);

		$node = new class {
			public function getId(): int {
				return 7;
			}

			public function getName(): string {
				return 'paper.pdf';
			}

			public function getContent(): string {
				return 'PAPER';
			}
		};
		$fileService = new class ($node) {
			public function __construct(private object $node) {
			}

			public function getFiles(string $itemId): array {
				return ($itemId === 'i2' ? [$this->node] : []);
			}
		};
		$files = $this->createMock(OpenRegisterFiles::class);
		$files->method('installed')->willReturn(true);
		$files->method('fileService')->willReturn($fileService);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);

		return new MeetingFileService(
			objectService: $objects,
			decisionList: $decisionList,
			minutesDoc: $minutesDoc ?? $this->createMock(MinutesDocumentService::class),
			proofPackage: $proof,
			folders: $folders,
			pdf: $pdf,
			files: $files,
			l10n: $l10n
		);
	}//end service()

	/**
	 * Approved minutes without a generated document.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->bySchema['minutes'] = [['id' => 'min1', 'lifecycle' => 'approved']];
	}//end setUp()

	/**
	 * A meeting that does not exist is refused with 404.
	 *
	 * @return void
	 */
	public function testAMissingMeetingIsRefusedWith404(): void {
		try {
			$this->service()->assemble(meetingId: 'gone');
			$this->fail('Expected a CaseSystemException');
		} catch (CaseSystemException $e) {
			$this->assertSame('Meeting not found', $e->getMessage());
			$this->assertSame(404, $e->getStatus());
		}
	}//end testAMissingMeetingIsRefusedWith404()

	/**
	 * The file uses the last agenda version, generates the minutes, reports
	 * an unreadable proof package and marks restricted items and decisions.
	 *
	 * @return void
	 */
	public function testTheFileIsAssembledWithItsRestrictions(): void {
		$this->byId['meet'] = [
			'id'             => 'meet',
			'title'          => 'Council',
			'agendaVersions' => [
				['items' => [['title' => 'Old item']]],
				['items' => [['title' => 'Latest item']]],
			],
		];
		$this->byId['g1']   = ['id' => 'g1', 'citation' => 'Art. 5.1 Woo'];
		$this->byId['g2']   = ['id' => 'g2', 'name' => 'Lifted ground'];
		$this->bySchema['agenda-item'] = [
			['id' => 'i1', 'orderNumber' => 2],
			['id' => 'i2', 'orderNumber' => 1],
		];
		$this->bySchema['confidentiality-restriction'] = [
			['id' => 'r0', 'lifecycle' => 'lifted', 'targetAgendaItem' => 'i1', 'ground' => 'g2'],
			['id' => 'r1', 'lifecycle' => 'imposed', 'targetAgendaItem' => 'i2'],
			['id' => 'r2', 'lifecycle' => 'ratified', 'targetDecision' => 'd1', 'ground' => 'g1'],
		];

		$minutesDoc = $this->createMock(MinutesDocumentService::class);
		$minutesDoc->expects($this->once())->method('generate')
			->with('min1', 'pdf', 'decidiq')
			->willReturn(['path' => 'generated.pdf']);

		$file = $this->service(minutesDoc: $minutesDoc)->assemble(meetingId: 'meet');
		$docs = [];
		foreach ($file['documents'] as $document) {
			$docs[$document['source']] = $document;
		}

		$this->assertSame(['i2', 'i1'], array_keys($file['items']));
		$this->assertStringContainsString('<li>Latest item</li>', $docs['agenda']['content']);
		$this->assertStringNotContainsString('Old item', $docs['agenda']['content']);
		$this->assertSame('MINUTES', $docs['minutes']['content']);
		$this->assertSame('The file proof.json could not be read', $docs['proof-package']['error']);
		$this->assertArrayNotHasKey('content', $docs['proof-package']);

		$this->assertTrue($docs['file:7']['confidential']);
		$this->assertSame('', $docs['file:7']['ground']);
		$this->assertTrue($docs['decision:d1']['confidential']);
		$this->assertSame('Art. 5.1 Woo', $docs['decision:d1']['ground']);
		$this->assertArrayNotHasKey('confidential', $docs['agenda']);
		$this->assertArrayNotHasKey('confidential', $docs['minutes']);
	}//end testTheFileIsAssembledWithItsRestrictions()
}//end class
