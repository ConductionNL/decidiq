<?php

/**
 * Decidiq Meeting Series Maintenance
 *
 * Works on a whole meeting series after it was generated: regenerates the
 * instances that have not started when the pattern changes (REQ-MSR-003),
 * lists meetings grouped by series (REQ-MSR-004) and cancels a whole series
 * (REQ-MSR-005). Instances that opened, paused, adjourned, closed or were
 * cancelled are history and are never touched.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Kernel\Contracts\MeetingServiceInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Regenerate, group and cancel meeting series.
 *
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md
 */
class MeetingSeriesMaintenance {

	/**
	 * Lifecycle states of an instance that has not started; only these are
	 * replaced on a pattern change or cancelled with the series.
	 */
	public const OPEN_STATES = ['draft', 'scheduled'];

	/**
	 * The most meetings one series or one grouped list reads.
	 */
	private const READ_LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService   OpenRegister's object store; reads and writes apply its RBAC.
	 * @param MeetingSeriesService    $seriesService   Expands a pattern into dates.
	 * @param MeetingServiceInterface $meetingService  Moves an instance to cancelled through its lifecycle.
	 * @param AuditLogService         $auditLogService Records what happened to the series.
	 * @param LoggerInterface         $logger          Logger.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly MeetingSeriesService $seriesService,
		private readonly MeetingServiceInterface $meetingService,
		private readonly AuditLogService $auditLogService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Change the series pattern: the instances that have not started are
	 * replaced by instances on the new pattern; started and finished ones,
	 * and the template, stay. A new date on the day of a kept instance gets no
	 * second meeting. A bad pattern changes nothing.
	 *
	 * @param MeetingSeriesChange $change The template meeting, the new pattern and the actor.
	 *
	 * @return array{success: bool, series: string|null, kept: int, removed: int, created: int, message: string}
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
	 */
	public function changePattern(MeetingSeriesChange $change): array {
		$series = $this->templateSeriesOf(meetingId: $change->meetingId);
		if ($series['failure'] !== null) {
			return $this->refusal(message: $series['failure']);
		}

		$dates = $this->plannedDates(template: $series['template'], pattern: $change->pattern);
		if (is_string($dates) === true) {
			return $this->refusal(message: $dates);
		}

		$split = $this->split(instances: $this->instancesOf(series: $series['name'], body: $series['body']), templateId: $change->meetingId);
		$run = $this->run(series: $series, change: $change) + ['expansion' => $this->freeDates(dates: $dates, kept: $split['kept'])];
		$counts = ['kept' => count($split['kept']), 'removed' => $this->removeAll(meetings: $split['open']), 'created' => $this->regenerate(run: $run)];
		$this->audit(what: ['series-pattern-changed', $change->actor, $change->meetingId, $series['name']], counts: $counts);

		return $counts + ['success' => true, 'series' => $series['name'], 'message' => $this->changedMessage(counts: $counts)];
	}//end changePattern()

