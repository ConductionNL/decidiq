<?php

/**
 * Unit tests for changing the standing agenda of a series (REQ-MSR-006-S5).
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
 * @spec openspec/specs/meeting-series/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Kernel\Contracts\MeetingServiceInterface;
use OCA\Decidiq\Service\AuditLogService;
use OCA\Decidiq\Service\MeetingSeriesChange;
use OCA\Decidiq\Service\MeetingSeriesMaintenance;
use OCA\Decidiq\Service\MeetingSeriesService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The secretary adds "HR update" to the standing agenda of a series.
 *
 * @spec openspec/specs/meeting-series/spec.md
 */
class MeetingSeriesStandingAgendaChangeTest extends TestCase {

	/**
	 * The agenda template the series names.
	 *
	 * @var string
	 */
	private const TEMPLATE = 'tpl-weekly';

	/**
	 * Everything stored, by schema and id.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $store = [];

	/**
	 * Audit actions.
	 *
	 * @var array<int, string>
	 */
	private array $audited = [];

	/**
	 * Seed a series: the template meeting, one draft, one scheduled, one opened and one closed meeting,
	 * a standing agenda of Opening and HR update, and Opening already copied onto the draft.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$meetings = [
			'm-1' => ['id' => 'm-1', 'series' => 's', 'seriesPattern' => ['frequency' => 'weekly'], 'lifecycle' => 'scheduled', 'scheduledDate' => '2026-10-05T11:00:00+02:00'],
			'm-2' => ['id' => 'm-2', 'series' => 's', 'lifecycle' => 'draft', 'scheduledDate' => '2026-10-12T11:00:00+02:00'],
			'm-3' => ['id' => 'm-3', 'series' => 's', 'lifecycle' => 'scheduled', 'scheduledDate' => '2026-10-19T11:00:00+02:00'],
			'm-4' => ['id' => 'm-4', 'series' => 's', 'lifecycle' => 'opened', 'scheduledDate' => '2026-10-26T11:00:00+01:00'],
			'm-5' => ['id' => 'm-5', 'series' => 's', 'lifecycle' => 'closed', 'scheduledDate' => '2026-11-02T11:00:00+01:00'],
		];
		$this->store = [
			'meeting' => $meetings,
			'agenda-template' => [self::TEMPLATE => ['id' => self::TEMPLATE, 'items' => [['title' => 'Opening'], ['title' => 'HR update']]]],
			'agenda-item' => ['a-1' => ['id' => 'a-1', 'meeting' => 'm-2', 'title' => 'Opening', 'orderNumber' => 1, 'isRecurring' => true]],
		];
		$this->audited = [];

	}//end setUp()

	/**
	 * An entity double carrying a row.
	 *
	 * @param array<string, mixed> $row The row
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
	 * The service under test over the in-memory store.
	 *
	 * @return MeetingSeriesMaintenance
	 */
	private function maintenance(): MeetingSeriesMaintenance {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				$row = $this->store[$options?->schema ?? 'meeting'][(string)$id] ?? null;
				return ($row === null) ? null : $this->entity(row: $row);
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = []): array {
				$schema = (string)($config['filters']['schema'] ?? '');
				$rows = array_filter(
					($this->store[$schema] ?? []),
					static fn (array $row): bool => ($row['series'] ?? ($row['meeting'] ?? null)) === ($config['filters']['series'] ?? ($config['filters']['meeting'] ?? null))
				);
				return array_map(fn (array $row): ObjectEntity => $this->entity(row: $row), array_values($rows));
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$schema = $options->target->schema;
				$id = $options->uuid ?? ($schema . '-new-' . (count($this->store[$schema] ?? []) + 1));
				$row = array_merge(['id' => $id], $object);
				$this->store[$schema][$id] = $row;
				return $this->entity(row: $row);
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$auditLog = $this->createMock(AuditLogService::class);
		$auditLog->method('append')->willReturnCallback(
			function (string $actor, string $action, array $objectUids, array $payload = []): array {
				$this->audited[] = $action;
				return ['success' => true, 'entry' => [], 'message' => 'ok'];
			}
		);
		$logger = $this->createMock(LoggerInterface::class);

		return new MeetingSeriesMaintenance(
			$objectService,
			new MeetingSeriesService($container, $logger, $auditLog),
			$this->createMock(MeetingServiceInterface::class),
			$auditLog,
			$logger
		);

	}//end maintenance()

