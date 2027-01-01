<?php

/**
 * One portal request through a member's personal answer link (REQ-WRS-008).
 *
 * Carries the round id and token from the link and the Nextcloud account the
 * portal session is linked to, so the portal service takes one value instead of
 * three loose strings.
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

/**
 * The link a member followed on the portal, and who is signed in.
 *
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */
final class WrittenRoundPortalLink {

	/**
	 * Constructor.
	 *
	 * @param string      $roundId         The round id from the link.
	 * @param string      $token           The token from the link.
	 * @param string|null $nextcloudUserId The Nextcloud account the portal session is linked to, or null.
	 */
	public function __construct(
		public readonly string $roundId,
		public readonly string $token,
		public readonly ?string $nextcloudUserId,
	) {
	}//end __construct()

	/**
	 * Whether the portal session is linked to a Nextcloud account at all.
	 *
	 * @return bool True when there is a non-empty linked account.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public function hasAccount(): bool {
		return ($this->nextcloudUserId ?? '') !== '';
	}//end hasAccount()

	/**
	 * Whether the given member entry belongs to the signed-in account.
	 *
	 * @param array<string, mixed>|null $member The member a token was issued to, or null.
	 *
	 * @return bool True when the member is the signed-in account.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public function isSignedIn(?array $member): bool {
		return $member !== null && $this->hasAccount() === true && (string)($member['userId'] ?? '') === $this->nextcloudUserId;
	}//end isSignedIn()
}//end class
