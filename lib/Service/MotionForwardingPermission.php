<?php

/**
 * Motion Forwarding Permission
 *
 * Decides whether a user may forward a motion: their role in the motion's
 * own governance body against the "Doorzending" setting.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\MotionServiceInterface;
use OCA\Decidiq\Kernel\Contracts\ParticipantResolverInterface;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * Whether a user may forward a motion.
 *
 * The role is read in the governance body of the motion's meeting. A motion
 * without a meeting falls back to the global chair authority (the chair_group,
 * or a system administrator when none is set), as every other motion guard
 * does. A setting that grants nobody refuses everyone (fail closed).
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
 */
class MotionForwardingPermission {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                   $appConfig           Holds the Doorzending setting and the chair group.
	 * @param IGroupManager                $groupManager        Answers the global chair fallback.
	 * @param ParticipantResolverInterface $participantResolver Reads roles in a meeting's body.
	 * @param MotionServiceInterface       $motionService       Finds a motion's meeting.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IGroupManager $groupManager,
		private readonly ParticipantResolverInterface $participantResolver,
		private readonly MotionServiceInterface $motionService,
	) {
	}//end __construct()

	/**
	 * Whether the user may forward the motion.
	 *
	 * @param string $motionId The motion's id.
	 * @param string $uid      The user's Nextcloud id.
	 *
	 * @return bool True when the user's role in the motion's body is one the setting allows.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
	 */
	public function mayForward(string $motionId, string $uid): bool {
		$roles = (new MotionForwardingRoles())->parse(
			raw: $this->appConfig->getValueString(AppIdentity::APP_ID, MotionForwardingRoles::CONFIG_KEY, '')
		);
		$meetingId = $this->motionService->resolveMeetingId(motionId: $motionId);
		if ($roles === [] || $meetingId === null) {
			return ($roles !== [] && $this->hasGlobalChairAuthority(uid: $uid));
		}

		return $this->participantResolver->hasRole(meetingId: $meetingId, nextcloudUid: $uid, roles: $roles);

	}//end mayForward()

	/**
	 * The fallback for a motion without a meeting: the chair_group, or a system
	 * administrator when no chair group is set.
	 *
	 * @param string $uid The user's Nextcloud id.
	 *
	 * @return bool True when the user holds global chair authority.
	 */
	private function hasGlobalChairAuthority(string $uid): bool {
		$chairGroup = $this->appConfig->getValueString(AppIdentity::APP_ID, 'chair_group', '');

		return match ($chairGroup) {
			''      => $this->groupManager->isAdmin($uid),
			default => $this->groupManager->isInGroup($uid, $chairGroup),
		};

	}//end hasGlobalChairAuthority()
}//end class
