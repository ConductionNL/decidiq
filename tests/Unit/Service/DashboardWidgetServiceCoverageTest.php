<?php

/**
 * Unit tests for DashboardWidgetService's edge rows: no object service, votes
 * of other participants, meetings without or with a broken date, other
 * participants' meetings, non-row entries and ids that are not scalars.
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\DashboardWidgetService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Decidiq\Service\DashboardWidgetService::class)]
class DashboardWidgetServiceCoverageTest extends TestCase {

	private const NOW = 1781265600;

	/**
	 * An object service answering findAll per schema.
	 *
	 * @param array<string, list<mixed>> $rows The rows by schema.
	 *
	 * @return object The object service.
	 */
	private static function objects(array $rows): object {
		return new class($rows) {
			public function __construct(private array $rows) {
			}

			public function findAll(array $config = []): array {
				return ($this->rows[$config['schema']] ?? []);
			}
		};
	}//end objects()

	/**
	 * A service over the given object service.
	 *
	 * @param object $objects The object service.
	 *
	 * @return DashboardWidgetService The service.
	 */
	private function service(object $objects): DashboardWidgetService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		return new DashboardWidgetService($container, $this->createMock(LoggerInterface::class));
	}//end service()

	public function testAMissingObjectServiceYieldsAnEmptySummaryAndLogs(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not installed'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'Decidiq: dashboard widget could not resolve ObjectService',
			['exception' => 'not installed']
		);

		$this->assertSame(
			['pendingVotes' => 0, 'nextMeeting' => null],
			(new DashboardWidgetService($container, $logger))->getUserSummary('anna', self::NOW)
		);
	}//end testAMissingObjectServiceYieldsAnEmptySummaryAndLogs()

	public function testOnlyTheUsersOwnVotesCloseARound(): void {
		$entity  = new class {
			public function jsonSerialize(): array {
				return ['id' => 'r-3'];
			}
		};
		$objects = self::objects([
			'voting-round' => [['id' => 'r-1'], ['id' => 'r-2'], ['id' => ['not', 'scalar']], 'junk', $entity],
			'vote'         => [
				['participant' => 'p-other', 'votingRound' => 'r-3'],
				['participant' => ['id' => 'p-1'], 'votingRound' => ['id' => 'r-2']],
				['participant' => ['name' => 'no id'], 'votingRound' => 'r-1'],
			],
		]);

		$this->assertSame(2, $this->service($objects)->countPendingVotes($objects, ['p-1']));
	}//end testOnlyTheUsersOwnVotesCloseARound()

	public function testOnlyParticipatedMeetingsWithAReadableDateAreNext(): void {
		$future  = gmdate('c', self::NOW + 86400);
		$objects = self::objects([
			'participant' => [
				['id' => 'p-1', 'meeting' => 'm-mine'],
				['id' => 'p-2', 'meeting' => 'm-theirs'],
			],
			'meeting'     => [
				['id' => 'm-mine', 'lifecycle' => 'scheduled'],
				['id' => 'm-mine', 'lifecycle' => 'scheduled', 'scheduledDate' => 'not a date'],
				['id' => 'm-theirs', 'lifecycle' => 'scheduled', 'scheduledDate' => $future],
				['id' => 'm-mine', 'lifecycle' => 'scheduled', 'scheduledDate' => $future, 'title' => 'Raad'],
			],
		]);

		$next = $this->service($objects)->resolveNextMeeting($objects, ['p-1'], self::NOW);

		$this->assertSame('Raad', $next['title']);
		$this->assertNull($this->service($objects)->resolveNextMeeting($objects, ['p-9'], self::NOW));
	}//end testOnlyParticipatedMeetingsWithAReadableDateAreNext()
}//end class
