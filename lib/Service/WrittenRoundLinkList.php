<?php

/**
 * The opener's view of a written round's answer links: every member's two links and answer state.
 *
 * Only the round's opener and the signatories of its body (chair, vice-chair or secretary)
 * see the list, because it carries every member's portal link. The opener is the user who
 * saved the round, which is a plain member where the body lets members open rounds (REQ-WRS-007).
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
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Exception\AccessDeniedException;

/**
 * Lists a written round's answer links for its opener and its body's signatories.
 */
class WrittenRoundLinkList {

	/**
	 * Constructor.
	 *
	 * @param WrittenRoundAnswerer    $answerer Reads the written round.
	 * @param WrittenRoundCloser      $closer   Reads the answers and whether the round is open.
	 * @param WrittenRoundStore       $store    Resolves relation ids.
	 * @param GovernanceScopeGuard    $scopes   The body's signatory scope.
	 * @param WrittenRoundAnswerLinks $links    Derives the links.
	 */
	public function __construct(
		private readonly WrittenRoundAnswerer $answerer,
		private readonly WrittenRoundCloser $closer,
		private readonly WrittenRoundStore $store,
		private readonly GovernanceScopeGuard $scopes,
		private readonly WrittenRoundAnswerLinks $links,
	) {
	}//end __construct()

	/**
	 * Every member's links and answer state, for the round's opener or a signatory of its body.
	 *
	 * @param string $roundId The round id.
	 * @param string $userId  The Nextcloud user asking.
	 *
	 * @return array{roundId: string, open: bool, links: list<array<string, mixed>>}|null The list, or null when no written round has that id.
	 *
	 * @throws AccessDeniedException When the user neither opened the round nor is a signatory of its body.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public function forSignatory(string $roundId, string $userId): ?array {
		$round = $this->answerer->writtenRound(roundId: $roundId);
		if ($round === null) {
			return null;
		}

		$this->assertMaySee(round: $round, userId: $userId);

		$answers = $this->closer->answersOf(roundId: (string)$round['id']);
		$list    = [];
		foreach ($this->links->linksFor(round: $round) as $link) {
			$list[] = $link + ['answer' => ($answers[$link['membership']]['value'] ?? null)];
		}

		return ['roundId' => (string)$round['id'], 'open' => $this->closer->isOpen(round: $round), 'links' => $list];
	}//end forSignatory()

	/**
	 * Refuses a user who neither opened the round nor is a signatory of its body.
	 *
	 * @param array<string, mixed> $round  The round.
	 * @param string               $userId The Nextcloud user asking.
	 *
	 * @return void
	 *
	 * @throws AccessDeniedException When the user neither opened the round nor is a signatory of its body.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	private function assertMaySee(array $round, string $userId): void {
		if (self::openedBy(round: $round, userId: $userId) === true) {
			return;
		}

		$bodyId = ($this->store->idOf(value: ($round['governanceBody'] ?? null)) ?? '');
		if ($bodyId === '' || $this->scopes->isInBodyScope(userId: $userId, bodyId: $bodyId, scope: 'signatory') === false) {
			throw new AccessDeniedException(message: 'Neither the opener of the round nor a signatory of its body.');
		}
	}//end assertMaySee()

	/**
	 * Whether the user saved the round: OpenRegister records the saving user as its owner.
	 *
	 * @param array<string, mixed> $round  The round.
	 * @param string               $userId The Nextcloud user asking.
	 *
	 * @return bool
	 */
	private static function openedBy(array $round, string $userId): bool {
		$owner = (string)($round['@self']['owner'] ?? ($round['owner'] ?? ''));

		return $userId !== '' && $owner === $userId;
	}//end openedBy()
}//end class
