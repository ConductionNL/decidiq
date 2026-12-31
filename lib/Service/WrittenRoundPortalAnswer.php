<?php

/**
 * Reads and answers a written round through a member's portal link (REQ-WRS-008, REQ-DKPORT-007).
 *
 * The portal passes the round id and token from the link, the answer, and the
 * Nextcloud user id its own session is linked to. That id comes from the portal
 * session, never from the client; without one every call is refused. A token is
 * accepted only for the member it was issued to, and only when that member is the
 * signed-in account. Every refusal is the same AccessDeniedException (403), so a
 * caller learns nothing about other rounds or members, and nothing is stored.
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
use OCA\Decidiq\Kernel\Contracts\AuditLogServiceInterface;

/**
 * The portal side of a member's personal answer link.
 */
class WrittenRoundPortalAnswer {

	/**
	 * The one refusal every failed check gives.
	 */
	private const REFUSAL = 'This answer link is not valid for you.';

	/**
	 * Constructor.
	 *
	 * @param WrittenRoundAnswerer     $answerer Reads the round and stores the answer, as the decision page does.
	 * @param WrittenRoundCloser       $closer   Reads the answers and whether the round is open.
	 * @param WrittenRoundStore        $store    Reads the decision and the body for the projection.
	 * @param WrittenRoundAnswerLinks  $links    Verifies the token.
	 * @param AuditLogServiceInterface $audit    Records that the answer came through the portal.
	 */
	public function __construct(
		private readonly WrittenRoundAnswerer $answerer,
		private readonly WrittenRoundCloser $closer,
		private readonly WrittenRoundStore $store,
		private readonly WrittenRoundAnswerLinks $links,
		private readonly AuditLogServiceInterface $audit,
	) {
	}//end __construct()

	/**
	 * What the member sees on the portal: the decision, the body, the deadline, their own answer and, once closed, the result.
	 *
	 * Nothing about other members' answers is projected.
	 *
	 * @param string      $roundId         The round id from the link.
	 * @param string      $token           The token from the link.
	 * @param string|null $nextcloudUserId The Nextcloud account the portal session is linked to, or null.
	 *
	 * @return array<string, mixed> The projection.
	 *
	 * @throws AccessDeniedException When the link is not valid for the signed-in account.
	 */
	public function read(string $roundId, string $token, ?string $nextcloudUserId): array {
		[$round, $member] = $this->verified(roundId: $roundId, token: $token, nextcloudUserId: $nextcloudUserId, answering: false);
		$open     = $this->closer->isOpen(round: $round);
		$decision = $this->store->find(id: ($this->store->idOf(value: ($round['decision'] ?? null)) ?? ''), schema: 'decision');
		$body     = $this->store->find(id: ($this->store->idOf(value: ($round['governanceBody'] ?? null)) ?? ''), schema: 'governance-body');
		$answers  = $this->closer->answersOf(roundId: (string)$round['id']);

		return [
			'roundId' => (string)$round['id'],
			'decisionTitle' => (string)($decision['title'] ?? ''),
			'body' => (string)($body['name'] ?? ''),
			'deadline' => (string)($round['votingDeadline'] ?? ''),
			'open' => $open,
			'myAnswer' => ($answers[(string)$member['membership']]['value'] ?? null),
			'result' => $this->resultOf(round: $round, open: $open),
		];
	}//end read()

	/**
	 * The round's result, only once it is closed.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param bool                 $open  Whether it is still open.
	 *
	 * @return mixed The result, or null while open.
	 */
	private function resultOf(array $round, bool $open): mixed {
		if ($open === true) {
			return null;
		}

		return ($round['result'] ?? null);
	}//end resultOf()

	/**
	 * Stores the member's answer, exactly as an answer from the decision page, and audits the portal channel.
	 *
	 * @param string      $roundId         The round id from the link.
	 * @param string      $token           The token from the link.
	 * @param string      $value           The answer: for, against, abstain or objection.
	 * @param string|null $nextcloudUserId The Nextcloud account the portal session is linked to, or null.
	 *
	 * @return array<string, mixed> The stored vote and the round, as the answer service returns them.
	 *
	 * @throws AccessDeniedException When the link is not valid for the signed-in account.
	 */
	public function answer(string $roundId, string $token, string $value, ?string $nextcloudUserId): array {
		[$round, $member] = $this->verified(roundId: $roundId, token: $token, nextcloudUserId: $nextcloudUserId, answering: true);
		$result = $this->answerer->answer(roundId: (string)$round['id'], userId: (string)$member['userId'], value: $value);

		$voteId = ($this->store->idOf(value: ($result['vote'] ?? null)) ?? '');
		$this->audit->append(
			actor: (string)$member['userId'],
			action: 'vote',
			objectUids: array_values(array_filter([$voteId, (string)$round['id']])),
			payload: ['channel' => 'portal', 'note' => 'answered through the portal', 'membership' => (string)$member['membership']]
		);

		return $result;
	}//end answer()

	/**
	 * The round and the token's member, when the token is valid and the member is the signed-in account.
	 *
	 * @param string      $roundId         The round id.
	 * @param string      $token           The token.
	 * @param string|null $nextcloudUserId The linked Nextcloud account, or null.
	 * @param bool        $answering       True to answer, false to read.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The round and the member.
	 *
	 * @throws AccessDeniedException On any failed check.
	 */
	private function verified(string $roundId, string $token, ?string $nextcloudUserId, bool $answering): array {
		if ($nextcloudUserId === null || $nextcloudUserId === '') {
			throw new AccessDeniedException(message: self::REFUSAL);
		}

		$round = $this->answerer->writtenRound(roundId: $roundId);
		if ($round === null) {
			throw new AccessDeniedException(message: self::REFUSAL);
		}

		$member = $this->links->memberForToken(round: $round, token: $token, answering: $answering);
		if ($member === null || (string)($member['userId'] ?? '') !== $nextcloudUserId) {
			throw new AccessDeniedException(message: self::REFUSAL);
		}

		return [$round, $member];
	}//end verified()
}//end class