	/**
	 * The titles of the agenda items on a meeting, in order.
	 *
	 * @param string $meetingId The meeting
	 *
	 * @return array<int, string>
	 */
	private function titles(string $meetingId): array {
		$rows = array_filter($this->store['agenda-item'], static fn (array $row): bool => $row['meeting'] === $meetingId);
		usort($rows, static fn (array $a, array $b): int => ($a['orderNumber'] <=> $b['orderNumber']));

		return array_column($rows, 'title');

	}//end titles()

	/**
	 * Scenario REQ-MSR-006-S5: draft and scheduled meetings get the missing items once; others stay.
	 *
	 * @return void
	 */
	public function testAChangedStandingAgendaReachesOnlyMeetingsThatHaveNotStarted(): void {
		$result = $this->maintenance()->changeStandingAgenda(new MeetingSeriesChange(meetingId: 'm-1', pattern: [], actor: 'secretary', standingAgenda: self::TEMPLATE));

		$this->assertTrue($result['success']);
		$this->assertSame(3, $result['updated']);
		$this->assertSame(5, $result['added']);
		$this->assertSame(['Opening', 'HR update'], $this->titles(meetingId: 'm-2'));
		$this->assertSame(['Opening', 'HR update'], $this->titles(meetingId: 'm-3'));
		$this->assertSame(['Opening', 'HR update'], $this->titles(meetingId: 'm-1'));
		$this->assertSame([], $this->titles(meetingId: 'm-4'));
		$this->assertSame([], $this->titles(meetingId: 'm-5'));
		$this->assertSame(self::TEMPLATE, $this->store['meeting']['m-1']['standingAgenda']);
		$this->assertSame(['series-standing-agenda-changed'], $this->audited);

	}//end testAChangedStandingAgendaReachesOnlyMeetingsThatHaveNotStarted()

	/**
	 * Two bodies sharing an old series id: the standing agenda reaches only the template's own body.
	 *
	 * @return void
	 */
	public function testAStandingAgendaNeverReachesAnotherBodysMeetingsOnTheSameSeriesId(): void {
		foreach (['m-1', 'm-2', 'm-3', 'm-4', 'm-5'] as $id) {
			$this->store['meeting'][$id]['governanceBody'] = 'body-mt';
		}

		$this->store['meeting']['x-1'] = ['id' => 'x-1', 'series' => 's', 'governanceBody' => 'body-council', 'lifecycle' => 'draft', 'scheduledDate' => '2026-10-13T19:00:00+02:00'];
		$this->store['meeting']['x-2'] = ['id' => 'x-2', 'series' => 's', 'governanceBody' => ['id' => 'body-council'], 'lifecycle' => 'scheduled', 'scheduledDate' => '2026-10-20T19:00:00+02:00'];

		$result = $this->maintenance()->changeStandingAgenda(new MeetingSeriesChange(meetingId: 'm-1', pattern: [], actor: 'secretary', standingAgenda: self::TEMPLATE));

		$this->assertTrue($result['success']);
		$this->assertSame(3, $result['updated']);
		$this->assertSame(['Opening', 'HR update'], $this->titles(meetingId: 'm-3'));
		$this->assertSame([], $this->titles(meetingId: 'x-1'));
		$this->assertSame([], $this->titles(meetingId: 'x-2'));

	}//end testAStandingAgendaNeverReachesAnotherBodysMeetingsOnTheSameSeriesId()

	/**
	 * Saving the same standing agenda twice adds nothing the second time.
	 *
	 * @return void
	 */
	public function testSavingTheSameStandingAgendaTwiceAddsNothingTwice(): void {
		$maintenance = $this->maintenance();
		$maintenance->changeStandingAgenda(new MeetingSeriesChange(meetingId: 'm-1', pattern: [], actor: 'secretary', standingAgenda: self::TEMPLATE));
		$again = $maintenance->changeStandingAgenda(new MeetingSeriesChange(meetingId: 'm-1', pattern: [], actor: 'secretary', standingAgenda: self::TEMPLATE));

		$this->assertSame(0, $again['added']);
		$this->assertSame(['Opening', 'HR update'], $this->titles(meetingId: 'm-3'));

	}//end testSavingTheSameStandingAgendaTwiceAddsNothingTwice()

	/**
	 * A missing standing item is numbered after the meeting's last item, not at its template position.
	 *
	 * @return void
	 */
	public function testAMissingStandingItemIsNumberedAfterTheLastItem(): void {
		$this->store['agenda-item']['a-2'] = ['id' => 'a-2', 'meeting' => 'm-2', 'title' => 'Budget 2027', 'orderNumber' => 2];
		$this->store['agenda-item']['a-3'] = ['id' => 'a-3', 'meeting' => 'm-2', 'title' => 'Hiring plan', 'orderNumber' => 3];

		$this->maintenance()->changeStandingAgenda(new MeetingSeriesChange(meetingId: 'm-1', pattern: [], actor: 'secretary', standingAgenda: self::TEMPLATE));

		$this->assertSame(['Opening', 'Budget 2027', 'Hiring plan', 'HR update'], $this->titles(meetingId: 'm-2'));
		$added = array_values(array_filter($this->store['agenda-item'], static fn (array $row): bool => $row['meeting'] === 'm-2' && $row['title'] === 'HR update'));
		$this->assertSame(4, $added[0]['orderNumber']);

	}//end testAMissingStandingItemIsNumberedAfterTheLastItem()