	/**
	 * Name the series' standing agenda: it is saved on the template, and every
	 * meeting that has not started gets the items it lacks, once.
	 *
	 * @param MeetingSeriesChange $change The template meeting, the agenda template to use (`standingAgenda`) and the actor.
	 *
	 * @return array{success: bool, series: string|null, updated: int, added: int, message: string}
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	public function changeStandingAgenda(MeetingSeriesChange $change): array {
		$series = $this->templateSeriesOf(meetingId: $change->meetingId);
		if ($series['failure'] !== null) {
			return ['success' => false, 'series' => null, 'updated' => 0, 'added' => 0, 'message' => $series['failure']];
		}

		if ($this->agendaTemplateExists(uuid: $change->standingAgenda) === false) {
			return ['success' => false, 'series' => null, 'updated' => 0, 'added' => 0, 'message' => 'No agenda template has that id.'];
		}

		$counts = $this->saveStandingAgenda(series: $series, change: $change);

		return $counts + [
			'success' => true,
			'series' => $series['name'],
			'message' => sprintf('Added %d item(s) to %d meeting(s) that had not started.', $counts['added'], $counts['updated']),
		];
	}//end changeStandingAgenda()

	/**
	 * Take the standing agenda off the series. Meetings keep the items they already have; meetings
	 * added later copy the first meeting's agenda again.
	 *
	 * @param MeetingSeriesChange $change The template meeting and the actor.
	 *
	 * @return array{success: bool, series: string|null, updated: int, added: int, message: string}
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	public function clearStandingAgenda(MeetingSeriesChange $change): array {
		$series = $this->templateSeriesOf(meetingId: $change->meetingId);
		if ($series['failure'] !== null) {
			return ['success' => false, 'series' => null, 'updated' => 0, 'added' => 0, 'message' => $series['failure']];
		}

		$template = array_merge($series['template'], ['standingAgenda' => '']);
		$target = new ObjectFindTarget(register: 'decidiq', schema: 'meeting');
		$this->objectService->saveObject(object: $template, options: new ObjectSaveOptions(target: $target, uuid: $change->meetingId));
		$this->audit(what: ['series-standing-agenda-cleared', $change->actor, $change->meetingId, $series['name']], counts: ['updated' => 0, 'added' => 0]);

		return ['success' => true, 'series' => $series['name'], 'updated' => 0, 'added' => 0, 'message' => 'The series no longer has a standing agenda.'];
	}//end clearStandingAgenda()

	/**
	 * Whether an agenda template with this id exists, so a mistyped id is refused instead of saved.
	 *
	 * @param string $uuid The agenda template's id
	 *
	 * @return bool True when the template is found
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	private function agendaTemplateExists(string $uuid): bool {
		return is_object($this->objectService->find(id: $uuid, options: new ObjectFindOptions(register: 'decidiq', schema: 'agenda-template')));

	}//end agendaTemplateExists()

	/**
	 * Save the standing agenda on the template and complete the meetings that have not started.
	 *
	 * @param array<string, mixed> $series The template series (template, name)
	 * @param MeetingSeriesChange  $change The change naming the standing agenda
	 *
	 * @return array{updated: int, added: int}
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	private function saveStandingAgenda(array $series, MeetingSeriesChange $change): array {
		$template = array_merge($series['template'], ['standingAgenda' => $change->standingAgenda]);
		$target = new ObjectFindTarget(register: 'decidiq', schema: 'meeting');
		$this->objectService->saveObject(object: $template, options: new ObjectSaveOptions(target: $target, uuid: $change->meetingId));
		$open = $this->split(instances: $this->instancesOf(series: $series['name'], body: $series['body']), templateId: '')['open'];
		$run = ['meetingId' => $change->meetingId, 'objectService' => $this->objectService, 'template' => $template, 'series' => $series['name']];

		$counts = ['updated' => count($open), 'added' => (new MeetingSeriesWriter())->completeStandingAgenda(run: $run, instances: $open)];
		$this->audit(what: ['series-standing-agenda-changed', $change->actor, $change->meetingId, $series['name']], counts: $counts);

		return $counts;

	}//end saveStandingAgenda()

	/**
	 * Cancel a whole series: every instance that has not started, the template
	 * included, moves to `cancelled`; the others stay as they are.
	 *
	 * @param string $meetingId Any meeting of the series.
	 * @param string $actor     The user cancelling the series.
	 *
	 * @return array{success: bool, series: string|null, cancelled: int, kept: int, failed: int, message: string}
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-005-delete-a-meeting-series
	 */
	public function cancelSeries(string $meetingId, string $actor): array {
		$series = $this->seriesOf(meetingId: $meetingId);
		if ($series['failure'] !== null) {
			return ['success' => false, 'series' => null, 'cancelled' => 0, 'kept' => 0, 'failed' => 0, 'message' => $series['failure']];
		}

		$split = $this->split(instances: $this->instancesOf(series: $series['name'], body: $series['body']), templateId: '');
		$cancelled = $this->cancelAll(meetings: $split['open'], actor: $actor);
		$counts = ['cancelled' => $cancelled, 'kept' => count($split['kept']), 'failed' => (count($split['open']) - $cancelled)];
		$this->audit(what: ['series-cancelled', $actor, $meetingId, $series['name']], counts: $counts);

		return $counts + [
			'success' => $counts['failed'] === 0,
			'series' => $series['name'],
			'message' => sprintf('Cancelled %d meeting(s) of the series; kept %d that had started or finished.', $cancelled, $counts['kept']),
		];
	}//end cancelSeries()

	/**
	 * The meetings the caller can read, grouped by series, with instance counts.
	 *
	 * Meetings without a series are not listed. A series is its id and its
	 * governance body, so two bodies that share an old series id are two
	 * groups. Meetings in a group are ordered by date, so groups come in the
	 * order of their first meeting.
	 *
	 * @return array<int, array{series: string, governanceBody: string, count: int, meetings: array<int, array<string, mixed>>}>
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-004-list-meetings-grouped-by-series
	 */
	public function groupBySeries(): array {
		$rows = $this->objectService->findAll(['filters' => ['register' => 'decidiq', 'schema' => 'meeting'], 'limit' => self::READ_LIMIT]);

		$result = [];
		foreach ((new SeriesIdentity())->group(meetings: $this->byDate(meetings: $this->payloads(rows: $rows))) as $group) {
			$result[] = [
				'series' => $group['series'],
				'governanceBody' => $group['body'],
				'count' => count($group['meetings']),
				'meetings' => $group['meetings'],
			];
		}

		return $result;
	}//end groupBySeries()

