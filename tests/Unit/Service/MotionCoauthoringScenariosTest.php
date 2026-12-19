<?php

/**
 * Who may add co-authors to a motion and edit its text, and what an edit records.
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
 * @spec openspec/specs/p4-collaboration/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\Decidiq\Service\MotionCoauthorService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * p4-collaboration co-authoring scenarios through MotionCoauthorService.
 *
 * @spec openspec/specs/p4-collaboration/spec.md
 */
class MotionCoauthoringScenariosTest extends TestCase {

	/**
	 * OpenRegister's object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Every object saved, in order.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * A draft motion owned by `raadslid`, with the given co-authors; `$participant`
	 * is the participant uuid the signed-in caller resolves to.
	 *
	 * @param list<string> $coAuthors   The motion's co-authors.
	 * @param string|null  $participant The caller's participant uuid.
	 *
	 * @return MotionCoauthorService
	 */
	private function service(array $coAuthors = [], ?string $participant = null): MotionCoauthorService {
		$this->saved         = [];
		$this->objectService = $this->createMock(ObjectServiceInterface::class);

		$motion = $this->createMock(ObjectEntityInterface::class);
		$motion->method('jsonSerialize')->willReturn(
			[
				'id' => 'motion-1',
				'decisionType' => 'motion',
				'lifecycle' => 'draft',
				'text' => 'De raad besluit.',
				'coAuthors' => $coAuthors,
				'versionHistory' => [],
				'@self' => ['owner' => 'raadslid'],
			]
		);
		$this->objectService->method('find')->willReturn($motion);

		$participants = [];
		if ($participant !== null) {
			$row = $this->createMock(ObjectEntityInterface::class);
			$row->method('jsonSerialize')->willReturn(['uuid' => $participant]);
			$participants = [$row];
		}

		$this->objectService->method('findAll')->willReturn($participants);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntityInterface {
				$this->saved[] = $object;
				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		return new MotionCoauthorService(logger: $this->createMock(LoggerInterface::class), objectService: $this->objectService);

	}//end service()

	/**
	 * Scenario: Co-author added to motion. The proposer adds person B, and B may
	 * then edit the text.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p4-collaboration/spec.md
	 */
	public function testCoAuthorAddedToMotion(): void {
		$motion = $this->service()->addCoauthor(motionId: 'motion-1', personId: 'participant-b', callerUid: 'raadslid');

		self::assertSame(['participant-b'], $motion['coAuthors']);
		self::assertSame(['participant-b'], $this->saved[0]['coAuthors']);

		$edited = $this->service(coAuthors: ['participant-b'], participant: 'participant-b')
			->updateMotionText(motionId: 'motion-1', newText: 'De raad besluit anders.', author: 'b', changeSummary: 'dictum', callerUid: 'b');
		self::assertSame('De raad besluit anders.', $edited['text']);

	}//end testCoAuthorAddedToMotion()

	/**
	 * Scenario: Co-author edit captured in version history. The new text is saved
	 * and a snapshot naming the co-author and the time is appended.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p4-collaboration/spec.md
	 */
	public function testCoAuthorEditCapturedInVersionHistory(): void {
		$before = new DateTimeImmutable('-1 second');
		$this->service(coAuthors: ['participant-c'], participant: 'participant-c')
			->updateMotionText(motionId: 'motion-1', newText: 'Nieuwe tekst.', author: 'c', changeSummary: 'herschreven', callerUid: 'c');

		self::assertCount(1, $this->saved);
		self::assertSame('Nieuwe tekst.', $this->saved[0]['text']);
		self::assertCount(1, $this->saved[0]['versionHistory']);
		$snapshot = $this->saved[0]['versionHistory'][0];
		self::assertSame('c', $snapshot['author']);
		self::assertSame('herschreven', $snapshot['summary']);
		$stamped = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $snapshot['timestamp']);
		self::assertNotFalse($stamped);
		self::assertGreaterThanOrEqual($before->getTimestamp(), $stamped->getTimestamp());

	}//end testCoAuthorEditCapturedInVersionHistory()

	/**
	 * Scenario: Non-author cannot edit motion text. Someone who is neither the
	 * proposer nor a co-author is refused, and nothing is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p4-collaboration/spec.md
	 */
	public function testNonAuthorCannotEditMotionText(): void {
		$service = $this->service(coAuthors: ['participant-b'], participant: 'participant-x');

		try {
			$service->updateMotionText(motionId: 'motion-1', newText: 'Gekaapt.', author: 'x', changeSummary: '', callerUid: 'x');
			self::fail('A stranger edited the motion text');
		} catch (InvalidArgumentException) {
			self::assertSame([], $this->saved);
		}

	}//end testNonAuthorCannotEditMotionText()

}//end class
