<?php

/**
 * Who may run the access and delivery steps of a member onboarding or offboarding.
 *
 * @category Service
 * @package  OCA\Decidiq\Service\Pathway
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service\Pathway;

use OCA\Decidiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Decidiq\Service\BodyRosterReader;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Granting and revoking a member's groups and delivering files into their
 * account are secretariat work. A user may do it for a body when they are a
 * Nextcloud administrator, hold the secretariat role (its own group or a
 * group an administrator mapped to it), or are the secretary of that body on
 * its roster. Everyone else is refused, and so is anyone when the body is
 * unknown or the roster cannot be read.
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 */
class PathwayStaffGuard {

	/**
	 * The secretariat role's own group.
	 *
	 * @var string
	 */
	public const SECRETARIAT_GROUP = 'decidiq-secretariat';

	/**
	 * Reads and completes the checklist steps on a pathway record.
	 *
	 * @var PathwaySteps
	 */
	private readonly PathwaySteps $pathwaySteps;

	/**
	 * Constructor.
	 *
	 * @param IGroupManager            $groupManager The Nextcloud group manager.
	 * @param SettingsServiceInterface $settings     The app settings (role to group mapping).
	 * @param RegisterObjectStore      $store        The register's objects.
	 * @param LoggerInterface          $logger       The logger.
	 * @param BodyRosterReader|null    $roster       Reads the body's memberships; without it only participant rows are read.
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly SettingsServiceInterface $settings,
		private readonly RegisterObjectStore $store,
		private readonly LoggerInterface $logger,
		private readonly ?BodyRosterReader $roster=null,
	) {
		$this->pathwaySteps = new PathwaySteps();
	}//end __construct()

	/**
	 * Whether the user may run the pathway steps of a body.
	 *
	 * @param string $userId The Nextcloud uid.
	 * @param string $bodyId The governance body uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
	 */
	public function mayManage(string $userId, string $bodyId): bool {
		if ($userId === '') {
			return false;
		}

		if ($this->groupManager->isAdmin($userId) === true) {
			return true;
		}

		if ($bodyId === '') {
			return false;
		}

		if ($this->inSecretariatGroup(userId: $userId) === true) {
			return true;
		}

		return $this->isSecretaryOf(userId: $userId, bodyId: $bodyId);
	}//end mayManage()

	/**
	 * Whether the user is the body's secretary: through an active membership
	 * (REQ-GBD-014), or a participant row the repair step could not move.
	 *
	 * @param string $userId The Nextcloud uid.
	 * @param string $bodyId The governance body uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	private function isSecretaryOf(string $userId, string $bodyId): bool {
		return $this->isSecretaryMember(userId: $userId, bodyId: $bodyId) === true
			|| $this->isBodySecretary(userId: $userId, bodyId: $bodyId) === true;
	}//end isSecretaryOf()

	/**
	 * Whether the user belongs to one of the secretariat groups.
	 *
	 * @param string $userId The Nextcloud uid.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
	 */
	private function inSecretariatGroup(string $userId): bool {
		foreach ($this->secretariatGroups() as $group) {
			if ($this->groupManager->isInGroup($userId, $group) === true) {
				return true;
			}
		}

		return false;
	}//end inSecretariatGroup()

	/**
	 * The secretariat role's own group plus the groups mapped to it.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
	 */
	private function secretariatGroups(): array {
		$mapped = ($this->settings->roleGroupMapping()['secretariat'] ?? []);
		return array_values(array_unique(array_merge([self::SECRETARIAT_GROUP], $mapped)));
	}//end secretariatGroups()

	/**
	 * Whether the user is a secretary on the body's participant rows, for a row
	 * the repair step could not move to a membership. Fails closed when the
	 * roster cannot be read.
	 *
	 * @param string $userId The Nextcloud uid.
	 * @param string $bodyId The governance body uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
	 */
	private function isBodySecretary(string $userId, string $bodyId): bool {
		try {
			$rows = $this->store->findAll(
				schema: 'participant',
				filters: ['governanceBody' => $bodyId, 'role' => 'secretary', 'nextcloudUserId' => $userId]
			);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: could not read the roster to authorise a member pathway step', ['exception' => $e]);
			return false;
		}

		foreach ($rows as $row) {
			if ($this->isSecretaryRow(row: $row, userId: $userId, bodyId: $bodyId) === true) {
				return true;
			}
		}

		return false;
	}//end isBodySecretary()

	/**
	 * Whether a roster row makes the user secretary of the body.
	 *
	 * @param array<string, mixed> $row    The participant row.
	 * @param string               $userId The Nextcloud uid.
	 * @param string               $bodyId The governance body uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
	 */
	private function isSecretaryRow(array $row, string $userId, string $bodyId): bool {
		if (($row['nextcloudUserId'] ?? null) !== $userId || ($row['role'] ?? null) !== 'secretary') {
			return false;
		}

		return $this->pathwaySteps->relationId(value: ($row['governanceBody'] ?? null)) === $bodyId;
	}//end isSecretaryRow()

	/**
	 * Whether the user holds an active secretary membership of the body. Fails closed
	 * when the memberships cannot be read.
	 *
	 * @param string $userId The Nextcloud uid.
	 * @param string $bodyId The governance body uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	private function isSecretaryMember(string $userId, string $bodyId): bool {
		if ($this->roster === null) {
			return false;
		}

		try {
			$holders = $this->roster->memberRoles(bodyId: $bodyId, roles: ['secretary']);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: could not read the memberships to authorise a member pathway step', ['exception' => $e]);
			return false;
		}

		return in_array($userId, array_column($holders, 'uid'), true);
	}//end isSecretaryMember()
}//end class
