<?php

/**
 * Decidiq approval-route step mapper.
 *
 * Pure shaping of a route's declared steps into the stage fields the engine
 * writes: ordering, the step's own order as its sequence, the person/body
 * split, and the first-group activation status. Split out of
 * ApprovalRouteService the way dossiq split ParaferingActionMapper out of its
 * action service: every method here is side-effect free — no store, no
 * logging, no events — so the engine keeps only the rules and the writes.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/parafering-route-runtime/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCP\IGroupManager;
use RuntimeException;

/**
 * Shapes route steps into stage fields.
 *
 * @spec openspec/specs/parafering-route-runtime/spec.md
 */
class ApprovalRouteStepMapper {
	/**
	 * The text fields a step may declare, in the order the stage carries them.
	 *
	 * @var array<int, string>
	 */
	private const TEXT_STEP_FIELDS = [
		'actorRule',
		'actorRuleSubject',
		'onSilence',
		'thresholdKind',
		'stepKind',
		'committeeBody',
		'nominationGroup',
		'nominatedBy',
	];

	/**
	 * The route key the approvers a requester named travel under, keyed by step order.
	 *
	 * @var string
	 */
	public const NOMINATIONS = 'nominations';

	/**
	 * The route key naming who sent the nominations.
	 *
	 * @var string
	 */
	public const NOMINATED_BY = 'nominatedBy';

	/**
	 * Constructor.
	 *
	 * @param IGroupManager|null $groups Checks a nominee against their step's
	 *        group (REQ-DWP-009). Nullable so the mapper stays constructible
	 *        without it; a route whose step takes a nominee is then refused,
	 *        never travelled unchecked.
	 */
	public function __construct(
		private readonly ?IGroupManager $groups = null,
	) {
	}//end __construct()

	/**
	 * The route with each nominated approver written onto their step.
	 *
	 * The nominations and who sent them are read off the route, where the
	 * controller put them, and taken off it again.
	 *
	 * @param array<string, mixed> $route The route.
	 *
	 * @return array<string, mixed> The route, its nomination steps assigned.
	 *
	 * @throws RuntimeException When a nomination is refused or cannot be checked.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-009)
	 */
	public function withNominations(array $route): array {
		$nominations = ($route[self::NOMINATIONS] ?? []);
		$requester   = (string)($route[self::NOMINATED_BY] ?? '');
		unset($route[self::NOMINATIONS], $route[self::NOMINATED_BY]);

		if (is_array($nominations) === false) {
			$nominations = [];
		}

		return (new ApprovalNomination(groups: $this->groups))->applyTo(
			route: $route,
			nominations: $nominations,
			requester: $requester,
		);
	}//end withNominations()


	/**
	 * A route's steps, ordered.
	 *
	 * @param array<string, mixed> $route The route.
	 *
	 * @return array<int, array<string, mixed>> The steps.
	 * @spec openspec/specs/parafering-route-runtime/spec.md
	 */
	public function orderedSteps(array $route): array {
		$steps = self::rawSteps(steps: ($route['steps'] ?? []));

		$list = [];
		foreach ($steps as $step) {
			if (is_array($step) === true && isset($step['stageType']) === true) {
				$list[] = $step;
			}
		}

		usort($list, static fn (array $a, array $b): int => ((int)($a['order'] ?? 0) <=> (int)($b['order'] ?? 0)));

		return $list;
	}//end orderedSteps()

	/**
	 * A route's steps as a list, decoded when stored as JSON; empty when they are neither.
	 *
	 * @param mixed $steps The route's steps as stored.
	 *
	 * @return array<mixed>
	 */
	private static function rawSteps(mixed $steps): array {
		if (is_string($steps) === true) {
			$steps = json_decode($steps, true);
		}

		if (is_array($steps) === false) {
			return [];
		}

		return $steps;
	}//end rawSteps()

	/**
	 * The sequence a step's stage carries: the step's own order.
	 *
	 * The parafering surfaces read the step number and it must mean what the
	 * route meant; two steps DECLARING the same order are a parallel group.
	 * A step without an order falls back to its position.
	 *
	 * @param array<string, mixed> $step The route step.
	 * @param int $index The zero-based position, the fallback.
	 *
	 * @return int The sequence.
	 *
	 * @spec openspec/specs/parafering-route-runtime/spec.md
	 */
	public function sequenceOf(array $step, int $index): int {
		$order = (int)($step['order'] ?? 0);
		if ($order > 0) {
			return $order;
		}

		return ($index + 1);
	}//end sequenceOf()

