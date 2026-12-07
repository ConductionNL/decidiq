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
 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use OCP\IGroupManager;
use RuntimeException;

/**
 * Turns an ad-hoc route into steps, and writes the approvers a requester named onto theirs.
 *
 * Both used to happen while the old engine held stages. Done here, before the
 * compiler, every send runs as a flow: an ad-hoc route is one endorsement task
 * per named person, in order, and a nominated approver is the person on their
 * step's task.
 *
 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
 */
final class ApprovalFlowRoute {
	/**
	 * The origin of a route held from named people, with no stored template.
	 */
	public const ORIGIN_ADHOC = 'adhoc';

	/**
	 * Constructor.
	 *
	 * @param IGroupManager|null         $groups   Answers whether a nominee is in their step's group;
	 *        without it a nomination step is refused.
	 * @param WorkingDayDeadlineSplitter $splitter Divides an ad-hoc route's deadline over its steps.
	 */
	public function __construct(
		private readonly ?IGroupManager $groups,
		private readonly WorkingDayDeadlineSplitter $splitter=new WorkingDayDeadlineSplitter(),
	) {
	}//end __construct()

	/**
	 * Whether the caller sent an ad-hoc route.
	 *
	 * @param array<string, mixed> $route The route as the caller sent it.
	 *
	 * @return bool True for a route held from named people.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public static function isAdhoc(array $route): bool {
		return (string)($route['origin'] ?? '') === self::ORIGIN_ADHOC;
	}//end isAdhoc()

	/**
	 * An ad-hoc route as steps: one mandatory endorsement per named person, in the order named, each once.
	 *
	 * A deadline for the whole route is divided over the steps in working days
	 * (REQ-AR-009), so each task carries its own due date.
	 *
	 * @param array<string, mixed>   $route    The route as the caller sent it: a name and the people in its steps.
	 * @param string                 $deadline The route's deadline, as an ISO-8601 instant; empty for none.
	 * @param DateTimeImmutable|null $now      The send moment; the real clock when null.
	 *
	 * @return array<string, mixed> The route with its steps.
	 *
	 * @throws RuntimeException When nobody is named or the deadline cannot be read.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public function adhoc(array $route, string $deadline, ?DateTimeImmutable $now=null): array {
		$named = (new ApprovalRouteStepMapper())->actorsOf(route: $route);
		$named = array_values(array_unique(array_filter($named, static fn (string $actor): bool => $actor !== '')));
		if ($named === []) {
			throw new RuntimeException('A route held from named people needs at least one person.');
		}

		$dueDates = $this->dueDates(deadline: $deadline, steps: count($named), now: ($now ?? new DateTimeImmutable()));
		$steps    = [];
		foreach ($named as $index => $actor) {
			$step = [
				'order'     => ($index + 1),
				'stageType' => 'endorsement',
				'actorType' => 'person',
				'actor'     => $actor,
				'mandatory' => true,
			];
			if (isset($dueDates[$index]) === true) {
				$step['dueAt'] = $dueDates[$index];
			}

			$steps[] = $step;
		}

		return [
			'id'     => '',
			'name'   => (string)($route['name'] ?? 'Review'),
			'origin' => self::ORIGIN_ADHOC,
			'steps'  => $steps,
		];
	}//end adhoc()

	/**
	 * The route with each nominated approver on their step, ready to compile.
	 *
	 * The nominee is checked against the step's group here, at send time
	 * (REQ-DWP-009); the step then names the person, and the group stays off
	 * the compiled step, since the task is assigned to who was named.
	 *
	 * @param array<string, mixed> $route       The route as the caller sent it.
	 * @param array<mixed, mixed>  $nominations The nominees, keyed by step order.
	 * @param string               $requester   Who sends the route and names the approvers.
	 *
	 * @return array<string, mixed> The route.
	 *
	 * @throws RuntimeException When a nomination step has nobody named, or the nominee is outside its group.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public function nominated(array $route, array $nominations, string $requester): array {
		$route = (new ApprovalNomination(groups: $this->groups))->applyTo(route: $route, nominations: $nominations, requester: $requester);
		if (is_array($route['steps'] ?? null) === false) {
			return $route;
		}

		foreach ($route['steps'] as $index => $step) {
			if (is_array($step) === true) {
				unset($route['steps'][$index][ApprovalNomination::BOUND_FIELD]);
			}
		}

		return $route;
	}//end nominated()

	/**
	 * One due date per step, or none without a deadline.
	 *
	 * @param string            $deadline The deadline; empty for none.
	 * @param int               $steps    How many steps.
	 * @param DateTimeImmutable $now      The send moment.
	 *
	 * @return array<int, string> The due dates, in order.
	 *
	 * @throws RuntimeException When the deadline cannot be read.
	 */
	private function dueDates(string $deadline, int $steps, DateTimeImmutable $now): array {
		if (trim($deadline) === '') {
			return [];
		}

		try {
			$end = new DateTimeImmutable($deadline);
		} catch (\Throwable $e) {
			throw new RuntimeException('That deadline could not be read as a date.');
		}

		return $this->splitter->split(from: $now, deadline: $end, steps: $steps);
	}//end dueDates()
}//end class
