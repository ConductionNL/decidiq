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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use Psr\Container\ContainerInterface;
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
	 * @param ContainerInterface      $container       Resolves OpenRegister's ObjectService.
	 * @param MeetingSeriesService    $seriesService   Expands a pattern into dates.
	 * @param MeetingServiceInterface $meetingService  Moves an instance to cancelled through its lifecycle.
	 * @param AuditLogService         $auditLogService Records what happened to the series.
	 * @param LoggerInterface         $logger          Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly MeetingSeriesService $seriesService,
		private readonly MeetingServiceInterface $meetingService,
		private readonly AuditLogService $auditLogService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Change the series pattern: the instances that have not started are
	 * replaced by instances on the new pattern; started and finished ones stay.
	 *
	 * A new date that falls on the day of a kept instance gets no second meeting.
	 *
	 * @param string               $meetingId The template meeting (the one carrying `seriesPattern`).
	 * @param array<string, mixed> $pattern   The new pattern.
	 * @param string               $actor     The user making the change.
	 *
	 * @return array{success: bool, series: string|null, kept: int, removed: int, created: int, message: string}
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
	 */
	public function changePattern(string $meetingId, array $pattern, string $actor): array {
		$series = $this->seriesOf(meetingId: $meetingId);
		if ($series['failure'] !== null) {
			return $this->refusal(message: $series['failure']);
		}

		try {
			$expansion = $this->seriesService->expandPattern(startDate: (string)($series['template']['scheduledDate'] ?? ''), pattern: $pattern);
		} catch (InvalidArgumentException $e) {
			return $this->refusal(message: $e->getMessage(), series: $series['name']);
		}

		$objectService = $series['objectService'];
		$split = $this->split(instances: $this->instancesOf(objectService: $objectService, series: $series['name']), templateId: $meetingId);
		foreach ($split['open'] as $instance) {
			$objectService->deleteObject(
				new ObjectDeletion(uuid: $this->idOf(meeting: $instance), target: new ObjectFindTarget(register: 'decidiq', schema: 'meeting'))
			);
		}

		$taken = $this->daysOf(meetings: $split['kept']);
		$taken[substr((string)($series['template']['scheduledDate'] ?? ''), 0, 10)] = true;
		$dates = array_values(
			array_filter(
				$expansion['dates'],
				static fn (string $date): bool => isset($taken[substr($date, 0, 10)]) === false
			)
		);

		$run = [
			'meetingId' => $meetingId,
			'objectService' => $objectService,
			'template' => $series['template'],
			'series' => $series['name'],
			'pattern' => $pattern,
			'scheduledDate' => (string)$series['template']['scheduledDate'],
			'expansion' => ['dates' => $dates, 'truncated' => $expansion['truncated']],
		];
		$writer = new MeetingSeriesWriter();
		$writer->stampTemplate(run: $run);
		$created = $writer->createInstances(run: $run);
		$writer->copyAgenda(run: $run, instances: $created);

		$counts = ['kept' => count($split['kept']), 'removed' => count($split['open']), 'created' => count($created)];
		$this->auditLogService->append(
			actor: $actor,
			action: 'series-pattern-changed',
			objectUids: [$meetingId],
			payload: ['series' => $series['name']] + $counts
		);

		return [
			'success' => true,
			'series' => $series['name'],
			'message' => sprintf(
				'Replaced %d meeting(s) that had not started with %d on the new pattern; kept %d.',
				$counts['removed'],
				$counts['created'],
				$counts['kept']
			),
		] + $counts;
	}//end changePattern()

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

		$split = $this->split(instances: $this->instancesOf(objectService: $series['objectService'], series: $series['name']), templateId: '');
		$cancelled = 0;
		$failed = 0;
		foreach ($split['open'] as $instance) {
			$result = $this->meetingService->transition(meetingId: $this->idOf(meeting: $instance), action: 'cancel', currentUserId: $actor);
			if (($result['success'] ?? false) === true) {
				$cancelled++;
				continue;
			}

			$failed++;
		}

		$counts = ['cancelled' => $cancelled, 'kept' => count($split['kept']), 'failed' => $failed];
		$this->auditLogService->append(
			actor: $actor,
			action: 'series-cancelled',
			objectUids: [$meetingId],
			payload: ['series' => $series['name']] + $counts
		);

		return [
			'success' => $failed === 0,
			'series' => $series['name'],
			'message' => sprintf('Cancelled %d meeting(s) of the series; kept %d that had started or finished.', $cancelled, $counts['kept']),
		] + $counts;
	}//end cancelSeries()

	/**
	 * The meetings the caller can read, grouped by series, with instance counts.
	 *
	 * Meetings without a series are not listed. Groups are ordered by their
	 * first meeting date, and the meetings in a group by date.
	 *
	 * @return array<int, array{series: string, count: int, meetings: array<int, array<string, mixed>>}>
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-004-list-meetings-grouped-by-series
	 */
	public function groupBySeries(): array {
		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$rows = $objectService->findAll(['filters' => ['register' => 'decidiq', 'schema' => 'meeting'], 'limit' => self::READ_LIMIT]);

		$groups = [];
		foreach ($this->payloads(rows: $rows) as $meeting) {
			$name = (string)($meeting['series'] ?? '');
			if ($name !== '') {
				$groups[$name][] = $meeting;
			}
		}

		$result = [];
		foreach ($groups as $name => $meetings) {
			usort($meetings, static fn (array $a, array $b): int => strcmp((string)($a['scheduledDate'] ?? ''), (string)($b['scheduledDate'] ?? '')));
			$result[] = ['series' => $name, 'count' => count($meetings), 'meetings' => $meetings];
		}

		usort(
			$result,
			static fn (array $a, array $b): int => strcmp(
				(string)($a['meetings'][0]['scheduledDate'] ?? ''),
				(string)($b['meetings'][0]['scheduledDate'] ?? '')
			)
		);

		return $result;
	}//end groupBySeries()

	/**
	 * Load a meeting and the series it belongs to.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return array{failure: string|null, name: string, template: array<string, mixed>, objectService: mixed}
	 */
	private function seriesOf(string $meetingId): array {
		$none = ['name' => '', 'template' => [], 'objectService' => null];
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$entity = $objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		} catch (Throwable $e) {
			$this->logger->error('Decidiq: MeetingSeriesMaintenance could not load the meeting', ['meetingId' => $meetingId, 'exception' => $e->getMessage()]);
			return ['failure' => 'Failed to load the meeting.'] + $none;
		}

		if ($entity === null) {
			return ['failure' => 'Meeting not found.'] + $none;
		}

		// The template is saved back on a pattern change, so read its plain
		// object (as MeetingSeriesService does), not the serialised envelope.
		$template = (array)$entity->jsonSerialize();
		if (method_exists($entity, 'getObject') === true) {
			$template = (array)$entity->getObject();
		}

		$name = (string)($template['series'] ?? '');
		if ($name === '') {
			return ['failure' => 'This meeting is not part of a series.'] + $none;
		}

		return ['failure' => null, 'name' => $name, 'template' => $template, 'objectService' => $objectService];
	}//end seriesOf()

	/**
	 * The meetings of a series.
	 *
	 * @param mixed  $objectService OpenRegister's ObjectService.
	 * @param string $series        The series identifier.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function instancesOf(mixed $objectService, string $series): array {
		$rows = $objectService->findAll(['filters' => ['register' => 'decidiq', 'schema' => 'meeting', 'series' => $series], 'limit' => self::READ_LIMIT]);

		return array_values(
			array_filter(
				$this->payloads(rows: $rows),
				static fn (array $meeting): bool => (string)($meeting['series'] ?? '') === $series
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

			$state = (string)($instance['lifecycle'] ?? 'draft');
			$bucket = 'kept';
			if (in_array($state, self::OPEN_STATES, true) === true) {
				$bucket = 'open';
			}

			$split[$bucket][] = $instance;
		}

		return $split;
	}//end split()

	/**
	 * The days (Y-m-d) the given meetings take.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meetings.
	 *
	 * @return array<string, true>
	 */
	private function daysOf(array $meetings): array {
		$days = [];
		foreach ($meetings as $meeting) {
			$days[substr((string)($meeting['scheduledDate'] ?? ''), 0, 10)] = true;
		}

		return $days;
	}//end daysOf()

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
			$payload = $row;
			if (is_object($row) === true) {
				$payload = (array)$row->jsonSerialize();
			}

			if (is_array($payload) === true) {
				$payloads[] = $payload;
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
	 * A refused result.
	 *
	 * @param string      $message Why.
	 * @param string|null $series  The series, when known.
	 *
	 * @return array{success: false, series: string|null, kept: int, removed: int, created: int, message: string}
	 */
	private function refusal(string $message, ?string $series = null): array {
		return ['success' => false, 'series' => $series, 'kept' => 0, 'removed' => 0, 'created' => 0, 'message' => $message];
	}//end refusal()
}//end class
