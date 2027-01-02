<?php

/**
 * Unit tests for MeetingSeriesMaintenance: change a series pattern, group
 * meetings by series, cancel a whole series.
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
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Kernel\Contracts\MeetingServiceInterface;
use OCA\Decidiq\Service\AuditLogService;
use OCA\Decidiq\Service\MeetingSeriesChange;
use OCA\Decidiq\Service\MeetingSeriesMaintenance;
use OCA\Decidiq\Service\MeetingSeriesService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Regenerate, group and cancel over an in-memory meeting store.
 *
 * @covers \OCA\Decidiq\Service\MeetingSeriesMaintenance
 * @uses \OCA\Decidiq\Service\MeetingSeriesService
 * @uses \OCA\Decidiq\Service\MeetingSeriesChange
 * @uses \OCA\Decidiq\Service\MeetingSeriesWriter
 *
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md
 */
final class MeetingSeriesMaintenanceTest extends TestCase {

	/**
	 * Meetings by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $meetings = [];

	/**
	 * Ids passed to deleteObject.
	 *
	 * @var array<int, string>
	 */
	private array $deleted = [];

	/**
	 * Ids cancelled through the meeting lifecycle.
	 *
	 * @var array<int, string>
	 */
	private array $cancelled = [];

	/**
	 * Audit entries.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $audited = [];

	/**
	 * Ids whose cancel transition fails.
	 *
	 * @var array<int, string>
	 */
	private array $failCancel = [];