	/**
	 * The series of a template meeting, refused for any other meeting.
	 *
	 * Only the template (the meeting carrying `seriesPattern`) may change the
	 * pattern: on an ordinary instance a change would stamp that instance as
	 * the template and delete the real one while it was still scheduled.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return array{failure: string|null, name: string, body: string, template: array<string, mixed>}
	 */
	private function templateSeriesOf(string $meetingId): array {
		$series = $this->seriesOf(meetingId: $meetingId);
		if ($series['failure'] === null && empty($series['template']['seriesPattern']) === true) {
			$series['failure'] = 'Only the template meeting of a series can change its pattern.';
		}

		return $series;
	}//end templateSeriesOf()

	/**
	 * Load a meeting and the series it belongs to.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return array{failure: string|null, name: string, body: string, template: array<string, mixed>}
	 */
	private function seriesOf(string $meetingId): array {
		$template = $this->load(meetingId: $meetingId);
		if (is_string($template) === true) {
			return ['failure' => $template, 'name' => '', 'body' => '', 'template' => []];
		}

		$name = (string)($template['series'] ?? '');
		if ($name === '') {
			return ['failure' => 'This meeting is not part of a series.', 'name' => '', 'body' => '', 'template' => []];
		}

		return ['failure' => null, 'name' => $name, 'body' => (new SeriesIdentity())->bodyOf(meeting: $template), 'template' => $template];
	}//end seriesOf()

	/**
	 * A meeting's plain object, or why it could not be read.
	 *
	 * The template is saved back on a pattern change, so this reads its plain
	 * object (as MeetingSeriesService does), not the serialised envelope.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return array<string, mixed>|string The meeting, or a refusal message.
	 */
	private function load(string $meetingId): array|string {
		try {
			$entity = $this->objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		} catch (Throwable $e) {
			$this->logger->error('Decidiq: MeetingSeriesMaintenance could not load the meeting', ['meetingId' => $meetingId, 'exception' => $e->getMessage()]);
			return 'Failed to load the meeting.';
		}

		if ($entity === null) {
			return 'Meeting not found.';
		}

		return $entity->getObject();
	}//end load()

	/**
	 * The dates of the new pattern, from the template's own date.
	 *
	 * @param array<string, mixed> $template The template meeting.
	 * @param array<string, mixed> $pattern  The new pattern.
	 *
	 * @return array{dates: array<int, string>, truncated: bool}|string The expansion, or why the pattern is refused.
	 */
	private function plannedDates(array $template, array $pattern): array|string {
		try {
			return $this->seriesService->expandPattern(
				startDate: (string)($template['scheduledDate'] ?? ''),
				pattern: ($pattern + ['timezone' => ($template['timezone'] ?? '')])
			);
		} catch (InvalidArgumentException $e) {
			return $e->getMessage();
		}
	}//end plannedDates()

	/**
	 * The planned dates that fall on no kept instance's day.
	 *
	 * @param array{dates: array<int, string>, truncated: bool} $dates The expansion.
	 * @param array<int, array<string, mixed>>                  $kept  The instances that stay.
	 *
	 * @return array{dates: array<int, string>, truncated: bool}
	 */
	private function freeDates(array $dates, array $kept): array {
		$taken = [];
		foreach ($kept as $meeting) {
			$taken[substr((string)($meeting['scheduledDate'] ?? ''), 0, 10)] = true;
		}

		$free = array_filter($dates['dates'], static fn (string $date): bool => isset($taken[substr($date, 0, 10)]) === false);

		return ['dates' => array_values($free), 'truncated' => $dates['truncated']];
	}//end freeDates()

	/**
	 * The writer run for a pattern change.
	 *
	 * @param array{failure: string|null, name: string, body: string, template: array<string, mixed>} $series The series.
	 * @param MeetingSeriesChange                                                       $change The change.
	 *
	 * @return array<string, mixed>
	 */
	private function run(array $series, MeetingSeriesChange $change): array {
		return [
			'meetingId' => $change->meetingId,
			'objectService' => $this->objectService,
			'template' => $series['template'],
			'series' => $series['name'],
			'pattern' => $change->pattern,
			'scheduledDate' => (string)($series['template']['scheduledDate'] ?? ''),
		];
	}//end run()

	/**
	 * Stamp the new pattern on the template and create the new instances with
	 * the template's agenda; the writer skips the template's own day.
	 *
	 * @param array<string, mixed> $run The writer run, with the dates to create as `expansion`.
	 *
	 * @return integer The number of instances created.
	 */
	private function regenerate(array $run): int {
		$writer = new MeetingSeriesWriter();
		$writer->stampTemplate(run: $run);
		$created = $writer->createInstances(run: $run);
		$writer->copyAgenda(run: $run, instances: $created);

		return count($created);
	}//end regenerate()

