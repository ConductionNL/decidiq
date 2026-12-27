<?php

/**
 * Tests for the role check on forwarding a motion (motion-forwarding-controls REQ-MFC-003).
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\MotionController;
use OCA\Decidiq\Service\MotionService;
use OCA\Decidiq\Service\MotionStages;
use OCA\Decidiq\Service\ParticipantResolver;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * POST /api/motions/{id}/forward checks the caller's role in the motion's own
 * governance body against the "Doorzending" setting.
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
 */
#[CoversClass(MotionController::class)]
class MotionForwardingRoleCheckTest extends TestCase {

	/**
	 * Motion service double.
	 *
	 * @var MotionService&MockObject
	 */
	private MotionService $motionService;

	/**
	 * Group manager double.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager $groupManager;

	/**
	 * The stored app config values, by key.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The roles of each user in the motion's governance body.
	 *
	 * @var array<string, string>
	 */
	private array $bodyRoles = ['noor' => 'chair', 'sanne' => 'secretary', 'tom' => 'member'];

	/**
	 * Build the controller for a signed-in user, the motion 'm-1' in meeting 'meet-1'.
	 *
	 * @param string|null $uid The signed-in user, or null for none.
	 *
	 * @return MotionController
	 */
	private function controller(?string $uid): MotionController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['targetBodyId' => 'body-2', 'justification' => 'Ter behandeling in commissie']);

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default): string => ($this->config[$key] ?? $default)
		);

		$this->motionService->method('resolveMeetingId')->willReturnCallback(
			static fn (string $motionId): ?string => ($motionId === 'm-1') ? 'meet-1' : null
		);

		$resolver = $this->createMock(ParticipantResolver::class);
		$resolver->method('hasRole')->willReturnCallback(
			fn (string $meetingId, string $nextcloudUid, array $roles): bool => $meetingId === 'meet-1'
				&& in_array(($this->bodyRoles[$nextcloudUid] ?? null), $roles, true)
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new MotionController(
			request: $request,
			motionService: $this->motionService,
			userSession: $session,
			groupManager: $this->groupManager,
			appConfig: $appConfig,
			participantResolver: $resolver,
			motionStages: $this->createMock(MotionStages::class),
			l10n: $l10n,
		);

	}//end controller()

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->motionService = $this->createMock(MotionService::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

	}//end setUp()

	/**
	 * Scenario: Member attempts to forward when only chair/secretary allowed.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-member-attempts-to-forward-when-only-chairsecretary-allowed
	 *
	 * @return void
	 */
	public function testMemberIsRefusedWhenOnlyChairAndSecretaryMay(): void {
		$this->config['motion_forwarding_roles'] = '["chair", "secretary"]';
		$this->motionService->expects($this->never())->method('forwardMotion');

		$response = $this->controller('tom')->forward('m-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(['message' => 'Access denied'], $response->getData());

	}//end testMemberIsRefusedWhenOnlyChairAndSecretaryMay()

	/**
	 * Scenario: Chair successfully forwards a motion, answered with 201 Created.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-chair-successfully-forwards-a-motion
	 *
	 * @return void
	 */
	public function testChairForwardsWith201(): void {
		$this->config['motion_forwarding_roles'] = '["chair", "secretary"]';
		$forwarded = ['id' => 'm-2', 'title' => 'Motie Woonvisie'];
		$this->motionService->expects($this->once())
			->method('forwardMotion')
			->with(motionId: 'm-1', targetBodyId: 'body-2', actorId: 'noor', justification: 'Ter behandeling in commissie')
			->willReturn($forwarded);

		$response = $this->controller('noor')->forward('m-1');

		self::assertSame(Http::STATUS_CREATED, $response->getStatus());
		self::assertSame($forwarded, $response->getData());

	}//end testChairForwardsWith201()

	/**
	 * With the setting unset, chair and secretary may forward and a member may not.
	 *
	 * @return void
	 */
	public function testUnsetSettingAllowsChairAndSecretaryOnly(): void {
		$this->motionService->method('forwardMotion')->willReturn(['id' => 'm-2']);

		self::assertSame(Http::STATUS_CREATED, $this->controller('sanne')->forward('m-1')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller('tom')->forward('m-1')->getStatus());

	}//end testUnsetSettingAllowsChairAndSecretaryOnly()

	/**
	 * Scenario: Admin permits all members to forward motions.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-admin-permits-all-members-to-forward-motions
	 *
	 * @return void
	 */
	public function testMemberMayForwardWhenMembersAreAllowed(): void {
		$this->config['motion_forwarding_roles'] = '["chair", "secretary", "member"]';
		$this->motionService->expects($this->once())->method('forwardMotion')->willReturn(['id' => 'm-2']);

		self::assertSame(Http::STATUS_CREATED, $this->controller('tom')->forward('m-1')->getStatus());

	}//end testMemberMayForwardWhenMembersAreAllowed()

	/**
	 * A chair is refused when the setting allows only members: the role list is read, not assumed.
	 *
	 * @return void
	 */
	public function testChairIsRefusedWhenOnlyMembersMay(): void {
		$this->config['motion_forwarding_roles'] = '["member"]';
		$this->motionService->expects($this->never())->method('forwardMotion');

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller('noor')->forward('m-1')->getStatus());

	}//end testChairIsRefusedWhenOnlyMembersMay()

	/**
	 * A setting that is not a list of known roles grants nobody, not even an admin.
	 *
	 * @return void
	 */
	public function testMalformedSettingRefusesEveryone(): void {
		$this->config['motion_forwarding_roles'] = '{"chair": true}';
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->motionService->expects($this->never())->method('forwardMotion');

		$response = $this->controller('noor')->forward('m-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(['message' => 'Access denied'], $response->getData());

	}//end testMalformedSettingRefusesEveryone()

	/**
	 * Someone not signed in gets 401, whatever the setting.
	 *
	 * @return void
	 */
	public function testSignedOutIs401(): void {
		$this->config['motion_forwarding_roles'] = '[]';
		$this->motionService->expects($this->never())->method('forwardMotion');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(null)->forward('m-1')->getStatus());

	}//end testSignedOutIs401()

	/**
	 * A user with no role in the motion's body is refused, even as chair elsewhere.
	 *
	 * @return void
	 */
	public function testOutsiderIsRefused(): void {
		$this->motionService->expects($this->never())->method('forwardMotion');

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller('fatima')->forward('m-1')->getStatus());

	}//end testOutsiderIsRefused()
}//end class
