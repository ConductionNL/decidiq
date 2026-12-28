<?php

/**
 * Urgent Ratification Service
 *
 * The ratification an urgent decision needs: an ordinary `ratifying` stage
 * appended to its route, assigned to the ratifying body, and an agenda item on
 * that body's next regular meeting. When the body has no such meeting yet the
 * stage records the placement as pending, and the placement is made when a
 * regular meeting of that body is created.
 *
 * Multi-object writes the declarative dialect cannot express (ADR-031 seam B,
 * design.md); the stage itself runs the unchanged DecisionStage lifecycle.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-004-mandatory-ratification-stage-is-auto-appended
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use RuntimeException;
use Throwable;

/**
 * Appends and places the ratification of an urgent decision.
 *
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-004-mandatory-ratification-stage-is-auto-appended
 */
class UrgentRatificationService {
	use TranslatesParameterisedText;


	/**
	 * The register every object lives in.
	 *
	 * @var string
	 */
	private const REGISTER = 'decidiq';

	/**
	 * Meeting lifecycle states a ratification can no longer be placed on.
	 *
	 * @var list<string>
	 */
	private const CLOSED_MEETING_STATES = ['closed', 'cancelled', 'archived', 'completed'];

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $timeFactory The current time, for "next" meeting.
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 * @param RatificationRows $reader Reads ids, relations and result envelopes off rows
	 */
	public function __construct(
		private readonly ITimeFactory $timeFactory,
		private readonly ?IL10N $l10n=null,
		private readonly RatificationRows $reader=new RatificationRows(),
	) {
	}//end __construct()

	/**
	 * Append the ratifying stage for an urgent decision and place it on the agenda.
	 *
	 * Does nothing when the policy does not require ratification, and nothing
	 * when the decision already has a ratifying stage (a repeated call does not
	 * add a second one).
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $decision      The urgent decision.
	 * @param array<string, mixed> $policy        The body's urgency policy.
	 * @param string|null          $bodyOverride  The ratifying body chosen at trigger time, or null for the policy's.
	 *
	 * @return array{stage: array<string, mixed>, agendaItem: array<string, mixed>|null, meeting: array<string, mixed>|null}|null The stage
	 *         and its placement, or null when no ratification is required.
	 *
	 * @throws RuntimeException When no ratifying body is known or a write fails.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-004-mandatory-ratification-stage-is-auto-appended
	 */
	public function appendRatification(object $objectService, array $decision, array $policy, ?string $bodyOverride=null): ?array {
		if ($this->ratificationRequired(policy: $policy) === false) {
			return null;
		}

		['decision' => $decisionId, 'body' => $body] = $this->namedRatification(decision: $decision, policy: $policy, override: $bodyOverride);

		$stages = $this->stagesOf(objectService: $objectService, decisionId: $decisionId);
		if ($stages['ratifying'] !== null) {
			return ['stage' => $stages['ratifying'], 'agendaItem' => null, 'meeting' => null];
		}

		return $this->appendNewStage(
			objectService: $objectService,
			decision: $decision,
			placement: ['decision' => $decisionId, 'body' => $body, 'sequence' => ($stages['last'] + 1)]
		);
	}//end appendRatification()

	/**
	 * Save the ratifying stage and put it on the body's next regular meeting, when there is one.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $decision      The decision row.
	 * @param array<string, mixed> $placement     The stage's `decision`, `body` and `sequence`.
	 *
	 * @return array{stage: array<string, mixed>, agendaItem: array<string, mixed>|null, meeting: array<string, mixed>|null}
	 *
	 * @throws RuntimeException When a write fails.
	 */
	private function appendNewStage(object $objectService, array $decision, array $placement): array {
		$stage = $this->saveRatifyingStage(objectService: $objectService, placement: $placement);

		$meeting = $this->nextRegularMeeting(objectService: $objectService, bodyId: $placement['body']);
		if ($meeting === null) {
			return ['stage' => $stage, 'agendaItem' => null, 'meeting' => null];
		}

		return $this->place(objectService: $objectService, stage: $stage, decision: $decision, meeting: $meeting);
	}//end appendNewStage()

