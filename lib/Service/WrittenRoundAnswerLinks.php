<?php

/**
 * The personal answer links of a written round: one in-app link and one portal link per member.
 *
 * The portal link carries a token: an HMAC over the round id, the membership id and the
 * deadline, signed with the app's voter token secret. Only a hash of each token is kept
 * on the round (answerLinks); the token itself is derived again when it is needed, for
 * the member's mail and notification and for the opener's links block. Verification
 * recomputes the HMAC, compares in constant time, and refuses once the deadline passed.
 * A token is never logged and never put in an exception message.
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

use DateTimeImmutable;
use Exception;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;

/**
 * Derives, stores (as hashes) and verifies the answer links of a written round.
 */
class WrittenRoundAnswerLinks {

	/**
	 * The decision page with the answer panel open; Nextcloud's own sign-in guards it.
	 */
	public const IN_APP_PATH = '/apps/decidiq/decisions/%s?answer=1';

	/**
	 * The portal answer page of one round; the token says which answer is asked, the portal sign-in who answers.
	 */
	public const PORTAL_PATH = '/apps/portaliq/written-answer/%s/%s';

	/**
	 * Separates these tokens from the voter and delegator tokens signed with the same secret.
	 */
	private const PURPOSE = 'written-answer';

	/**
	 * Constructor.
	 *
	 * @param VoterTokenSecret $secret The app's HMAC secret.
	 * @param IURLGenerator    $urls   Builds the absolute links.
	 * @param ITimeFactory     $time   The clock the deadline is checked against.
	 */
	public function __construct(
		private readonly VoterTokenSecret $secret,
		private readonly IURLGenerator $urls,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * The portal token of one member for one round.
	 *
	 * @param string $roundId    The round id.
	 * @param string $membership The member's membership id.
	 * @param string $deadline   The round's deadline as stored (ISO 8601).
	 *
	 * @return string The token, 64 hex characters.
	 */
	public function token(string $roundId, string $membership, string $deadline): string {
		return hash_hmac('sha256', self::PURPOSE . ':' . $roundId . ':' . $membership . ':' . $deadline, $this->secret->value());
	}//end token()

	/**
	 * The hash under which a token is kept on the round.
	 *
	 * @param string $token The token.
	 *
	 * @return string The SHA-256 hash of the token.
	 */
	public static function hashOf(string $token): string {
		return hash('sha256', $token);
	}//end hashOf()

	/**
	 * The link list to store on a saved round: per member the membership, the user and the token hash.
	 *
	 * @param array<string, mixed> $round The saved round, with its id, electorate and deadline.
	 *
	 * @return list<array{membership: string, userId: string, tokenHash: string}> One entry per linked member.
	 */
	public function storedLinks(array $round): array {
		$stored = [];
		foreach ($this->members(round: $round) as $member) {
			$stored[] = [
				'membership' => $member['membership'],
				'userId' => $member['userId'],
				'tokenHash' => self::hashOf(
					token: $this->token(roundId: (string)$round['id'], membership: $member['membership'], deadline: (string)$round['votingDeadline'])
				),
			];
		}

		return $stored;
	}//end storedLinks()

	/**
	 * Every member's two links, for the opener's links block.
	 *
	 * @param array<string, mixed> $round The round.
	 *
	 * @return list<array{membership: string, userId: string, inAppLink: string, portalLink: string}> One entry per linked member.
	 */
	public function linksFor(array $round): array {
		$links = [];
		foreach ($this->members(round: $round) as $member) {
			$links[] = $this->linkOf(round: $round, member: $member);
		}

		return $links;
	}//end linksFor()

	/**
	 * One member's own two links, for that member's mail and notification.
	 *
	 * @param array<string, mixed> $round  The round.
	 * @param string               $userId The member's Nextcloud user id.
	 *
	 * @return array{membership: string, userId: string, inAppLink: string, portalLink: string}|null The links; null for a non-member.
	 */
	public function linkFor(array $round, string $userId): ?array {
		foreach ($this->members(round: $round) as $member) {
			if ($member['userId'] === $userId) {
				return $this->linkOf(round: $round, member: $member);
			}
		}

		return null;
	}//end linkFor()

	/**
	 * The member a portal token was issued to, when it is valid for this round now.
	 *
	 * Null when the token has the wrong shape, matches no stored link, or, for an
	 * answer, the deadline has passed. Reading still works after the deadline, so a
	 * member can see the result through the same link. Whether the round is still
	 * open is the answer service's check.
	 *
	 * @param array<string, mixed> $round     The round.
	 * @param string               $token     The token from the portal link.
	 * @param bool                 $answering True to answer (refused after the deadline), false to read.
	 *
	 * @return array<string, mixed>|null The electorate entry of the member, or null.
	 */
	public function memberForToken(array $round, string $token, bool $answering=true): ?array {
		if (preg_match('/^[0-9a-f]{64}$/', $token) !== 1 || ($answering === true && $this->beforeDeadline(round: $round) === false)) {
			return null;
		}

		$hash = self::hashOf(token: $token);
		foreach ($this->members(round: $round) as $member) {
			$expected = $this->token(roundId: (string)$round['id'], membership: $member['membership'], deadline: (string)$round['votingDeadline']);
			if (hash_equals($expected, $token) === true && $this->isStored(round: $round, membership: $member['membership'], hash: $hash) === true) {
				return $member['entry'];
			}
		}

		return null;
	}//end memberForToken()

	/**
	 * The two links of one member.
	 *
	 * @param array<string, mixed>                                    $round  The round.
	 * @param array{membership: string, userId: string, entry: array} $member The member.
	 *
	 * @return array{membership: string, userId: string, inAppLink: string, portalLink: string} The links.
	 */
	private function linkOf(array $round, array $member): array {
		$token = $this->token(roundId: (string)$round['id'], membership: $member['membership'], deadline: (string)$round['votingDeadline']);

		return [
			'membership' => $member['membership'],
			'userId' => $member['userId'],
			'inAppLink' => $this->urls->getAbsoluteURL(sprintf(self::IN_APP_PATH, rawurlencode((string)($round['decision'] ?? '')))),
			'portalLink' => $this->urls->getAbsoluteURL(sprintf(self::PORTAL_PATH, rawurlencode((string)$round['id']), $token)),
		];
	}//end linkOf()

	/**
	 * The electorate entries that can carry a link: a membership and a Nextcloud user.
	 *
	 * A round without an id or a deadline has no links at all.
	 *
	 * @param array<string, mixed> $round The round.
	 *
	 * @return list<array{membership: string, userId: string, entry: array}> The members.
	 */
	private function members(array $round): array {
		if ((string)($round['id'] ?? '') === '' || (string)($round['votingDeadline'] ?? '') === '') {
			return [];
		}

		$members = [];
		foreach ((array)($round['electorate'] ?? []) as $entry) {
			if (is_array($entry) === false) {
				continue;
			}

			$membership = (string)($entry['membership'] ?? '');
			$userId     = (string)($entry['userId'] ?? '');
			if ($membership !== '' && $userId !== '') {
				$members[] = ['membership' => $membership, 'userId' => $userId, 'entry' => $entry];
			}
		}

		return $members;
	}//end members()

	/**
	 * Whether the round keeps a link with this hash for this membership.
	 *
	 * @param array<string, mixed> $round      The round.
	 * @param string               $membership The membership id.
	 * @param string               $hash       The token's hash.
	 *
	 * @return bool True when the stored link list has it.
	 */
	private function isStored(array $round, string $membership, string $hash): bool {
		foreach ((array)($round['answerLinks'] ?? []) as $link) {
			if (is_array($link) === true
				&& (string)($link['membership'] ?? '') === $membership
				&& hash_equals((string)($link['tokenHash'] ?? ''), $hash) === true
			) {
				return true;
			}
		}

		return false;
	}//end isStored()

	/**
	 * Whether the round's deadline is still ahead.
	 *
	 * @param array<string, mixed> $round The round.
	 *
	 * @return bool False when the deadline passed or cannot be read.
	 */
	private function beforeDeadline(array $round): bool {
		try {
			$deadline = new DateTimeImmutable((string)($round['votingDeadline'] ?? ''));
		} catch (Exception) {
			return false;
		}

		return $this->time->getTime() < $deadline->getTimestamp();
	}//end beforeDeadline()
}//end class