	/**
	 * The service under test over the in-memory store.
	 *
	 * @return MeetingSeriesMaintenance
	 */
	private function maintenance(): MeetingSeriesMaintenance {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				if (isset($this->meetings[(string)$id]) === false) {
					return null;
				}

				return $this->entity(row: $this->meetings[(string)$id]);
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = []): array {
				$series = $config['filters']['series'] ?? null;
				$rows = [];
				foreach ($this->meetings as $row) {
					if ($series === null || ($row['series'] ?? null) === $series) {
						$rows[] = $this->entity(row: $row);
					}
				}

				return $rows;
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$uuid = $options->uuid ?? ('new-' . (count($this->meetings) + 1));
				$row = array_merge(['id' => $uuid], $object);
				$this->meetings[$uuid] = $row;
				return $this->entity(row: $row);
			}
		);
		$objectService->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion): bool {
				$this->deleted[] = $deletion->uuid;
				unset($this->meetings[$deletion->uuid]);
				return true;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$meetingService = $this->createMock(MeetingServiceInterface::class);
		$meetingService->method('transition')->willReturnCallback(
			function (string $meetingId, string $action, ?string $currentUserId = null): array {
				$this->assertSame('cancel', $action);
				$this->assertSame('secretary', $currentUserId);
				if (in_array($meetingId, $this->failCancel, true) === true) {
					return ['success' => false, 'message' => 'Transition failed.'];
				}

				$this->cancelled[] = $meetingId;
				$this->meetings[$meetingId]['lifecycle'] = 'cancelled';
				return ['success' => true];
			}
		);

		$auditLog = $this->createMock(AuditLogService::class);
		$auditLog->method('append')->willReturnCallback(
			function (string $actor, string $action, array $objectUids, array $payload = []): array {
				$this->audited[] = compact('actor', 'action', 'objectUids', 'payload');
				return ['success' => true, 'entry' => [], 'message' => 'ok'];
			}
		);

		$logger = $this->createMock(LoggerInterface::class);

		return new MeetingSeriesMaintenance(
			$objectService,
			new MeetingSeriesService($container, $logger, $auditLog),
			$meetingService,
			$auditLog,
			$logger
		);
	}//end maintenance()

	/**
	 * An OpenRegister entity double carrying a row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($row);
		$entity->method('getObject')->willReturn($row);
		return $entity;
	}//end entity()

	/**
	 * A monthly series on the 23rd from April to December 2026: the template
	 * (id m1) and eight instances (m2..m9), with the given lifecycles.
	 *
	 * @param array<string, string> $states Lifecycle per id; the rest are scheduled.
	 *
	 * @return void
	 */
	private function monthlySeries(array $states = []): void {
		for ($month = 4; $month <= 12; $month++) {
			$id = 'm' . ($month - 3);
			$this->meetings[$id] = [
				'id' => $id,
				'title' => 'Gemeenteraad Delft',
				'series' => 'gemeenteraad-delft-2026',
				'scheduledDate' => sprintf('2026-%02d-23T19:30:00+02:00', $month),
				'lifecycle' => ($states[$id] ?? 'scheduled'),
			];
		}

		$this->meetings['m1']['seriesPattern'] = ['frequency' => 'monthly', 'interval' => 1, 'until' => '2026-12-31'];
	}//end monthlySeries()

	/**
	 * REQ-MSR-003-S1: changing a monthly series to every two weeks keeps the
	 * closed instances and replaces the ones that had not started.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#scenario-req-msr-003-s1-change-series-frequency
	 */
	public function testChangingTheFrequencyKeepsClosedInstancesAndReplacesTheRest(): void {
		$this->monthlySeries(states: ['m1' => 'closed', 'm2' => 'closed']);

		$result = $this->maintenance()->changePattern(change: new MeetingSeriesChange(meetingId: 'm1', pattern: ['frequency' => 'weekly', 'interval' => 2, 'until' => '2026-12-31'], actor: 'secretary'));

		$this->assertTrue($result['success'], $result['message']);
		$this->assertSame(1, $result['kept'], 'm2 is kept; the template m1 is not counted as an instance.');
		$this->assertSame(7, $result['removed']);
		$this->assertSame(['m3', 'm4', 'm5', 'm6', 'm7', 'm8', 'm9'], $this->deleted);
		$this->assertSame('closed', $this->meetings['m1']['lifecycle']);
		$this->assertSame('closed', $this->meetings['m2']['lifecycle']);
		$this->assertSame(['frequency' => 'weekly', 'interval' => 2, 'until' => '2026-12-31'], $this->meetings['m1']['seriesPattern']);

		$new = array_values(array_filter($this->meetings, static fn (array $m): bool => str_starts_with($m['id'], 'new-')));
		$this->assertSame($result['created'], count($new));
		// Every two weeks from 23 April: 19 dates through 31 December, minus the template's own day.
		$this->assertSame(18, $result['created']);
		$days = array_map(static fn (array $m): string => substr($m['scheduledDate'], 0, 10), $new);
		$this->assertSame('2026-05-07', $days[0]);
		$this->assertContains('2026-12-17', $days);
		foreach ($new as $meeting) {
			$this->assertSame('scheduled', $meeting['lifecycle']);
			$this->assertSame('gemeenteraad-delft-2026', $meeting['series']);
		}

		$this->assertSame('series-pattern-changed', $this->audited[0]['action']);
	}//end testChangingTheFrequencyKeepsClosedInstancesAndReplacesTheRest()

	/**
	 * REQ-MSR-007: a changed pattern regenerates the meetings at the series'
	 * local start time across the October clock change, and every new meeting
	 * carries the template's timezone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	public function testAChangedPatternKeepsTheLocalStartTimeOfTheSeriesTimezone(): void {
		$this->monthlySeries(states: ['m1' => 'closed']);
		$this->meetings['m1']['timezone'] = 'Europe/Amsterdam';

		$result = $this->maintenance()->changePattern(change: new MeetingSeriesChange(meetingId: 'm1', pattern: ['frequency' => 'weekly', 'interval' => 1, 'until' => '2026-11-05'], actor: 'secretary'));

		$this->assertTrue($result['success'], $result['message']);
		$new = array_values(array_filter($this->meetings, static fn (array $m): bool => str_starts_with($m['id'], 'new-')));
		$dates = array_map(static fn (array $m): string => $m['scheduledDate'], $new);
		$this->assertContains('2026-10-22T19:30:00+02:00', $dates, 'Before the change: summer offset.');
		$this->assertContains('2026-10-29T19:30:00+01:00', $dates, 'After the change: still 19:30 local, winter offset.');
		$this->assertContains('2026-11-05T19:30:00+01:00', $dates);
		foreach ($new as $meeting) {
			$this->assertSame('19:30:00', substr($meeting['scheduledDate'], 11, 8));
			$this->assertSame('Europe/Amsterdam', $meeting['timezone'], 'The writer copies the series timezone.');
		}
	}//end testAChangedPatternKeepsTheLocalStartTimeOfTheSeriesTimezone()

	/**
	 * A new date on the day of a kept instance gets no second meeting, and a
	 * bad pattern changes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
	 */
	public function testAKeptDayIsNotDoubledAndABadPatternChangesNothing(): void {
		$this->monthlySeries(states: ['m3' => 'opened']);
		$maintenance = $this->maintenance();

		$bad = $maintenance->changePattern(change: new MeetingSeriesChange(meetingId: 'm1', pattern: ['frequency' => 'yearly', 'until' => '2026-12-31'], actor: 'secretary'));
		$this->assertFalse($bad['success']);
		$this->assertSame([], $this->deleted);

		$result = $maintenance->changePattern(change: new MeetingSeriesChange(meetingId: 'm1', pattern: ['frequency' => 'monthly', 'interval' => 1, 'until' => '2026-12-31'], actor: 'secretary'));
		$this->assertTrue($result['success']);
		$onJune23 = array_filter($this->meetings, static fn (array $m): bool => str_starts_with($m['scheduledDate'], '2026-06-23'));
		$this->assertCount(1, $onJune23, 'The opened June meeting is not doubled.');
		$this->assertSame(7, $result['created'], 'Nine monthly dates, less the template day and the opened June meeting.');
	}//end testAKeptDayIsNotDoubledAndABadPatternChangesNothing()

	/**
	 * REQ-MSR-004-S1: meetings are grouped by series with instance counts;
	 * meetings outside a series are left out.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#scenario-req-msr-004-s1-series-grouping-in-list
	 */
	public function testMeetingsAreGroupedBySeriesWithInstanceCounts(): void {
		$this->monthlySeries();
		for ($i = 1; $i <= 6; $i++) {
			$this->meetings['ab' . $i] = ['id' => 'ab' . $i, 'series' => 'ab-delfland-2026', 'scheduledDate' => sprintf('2026-%02d-02T10:00:00+02:00', ($i + 1)), 'lifecycle' => 'scheduled'];
		}

		$this->meetings['loose'] = ['id' => 'loose', 'scheduledDate' => '2026-05-01T10:00:00+02:00', 'lifecycle' => 'draft'];

		$groups = $this->maintenance()->groupBySeries();

		$this->assertSame(['ab-delfland-2026', 'gemeenteraad-delft-2026'], array_column($groups, 'series'), 'Ordered by first meeting date.');
		$this->assertSame([6, 9], array_column($groups, 'count'));
		$this->assertSame('ab1', $groups[0]['meetings'][0]['id']);
		$this->assertSame('m9', $groups[1]['meetings'][8]['id']);
	}//end testMeetingsAreGroupedBySeriesWithInstanceCounts()

	/**
	 * REQ-MSR-005-S1: cancelling a series of 3 closed, 2 scheduled and 4 draft
	 * meetings cancels the 6 that had not started and keeps the 3 closed ones.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#scenario-req-msr-005-s1-delete-entire-series
	 */
	public function testDeletingTheSeriesCancelsDraftAndScheduledAndKeepsClosed(): void {
		$this->monthlySeries(
			states: ['m1' => 'closed', 'm2' => 'closed', 'm3' => 'closed', 'm4' => 'scheduled', 'm5' => 'scheduled', 'm6' => 'draft', 'm7' => 'draft', 'm8' => 'draft', 'm9' => 'draft']
		);

		$result = $this->maintenance()->cancelSeries(meetingId: 'm5', actor: 'secretary');

		$this->assertTrue($result['success']);
		$this->assertSame(6, $result['cancelled']);
		$this->assertSame(3, $result['kept']);
		$this->assertSame(['m4', 'm5', 'm6', 'm7', 'm8', 'm9'], $this->cancelled);
		foreach (['m1', 'm2', 'm3'] as $id) {
			$this->assertSame('closed', $this->meetings[$id]['lifecycle']);
		}

		$this->assertSame([], $this->deleted, 'Cancelling keeps the meetings, it does not delete them.');
		$this->assertSame('series-cancelled', $this->audited[0]['action']);
	}//end testDeletingTheSeriesCancelsDraftAndScheduledAndKeepsClosed()

	/**
	 * A cancel the lifecycle refuses is reported, and a meeting outside a
	 * series or a missing meeting is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-005-delete-a-meeting-series
	 */
	public function testARefusedCancelAndAMeetingOutsideASeriesAreReported(): void {
		$this->monthlySeries();
		$this->failCancel = ['m4'];
		$this->meetings['loose'] = ['id' => 'loose', 'scheduledDate' => '2026-05-01T10:00:00+02:00', 'lifecycle' => 'draft'];
		$maintenance = $this->maintenance();

		$result = $maintenance->cancelSeries(meetingId: 'm1', actor: 'secretary');
		$this->assertFalse($result['success']);
		$this->assertSame(1, $result['failed']);
		$this->assertSame(8, $result['cancelled']);

		$this->assertSame('This meeting is not part of a series.', $maintenance->cancelSeries(meetingId: 'loose', actor: 'secretary')['message']);
		$this->assertSame('Meeting not found.', $maintenance->changePattern(change: new MeetingSeriesChange(meetingId: 'nope', pattern: ['frequency' => 'weekly', 'until' => '2026-12-31'], actor: 'secretary'))['message']);
	}//end testARefusedCancelAndAMeetingOutsideASeriesAreReported()

	/**
	 * Only the template meeting (the one carrying seriesPattern) changes the pattern;
	 * another instance is refused and nothing is removed or created.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
	 */
	public function testAnInstanceThatIsNotTheTemplateCannotChangeThePattern(): void {
		$this->monthlySeries();
		$before = $this->meetings;

		$result = $this->maintenance()->changePattern(change: new MeetingSeriesChange(meetingId: 'm4', pattern: ['frequency' => 'weekly', 'interval' => 1, 'until' => '2026-12-31'], actor: 'secretary'));

		$this->assertFalse($result['success']);
		$this->assertSame('Only the template meeting of a series can change its pattern.', $result['message']);
		$this->assertSame([], $this->deleted);
		$this->assertSame($before, $this->meetings);
	}//end testAnInstanceThatIsNotTheTemplateCannotChangeThePattern()

	/**
	 * Two bodies that share the old series id "mt-overleg-2027": body A's
	 * weekly series (a1 template, a2..a4) and body B's (b1 template opened, b2, b3).
	 *
	 * @return void
	 */
	private function twoBodiesOneSeriesName(): void {
		foreach (['a' => 'body-a', 'b' => 'body-b'] as $prefix => $body) {
			$count = 4;
			if ($prefix === 'b') {
				$count = 3;
			}

			for ($i = 1; $i <= $count; $i++) {
				$this->meetings[$prefix . $i] = [
					'id' => $prefix . $i,
					'title' => 'MT-overleg',
					'series' => 'mt-overleg-2027',
					'governanceBody' => $body,
					'scheduledDate' => sprintf('2027-01-%02dT10:00:00Z', ((($i - 1) * 7) + 4)),
					'lifecycle' => 'scheduled',
				];
			}

			$this->meetings[$prefix . '1']['seriesPattern'] = ['frequency' => 'weekly', 'interval' => 1, 'until' => '2027-01-25'];
		}

		$this->meetings['b1']['lifecycle'] = 'opened';
	}//end twoBodiesOneSeriesName()

	/**
	 * Two bodies with the same series name are listed as two series.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-004-list-meetings-grouped-by-series
	 */
	public function testTwoBodiesWithTheSameSeriesNameAreListedApart(): void {
		$this->twoBodiesOneSeriesName();

		$groups = $this->maintenance()->groupBySeries();

		$this->assertCount(2, $groups);
		$this->assertSame(['mt-overleg-2027', 'mt-overleg-2027'], array_column($groups, 'series'));
		$this->assertSame(['body-a', 'body-b'], array_column($groups, 'governanceBody'));
		$this->assertSame([4, 3], array_column($groups, 'count'));
	}//end testTwoBodiesWithTheSameSeriesNameAreListedApart()

	/**
	 * Cancelling body A's series leaves body B's meetings as they were.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-005-delete-a-meeting-series
	 */
	public function testCancellingOneBodysSeriesLeavesTheOtherBodysSeries(): void {
		$this->twoBodiesOneSeriesName();

		$result = $this->maintenance()->cancelSeries(meetingId: 'a2', actor: 'secretary');

		$this->assertSame(4, $result['cancelled']);
		$this->assertSame(0, $result['kept'], 'Body B\'s opened meeting is not counted as kept in A\'s series.');
		$this->assertSame(['a1', 'a2', 'a3', 'a4'], $this->cancelled);
		$this->assertSame(['opened', 'scheduled', 'scheduled'], [$this->meetings['b1']['lifecycle'], $this->meetings['b2']['lifecycle'], $this->meetings['b3']['lifecycle']]);
	}//end testCancellingOneBodysSeriesLeavesTheOtherBodysSeries()

	/**
	 * Changing body A's pattern replaces only A's meetings that have not started.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
	 */
	public function testChangingOneBodysPatternLeavesTheOtherBodysMeetings(): void {
		$this->twoBodiesOneSeriesName();

		$result = $this->maintenance()->changePattern(change: new MeetingSeriesChange(meetingId: 'a1', pattern: ['frequency' => 'weekly', 'interval' => 2, 'until' => '2027-01-25'], actor: 'secretary'));

		$this->assertTrue($result['success'], $result['message']);
		$this->assertSame(['a2', 'a3', 'a4'], $this->deleted);
		$this->assertSame(0, $result['kept']);
		foreach (['b1', 'b2', 'b3'] as $id) {
			$this->assertArrayHasKey($id, $this->meetings);
		}

		$new = array_filter($this->meetings, static fn (array $m): bool => str_starts_with($m['id'], 'new-'));
		$this->assertSame(['body-a'], array_values(array_unique(array_column($new, 'governanceBody'))));
	}//end testChangingOneBodysPatternLeavesTheOtherBodysMeetings()
}//end class
