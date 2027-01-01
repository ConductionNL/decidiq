<?php

/**
 * Decidiq WrittenRoundOpenerGuard.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md
 */

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>.

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCP\IL10N;

/**
 * Who may open a written round on a body: anyone in the body's signatory scope
 * (chair, vice-chair, secretary), and, where the body's `writtenRoundOpeners`
 * setting is `members`, every member of the round's electorate.
 *
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else
 */
class WrittenRoundOpenerGuard {
	use TranslatesParameterisedText;

	/**
	 * Constructor.
	 *
	 * @param GovernanceScopeGuard     $scopes  The body's signatory scope.
	 * @param WrittenRoundOpeners|null $openers Reads the body's setting; null keeps the presiding roles only.
	 * @param IL10N|null               $l10n    Translates the refusal; null keeps the English source.
	 */
	public function __construct(
		private readonly GovernanceScopeGuard $scopes,
		private readonly ?WrittenRoundOpeners $openers=null,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Whether the user opens the round as one of the body's presiding roles.
	 * Refuses at once when the user is not and the body keeps opening to them.
	 *
	 * @param string $userId The user opening the round.
	 * @param string $bodyId The body.
	 *
	 * @return bool True when the user presides; false when they may open only as a member.
	 *
	 * @throws AccessDeniedException When the user may not open a round on the body at all.
	 *
	 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else
	 */
	public function presides(string $userId, string $bodyId): bool {
		if ($this->scopes->isInBodyScope(userId: $userId, bodyId: $bodyId, scope: 'signatory') === true) {
			return true;
		}

		if ($this->openers?->forBody(bodyId: $bodyId) !== WrittenRoundOpeners::MEMBERS) {
			$this->refuse();
		}

		return false;
	}//end presides()

	/**
	 * A user who opens only as a member must be in the round's electorate.
	 *
	 * @param string             $userId            The user opening the round.
	 * @param bool               $presides          What presides() answered for the user.
	 * @param array<int, string> $electorateUserIds The round's electorate.
	 *
	 * @return void
	 *
	 * @throws AccessDeniedException When a non-presiding user is not in the electorate.
	 *
	 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else
	 */
	public function assertInElectorate(string $userId, bool $presides, array $electorateUserIds): void {
		if ($presides === false && in_array($userId, $electorateUserIds, true) === false) {
			$this->refuse();
		}
	}//end assertInElectorate()

	/**
	 * Refuse the open request.
	 *
	 * @return void
	 *
	 * @throws AccessDeniedException Always.
	 */
	private function refuse(): void {
		throw new AccessDeniedException(
			message: $this->translate(text: 'Only the chair, vice-chair or secretary of the body can put a decision to it in writing.')
		);
	}//end refuse()
}//end class
