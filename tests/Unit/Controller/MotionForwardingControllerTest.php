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

use OCA\Decidiq\Controller\MotionForwardingController;
use OCA\Decidiq\Service\MotionForwardingPermission;
use OCA\Decidiq\Service\MotionForwardingRoles;
use OCA\Decidiq\Service\MotionService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * POST /api/motions/{id}/forward checks the caller's role in the motion's own
 * governance body against the "Doorzending" setting.
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
 */
#[CoversClass(MotionForwardingController::class)]
#[CoversClass(MotionForwardingPermission::class)]
#[UsesClass(MotionForwardingRoles::class)]
class MotionForwardingControllerTest extends TestCase {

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
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return MotionForwardingController
	 */
	private function controller(?string $uid, array $params = ['targetBodyId' => 'body-2', 'justification' => 'Ter behandeling in commissie']): MotionForwardingController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);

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

		$permission = new MotionForwardingPermission(
			appConfig: $appConfig,
			groupManager: $this->groupManager,
			participantResolver: $resolver,
			motionService: $this->motionService,
		);

		return new MotionForwardingController(
			request: $request,
			motionService: $this->motionService,
			userSession: $session,
			permission: $permission,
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

	/**
	 * The forwarding panel: a chair may forward and sees the targets.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-admin-restricts-motion-forwarding-to-chair-and-secretary
	 *
	 * @return void
	 */
	public function testPanelOffersTheActionAndTargetsToAChair(): void {
		$this->motionService->method('forwardingOverview')->with(motionId: 'm-1')->willReturn(self::overview());

		$response = $this->controller('noor')->forwarding('m-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(
			[
				'canForward'    => true,
				'forwardedTo'   => self::overview()['forwardedTo'],
				'forwardedFrom' => null,
				'targets'       => [['id' => 'body-2', 'name' => 'Commissie Wonen']],
			],
			$response->getData()
		);

	}//end testPanelOffersTheActionAndTargetsToAChair()

	/**
	 * The forwarding panel hides the action, and the targets, from a member
	 * when only chair and secretary may forward; the lineage still shows.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-admin-restricts-motion-forwarding-to-chair-and-secretary
	 *
	 * @return void
	 */
	public function testPanelHidesTheActionFromAMember(): void {
		$this->config['motion_forwarding_roles'] = '["chair","secretary"]';
		$this->motionService->method('forwardingOverview')->willReturn(self::overview());

		$data = $this->controller('tom')->forwarding('m-1')->getData();

		self::assertFalse($data['canForward']);
		self::assertSame([], $data['targets']);
		self::assertSame(self::overview()['forwardedTo'], $data['forwardedTo']);

	}//end testPanelHidesTheActionFromAMember()

	/**
	 * Scenario: Admin permits all members to forward motions: the action shows to a member.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-admin-permits-all-members-to-forward-motions
	 *
	 * @return void
	 */
	public function testPanelOffersTheActionToAMemberWhenMembersMay(): void {
		$this->config['motion_forwarding_roles'] = '["chair","secretary","member"]';
		$this->motionService->method('forwardingOverview')->willReturn(self::overview());

		self::assertTrue($this->controller('tom')->forwarding('m-1')->getData()['canForward']);

	}//end testPanelOffersTheActionToAMemberWhenMembersMay()

	/**
	 * A motion the caller cannot read is 404; someone signed out is 401.
	 *
	 * @return void
	 */
	public function testPanelRefusesUnknownMotionsAndSignedOutCallers(): void {
		$this->motionService->method('forwardingOverview')->willThrowException(new \RuntimeException('Motion not found.'));

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller('noor')->forwarding('m-9')->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(null)->forwarding('m-1')->getStatus());

	}//end testPanelRefusesUnknownMotionsAndSignedOutCallers()

	/**
	 * A refused read (an exception that is not a RuntimeException) is 404 with the same message, never a 500.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
	 *
	 * @return void
	 */
	public function testPanelAnswersNotFoundWhenTheReadIsRefused(): void {
		$this->motionService->method('forwardingOverview')->willThrowException(new \LogicException('Not allowed to read this object.'));

		$response = $this->controller('noor')->forwarding('m-9');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame('Motion not found.', $response->getData()['message']);

	}//end testPanelAnswersNotFoundWhenTheReadIsRefused()

	/**
	 * A lineage answer as MotionService gives it.
	 *
	 * @return array<string, mixed>
	 */
	private static function overview(): array {
		return [
			'forwardedTo'   => [['bodyId' => 'body-2', 'bodyName' => 'Commissie Wonen', 'motionId' => 'm-2', 'forwardedAt' => '2026-12-01T10:00:00+00:00']],
			'forwardedFrom' => null,
			'bodyId'        => 'body-1',
			'targets'       => [['id' => 'body-2', 'name' => 'Commissie Wonen']],
		];

	}//end overview()

	/**
	 * A motion without a meeting falls back to the global chair authority.
	 *
	 * @return void
	 */
	public function testMotionWithoutMeetingFallsBackToTheChairGroup(): void {
		$this->config['chair_group'] = 'griffie';
		$this->groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => $uid === 'sanne' && $group === 'griffie'
		);
		$this->motionService->method('forwardMotion')->willReturn(['id' => 'm-3']);

		self::assertSame(Http::STATUS_CREATED, $this->controller('sanne')->forward('m-loose')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller('noor')->forward('m-loose')->getStatus());

	}//end testMotionWithoutMeetingFallsBackToTheChairGroup()

	/**
	 * Without a chair group, a motion without a meeting may be forwarded by an administrator only.
	 *
	 * @return void
	 */
	public function testMotionWithoutMeetingAndChairGroupNeedsAnAdmin(): void {
		$this->groupManager->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$this->motionService->method('forwardMotion')->willReturn(['id' => 'm-3']);

		self::assertSame(Http::STATUS_CREATED, $this->controller('admin')->forward('m-loose')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller('noor')->forward('m-loose')->getStatus());

	}//end testMotionWithoutMeetingAndChairGroupNeedsAnAdmin()

	/**
	 * A forward without a target body or a reason is 400 and nothing is forwarded.
	 *
	 * @return void
	 */
	public function testMissingFieldsAre400(): void {
		$this->motionService->expects($this->never())->method('forwardMotion');

		$response = $this->controller('noor', ['targetBodyId' => 'body-2'])->forward('m-1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['message' => 'targetBodyId, justification, and authentication required'], $response->getData());

	}//end testMissingFieldsAre400()

	/**
	 * A refusal from the service (such as an unknown motion) is 400 with its message.
	 *
	 * @return void
	 */
	public function testServiceRefusalIs400(): void {
		$this->motionService->method('forwardMotion')->willThrowException(new \RuntimeException('Motion not found.'));

		$response = $this->controller('noor')->forward('m-1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['message' => 'Motion not found.'], $response->getData());

	}//end testServiceRefusalIs400()

	/**
	 * Both actions are open to every signed-in user; the role check is the method's own.
	 *
	 * @return void
	 */
	public function testActionsCarryNoAdminRequired(): void {
		foreach (['forward', 'forwarding'] as $name) {
			$method = new \ReflectionMethod(MotionForwardingController::class, $name);
			self::assertNotEmpty($method->getAttributes(\OCP\AppFramework\Http\Attribute\NoAdminRequired::class), $name);
		}

	}//end testActionsCarryNoAdminRequired()
}//end class