	/**
	 * Whether the body's urgency policy asks for a ratification stage (it does unless it says not).
	 *
	 * @param array<string, mixed> $policy The body's urgency policy.
	 *
	 * @return bool
	 */
	private function ratificationRequired(array $policy): bool {
		return ($policy['ratificationRequired'] ?? true) !== false;
	}//end ratificationRequired()

	/**
	 * The decision id and ratifying body a ratification is appended for.
	 *
	 * @param array<string, mixed> $decision The decision row.
	 * @param array<string, mixed> $policy   The body's urgency policy.
	 * @param string|null          $override The body chosen at trigger time, or null.
	 *
	 * @return array{decision: string, body: string} The two ids, both non-empty.
	 *
	 * @throws RuntimeException When the decision has no id or no ratifying body is known.
	 */
	private function namedRatification(array $decision, array $policy, ?string $override): array {
		$decisionId = $this->reader->idOf(row: $decision);
		$body       = $this->ratifyingBodyOf(policy: $policy, override: $override);
		if ($decisionId === '' || $body === '') {
			throw new RuntimeException($this->translate(text: 'The urgency policy names no ratifying body.'));
		}

		return ['decision' => $decisionId, 'body' => $body];
	}//end namedRatification()

	/**
	 * The ratifying body: the one chosen at trigger time, else the policy's.
	 *
	 * @param array<string, mixed> $policy   The body's urgency policy.
	 * @param string|null          $override The body chosen at trigger time, or null.
	 *
	 * @return string The body id, or '' when none is named.
	 */
	private function ratifyingBodyOf(array $policy, ?string $override): string {
		return trim((string)($override ?? ($policy['ratifyingBody'] ?? '')));
	}//end ratifyingBodyOf()

	/**
	 * Scan the stages a decision already has.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $decisionId    The decision's id.
	 *
	 * @return array{ratifying: array<string, mixed>|null, last: int} The ratifying stage, if any, and the last sequence.
	 */
	private function stagesOf(object $objectService, string $decisionId): array {
		return $this->reader->stageScan(
			stages: $this->reader->rows(
				result: $objectService->findAll(['filters' => ['register' => self::REGISTER, 'schema' => 'decision-stage', 'decision' => $decisionId]])
			)
		);

	}//end stagesOf()

	/**
	 * Save a pending, mandatory ratifying stage for the body, awaiting placement.
	 *
	 * @param object                                                $objectService OpenRegister's object service.
	 * @param array{decision: string, body: string, sequence: int} $placement     The decision, ratifying body and stage sequence.
	 *
	 * @return array<string, mixed> The saved stage.
	 *
	 * @throws RuntimeException When the write fails.
	 */
	private function saveRatifyingStage(object $objectService, array $placement): array {
		return $this->save(objectService: $objectService, schema: 'decision-stage', object: [
			'decision'          => $placement['decision'],
			'sequence'          => $placement['sequence'],
			'stageType'         => 'ratifying',
			'status'            => 'pending',
			'mandatory'         => true,
			'decisionMakerType' => 'body',
			'assignedBody'      => $placement['body'],
			'label'             => 'Ratification',
			'placementPending'  => true,
		]);

	}//end saveRatifyingStage()

