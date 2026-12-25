<?php

/**
 * Prepares a route as the caller sent it for the flow compiler.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use OCP\IGroupManager;
use RuntimeException;
use Throwable;

/**
 * Turns an ad-hoc route into steps, writes the approvers a requester named onto
 * theirs, and adds the substitute of every person who is away.
 *
 * The first two used to happen while the old engine held stages. Done here,
 * before the compiler, every send runs as a flow: an ad-hoc route is one
 * endorsement task per named person, in order, and a nominated approver is the
 * person on their step's task.
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
final class ApprovalFlowRoute {
	/**
	 * The origin of a route held from named people, with no stored template.
	 */
	public const ORIGIN_ADHOC = 'adhoc';

	/**
	 * The statuses of an old-engine stage that is still waiting on somebody.
	 */
	public const OPEN_STAGE_STATUSES = ['active', 'pending'];

	/**
	 * Constructor.
	 *
	 * @param IGroupManager|null          $groups   Answers whether a nominee is in their step's group;
	 *        without it a nomination step is refused.
	 * @param ApprovalAbsences|null $absences Answers who stands in for a person who recorded an
	 *        absence; without it nobody is treated as away.
	 */
	public function __construct(
		private readonly ?IGroupManager $groups=null,
		private readonly ?ApprovalAbsences $absences=null,
	) {
	}//end __construct()

	/**
	 * The route as the caller sent it, ready to compile.
	 *
	 * An ad-hoc route becomes one task per named person; a template carries the
	 * approvers the requester named. The nominees and who named them come from
	 * the request, never from the route body (REQ-DWP-009).
	 *
	 * @param array<string, mixed> $route   The route as the caller sent it.
	 * @param array<string, mixed> $request The send: `nominations` (by step order), `requester`, `deadline`,
	 *        and `now`, the send moment (the real clock when absent).
	 *
	 * @return array<string, mixed> The route.
	 *
	 * @throws RuntimeException When nobody is named, a nomination is refused, or the deadline cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function forFlow(array $route, array $request): array {
		if ((string)($route['origin'] ?? '') === self::ORIGIN_ADHOC) {
			return $this->adhoc(route: $route, request: $request);
		}

		unset($route['nominations'], $route['nominatedBy']);

		return $this->nominated(route: $route, request: $request);
	}//end forFlow()

	/**
	 * The route with the substitute of every person step whose person is away.
	 *
	 * A person who recorded an absence that covers the send names a delegate
	 * in My settings; that delegate becomes a candidate on the step's task
	 * next to the person, so whoever completes it first closes the step. The
	 * substitute is part of the steps, so a route sent during an absence
	 * compiles to its own flow version and a later send without it does not
	 * inherit the substitute.
	 *
	 * @param array<string, mixed> $route The route.
	 * @param DateTimeImmutable    $now   The send moment.
	 *
	 * @return array<string, mixed> The route, with `substitute` on the steps it applies to.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-006-a-substitute-can-act-while-the-approver-is-away
	 */
	public function withSubstitutes(array $route, DateTimeImmutable $now): array {
		if ($this->absences === null || is_array($route['steps'] ?? null) === false) {
			return $route;
		}

		foreach ($route['steps'] as $index => $step) {
			$delegate = $this->substituteOf(step: $step, now: $now);
			if ($delegate !== null) {
				$route['steps'][$index][ApprovalRouteFlowCompiler::SUBSTITUTE_KEY] = $delegate;
			}
		}

		return $route;
	}//end withSubstitutes()

	/**
	 * The absence delegate of a person step's actor, or null (not a person step, or not absent).
	 *
	 * @param mixed             $step The route step.
	 * @param DateTimeImmutable $now  The moment the route starts.
	 *
	 * @return string|null The delegate, or null.
	 */
	private function substituteOf(mixed $step, DateTimeImmutable $now): ?string {
		if (is_array($step) === false || (string)($step['actorType'] ?? '') !== 'person') {
			return null;
		}

		return $this->absences?->absenceDelegateOf(person: (string)($step['actor'] ?? ''), now: $now);
	}//end substituteOf()

	/**
	 * An ad-hoc route as steps: one mandatory endorsement per named person, in the order named, each once.
	 *
	 * A deadline for the whole route is divided over the steps in working days
	 * (REQ-AR-009), so each task carries its own due date.
	 *
	 * @param array<string, mixed> $route   The route as the caller sent it: a name and the people in its steps.
	 * @param array<string, mixed> $request The send: `deadline` and `now`.
	 *
	 * @return array<string, mixed> The route with its steps.
	 *
	 * @throws RuntimeException When nobody is named or the deadline cannot be read.
	 */
	private function adhoc(array $route, array $request): array {
		$named = (new ApprovalRouteStepMapper())->actorsOf(route: $route);
		$named = array_values(array_unique(array_filter($named, static fn (string $actor): bool => $actor !== '')));
		if ($named === []) {
			throw new RuntimeException('A route held from named people needs at least one person.');
		}

		return [
			'id'     => '',
			'name'   => (string)($route['name'] ?? 'Review'),
			'origin' => self::ORIGIN_ADHOC,
			'steps'  => $this->endorsementSteps(named: $named, dueDates: $this->dueDates(request: $request, steps: count($named))),
		];
	}//end adhoc()

	/**
	 * One endorsement step per named person, in order, each with its due date when one is set.
	 *
	 * @param array<int, string> $named    The people in step order.
	 * @param array<int, string> $dueDates The due date per step index, where declared.
	 *
	 * @return array<int, array<string, mixed>> The steps.
	 */
	private function endorsementSteps(array $named, array $dueDates): array {
		$steps = [];
		foreach ($named as $index => $actor) {
			$step = self::endorsementBy(actor: $actor, order: ($index + 1));
			if (isset($dueDates[$index]) === true) {
				$step['dueAt'] = $dueDates[$index];
			}

			$steps[] = $step;
		}

		return $steps;
	}//end endorsementSteps()

	/**
	 * The route with each nominated approver on their step.
	 *
	 * The nominee is checked against the step's group here, at send time
	 * (REQ-DWP-009); the step then names the person, and the group stays off
	 * the compiled step, since the task is assigned to who was named.
	 *
	 * @param array<string, mixed> $route   The route as the caller sent it.
	 * @param array<string, mixed> $request The send: `nominations` (by step order) and `requester`.
	 *
	 * @return array<string, mixed> The route.
	 *
	 * @throws RuntimeException When a nomination step has nobody named, or the nominee is outside its group.
	 */
	private function nominated(array $route, array $request): array {
		$nominations = ($request['nominations'] ?? []);
		if (is_array($nominations) === false) {
			$nominations = [];
		}

		$route = (new ApprovalNomination(groups: $this->groups))->applyTo(
			route: $route,
			nominations: $nominations,
			requester: (string)($request['requester'] ?? '')
		);

		return self::withoutBoundField(route: $route);
	}//end nominated()

	/**
	 * The route with the nomination bound-field removed from every step.
	 *
	 * @param array<string, mixed> $route The route after nominations were applied.
	 *
	 * @return array<string, mixed> The route.
	 */
	private static function withoutBoundField(array $route): array {
		if (is_array($route['steps'] ?? null) === false) {
			return $route;
		}

		foreach ($route['steps'] as $index => $step) {
			if (is_array($step) === true) {
				unset($route['steps'][$index][ApprovalNomination::BOUND_FIELD]);
			}
		}

		return $route;
	}//end withoutBoundField()

	/**
	 * One mandatory endorsement step by one person.
	 *
	 * @param string $actor The person's user id.
	 * @param int    $order The step's order.
	 *
	 * @return array<string, mixed> The step.
	 */
	private static function endorsementBy(string $actor, int $order): array {
		return ['actor' => $actor, 'actorType' => 'person', 'stageType' => 'endorsement', 'order' => $order, 'mandatory' => true];
	}//end endorsementBy()

	/**
	 * One due date per step, or none without a deadline.
	 *
	 * @param array<string, mixed> $request The send: `deadline` (empty for none) and `now`.
	 * @param int                  $steps   How many steps.
	 *
	 * @return array<int, string> The due dates, in order.
	 *
	 * @throws RuntimeException When the deadline cannot be read.
	 */
	private function dueDates(array $request, int $steps): array {
		$deadline = trim((string)($request['deadline'] ?? ''));
		if ($deadline === '') {
			return [];
		}

		try {
			$end = new DateTimeImmutable($deadline);
		} catch (Throwable $e) {
			throw new RuntimeException('That deadline could not be read as a date.');
		}

		return (new WorkingDayDeadlineSplitter())->split(from: $this->nowOf(request: $request), deadline: $end, steps: $steps);
	}//end dueDates()

	/**
	 * The send moment a request carries, or the real clock.
	 *
	 * @param array<string, mixed> $request The send.
	 *
	 * @return DateTimeImmutable The moment.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function nowOf(array $request): DateTimeImmutable {
		$now = ($request['now'] ?? null);
		if ($now instanceof DateTimeImmutable) {
			return $now;
		}

		return new DateTimeImmutable();
	}//end nowOf()
}//end class