	/**
	 * The meetings of a series: its id and, when it has one, its governance body.
	 *
	 * @param string $series The series identifier.
	 * @param string $body   The series' governance body, or '' to match on the id alone.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function instancesOf(string $series, string $body = ''): array {
		$rows = $this->objectService->findAll(
			['filters' => ['register' => 'decidiq', 'schema' => 'meeting', 'series' => $series], 'limit' => self::READ_LIMIT]
		);

		$identity = new SeriesIdentity();

		return array_values(
			array_filter(
				$this->payloads(rows: $rows),
				static fn (array $meeting): bool => $identity->belongsTo(meeting: $meeting, series: ['name' => $series, 'body' => $body])
			)
		);
	}//end instancesOf()

	/**
	 * Split a series into the instances that have not started and the rest.
	 *
	 * @param array<int, array<string, mixed>> $instances  The meetings of the series.
	 * @param string                           $templateId A meeting to leave out of both (the template on a pattern change), or ''.
	 *
	 * @return array{open: array<int, array<string, mixed>>, kept: array<int, array<string, mixed>>}
	 */
	private function split(array $instances, string $templateId): array {
		$split = ['open' => [], 'kept' => []];
		foreach ($instances as $instance) {
			if ($templateId !== '' && $this->idOf(meeting: $instance) === $templateId) {
				continue;
			}

			$bucket = 'kept';
			if (in_array((string)($instance['lifecycle'] ?? 'draft'), self::OPEN_STATES, true) === true) {
				$bucket = 'open';
			}

			$split[$bucket][] = $instance;
		}

		return $split;
	}//end split()

	/**
	 * Delete the given meetings.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meetings.
	 *
	 * @return integer How many were deleted.
	 */
	private function removeAll(array $meetings): int {
		foreach ($meetings as $meeting) {
			$this->objectService->deleteObject(
				new ObjectDeletion(uuid: $this->idOf(meeting: $meeting), target: new ObjectFindTarget(register: 'decidiq', schema: 'meeting'))
			);
		}

		return count($meetings);
	}//end removeAll()

	/**
	 * Cancel the given meetings through their lifecycle.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meetings.
	 * @param string                           $actor    The user cancelling.
	 *
	 * @return integer How many were cancelled.
	 */
	private function cancelAll(array $meetings, string $actor): int {
		$cancelled = 0;
		foreach ($meetings as $meeting) {
			$result = $this->meetingService->transition(meetingId: $this->idOf(meeting: $meeting), action: 'cancel', currentUserId: $actor);
			if (($result['success'] ?? false) === true) {
				$cancelled++;
			}
		}

		return $cancelled;
	}//end cancelAll()

	/**
	 * Record a series-wide action in the audit log.
	 *
	 * @param array{0: string, 1: string, 2: string, 3: string} $what   The action, the actor, the meeting and the series.
	 * @param array<string, int>                                $counts What happened to the series' meetings.
	 *
	 * @return void
	 */
	private function audit(array $what, array $counts): void {
		[$action, $actor, $meetingId, $series] = $what;
		$this->auditLogService->append(actor: $actor, action: $action, objectUids: [$meetingId], payload: ['series' => $series] + $counts);
	}//end audit()

	/**
	 * The message for a pattern change.
	 *
	 * @param array{kept: int, removed: int, created: int} $counts The counts.
	 *
	 * @return string
	 */
	private function changedMessage(array $counts): string {
		return sprintf(
			'Replaced %d meeting(s) that had not started with %d on the new pattern; kept %d.',
			$counts['removed'],
			$counts['created'],
			$counts['kept']
		);
	}//end changedMessage()

	/**
	 * Meetings ordered by scheduled date.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meetings.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function byDate(array $meetings): array {
		usort($meetings, static fn (array $a, array $b): int => strcmp((string)($a['scheduledDate'] ?? ''), (string)($b['scheduledDate'] ?? '')));

		return $meetings;
	}//end byDate()

	/**
	 * The plain payloads of OpenRegister rows (entities or arrays).
	 *
	 * @param array<int, mixed> $rows The rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function payloads(array $rows): array {
		$payloads = [];
		foreach ($rows as $row) {
			if (is_object($row) === true) {
				$row = (array)$row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$payloads[] = $row;
			}
		}

		return $payloads;
	}//end payloads()

	/**
	 * The id of a meeting payload.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 *
	 * @return string
	 */
	private function idOf(array $meeting): string {
		return (string)($meeting['id'] ?? $meeting['@self']['id'] ?? $meeting['uuid'] ?? '');
	}//end idOf()

	/**
	 * A refused pattern change.
	 *
	 * @param string $message Why.
	 *
	 * @return array{success: false, series: null, kept: int, removed: int, created: int, message: string}
	 */
	private function refusal(string $message): array {
		return ['success' => false, 'series' => null, 'kept' => 0, 'removed' => 0, 'created' => 0, 'message' => $message];
	}//end refusal()
}//end class
