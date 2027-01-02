<?php

/**
 * Tests for VotingRecountService.
 *
 * @spec openspec/specs/vote-review-and-recount/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Service\ActivityPublisherService;
use OCA\Decidiq\Service\VotingRecountService;
use OCA\Decidiq\Service\VotingRoundResults;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Recount of a closed round and settlement of a disputed result.
 */
class VotingRecountServiceTest extends TestCase {

	/**
	 * What the last save wrote.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $saved = null;

	/**
	 * Build the service around a stored round and the recounted ballots.
	 *
	 * @param array<string,mixed>|null $round   The stored round, or null for none
	 * @param array<string,int>|null   $counted What liveCounts returns
	 * @param ActivityPublisherService|null $activity The activity publisher, when one is expected
	 *
	 * @return VotingRecountService
	 */
	private function service(?array $round, ?array $counted=null, ?ActivityPublisherService $activity=null): VotingRecountService {
		$this->saved = null;
		$entity = null;
		if ($round !== null) {
			$entity = $this->getMockBuilder(ObjectEntity::class)->disableOriginalConstructor()->onlyMethods(['jsonSerialize'])->getMock();
			$entity->method('jsonSerialize')->willReturn($round);
		}

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('find')->willReturn($entity);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntity {
				$this->saved = $object;
				return $this->createMock(ObjectEntity::class);
			}
		);

		$results = $this->createMock(VotingRoundResults::class);
		$results->method('liveCounts')->willReturn($counted);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(($activity ?? $this->createMock(ActivityPublisherService::class)));

