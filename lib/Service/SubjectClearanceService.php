<?php

/**
 * Subject Clearance Service
 *
 * One question, asked by every app that has a subject going through decidiq:
 * has everything that had to sign off signed off. The answer is yes or no, and
 * when it is no it names the route, the stage and who it is waiting on.
 *
 * WHY THE ANSWER NAMES WHO IT WAITS ON
 * -------------------------------------
 * "Not cleared" is not actionable. It makes somebody open decidiq, find the
 * route, find the live stage and read the actor off it, which is three screens
 * to learn one name. The name costs nothing to carry and is the only part of
 * the answer anybody acts on.
 *
 * WHY UNREACHABLE MEANS NOT CLEARED
 * ----------------------------------
 * A consumer that cannot reach decidiq treats the subject as NOT cleared. That
 * is stated in the requirement and it is the only safe direction: an app that
 * read a failed request as a clearance would let a case proceed past a sign-off
 * that may or may not exist, and would do it silently, and would do it for
 * every subject at once.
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
 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\SubjectClearanceServiceInterface;

/**
 * Answers whether a subject's required routes have all concluded.
 *
 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
 */
final class SubjectClearanceService implements SubjectClearanceServiceInterface {
	/**
	 * The stage statuses that mean a route is still going.
	 *
	 * @var array<int, string>
	 */
	private const UNFINISHED = ['active', 'pending'];

	/**
	 * Constructor.
	 *
	 * @param AdmissibilityTrail|null $admissibility Reads the subject's intake verdict; null answers none.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-004)
	 */
	public function __construct(
		private readonly ?AdmissibilityTrail $admissibility = null,
	) {
	}//end __construct()

	/**
	 * Whether a subject is cleared, and what is holding it up if not.
	 *
	 * @param array<int, array<string, mixed>> $routes The routes on the subject, each with its stages.
	 *
	 * @return array{cleared: bool, waitingOn: array<int, array<string, mixed>>} The answer.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
	 */
	public function clearanceFor(array $routes): array {
		$waiting = [];

		foreach ($routes as $route) {
			$stage = $this->blockingStageOf(route: $route);
			if ($stage !== null) {
				$waiting[] = self::waitingRow(route: $route, stage: $stage);
			}
		}

		return ['cleared' => ($waiting === []), 'waitingOn' => $waiting];
	}//end clearanceFor()

	/**
	 * The live stage of a required route, or null when the route holds nothing up.
	 *
	 * @param mixed $route One route on the subject, with its stages.
	 *
	 * @return array<string, mixed>|null The stage it is waiting on.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
	 */
	private function blockingStageOf(mixed $route): ?array {
		// Unset reads as required. A route somebody bothered to start is a
		// route somebody is waiting on, and the safe default for a clearance
		// question is the one that blocks.
		if (is_array($route) === false || ($route['required'] ?? true) !== true) {
			return null;
		}

		return $this->liveStageOf(route: $route);
	}//end blockingStageOf()

	/**
	 * What one route is waiting on, as the clearance answer lists it.
	 *
	 * A stage's own field names, with the step's as a fall-back: the step
	 * number is `sequence`, the person asked is `assignedPerson` and the name
	 * is `label`. Reading `order` and `actor` off a stored stage answers step
	 * zero and nobody, which is an answer that names nothing and still reads
	 * as a complete one.
	 *
	 * @param array<string, mixed> $route The route.
	 * @param array<string, mixed> $stage Its live stage.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
	 */
	private static function waitingRow(array $route, array $stage): array {
		return [
			'route' => (string)self::firstOf(from: $route, keys: ['id', 'name']),
			'routeName' => (string)self::firstOf(from: $route, keys: ['name']),
			'stage' => (int)self::firstOf(from: $stage, keys: ['sequence', 'order']),
			'stageName' => (string)self::firstOf(from: $stage, keys: ['label', 'name']),
			'actor' => (string)self::firstOf(from: $stage, keys: ['assignedPerson', 'actor']),
			'dueAt' => (string)self::firstOf(from: $stage, keys: ['dueAt']),
		];
	}//end waitingRow()

	/**
	 * The value of the first of the keys that is set and not null; null when none is.
	 *
	 * @param array<string, mixed> $from The array to read.
	 * @param list<string>         $keys The keys, in order of preference.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
	 */
	private static function firstOf(array $from, array $keys): mixed {
		foreach ($keys as $key) {
			if (isset($from[$key]) === true) {
				return $from[$key];
			}
		}

		return null;
	}//end firstOf()

	/**
	 * A one-line answer for a consumer that wants to show why.
	 *
	 * @param array{cleared: bool, waitingOn: array<int, array<string, mixed>>} $clearance The answer.
	 *
	 * @return string The sentence.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
	 */
	public function describe(array $clearance): string {
		if (($clearance['cleared'] ?? false) === true) {
			return 'Every required sign-off has been given.';
		}

		$parts = [];
		foreach (($clearance['waitingOn'] ?? []) as $waiting) {
			$actor = (string)($waiting['actor'] ?? '');
			// An ad-hoc route has no stored template, so no name and no id:
			// an empty name reads as "a route", never as a blank.
			$route = trim((string)($waiting['routeName'] ?? ''));
			if ($route === '') {
				$route = 'a route';
			}

			if ($actor === '') {
				$parts[] = sprintf('%s, at a step with no actor assigned', $route);
				continue;
			}

			$parts[] = sprintf('%s, waiting on %s', $route, $actor);
		}

		return sprintf('Still waiting on %s.', implode('; ', $parts));
	}//end describe()

	/**
	 * The stage a route is currently on, or null when it has concluded.
	 *
	 * @param array<string, mixed> $route The route with its stages.
	 *
	 * @return array<string, mixed>|null The live stage.
	 */
	private function liveStageOf(array $route): ?array {
		$stages = ($route['stages'] ?? []);
		if (is_array($stages) === false || $stages === []) {
			// A required route with no stages at all has not concluded; it has
			// not started. Treating that as cleared would let a route that
			// failed to instantiate pass for one that finished.
			return ['sequence' => 0, 'assignedPerson' => '', 'label' => ''];
		}

		$unfinished = array_values(array_filter($stages, fn (mixed $stage): bool => self::isUnfinished(stage: $stage)));
		foreach ($unfinished as $stage) {
			if ((string)$stage['status'] === 'active') {
				return $stage;
			}
		}

		return ($unfinished[0] ?? null);
	}//end liveStageOf()

	/**
	 * Whether a stage row is still open (active or pending).
	 *
	 * @param mixed $stage The stage row.
	 *
	 * @return bool True when the stage has not finished.
	 */
	private static function isUnfinished(mixed $stage): bool {
		return is_array($stage) === true && in_array((string)($stage['status'] ?? ''), self::UNFINISHED, true) === true;
	}//end isUnfinished()

	/**
	 * The newest admissibility verdict on a subject, or null.
	 *
	 * @param string $subject The subject uuid.
	 *
	 * @return array{ontvankelijkheid: string, ground: string, decidedBy: string, decidedAt: string}|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-004)
	 */
	public function admissibilityOn(string $subject): ?array {
		return $this->admissibility?->verdictOn(subject: $subject);
	}//end admissibilityOn()
}//end class
