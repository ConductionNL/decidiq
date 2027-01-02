<?php

/**
 * Decidiq AppointmentMemberships.
 *
 * Materializes the memberships and position holds an enacted appointment creates.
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
 * @spec openspec/specs/decision-management/spec.md#requirement-appointment-adoption-materializes-membership-records
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One membership per candidate, and a position hold where the appointment names a position.
 *
 * Split out of DecisionLifecycleService, which calls it once an adopted
 * appointment is enacted.
 *
 * @spec openspec/specs/decision-management/spec.md#requirement-appointment-adoption-materializes-membership-records
 * @spec openspec/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-006-a-membership-may-hold-a-position-for-a-duration-with-a-type
 */
class AppointmentMemberships {

	/**
	 * Writes the position hold of each appointed membership that fills a position.
	 *
	 * @var AppointmentPositionHolds
	 */
	private readonly AppointmentPositionHolds $positionHolds;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService   OpenRegister object store.
	 * @param LoggerInterface         $logger          Records a materialization that failed.
	 * @param DecisionContextResolver $contextResolver Resolves relation values to ids.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
		private readonly DecisionContextResolver $contextResolver,
	) {
		$this->positionHolds = new AppointmentPositionHolds(objectService: $objectService, logger: $logger);

	}//end __construct()

	/**
	 * Materialize one Membership per candidate when an appointment decision
	 * is adopted and enacted, and write the created ids back onto the
	 * decision's `appointedMemberships` field.
	 *
	 * Each Membership gets `role=targetRole`, `startDate=enactedAt`,
	 * `governanceBody=targetBody` when resolvable, and either `person` (when
	 * the candidate carries one) or `label=externalName` for a
	 * not-yet-registered candidate. The paired position (design.md D1: none
	 * when `targetPosts` is empty, the one entry shared by every candidate
	 * when it has exactly one, else the position at
	 * `index % count($targetPosts)` — a no-op modulo once
	 * DecisionLifecycleService's enact-time pairing gate has confirmed the
	 * lengths match) is no longer a
	 * `post` on the membership: it becomes a `position-hold` on that
	 * membership, from the enactment day, appointed by this decision
	 * (configurable-types-domain-model, REQ-CTM-006). Absent
	 * fields are dropped rather than written as null (`array_filter`),
	 * matching how every other guarded write in the lifecycle only sets
	 * what it knows.
	 *
	 * Idempotency guard: skips when `appointedMemberships` is already
	 * non-empty — `enacted` is not re-enterable through the transition
	 * guard, so this is a defensive second layer (design.md Risk 2), not the
	 * primary protection.
	 *
	 * Fail-soft, matching generateResolutionRecord(): the lifecycle write
	 * already persisted, so a materialization failure is logged loudly and
	 * never rolls the transition back.
	 *
	 * @param array<string, mixed> $decision Decision object array (post-transition)
	 * @param string $decisionId UUID of the enacted decision
	 *
	 * @spec openspec/specs/decision-management/spec.md#requirement-appointment-adoption-materializes-membership-records
	 * @spec openspec/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-006-a-membership-may-hold-a-position-for-a-duration-with-a-type
	 *
	 * @return void
	 */
	public function materialize(array $decision, string $decisionId): void {
		if ($this->needsMemberships(decision: $decision, decisionId: $decisionId) === false) {
			return;
		}

		try {
			$decision['appointedMemberships'] = $this->appointAll(decision: $decision, decisionId: $decisionId, candidates: (array)$decision['candidates']);
			$this->recordAppointed(decision: $decision, decisionId: $decisionId);
		} catch (Throwable $e) {
			$message = 'Decidiq: decision enacted but appointment Membership materialization failed';
			$this->logger->error($message, ['id' => $decisionId, 'exception' => $e->getMessage()]);
		}//end try

	}//end materialize()

	/**
	 * Put the appointed memberships back onto the decision they came from.
	 *
	 * @param array<string, mixed> $decision   The enacted decision, with its `appointedMemberships`.
	 * @param string               $decisionId Its UUID.
	 *
	 * @return void
	 */
	private function recordAppointed(array $decision, string $decisionId): void {
		$target = new ObjectFindTarget(register: 'decidiq', schema: 'decision');
		$this->objectService->saveObject(object: $decision, options: new ObjectSaveOptions(target: $target, uuid: $decisionId));
	}//end recordAppointed()

	/**
	 * Whether the enacted decision still needs its memberships: it has
	 * candidates, none were appointed yet, and it names the body they join.
	 * A decision without a target body is logged, because a membership always
	 * has a body and none can be stored.
	 *
	 * @param array<string, mixed> $decision   The enacted decision.
	 * @param string               $decisionId Its UUID.
	 *
	 * @return bool
	 */
	private function needsMemberships(array $decision, string $decisionId): bool {
		if ((array)($decision['candidates'] ?? []) === [] || (array)($decision['appointedMemberships'] ?? []) !== []) {
			return false;
		}

		if ($this->contextResolver->resolveRelationId(value: ($decision['targetBody'] ?? null)) === null) {
			$this->logger->error(
				'Decidiq: decision enacted with candidates but no target body; no memberships were stored',
				['id' => $decisionId]
			);
			return false;
		}

		return true;
	}//end needsMemberships()

	/**
	 * Appoint every candidate, in order, to the position at the same index.
	 *
	 * @param array<string, mixed> $decision   The enacted decision.
	 * @param string               $decisionId Its UUID.
	 * @param array<mixed>         $candidates The candidates.
	 *
	 * @return list<string> The membership ids.
	 */
	private function appointAll(array $decision, string $decisionId, array $candidates): array {
		$appointment   = $this->appointmentOf(decision: $decision, decisionId: $decisionId);
		$membershipIds = [];
		foreach (array_values($candidates) as $index => $candidate) {
			$position        = $this->positionAt(posts: (array)($decision['targetPosts'] ?? []), index: $index);
			$membershipIds[] = $this->appoint(candidate: (array)$candidate, appointment: ($appointment + ['position' => $position]));
		}

		return $membershipIds;
	}//end appointAll()

	/**
	 * What every appointed membership shares: role, body, start date and the deciding decision.
	 *
	 * @param array<string, mixed> $decision   The enacted decision.
	 * @param string               $decisionId Its UUID.
	 *
	 * @return array{role: string, body: string|null, startDate: string, decision: string}
	 */
	private function appointmentOf(array $decision, string $decisionId): array {
		return [
			'role'      => (string)($decision['targetRole'] ?? ''),
			'body'      => $this->contextResolver->resolveRelationId(value: ($decision['targetBody'] ?? null)),
			'startDate' => (string)($decision['enactedAt'] ?? ''),
			'decision'  => $decisionId,
		];
	}//end appointmentOf()

	/**
	 * The post the candidate at this index holds, or null for a role-only membership.
	 *
	 * D1 pairing: an empty `targetPosts` never has index 0, so the null-coalesce
	 * is what makes the empty case a role-only Membership (no position hold)
	 * without a separate branch for it.
	 *
	 * @param array<int, mixed> $posts The decision's target posts.
	 * @param int               $index The candidate's index.
	 *
	 * @return string|null The position UUID
	 */
	private function positionAt(array $posts, int $index): ?string {
		return $this->contextResolver->resolveRelationId(value: ($posts[($index % max(count($posts), 1))] ?? null));
	}//end positionAt()

	/**
	 * Create one candidate's Membership and its position hold.
	 *
	 * @param array<string, mixed>                                                                     $candidate   The candidate.
	 * @param array{role: string, body: string|null, startDate: string, decision: string, position: string|null} $appointment What the membership holds.
	 *
	 * @return string The new Membership's UUID
	 */
	private function appoint(array $candidate, array $appointment): string {
		$created = $this->objectService->saveObject(
			object: self::membershipRow(appointment: $appointment, holder: $this->holderOf(candidate: $candidate)),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'membership'))
		);

		$membershipId = (string)($created->jsonSerialize()['id'] ?? '');
		$this->positionHolds->write(
			membershipId: $membershipId,
			positionId: $appointment['position'],
			appointment: ['body' => $appointment['body'], 'startDate' => $appointment['startDate'], 'decision' => $appointment['decision']]
		);

		return $membershipId;
	}//end appoint()

	/**
	 * Who holds the membership: a person, or an external name when the candidate is no person.
	 *
	 * @param array<string, mixed> $candidate The candidate.
	 *
	 * @return array{person: string|null, label: string|null}
	 */
	private function holderOf(array $candidate): array {
		$personId = $this->contextResolver->resolveRelationId(value: ($candidate['person'] ?? null));
		if ($personId !== null) {
			return ['person' => $personId, 'label' => null];
		}

		return ['person' => null, 'label' => (string)($candidate['externalName'] ?? '')];
	}//end holderOf()

	/**
	 * The Membership row; absent values are left out.
	 *
	 * @param array{role: string, body: string|null, startDate: string, decision: string, position: string|null} $appointment What the membership holds.
	 * @param array{person: string|null, label: string|null}                                                     $holder      Who holds it.
	 *
	 * @return array<string, string>
	 */
	private static function membershipRow(array $appointment, array $holder): array {
		return array_filter(
			[
				'role'           => $appointment['role'],
				'startDate'      => $appointment['startDate'],
				'governanceBody' => $appointment['body'],
				'person'         => $holder['person'],
				'label'          => $holder['label'],
			],
			static fn (mixed $value): bool => $value !== null
		);
	}//end membershipRow()
}//end class
