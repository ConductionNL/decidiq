<?php

/**
 * Decidiq Portal Create Open-Parent Guard Listener
 *
 * Fail-closed enforcement of the citizen create-actions' open-parent
 * constraint (portal-citizen-create-actions, REQ-DKPCA-001/002): a
 * `createReaction` may only land on a `PublicConsultation` whose `status` is
 * `open`, and a `createBudgetProposal` only on a `ParticipatoryBudget` whose
 * `status` is `submission`. Portaliq's shared create receiver
 * (`ContributionController::create()` + `PortalObjectWriter::createObject()`,
 * contract v2.2) stamps the scope field + `defaults` but does NOT read or
 * enforce a declared `parentConstraint` (verified against portaliq at HEAD) —
 * so Decidiq enforces it itself, at the OpenRegister insert boundary, via
 * `ObjectCreatingEvent`. That event implements `StoppableEventInterface`:
 * `stopPropagation()` makes `MagicMapper::insertObjectEntity()` throw a
 * `HookStoppedException` BEFORE the row is persisted (verified against
 * OpenRegister's MagicMapper at HEAD) — a true fail-closed reject, not a
 * compensating after-the-fact cleanup.
 *
 * SCHEMA IDENTIFICATION CAVEAT: `ObjectCreatingEvent` fires on the raw,
 * pre-render `ObjectEntity` — `getObject()` returns only the schema's own
 * business-data JSON (no `_schemaSlug`/`@self` envelope; that is added by the
 * read-side renderer), and `getRegister()`/`getSchema()` return the
 * register/schema's numeric database id, not their slugs (verified against
 * `ObjectEntity`/`MagicMapper` at HEAD: `(int) $entity->getSchema()` is used
 * to look the row up by id via the schema mapper). This listener therefore
 * tries schema identification in TWO tiers: (1) the same `_schemaSlug` /
 * `_schema` / `schema` row-key + `getSchemaSlug()`/`getSchema()` method
 * candidates `SubmissionDeadlineListener`/`MeetingFolderListener` already use
 * elsewhere in this codebase (free when a caller happens to stamp one), then
 * (2) a fallback on the two owned schemas' REQUIRED, jointly-distinctive
 * field signature (verified against `decidesk_register.json`):
 * `consultation-reaction` rows always carry `moderationStatus` +
 * `submitterId` + `body`; `budget-proposal` rows always carry `title` +
 * `requestedAmount` + `status` (its required fields). Both signatures hold on EVERY existing write
 * path for these schemas — the new portaliq create actions AND Decidiq's own
 * `ReactionIntakeService::submitReaction()` / `BudgetVotingService::submitProposal()`
 * — so tier (2) is what actually makes this guard fire in practice today (no
 * caller currently stamps a `_schemaSlug` on these two schemas), and it fires
 * for every create of either schema, not only portal-originated ones: a
 * deliberately stricter, defence-in-depth posture (design.md "Open
 * questions", apply-time resolution of Open Q1).
 *
 * A third create is guarded the same way (issue #1418, REQ-CAV-002): a
 * resident's `citizen-vote` on a motion (signature `voterId` + `voteValue` +
 * `motionId`) is refused unless the motion's `citizenVotingStatus` is `open`,
 * and then also when its value is not voor, tegen or onthoud or the same voter
 * already advised on that motion. A citizen vote without a `motionId` is an
 * advisory vote on a budget proposal, which AdvisoryVoteService guards, and
 * passes untouched.
 *
 * The open-parent constraint itself is read from
 * `PortalContributionProvider`'s own manifest (`parentConstraint` on each
 * `type: create` action) rather than duplicated here, so the manifest stays
 * the single declarative source of truth for both what portaliq is told and
 * what Decidiq enforces.
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-citizen-create-actions/spec.md
 * @spec openspec/changes/archive/2026-10-10-participation-citizen-advisory-vote-on-motions/specs/citizen-participation/spec.md#requirement-req-cav-002-a-verified-resident-gives-one-advisory-vote-while-it-is-open
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Portal\PortalContributionProvider;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IGroupManager;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Rejects a citizen `createReaction` / `createBudgetProposal` /
 * `castMotionAdvice` write whose parent is not open, before the row is ever
 * persisted.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-citizen-create-actions/spec.md
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class PortalCreateOpenParentGuardListener implements IEventListener {

	/**
	 * The register slug every guarded schema lives in.
	 *
	 * @var string
	 */
	private const REGISTER = 'decidiq';

	/**
	 * OpenRegister's object service FQCN (lazily resolved from the container).
	 *
	 * @var string
	 */
	private const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * The rules a resident's advice on a motion answers to beyond its open
	 * parent: value, voter and one vote per resident.
	 *
	 * @var MotionAdviceGuard
	 */
	private MotionAdviceGuard $motionAdvice;

	/**
	 * Which guarded schema a created row belongs to.
	 *
	 * @var PortalCreateSchemaIdentifier
	 */
	private PortalCreateSchemaIdentifier $schemas;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container (lazy ObjectService resolution).
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
		$this->motionAdvice = new MotionAdviceGuard();
		$this->schemas      = new PortalCreateSchemaIdentifier(motionAdvice: $this->motionAdvice);
	}//end __construct()

	/**
	 * Handle an OpenRegister lifecycle event; reject a guarded create whose
	 * parent does not satisfy its declared constraint.
	 *
	 * @param Event $event The event to handle.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === false) {
			return;
		}

		try {
			$this->evaluate(event: $event);
		} catch (Throwable $e) {
			// A resolution error must never silently ALLOW a guarded write
			// through: reject closed rather than fail open on the two schemas
			// this listener owns. Unrelated schemas never reach this catch
			// block (evaluate() already returns before any lookup runs when
			// neither tier identifies the row as one of the two schemas).
			$this->logger->warning(
				'Decidiq: portal create open-parent guard failed, rejecting closed',
				['exception' => $e->getMessage()]
			);
			$event->setErrors(['message' => 'Could not verify the parent is open']);
			$event->stopPropagation();
		}

	}//end handle()

	/**
	 * Identify the row, resolve its declared parent constraint, and reject
	 * the create when the parent does not satisfy it. Returns early (a no-op)
	 * for any row that is not one of the two owned schemas, or that declares
	 * no `parentConstraint`.
	 *
	 * @param ObjectCreatingEvent $event The event to evaluate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function evaluate(ObjectCreatingEvent $event): void {
		$entity = $event->getObject();
		$row    = $this->rowOf(entity: $entity);
		$schema = $this->schemas->identifySchema(entity: $entity, row: $row);
		if ($schema === '') {
			return;
		}

		$constraint = $this->parentConstraintFor(schema: $schema);
		if ($constraint === null) {
			return;
		}

		if ($this->parentIsSatisfied(row: $row, constraint: $constraint) === false) {
			$this->reject(event: $event, schema: $schema, constraint: $constraint);
			return;
		}

		$this->refuseBySchema(event: $event, schema: $schema, row: $row);

	}//end evaluate()

	/**
	 * Whether the row names a parent that satisfies the declared constraint.
	 *
	 * @param array<string, mixed> $row        The raw object data.
	 * @param array<string, mixed> $constraint The declared parent constraint.
	 *
	 * @return bool True when the parent satisfies the constraint.
	 */
	private function parentIsSatisfied(array $row, array $constraint): bool {
		$parentId = $this->resolveParentId(row: $row, constraint: $constraint);
		return ($parentId !== '' && $this->parentSatisfiesConstraint(parentId: $parentId, constraint: $constraint) === true);

	}//end parentIsSatisfied()

	/**
	 * Apply the schema-specific refusal once the parent is satisfied.
	 *
	 * @param ObjectCreatingEvent  $event  The event to stop.
	 * @param string               $schema The identified schema.
	 * @param array<string, mixed> $row    The raw object data.
	 *
	 * @return void
	 */
	private function refuseBySchema(ObjectCreatingEvent $event, string $schema, array $row): void {
		if ($schema === PortalCreateSchemaIdentifier::SCHEMA_BUDGET_PROPOSAL) {
			$this->refuseUncleanProposal(event: $event, row: $row);
			return;
		}

		if ($schema === PortalCreateSchemaIdentifier::SCHEMA_CITIZEN_VOTE) {
			$this->refuseMotionAdvice(event: $event, row: $row);
		}

	}//end refuseBySchema()

	/**
	 * Read the row's object data, or an empty array when the entity carries none.
	 *
	 * @param object $entity The entity being created.
	 *
	 * @return array<string, mixed> The raw object data.
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function rowOf(object $entity): array {
		if (method_exists($entity, 'getObject') === false) {
			return [];
		}

		return (array)$entity->getObject();

	}//end rowOf()

	/**
	 * Refuse a citizen vote the motion-advice guard refuses (closed advice
	 * window, a vote by someone who may not advise).
	 *
	 * @param ObjectCreatingEvent  $event The event to stop.
	 * @param array<string, mixed> $row   The raw object data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function refuseMotionAdvice(ObjectCreatingEvent $event, array $row): void {
		$refusal = $this->motionAdvice->refusal(
			row: $row,
			objectService: $this->container->get(self::OBJECT_SERVICE),
			boundVoter: $this->boundVoter()
		);
		if ($refusal !== null) {
			$event->setErrors(['message' => $refusal]);
			$event->stopPropagation();
		}

	}//end refuseMotionAdvice()

	/**
	 * The voter a citizen vote is bound to: a resident votes as themself, an
	 * admin enters paper votes for anyone (null).
	 *
	 * @return string|null The acting user's uid, or null for an admin or nobody signed in.
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function boundVoter(): ?string {
		if ($this->container->has(IUserSession::class) === false) {
			return null;
		}

		$actingUid = $this->container->get(IUserSession::class)->getUser()?->getUID();
		if ($actingUid !== null && $this->container->get(IGroupManager::class)->isAdmin($actingUid) === true) {
			return null;
		}

		return $actingUid;
	}//end boundVoter()

	/**
	 * A new budget proposal starts clean: status `submitted` and no votes.
	 *
	 * Create on `budget-proposal` is open to every authenticated account
	 * through OpenRegister's object API (register baseline), and the tally
	 * fields are only ever written by AdvisoryVoteService and the staff
	 * validation, so a create that arrives already `validated`/`awarded` or
	 * carrying `votesFor`/`votesAgainst` skipped both and is refused. Every
	 * real create path sends exactly this: BudgetVotingService::submitProposal()
	 * (status submitted, votes 0) and portaliq's createBudgetProposal action
	 * (defaults status submitted, no vote fields).
	 *
	 * @param ObjectCreatingEvent  $event The event to stop.
	 * @param array<string, mixed> $row   The raw object data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/participation-and-engagement-authorization/spec.md
	 */
	private function refuseUncleanProposal(ObjectCreatingEvent $event, array $row): void {
		if (self::isClean(row: $row) === true) {
			return;
		}

		$event->setErrors(['message' => 'A new budget proposal must have status submitted and no votes']);
		$event->stopPropagation();

	}//end refuseUncleanProposal()

	/**
	 * Whether a new budget proposal is submitted (or leaves the status to the schema) and carries no votes.
	 *
	 * @param array<string, mixed> $row The proposal as created.
	 *
	 * @return bool True when it is clean.
	 */
	private static function isClean(array $row): bool {
		foreach (['votesFor', 'votesAgainst'] as $field) {
			if (self::isNonZero(value: ($row[$field] ?? null)) === true) {
				return false;
			}
		}

		// A missing status is left to the schema, which requires one.
		return array_key_exists('status', $row) === false || (string)$row['status'] === 'submitted';
	}//end isClean()

	/**
	 * Whether a vote count is given and is not zero.
	 *
	 * @param mixed $value The vote count.
	 *
	 * @return bool True when it counts votes.
	 */
	private static function isNonZero(mixed $value): bool {
		return $value !== null && $value !== '' && (is_numeric($value) === false || (float)$value !== 0.0);
	}//end isNonZero()

	/**
	 * Reject the create: set a descriptive error and stop propagation so
	 * `MagicMapper::insertObjectEntity()` throws before the row is persisted.
	 *
	 * @param ObjectCreatingEvent $event The event to stop.
	 * @param string $schema The recognised schema slug.
	 * @param array<string, mixed> $constraint The unmet parent constraint.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function reject(ObjectCreatingEvent $event, string $schema, array $constraint): void {
		$event->setErrors(
			[
				'message' => sprintf(
					"%s requires the parent %s to have %s == '%s'",
					$schema,
					(string)$constraint['parentSchema'],
					(string)$constraint['statusField'],
					(string)$constraint['statusValue']
				),
			]
		);
		$event->stopPropagation();

	}//end reject()

	/**
	 * Resolve the declared `parentConstraint` for a schema from
	 * `PortalContributionProvider`'s own `citizen` manifest (single source of
	 * truth for both what portaliq is told and what this listener enforces).
	 *
	 * @param string $schema The child schema slug.
	 *
	 * @return array<string, mixed>|null The constraint, or null when undeclared.
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function parentConstraintFor(string $schema): ?array {
		$manifest = (new PortalContributionProvider())->getContribution(['audience' => 'citizen']);
		foreach ((array)($manifest['actions'] ?? []) as $action) {
			if (($action['schema'] ?? '') === $schema && isset($action['parentConstraint']) === true) {
				return (array)$action['parentConstraint'];
			}
		}

		return null;
	}//end parentConstraintFor()

	/**
	 * Resolve the parent id from either the scalar reference field (the
	 * portaliq create action's shape) or the generic `relations` array
	 * (Decidiq's own `ReactionIntakeService`/`BudgetVotingService` shape).
	 *
	 * @param array<string, mixed> $row The raw object data.
	 * @param array<string, mixed> $constraint The resolved parent constraint.
	 *
	 * @return string The parent id, or '' when unresolvable.
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function resolveParentId(array $row, array $constraint): string {
		$fromField = self::fieldValue(row: $row, field: (string)($constraint['field'] ?? ''));
		if ($fromField !== '') {
			return $fromField;
		}

		return self::relationParent(row: $row, parentSchema: (string)($constraint['parentSchema'] ?? ''));
	}//end resolveParentId()

	/**
	 * The row's string value of the constraint's field, or ''.
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param string               $field The field name, or ''.
	 *
	 * @return string The value, or ''.
	 */
	private static function fieldValue(array $row, string $field): string {
		$value = ($row[$field] ?? null);
		if ($field !== '' && is_string($value) === true) {
			return $value;
		}

		return '';
	}//end fieldValue()

	/**
	 * The id of the row's first relation to the parent schema, or ''.
	 *
	 * @param array<string, mixed> $row          The row.
	 * @param string               $parentSchema The parent schema slug.
	 *
	 * @return string The parent id, or ''.
	 */
	private static function relationParent(array $row, string $parentSchema): string {
		foreach ((array)($row['relations'] ?? []) as $relation) {
			if (is_array($relation) === true
				&& ($relation['schema'] ?? '') === $parentSchema
				&& isset($relation['id']) === true
			) {
				return (string)$relation['id'];
			}
		}

		return '';
	}//end relationParent()

	/**
	 * Fetch the parent object and confirm it satisfies the constraint's
	 * status field/value. Fails closed (false) on any lookup error or a
	 * missing parent.
	 *
	 * @param string $parentId The parent object id.
	 * @param array<string, mixed> $constraint The resolved parent constraint.
	 *
	 * @return bool True only when the parent exists and matches.
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function parentSatisfiesConstraint(string $parentId, array $constraint): bool {
		$objectService = $this->container->get(self::OBJECT_SERVICE);

		$parentSchema = (string)($constraint['parentSchema'] ?? '');
		$parentEntity = $objectService->find(id: $parentId, options: new ObjectFindOptions(register: self::REGISTER, schema: $parentSchema));
		if ($parentEntity === null) {
			return false;
		}

		$parent = [];
		if (method_exists($parentEntity, 'jsonSerialize') === true) {
			$parent = (array)$parentEntity->jsonSerialize();
		} elseif (method_exists($parentEntity, 'getObject') === true) {
			$parent = (array)$parentEntity->getObject();
		}

		$statusField = (string)($constraint['statusField'] ?? 'status');
		$statusValue = (string)($constraint['statusValue'] ?? '');

		return (string)($parent[$statusField] ?? '') === $statusValue;
	}//end parentSatisfiesConstraint()
}//end class
