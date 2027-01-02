<?php

/**
 * Decidiq Membership Account Listener
 *
 * A membership carries its person's Nextcloud account: set on every save of the
 * membership, and passed on to the person's memberships when the person's
 * account changes.
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use Closure;
use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Decidiq\Service\MembershipAccounts;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Before a membership is saved its `nextcloudUserId` becomes its person's
 * account, whatever the request sent. After a person is saved, each of their
 * memberships gets the person's account.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class MembershipAccountListener implements IEventListener {

	public const SCHEMA_MEMBERSHIP = 'membership';

	public const SCHEMA_PERSON = 'person';

	/**
	 * Constructor.
	 *
	 * @param MembershipAccounts              $accounts       Reads and copies the accounts.
	 * @param ListenerSchemaResolverInterface $schemaResolver Tells which schema an event's object has.
	 * @param LoggerInterface                 $logger         Logs a copy that failed.
	 */
	public function __construct(
		private readonly MembershipAccounts $accounts,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a save of a membership or a person.
	 *
	 * @param Event $event The OpenRegister object event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 * @listener-placement inline correctness — the read and create rules of agenda items, papers and
	 *   meeting packs match members on the membership's account, so a deferred copy would leave a new
	 *   member without their rights; bounded to one person's memberships.
	 */
	#[Override]
	public function handle(Event $event): void {
		$copy = $this->copyFor(event: $event);
		if ($copy === null) {
			return;
		}

		try {
			$copy();
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: membership account not copied', ['exception' => $e->getMessage()]);
		}
	}//end handle()

	/**
	 * The copy an event calls for: onto a membership before it is saved, or from a person after.
	 *
	 * @param Event $event The OpenRegister object event.
	 *
	 * @return Closure|null The copy, or null for any other event.
	 */
	private function copyFor(Event $event): ?Closure {
		if ($event instanceof ObjectCreatingEvent || $event instanceof ObjectUpdatingEvent) {
			return fn () => $this->beforeMembershipSave(event: $event);
		}

		if ($event instanceof ObjectCreatedEvent || $event instanceof ObjectUpdatedEvent) {
			return fn () => $this->afterPersonSave(event: $event);
		}

		return null;
	}//end copyFor()

	/**
	 * A membership about to be saved carries its person's account.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The before-save event.
	 *
	 * @return void
	 */
	private function beforeMembershipSave(ObjectCreatingEvent|ObjectUpdatingEvent $event): void {
		$entity = self::savedEntity(event: $event);
		$row = array_merge((array)$entity->getObject(), $event->getModifiedData());
		if ($this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: self::SCHEMA_MEMBERSHIP, row: $row) === false) {
			return;
		}

		$correction = $this->correctionOrClear(row: $row);
		if ($correction !== null) {
			$event->setModifiedData(array_merge($event->getModifiedData(), [MembershipAccounts::FIELD => $correction['account']]));
		}
	}//end beforeMembershipSave()

	/**
	 * The account correction for a membership, or no account when the person cannot be read:
	 * the read and create rules trust the membership's account, so one the request sent must
	 * not survive a failed lookup.
	 *
	 * @param array<string, mixed> $row The membership about to be saved.
	 *
	 * @return array{account: string|null}|null The correction, or null when none is needed.
	 */
	private function correctionOrClear(array $row): ?array {
		try {
			return $this->accounts->correctionFor(membership: $row);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: membership account cleared, person not readable', ['exception' => $e->getMessage()]);
			return ['account' => null];
		}
	}//end correctionOrClear()

	/**
	 * The object a before-save event is about to store.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The before-save event.
	 *
	 * @return ObjectEntity
	 */
	private static function savedEntity(ObjectCreatingEvent|ObjectUpdatingEvent $event): ObjectEntity {
		if ($event instanceof ObjectUpdatingEvent) {
			return $event->getNewObject();
		}

		return $event->getObject();
	}//end savedEntity()

	/**
	 * A saved person's memberships carry the person's account.
	 *
	 * @param ObjectCreatedEvent|ObjectUpdatedEvent $event The after-save event.
	 *
	 * @return void
	 */
	private function afterPersonSave(ObjectCreatedEvent|ObjectUpdatedEvent $event): void {
		$entity = $event->getObject();
		if ($entity === null) {
			return;
		}

		$row = (array)$entity->getObject();
		if ($this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: self::SCHEMA_PERSON, row: $row) === false) {
			return;
		}

		$personId = (string)($entity->getUuid() ?? '');
		if ($personId !== '') {
			$this->accounts->syncPerson(personId: $personId, person: $row);
		}
	}//end afterPersonSave()
}//end class