	/**
	 * How a step's actor is recorded on the stage.
	 *
	 * @param array<string, mixed> $step The route step.
	 *
	 * @return string Either `person` or `body`.
	 * @spec openspec/specs/parafering-route-runtime/spec.md
	 */
	public function decisionMakerType(array $step): string {
		if ((string)($step['actorType'] ?? 'role') === 'body') {
			return 'body';
		}

		return 'person';
	}//end decisionMakerType()

	/**
	 * The stage's assignedPerson, when the step names one.
	 *
	 * A `role` actor is NOT written here: a role is resolved by the consuming
	 * context, and storing the role token in a field that means "this person"
	 * would make every actor check compare a uid against a role name and refuse
	 * everyone.
	 *
	 * @param array<string, mixed> $step The route step.
	 *
	 * @return string The person, or ''.
	 * @spec openspec/specs/parafering-route-runtime/spec.md
	 */
	public function assignedPerson(array $step): string {
		if ((string)($step['actorType'] ?? 'role') !== 'person') {
			return '';
		}

		return (string)($step['actor'] ?? '');
	}//end assignedPerson()

	/**
	 * The stage's assignedBody, when the step names one.
	 *
	 * @param array<string, mixed> $step The route step.
	 *
	 * @return string The body, or ''.
	 * @spec openspec/specs/parafering-route-runtime/spec.md
	 */
	public function assignedBody(array $step): string {
		if ((string)($step['actorType'] ?? 'role') !== 'body') {
			return '';
		}

		return (string)($step['actor'] ?? '');
	}//end assignedBody()

	/**
	 * The label a step's stage carries, derived when the step has none.
	 *
	 * The decision-stage schema REQUIRES a label: the route timeline displays
	 * it, so a stage without one is not a valid stage. That requirement is
	 * kept — the fix lives here instead, because a route held over the
	 * cross-app seam (dossiq's parafering routes) carries no step labels at
	 * all. Writing '' for those stored a NULL, and the patch path re-validates
	 * the whole stage on every advance, so the FIRST sign-off on such a route
	 * 400'd with "Property 'label' should be type 'string' but is 'null'".
	 * instantiate() must produce a stage that validates, whoever sent the
	 * route; a stage the engine itself cannot advance is not a stage.
	 *
	 * The fallback is mechanical — the stage type plus the step number, e.g.
	 * "Endorsement (step 2)" — so the timeline still tells the signer which
	 * step they are looking at.
	 *
	 * @param array<string, mixed> $step The route step.
	 * @param int $sequence The stage's sequence.
	 *
	 * @return string A non-empty label.
	 * @spec openspec/specs/parafering-route-runtime/spec.md
	 */
	public function labelOf(array $step, int $sequence): string {
		$label = trim((string)($step['label'] ?? ''));
		if ($label !== '') {
			return $label;
		}

		return ucfirst((string)$step['stageType']) . ' (step ' . $sequence . ')';
	}//end labelOf()

	/**
	 * The status a stage at this sequence starts in.
	 *
	 * Every stage in the FIRST parallel group is active immediately: a route
	 * whose every stage is pending is indistinguishable from one nobody has
	 * started, and nothing would ever start it.
	 *
	 * @param int $sequence The stage's sequence.
	 * @param int $firstSequence The route's first (lowest) sequence.
	 *
	 * @return string Either `active` or `pending`.
	 * @spec openspec/specs/parafering-route-runtime/spec.md
	 */
	public function initialStatus(int $sequence, int $firstSequence): string {
		if ($sequence === $firstSequence) {
			return 'active';
		}

		return 'pending';
	}//end initialStatus()