	/**
	 * Place every pending ratification of a meeting's body on that meeting.
	 *
	 * Called when a meeting is created: a regular, still-open, future meeting
	 * of a body with pending ratifications takes them on its agenda.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $meeting       The meeting just created.
	 *
	 * @return int The number of ratifications placed.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-004-mandatory-ratification-stage-is-auto-appended
	 */
	public function placePending(object $objectService, array $meeting): int {
		$body = $this->reader->refOf(value: ($meeting['governanceBody'] ?? null));
		if ($body === '' || $this->qualifies(meeting: $meeting) === false) {
			return 0;
		}

		$pending = $this->reader->rows(result: $objectService->findAll(['filters' => [
			'register'     => self::REGISTER,
			'schema'       => 'decision-stage',
			'stageType'    => 'ratifying',
			'assignedBody' => $body,
		]]));

		$placed = 0;
		foreach ($pending as $stage) {
			if ($this->placeWhenPending(objectService: $objectService, stage: $stage, meeting: $meeting) === true) {
				$placed++;
			}
		}

		return $placed;
	}//end placePending()

	/**
	 * Place a ratifying stage on the meeting when it still waits and its decision exists.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $stage         The decision stage.
	 * @param array<string, mixed> $meeting       The meeting just created.
	 *
	 * @return bool Whether the stage was placed.
	 */
	private function placeWhenPending(object $objectService, array $stage, array $meeting): bool {
		if ($this->awaitsPlacement(stage: $stage) === false) {
			return false;
		}

		$decision = $this->decisionOfStage(objectService: $objectService, stage: $stage);
		if ($decision === null) {
			return false;
		}

		$this->place(objectService: $objectService, stage: $stage, decision: $decision, meeting: $meeting);

		return true;
	}//end placeWhenPending()

	/**
	 * Whether a ratifying stage still waits to be placed on a meeting.
	 *
	 * @param array<string, mixed> $stage The decision stage.
	 *
	 * @return bool
	 */
	private function awaitsPlacement(array $stage): bool {
		return ($stage['placementPending'] ?? false) === true && ($stage['status'] ?? 'pending') === 'pending';
	}//end awaitsPlacement()

	/**
	 * The decision a stage belongs to, or null when it names none or it is gone.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $stage         The decision stage.
	 *
	 * @return array<string, mixed>|null
	 */
	private function decisionOfStage(object $objectService, array $stage): ?array {
		$decisionId = $this->reader->refOf(value: ($stage['decision'] ?? null));
		if ($decisionId === '') {
			return null;
		}

		return $this->find(objectService: $objectService, schema: 'decision', id: $decisionId);
	}//end decisionOfStage()

	/**
	 * The ratifying body's next regular meeting that is still open, or null.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $bodyId        The ratifying body.
	 *
	 * @return array<string, mixed>|null The meeting.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-004-mandatory-ratification-stage-is-auto-appended
	 */
	public function nextRegularMeeting(object $objectService, string $bodyId): ?array {
		$meetings = $this->reader->rows(result: $objectService->findAll(['filters' => [
			'register'       => self::REGISTER,
			'schema'         => 'meeting',
			'governanceBody' => $bodyId,
			'meetingType'    => 'regular',
		]]));

		$next = null;
		foreach ($meetings as $meeting) {
			if ($this->qualifies(meeting: $meeting) === false) {
				continue;
			}

			if ($this->startsBefore(meeting: $meeting, other: $next) === true) {
				$next = $meeting;
			}
		}

		return $next;
	}//end nextRegularMeeting()

	/**
	 * Whether a meeting is scheduled before another, or there is no other yet.
	 *
	 * @param array<string, mixed>      $meeting The meeting.
	 * @param array<string, mixed>|null $other   The earliest meeting so far, or null.
	 *
	 * @return bool
	 */
	private function startsBefore(array $meeting, ?array $other): bool {
		return $other === null || strtotime((string)$meeting['scheduledDate']) < strtotime((string)$other['scheduledDate']);
	}//end startsBefore()