	/**
	 * Clearing the standing agenda empties it on the template and leaves every meeting's items alone.
	 *
	 * @return void
	 */
	public function testClearingTheStandingAgendaLeavesTheMeetingsItemsAlone(): void {
		$maintenance = $this->maintenance();
		$maintenance->changeStandingAgenda(new MeetingSeriesChange(meetingId: 'm-1', pattern: [], actor: 'secretary', standingAgenda: self::TEMPLATE));
		$result = $maintenance->clearStandingAgenda(new MeetingSeriesChange(meetingId: 'm-1', pattern: [], actor: 'secretary'));

		$this->assertTrue($result['success']);
		$this->assertSame('', $this->store['meeting']['m-1']['standingAgenda']);
		$this->assertSame(['Opening', 'HR update'], $this->titles(meetingId: 'm-3'));
		$this->assertSame(['series-standing-agenda-changed', 'series-standing-agenda-cleared'], $this->audited);

	}//end testClearingTheStandingAgendaLeavesTheMeetingsItemsAlone()

	/**
	 * Only the template meeting of a series can clear its standing agenda.
	 *
	 * @return void
	 */
	public function testOnlyTheTemplateMeetingCanClearTheStandingAgenda(): void {
		$result = $this->maintenance()->clearStandingAgenda(new MeetingSeriesChange(meetingId: 'm-3', pattern: [], actor: 'secretary'));

		$this->assertFalse($result['success']);
		$this->assertArrayNotHasKey('standingAgenda', $this->store['meeting']['m-3']);
		$this->assertSame([], $this->audited);

	}//end testOnlyTheTemplateMeetingCanClearTheStandingAgenda()

	/**
	 * Meetings made by a pattern change start with the standing agenda the template names.
	 *
	 * @return void
	 */
	public function testMeetingsMadeByAPatternChangeStartWithTheStandingAgenda(): void {
		$this->store['meeting']['m-1']['standingAgenda'] = self::TEMPLATE;

		$result = $this->maintenance()->changePattern(new MeetingSeriesChange(meetingId: 'm-1', pattern: ['frequency' => 'weekly', 'interval' => 1, 'until' => '2026-11-30'], actor: 'secretary'));

		$this->assertTrue($result['success']);
		$this->assertGreaterThan(0, $result['created']);
		$created = array_values(array_filter(array_keys($this->store['meeting']), static fn (string $id): bool => str_starts_with($id, 'meeting-new-')));
		$this->assertCount($result['created'], $created);
		foreach ($created as $id) {
			$this->assertSame(['Opening', 'HR update'], $this->titles(meetingId: $id), $id);
		}

	}//end testMeetingsMadeByAPatternChangeStartWithTheStandingAgenda()

	/**
	 * Only the template meeting of a series can change it.
	 *
	 * @return void
	 */
	public function testOnlyTheTemplateMeetingCanChangeTheStandingAgenda(): void {
		$result = $this->maintenance()->changeStandingAgenda(new MeetingSeriesChange(meetingId: 'm-3', pattern: [], actor: 'secretary', standingAgenda: self::TEMPLATE));

		$this->assertFalse($result['success']);
		$this->assertSame(0, $result['added']);
		$this->assertArrayNotHasKey('standingAgenda', $this->store['meeting']['m-3']);

	}//end testOnlyTheTemplateMeetingCanChangeTheStandingAgenda()

	/**
	 * An id that names no agenda template is refused and nothing is saved.
	 *
	 * @return void
	 */
	public function testAnUnknownAgendaTemplateIsRefused(): void {
		$result = $this->maintenance()->changeStandingAgenda(new MeetingSeriesChange(meetingId: 'm-1', pattern: [], actor: 'secretary', standingAgenda: 'no-such-template'));

		$this->assertFalse($result['success']);
		$this->assertSame(0, $result['added']);
		$this->assertArrayNotHasKey('standingAgenda', $this->store['meeting']['m-1']);
		$this->assertSame([], $this->audited);

	}//end testAnUnknownAgendaTemplateIsRefused()
}//end class