	/**
	 * The configuration a step declares, copied onto the stage.
	 *
	 * Named `silenceFields()` until 2026-09-18, when it grew the four fields
	 * that decide how a step CLOSES rather than what its silence means. The old
	 * name would have sent the next reader looking for the threshold somewhere
	 * else, which is how thresholdKind came to live only on the template in the
	 * first place.
	 *
	 * Copied and not read back off the route: editing a route must never change
	 * what the silence of a stage already in flight means. Someone who lowers a
	 * step to `approve` on Friday would otherwise have approved, retroactively,
	 * every stage that went quiet that week.
	 *
	 * Only keys the step actually declares are returned, so a step that says
	 * nothing writes nothing and each schema default stands.
	 *
	 * @param array<string, mixed> $step The route step.
	 *
	 * @return array<string, mixed> The stage fields.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-012, REQ-AR-015, REQ-AR-016)
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-010)
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-009)
	 */
	public function declaredStepFields(array $step): array {
		return self::textFields(step: $step, keys: self::TEXT_STEP_FIELDS)
			+ self::numberFields(step: $step)
			+ self::basisField(step: $step)
			+ self::textFields(step: $step, keys: ['dueAt']);
	}//end declaredStepFields()

	/**
	 * The named text fields a step declares, trimmed; blank ones are left out.
	 *
	 * @param array<string, mixed> $step The step.
	 * @param array<int, string>   $keys The fields to read, in order.
	 *
	 * @return array<string, string>
	 */
	private static function textFields(array $step, array $keys): array {
		$fields = [];
		foreach ($keys as $key) {
			$value = trim((string)($step[$key] ?? ''));
			if ($value !== '') {
				$fields[$key] = $value;
			}
		}

		return $fields;
	}//end textFields()

	/**
	 * The numeric fields a step declares, as numbers; non-numeric ones are left out.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return array<string, float>
	 */
	private static function numberFields(array $step): array {
		$fields = [];
		foreach (['askSubstituteAfter', 'thresholdValue'] as $key) {
			$number = ($step[$key] ?? null);
			if (is_numeric($number) === true) {
				$fields[$key] = (float)$number;
			}
		}

		return $fields;
	}//end numberFields()

	/**
	 * The step's approval basis, its blank paths left out.
	 *
	 * An EMPTY basis is not the same as no basis: an empty one never
	 * withdraws anything, which is what keeps staleness opt-in, so an empty
	 * array is dropped here and the stage carries nothing rather than a
	 * basis that reads as declared-and-empty.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return array{approvalBasis?: array<int, string>}
	 */
	private static function basisField(array $step): array {
		$basis = ($step['approvalBasis'] ?? null);
		if (is_array($basis) === false || $basis === []) {
			return [];
		}

		return [
			'approvalBasis' => array_values(
				array_filter(
					array_map(static fn (mixed $path): string => trim((string)$path), $basis),
					static fn (string $path): bool => ($path !== '')
				)
			),
		];
	}//end basisField()

	/**
	 * The people an ad-hoc route's steps name, in step order.
	 *
	 * @param array<string, mixed> $route The route as the caller sent it.
	 *
	 * @return array<int, string> The people.
	 *
	 * @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-008)
	 */
	public function actorsOf(array $route): array {
		$steps = ($route['steps'] ?? []);
		if (is_array($steps) === false) {
			return [];
		}

		usort(
			$steps,
			static fn(mixed $first, mixed $second): int => (self::orderOf(step: $first) <=> self::orderOf(step: $second))
		);

		return $this->namedActors(steps: $steps);
	}//end actorsOf()

	/**
	 * The non-empty actors the steps name, in the order given.
	 *
	 * @param array<int|string, mixed> $steps The steps.
	 *
	 * @return array<int, string> The actors.
	 */
	private function namedActors(array $steps): array {
		$actors = [];
		foreach ($steps as $step) {
			if (is_array($step) === true && trim((string)($step['actor'] ?? '')) !== '') {
				$actors[] = trim((string)$step['actor']);
			}
		}

		return $actors;
	}//end namedActors()

	/**
	 * The order a step declares, 0 when it declares none.
	 *
	 * @param mixed $step One step of an ad-hoc route.
	 *
	 * @return int The order.
	 */
	private static function orderOf(mixed $step): int {
		if (is_array($step) === false) {
			return 0;
		}

		return (int)($step['order'] ?? 0);
	}//end orderOf()

}//end class