		return new VotingRecountService($results, $objectService, $container);
	}//end service()

	/**
	 * A closed round with the stored counts of the spec's example.
	 *
	 * @param array<string,mixed> $extra Values to add or replace
	 *
	 * @return array<string,mixed>
	 */
	private static function closedRound(array $extra=[]): array {
		return ($extra + [
			'id' => 'round-1',
			'closedAt' => '2026-12-01T10:00:00+00:00',
			'result' => 'adopted',
			'votesFor' => 16,
			'votesAgainst' => 15,
			'votesAbstain' => 0,
		]);
	}//end closedRound()

	/**
	 * A recount that matches adds a note and leaves the result alone.
	 *
	 * @return void
	 */
	public function testAMatchingRecountLeavesTheRoundUnchanged(): void {
		$service = $this->service(round: self::closedRound(), counted: ['votesFor' => 16, 'votesAgainst' => 15, 'votesAbstain' => 0, 'cast' => 31]);
		$outcome = $service->recount(votingRoundId: 'round-1');

		self::assertFalse($outcome['disputed']);
		self::assertSame('adopted', $outcome['result']);
		self::assertSame('adopted', $this->saved['result']);
		self::assertStringContainsString('geen afwijking gevonden', $this->saved['recountNote']);
		self::assertNotEmpty($this->saved['recountRequestedAt']);
	}//end testAMatchingRecountLeavesTheRoundUnchanged()

	/**
	 * A recount that differs sets the result to disputed with a comparison note.
	 *
	 * @return void
	 */
	public function testADifferingRecountDisputesTheResult(): void {
		$round = self::closedRound(['result' => 'tied', 'votesFor' => 16, 'votesAgainst' => 16]);
		$service = $this->service(round: $round, counted: ['votesFor' => 17, 'votesAgainst' => 15, 'votesAbstain' => 0, 'cast' => 32]);
		$outcome = $service->recount(votingRoundId: 'round-1');

		self::assertTrue($outcome['disputed']);
		self::assertSame('disputed', $this->saved['result']);
		$note = json_decode($this->saved['recountNote'], true);
		self::assertSame('Hertelverzoek', $note['title']);
		self::assertSame(16, $note['originalFor']);
		self::assertSame(17, $note['recountFor']);
		self::assertSame(16, $note['originalAgainst']);
		self::assertSame(15, $note['recountAgainst']);
	}//end testADifferingRecountDisputesTheResult()

	/**
	 * A round that is still open cannot be recounted.
	 *
	 * @return void
	 */
	public function testAnOpenRoundIsRefused(): void {
		$service = $this->service(round: self::closedRound(['closedAt' => null]));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Recount can only be requested after the voting round is closed');
		$service->recount(votingRoundId: 'round-1');
	}//end testAnOpenRoundIsRefused()

	/**
	 * A round is recounted once; the second request is a conflict.
	 *
	 * @return void
	 */
	public function testASecondRecountIsAConflict(): void {
		$service = $this->service(round: self::closedRound(['recountRequestedAt' => '2026-12-01T11:00:00+00:00']));

		try {
			$service->recount(votingRoundId: 'round-1');
			self::fail('A second recount must be refused');
		} catch (RuntimeException $e) {
			self::assertSame(Http::STATUS_CONFLICT, $e->getCode());
		}

		self::assertNull($this->saved);
	}//end testASecondRecountIsAConflict()

	/**
	 * A ranked-choice round has no for / against split to recount.
	 *
	 * @return void
	 */
	public function testARankedRoundIsRefused(): void {
		$service = $this->service(round: self::closedRound(['votingMethod' => 'ranked-choice']));

		$this->expectException(InvalidArgumentException::class);
		$service->recount(votingRoundId: 'round-1');
	}//end testARankedRoundIsRefused()

	/**
	 * A round that does not exist is reported as not found.
	 *
	 * @return void
	 */
	public function testAMissingRoundIsNotFound(): void {
		$service = $this->service(round: null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not found');
		$service->recount(votingRoundId: 'missing');
	}//end testAMissingRoundIsNotFound()

	/**
	 * The chair settles a disputed round: the result and counts are corrected and an activity is logged.
	 *
	 * @return void
	 */
	public function testTheChairResolvesADisputedRound(): void {
		$activity = $this->createMock(ActivityPublisherService::class);
		$activity->expects($this->once())->method('publishGovernanceEvent')->with(
			$this->callback(fn (array $entry): bool => $entry['status'] === 'adopted' && $entry['objectUuid'] === 'round-1')
		)->willReturn(1);
		$service = $this->service(round: self::closedRound(['result' => 'disputed']), activity: $activity);

		$settled = $service->resolve(votingRoundId: 'round-1', final: ['finalResult' => 'adopted', 'votesFor' => 17, 'votesAgainst' => 15], actorName: 'Chair');

		self::assertSame(['result' => 'adopted', 'votesFor' => 17, 'votesAgainst' => 15, 'votesAbstain' => 0], $settled);
		self::assertSame('adopted', $this->saved['result']);
		self::assertNotEmpty($this->saved['recountResolvedAt']);
	}//end testTheChairResolvesADisputedRound()

	/**
	 * A round that is not disputed cannot be resolved.
	 *
	 * @return void
	 */
	public function testARoundThatIsNotDisputedIsRefused(): void {
		$service = $this->service(round: self::closedRound());

		$this->expectException(InvalidArgumentException::class);
		$service->resolve(votingRoundId: 'round-1', final: ['finalResult' => 'adopted'], actorName: 'Chair');
	}//end testARoundThatIsNotDisputedIsRefused()

	/**
	 * A final result outside the known results, or a negative count, is refused.
	 *
	 * @return void
	 */
	public function testAnInvalidFinalResultIsRefused(): void {
		$service = $this->service(round: self::closedRound(['result' => 'disputed']));

		try {
			$service->resolve(votingRoundId: 'round-1', final: ['finalResult' => 'maybe'], actorName: 'Chair');
			self::fail('An unknown result must be refused');
		} catch (InvalidArgumentException) {
			self::assertNull($this->saved);
		}

		$this->expectException(InvalidArgumentException::class);
		$service->resolve(votingRoundId: 'round-1', final: ['finalResult' => 'adopted', 'votesFor' => -1], actorName: 'Chair');
	}//end testAnInvalidFinalResultIsRefused()
}//end class