	/**
	 * Whether a meeting can take a ratification: regular, in the future, not closed.
	 *
	 * Dates are compared as UTC timestamps so offsets do not reorder them.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 *
	 * @return bool
	 */
	private function qualifies(array $meeting): bool {
		if (($meeting['meetingType'] ?? '') !== 'regular'
			|| in_array((string)($meeting['lifecycle'] ?? ''), self::CLOSED_MEETING_STATES, true) === true
		) {
			return false;
		}

		if ((string)($meeting['scheduledDate'] ?? '') === '') {
			return false;
		}

		try {
			$startsAt = new DateTimeImmutable((string)$meeting['scheduledDate']);
		} catch (Throwable) {
			return false;
		}

		return $startsAt > $this->timeFactory->getDateTime();
	}//end qualifies()

	/**
	 * Put the ratification on a meeting's agenda and mark the stage placed.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $stage         The ratifying stage.
	 * @param array<string, mixed> $decision      The urgent decision.
	 * @param array<string, mixed> $meeting       The meeting.
	 *
	 * @return array{stage: array<string, mixed>, agendaItem: array<string, mixed>, meeting: array<string, mixed>}
	 */
	private function place(object $objectService, array $stage, array $decision, array $meeting): array {
		$meetingId  = $this->reader->idOf(row: $meeting);
		$decisionId = $this->reader->idOf(row: $decision);
		$items      = $this->reader->rows(
			result: $objectService->findAll(['filters' => ['register' => self::REGISTER, 'schema' => 'agenda-item', 'meeting' => $meetingId]])
		);
		$order      = 0;
		foreach ($items as $item) {
			$order = max($order, (int)($item['orderNumber'] ?? 0));
		}

		$agendaItem = $this->save(objectService: $objectService, schema: 'agenda-item', object: [
			'title'            => 'Ratification: ' . (string)($decision['title'] ?? ''),
			'itemType'         => 'decision',
			'orderNumber'      => ($order + 1),
			'meeting'          => $meetingId,
			'ratifiesDecision' => $decisionId,
			'description'      => (string)($decision['urgencyReason'] ?? ''),
		]);

		$placed                     = $this->reader->withoutMeta(row: $stage);
		$placed['agendaItem']       = $this->reader->idOf(row: $agendaItem);
		$placed['placementPending'] = false;
		$stageId                    = $this->reader->idOf(row: $stage);
		$placed                     = $this->save(objectService: $objectService, schema: 'decision-stage', object: $placed, uuid: $stageId);

		return ['stage' => $placed, 'agendaItem' => $agendaItem, 'meeting' => $meeting];
	}//end place()

	/**
	 * Save an object and answer it as an array.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param string               $schema        The schema slug.
	 * @param array<string, mixed> $object        The object.
	 * @param string|null          $uuid          The uuid to update, or null to create.
	 *
	 * @return array<string, mixed> The saved object.
	 *
	 * @throws RuntimeException When the save fails.
	 */
	private function save(object $objectService, string $schema, array $object, ?string $uuid=null): array {
		try {
			$saved = $objectService->saveObject(
				object: $object,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: $schema), uuid: $uuid)
			);
		} catch (Throwable $e) {
			throw new RuntimeException('The ' . $schema . ' of the ratification could not be saved: ' . $e->getMessage(), 0, $e);
		}

		return $this->reader->rowOf(value: $saved);
	}//end save()

	/**
	 * Find one object as an array, or null.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $schema        The schema slug.
	 * @param string $id            The uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function find(object $objectService, string $schema, string $id): ?array {
		try {
			$found = $objectService->find(id: $id, options: new ObjectFindOptions(register: self::REGISTER, schema: $schema));
		} catch (Throwable) {
			return null;
		}

		if ($found === null) {
			return null;
		}

		return $this->reader->rowOf(value: $found);
	}//end find()

	/**
	 * An object's uuid: `@self.id`, else `id`, else `uuid`.
	 *
	 * @param array<string, mixed> $row The object.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-004-mandatory-ratification-stage-is-auto-appended
	 */
	public static function idOf(array $row): string {
		return (new RatificationRows())->idOf(row: $row);
	}//end idOf()

}//end class
