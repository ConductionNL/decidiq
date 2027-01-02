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
	public const PORTAL_PATH = '/apps/portaliq/site/written-answer/%s/%s';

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
	 * @param array<string, mixed> $round      The round, with its id and deadline as stored (ISO 8601).
	 * @param string               $membership The member's membership id.
	 *
	 * @return string The token, 64 hex characters.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public function token(array $round, string $membership): string {
		$subject = self::PURPOSE . ':' . (string)($round['id'] ?? '') . ':' . $membership . ':' . (string)($round['votingDeadline'] ?? '');

		return hash_hmac('sha256', $subject, $this->secret->value());
	}//end token()

	/**
	 * The hash under which a token is kept on the round.
	 *
	 * @param string $token The token.
	 *
	 * @return string The SHA-256 hash of the token.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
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
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public function storedLinks(array $round): array {
		$stored = [];
		foreach ($this->members(round: $round) as $member) {
			$stored[] = [
				'membership' => $member['membership'],
				'userId' => $member['userId'],
				'tokenHash' => self::hashOf(token: $this->token(round: $round, membership: $member['membership'])),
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
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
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
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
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
	 * The member a portal token was issued to, when it may answer this round now.
	 *
	 * Null when the token has the wrong shape, matches no stored link, or the
	 * deadline has passed. Whether the round is still open is the answer service's
	 * check.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param string               $token The token from the portal link.
	 *
	 * @return array<string, mixed>|null The electorate entry of the member, or null.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public function memberForToken(array $round, string $token): ?array {
		if ($this->beforeDeadline(round: $round) === false) {
			return null;
		}

		return $this->memberForReading(round: $round, token: $token);
	}//end memberForToken()

	/**
	 * The member a portal token was issued to, for reading the round.
	 *
	 * Unlike an answer, reading still works after the deadline, so a member can see
	 * the result through the same link. Null when the token has the wrong shape or
	 * matches no stored link.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param string               $token The token from the portal link.
	 *
	 * @return array<string, mixed>|null The electorate entry of the member, or null.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public function memberForReading(array $round, string $token): ?array {
		if (preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
			return null;
		}

		return $this->memberOfToken(round: $round, token: $token);
	}//end memberForReading()

	/**
	 * The member whose derived token and stored hash both match the token, compared in constant time.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param string               $token A well-formed token.
	 *
	 * @return array<string, mixed>|null The electorate entry of the member, or null.
	 */
	private function memberOfToken(array $round, string $token): ?array {
		$stored = self::storedHashes(round: $round);
		$hash   = self::hashOf(token: $token);
		foreach ($this->members(round: $round) as $member) {
			$expected = $this->token(round: $round, membership: $member['membership']);
			if (hash_equals($expected, $token) === true && hash_equals(($stored[$member['membership']] ?? ''), $hash) === true) {
				return $member['entry'];
			}
		}

		return null;
	}//end memberOfToken()

	/**
	 * The two links of one member.
	 *
	 * @param array<string, mixed>                                    $round  The round.
	 * @param array{membership: string, userId: string, entry: array} $member The member.
	 *
	 * @return array{membership: string, userId: string, inAppLink: string, portalLink: string} The links.
	 */
	private function linkOf(array $round, array $member): array {
		$token = $this->token(round: $round, membership: $member['membership']);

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

		$members = array_map(self::linkableMember(...), (array)($round['electorate'] ?? []));

		return array_values(array_filter($members, static fn (?array $member): bool => $member !== null));
	}//end members()

	/**
	 * One electorate entry as a linkable member, or null without a membership or a Nextcloud user.
	 *
	 * @param mixed $entry The electorate entry.
	 *
	 * @return array{membership: string, userId: string, entry: array}|null The member, or null.
	 */
	private static function linkableMember(mixed $entry): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$membership = (string)($entry['membership'] ?? '');
		$userId     = (string)($entry['userId'] ?? '');
		if ($membership === '' || $userId === '') {
			return null;
		}

		return ['membership' => $membership, 'userId' => $userId, 'entry' => $entry];
	}//end linkableMember()

	/**
	 * The stored token hash per membership.
	 *
	 * @param array<string, mixed> $round The round.
	 *
	 * @return array<string, string> The hash by membership id.
	 */
	private static function storedHashes(array $round): array {
		$hashes = [];
		foreach ((array)($round['answerLinks'] ?? []) as $link) {
			if (is_array($link) === true && (string)($link['membership'] ?? '') !== '') {
				$hashes[(string)$link['membership']] = (string)($link['tokenHash'] ?? '');
			}
		}

		return $hashes;
	}//end storedHashes()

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
