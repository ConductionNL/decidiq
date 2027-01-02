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

use Closure;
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
	 * @param WrittenRoundPortalLink $link The link the member followed and the signed-in account.
	 *
	 * @return array<string, mixed> The projection.
	 *
	 * @throws AccessDeniedException When the link is not valid for the signed-in account.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public function read(WrittenRoundPortalLink $link): array {
		[$round, $member] = $this->verified(link: $link, memberOf: $this->links->memberForReading(...));
		$open    = $this->closer->isOpen(round: $round);
		$answers = $this->closer->answersOf(roundId: (string)$round['id']);

		return array_merge(
			['roundId' => (string)$round['id']],
			$this->titlesOf(round: $round),
			$this->progressOf(round: $round, answers: $answers),
			[
				'open' => $open,
				'myAnswer' => ($answers[(string)$member['membership']]['value'] ?? null),
				'result' => $this->resultOf(round: $round, open: $open),
			]
		);
	}//end read()

	/**
	 * The deadline and how many of the electorate have answered, for the projection.
	 *
	 * @param array<string, mixed> $round   The round.
	 * @param array<string, mixed> $answers The answers by membership.
	 *
	 * @return array{deadline: string, answered: int, electorate: int} The progress.
	 */
	private function progressOf(array $round, array $answers): array {
		return [
			'deadline' => (string)($round['votingDeadline'] ?? ''),
			'answered' => count($answers),
			'electorate' => count((array)($round['electorate'] ?? [])),
		];
	}//end progressOf()

	/**
	 * The decision title and the body name of a round, for the projection.
	 *
	 * @param array<string, mixed> $round The round.
	 *
	 * @return array{decisionTitle: string, decisionText: string, body: string} The titles and the text.
	 */
	private function titlesOf(array $round): array {
		$decision = $this->store->find(id: ($this->store->idOf(value: ($round['decision'] ?? null)) ?? ''), schema: 'decision');
		$body     = $this->store->find(id: ($this->store->idOf(value: ($round['governanceBody'] ?? null)) ?? ''), schema: 'governance-body');

		return [
			'decisionTitle' => (string)($decision['title'] ?? ''),
			'decisionText' => (string)($decision['text'] ?? ''),
			'body' => (string)($body['name'] ?? ''),
		];
	}//end titlesOf()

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
	 * @param WrittenRoundPortalLink $link  The link the member followed and the signed-in account.
	 * @param string                 $value The answer: for, against, abstain or objection.
	 *
	 * @return array<string, mixed> The stored vote and the round, as the answer service returns them.
	 *
	 * @throws AccessDeniedException When the link is not valid for the signed-in account.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public function answer(WrittenRoundPortalLink $link, string $value): array {
		[$round, $member] = $this->verified(link: $link, memberOf: $this->links->memberForToken(...));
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
	 * @param WrittenRoundPortalLink $link     The link and the signed-in account.
	 * @param Closure                $memberOf Finds the token's member in the round: memberForToken to answer, memberForReading to read.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The round and the member.
	 *
	 * @throws AccessDeniedException On any failed check.
	 */
	private function verified(WrittenRoundPortalLink $link, Closure $memberOf): array {
		$round = null;
		if ($link->hasAccount() === true) {
			$round = $this->answerer->writtenRound(roundId: $link->roundId);
		}

		$member = null;
		if ($round !== null) {
			$member = $memberOf($round, $link->token);
		}

		if ($round === null || $link->isSignedIn(member: $member) === false) {
			throw new AccessDeniedException(message: self::REFUSAL);
		}

		return [$round, $member];
	}//end verified()
}//end class
