<?php

/**
 * Decidiq Governance Role Projection Listener
 *
 * Keeps each GovernanceBody's OpenRegister RBAC scopes in sync with its roster:
 * on any Participant/Membership create/update/delete, it reconciles the
 * affected body's `chair` + `signatory` scopes via GovernanceRoleScopeProjector
 * (consume-or-rbac-authorization, REQ-RBAC-001). Fail-soft: a projection error
 * never breaks the object write path, and because the RBAC rule fails closed a
 * missed reconcile can only ever deny, never over-grant.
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
 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-001-governance-body-roles-project-into-openregister-rbac-scopes
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Kernel\Contracts\GovernanceRoleScopeProjectorInterface;
use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reconciles a body's OR RBAC scopes on Membership and Person writes.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-001-governance-body-roles-project-into-openregister-rbac-scopes
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class GovernanceRoleProjectionListener implements IEventListener {

	/**
	 * Schema slugs whose writes change a body's signatory roster. A body's
	 * roles live on its memberships; a participant is one meeting's attendee
	 * and no longer decides who chairs a body.
	 *
	 * @var string[]
	 */
	public const ROSTER_SCHEMAS = ['membership'];

	/**
	 * Schema slug of a person, whose Nextcloud account decides who joins the
	 * scopes of every body they are a member of.
	 */
	public const SCHEMA_PERSON = 'person';

	/**
	 * Schema slugs whose create or update the listener handles: the roster,
	 * and a person, whose linked account changes the scopes.
	 *
	 * @var string[]
	 */
	public const WRITE_SCHEMAS = ['membership', self::SCHEMA_PERSON];

	/**
	 * Schema slug of a governance body, whose deletion ends its scopes.
	 */
	public const SCHEMA_BODY = 'governance-body';

	/**
	 * Schema slugs whose deletion the listener handles: the roster, and a
	 * body, whose scope groups go with it.
	 *
	 * @var string[]
	 */
	public const DELETE_SCHEMAS = ['membership', self::SCHEMA_PERSON, self::SCHEMA_BODY];

	/**
	 * Constructor.
	 *
	 * @param GovernanceRoleScopeProjectorInterface $projector      Scope projector
	 * @param ListenerSchemaResolverInterface       $schemaResolver Turns the entity's schema id into its slug
	 * @param LoggerInterface              $logger         Diagnostic logger
	 */
	public function __construct(
		private readonly GovernanceRoleScopeProjectorInterface $projector,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a Participant/Membership OR write event by reconciling scopes.
	 *
	 * @param Event $event The dispatched event
	 *
	 * @return void
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-001-governance-body-roles-project-into-openregister-rbac-scopes
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-a-body-scope-group-exists-only-while-it-has-members-req-rbac-009
	 */
	#[Override]
	public function handle(Event $event): void {
		if (self::isObjectWrite(event: $event) === false) {
			return;
		}

		try {
			$this->project(event: $event);
		} catch (Throwable $e) {
			// Fail soft: scope projection must never break the object write path.
			$this->logger->warning(
				'Decidiq: governance role projection listener failed',
				['exception' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Whether the event is an OpenRegister object create, update or delete.
	 *
	 * @param Event $event The dispatched event
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent $event
	 * @psalm-assert-if-true ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent $event
	 */
	private static function isObjectWrite(Event $event): bool {
		return ($event instanceof ObjectCreatedEvent)
			|| ($event instanceof ObjectUpdatedEvent)
			|| ($event instanceof ObjectDeletedEvent);
	}//end isObjectWrite()

	/**
	 * Project one written object onto the scopes: a deleted body loses its
	 * scope, a roster row is reconciled, anything else is left alone.
	 *
	 * @param ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent $event The object write
	 *
	 * @return void
	 */
	private function project(ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent $event): void {
		$entity = $event->getObject();
		if ($entity === null) {
			return;
		}

		$row  = $this->extractRow(entity: $entity);
		$slug = $this->schemaResolver->schemaSlug(entity: $entity, row: $row);
		if ($slug === self::SCHEMA_BODY && $event instanceof ObjectDeletedEvent) {
			$this->projector->removeBody(bodyId: $this->schemaResolver->readValue(entity: $entity, getter: 'getUuid'));
			return;
		}

		$this->projectWrite(slug: $slug, entity: $entity);
	}//end project()

	/**
	 * Reconcile the scopes for a written roster row or person; anything else is left alone.
	 *
	 * @param string $slug   The written object's schema slug
	 * @param object $entity The written OR object entity
	 *
	 * @return void
	 */
	private function projectWrite(string $slug, object $entity): void {
		if (in_array($slug, self::ROSTER_SCHEMAS, true) === true) {
			$this->projector->reconcileFromMemberRow($this->extractRow(entity: $entity));
			return;
		}

		if ($slug === self::SCHEMA_PERSON) {
			$this->projector->reconcileForPerson(personId: $this->schemaResolver->readValue(entity: $entity, getter: 'getUuid'));
		}
	}//end projectWrite()

	/**
	 * Extract the serialised payload row from an OR object entity.
	 *
	 * Prefers the entity's own `getObject()` map and falls back to
	 * `jsonSerialize()` when that yields nothing.
	 *
	 * @param object $entity OR object entity
	 *
	 * @return array<string, mixed> Serialised payload, empty when unavailable
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-001-governance-body-roles-project-into-openregister-rbac-scopes
	 */
	private function extractRow(object $entity): array {
		return (new EntityPayloadReader())->payloadOf(entity: $entity);
	}//end extractRow()


}//end class
