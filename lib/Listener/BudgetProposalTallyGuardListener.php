<?php

/**
 * Decidiq Budget Proposal Tally Guard Listener
 *
 * A budget proposal has no authorization block, so OpenRegister's baseline
 * lets its owner (the submitting resident) update it through the object API,
 * and with it the advisory tally (`votesFor`, `votesAgainst`) and the review
 * outcome (`status`) that `calculateAllocation()` ranks and awards on. Those
 * three fields are written only by Decidiq's own services: the advisory tally
 * by `AdvisoryVoteService::tallyAdvisoryProposal()`, the review by
 * `BudgetVotingService::validateProposal()` (staff only, in the controller)
 * and the award by `BudgetVotingService::persistAward()`. Each of them saves
 * inside `ProposalTallyWriteScope`; any other update that changes one of the
 * three is refused before it is stored. An administrator may still correct
 * them by hand, and a save without a signed-in user (a background job) is not
 * an object-API write and passes.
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
 * @spec openspec/specs/citizen-participation/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Service\ProposalTallyWriteScope;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IGroupManager;
use OCP\IUserSession;
use Override;

/**
 * Refuses a budget-proposal update that rewrites its tally or status outside
 * Decidiq's own services.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/citizen-participation/spec.md
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class BudgetProposalTallyGuardListener implements IEventListener {

	/**
	 * The schema slug this listener guards.
	 *
	 * @var string
	 */
	public const SCHEMA = 'budget-proposal';

	/**
	 * The required fields that identify a budget proposal on a raw row when
	 * no schema slug is stamped on it (as PortalCreateOpenParentGuardListener).
	 *
	 * @var array<int, string>
	 */
	private const SIGNATURE = ['submitter', 'requestedAmount', 'status'];

	/**
	 * The fields only Decidiq's own services write.
	 *
	 * @var array<int, string>
	 */
	private const GUARDED = ['votesFor', 'votesAgainst', 'status'];

	/**
	 * Constructor.
	 *
	 * @param IUserSession  $userSession  The signed-in user
	 * @param IGroupManager $groupManager Whether that user is an administrator
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * Refuse the update when it changes a guarded field outside the scope.
	 *
	 * @param Event $event The OpenRegister updating event
	 *
	 * @return void
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectUpdatingEvent === false || (new ProposalTallyWriteScope())->isOpen() === true) {
			return;
		}

		$changed = $this->changedProposalFields(event: $event);
		if ($changed === [] || $this->isTrustedActor() === true) {
			return;
		}

		(new SaveGuardEvent())->refuse(
			event: $event,
			message: sprintf(
				'The budget proposal was not saved: %s is set by the advisory vote and the staff review, not edited directly.',
				implode(separator: ', ', array: $changed)
			)
		);

	}//end handle()

	/**
	 * The guarded fields an update changes on a budget proposal.
	 *
	 * @param ObjectUpdatingEvent $event The updating event.
	 *
	 * @return array<int, string> Empty when the object is no proposal or has no stored version to compare with.
	 */
	private function changedProposalFields(ObjectUpdatingEvent $event): array {
		$reader = new EntityPayloadReader();
		$row    = $reader->payloadOf(entity: $event->getNewObject());
		$old    = $event->getOldObject();
		if ($old === null || $this->isProposal(row: $row) === false) {
			return [];
		}

		return self::changedFields(new: $row, old: $reader->payloadOf(entity: $old));
	}//end changedProposalFields()

	/**
	 * Whether the row is a budget proposal.
	 *
	 * @param array<string, mixed> $row The raw row
	 *
	 * @return bool True for a budget proposal.
	 */
	private function isProposal(array $row): bool {
		$named = (new SaveGuardEvent())->namesSchema(row: $row, schema: self::SCHEMA);
		if ($named !== null) {
			return $named;
		}

		foreach (self::SIGNATURE as $field) {
			if (array_key_exists($field, $row) === false) {
				return false;
			}
		}

		return true;

	}//end isProposal()

	/**
	 * The guarded fields whose value the update changes.
	 *
	 * A field the new row leaves out keeps its stored value, so it is not a change.
	 *
	 * @param array<string, mixed> $new The row about to be stored
	 * @param array<string, mixed> $old The stored row
	 *
	 * @return array<int, string> The changed field names.
	 */
	private static function changedFields(array $new, array $old): array {
		$changed = [];
		foreach (self::GUARDED as $field) {
			if (array_key_exists($field, $new) === false) {
				continue;
			}

			if (self::normalise(field: $field, value: $new[$field]) !== self::normalise(field: $field, value: ($old[$field] ?? null))) {
				$changed[] = $field;
			}
		}

		return $changed;

	}//end changedFields()

	/**
	 * A guarded value in comparable form: counts as integers, status as text.
	 *
	 * @param string $field The field name
	 * @param mixed  $value The value
	 *
	 * @return int|string The comparable value.
	 */
	private static function normalise(string $field, mixed $value): int|string {
		if ($field === 'status') {
			if (is_scalar($value) === true) {
				return (string) $value;
			}

			return '';
		}

		if (is_numeric($value) === true) {
			return (int) $value;
		}

		return 0;

	}//end normalise()

	/**
	 * Whether the update comes from an administrator or from no user at all.
	 *
	 * @return bool True for an administrator or a background save.
	 */
	private function isTrustedActor(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return true;
		}

		return $this->groupManager->isAdmin($user->getUID()) === true;

	}//end isTrustedActor()
}//end class
