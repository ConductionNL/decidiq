<?php

/**
 * Unit tests for VotingRoundGuard: the configured chair group, and an
 * amendment round's meeting found through its parent motion.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/motion-amendment/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\VotingRoundGuard;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use OCA\Decidiq\Service\VotingRoundSubjectResolver;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Global chair authority follows the configured group; an amendment round
 * belongs to the meeting of the motion it amends.
 *
 * @covers \OCA\Decidiq\Service\VotingRoundGuard
 */
#[UsesClass(VotingRoundSubjectResolver::class)]
class VotingRoundGuardCoverageTest extends TestCase {

	private IGroupManager&MockObject $groups;

	private IAppConfig&MockObject $appConfig;

	/**
	 * Decision and round payloads by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $objects = [];

	/**
	 * The guard with the user 'jan' signed in.
	 *
	 * @return VotingRoundGuard
	 */
	private function guard(): VotingRoundGuard {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->groups    ??= $this->createMock(originalClassName: IGroupManager::class);
		$this->appConfig ??= $this->createMock(originalClassName: IAppConfig::class);

		$objects       = &$this->objects;
		$objectService = new class ($objects) {
			/**
			 * @param array<string, array<string, mixed>> $objects The payloads
			 */
			public function __construct(private array &$objects) {
			}

			/**
			 * @param mixed $id      The id
			 * @param mixed $options The options
			 *
			 * @return \JsonSerializable|null
			 */
			public function find(mixed $id, mixed $options=null): ?\JsonSerializable {
				if (isset($this->objects[(string)$id]) === false) {
					return null;
				}

				$data = $this->objects[(string)$id];
				return new class ($data) implements \JsonSerializable {
					/**
					 * @param array<string, mixed> $data The payload
					 */
					public function __construct(private array $data) {
					}

					/**
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return $this->data;
					}
				};
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new VotingRoundGuard(
			userSession: $session,
			groupManager: $this->groups,
			appConfig: $this->appConfig,
			participantResolver: $this->createMock(originalClassName: ParticipantResolver::class),
			container: $container,
		);
	}//end guard()

	/**
	 * With a chair group configured, membership of that group decides, not admin.
	 *
	 * @return void
	 */
	public function testAConfiguredChairGroupDecides(): void {
		$this->groups    = $this->createMock(originalClassName: IGroupManager::class);
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->appConfig->method('getValueString')->with('decidiq', 'chair_group', '')->willReturn('voorzitters');
		$this->groups->method('isInGroup')->with('jan', 'voorzitters')->willReturnOnConsecutiveCalls(true, false);
		$this->groups->expects($this->never())->method('isAdmin');

		$guard = $this->guard();

		self::assertNull(actual: $guard->requireChairOrSecretary());
		$refusal = $guard->requireChairOrSecretary();
		self::assertSame(expected: 403, actual: $refusal->getStatus());
		self::assertSame(expected: ['message' => 'Chair or secretary role required'], actual: $refusal->getData());
	}//end testAConfiguredChairGroupDecides()

	/**
	 * An unknown round has no meeting.
	 *
	 * @return void
	 */
	public function testAnUnknownRoundHasNoMeeting(): void {
		self::assertNull(actual: $this->guard()->resolveMeetingIdFromVotingRound(votingRoundId: 'round-x'));
	}//end testAnUnknownRoundHasNoMeeting()

	/**
	 * An amendment naming its motion by id string, or as a relation object,
	 * resolves to that motion's meeting.
	 *
	 * @return void
	 */
	public function testAnAmendmentRoundResolvesThroughTheMotionItAmends(): void {
		$this->objects = [
			'motion-1'  => ['decisionType' => 'motion', 'meeting' => 'meeting-1'],
			'am-string' => ['decisionType' => 'amendment', 'amends' => 'motion-1'],
			'am-object' => ['decisionType' => 'amendment', 'amends' => ['uuid' => 'motion-1']],
			'am-none'   => ['decisionType' => 'amendment', 'amends' => [], 'relations' => [['schema' => 'motion', 'id' => 'motion-1']]],
			'round-1'   => ['relations' => [['schema' => 'amendment', 'id' => 'am-string']]],
			'round-2'   => ['relations' => [['schema' => 'amendment', 'id' => 'am-object']]],
			'round-3'   => ['relations' => [['schema' => 'amendment', 'id' => 'am-none']]],
			'round-4'   => ['relations' => [['schema' => 'amendment']]],
		];
		$guard = $this->guard();

		self::assertSame(expected: 'meeting-1', actual: $guard->resolveMeetingIdFromVotingRound(votingRoundId: 'round-1'));
		self::assertSame(expected: 'meeting-1', actual: $guard->resolveMeetingIdFromVotingRound(votingRoundId: 'round-2'));
		self::assertSame(expected: 'meeting-1', actual: $guard->resolveMeetingIdFromVotingRound(votingRoundId: 'round-3'));
		self::assertNull(actual: $guard->resolveMeetingIdFromVotingRound(votingRoundId: 'round-4'));
	}//end testAnAmendmentRoundResolvesThroughTheMotionItAmends()

	/**
	 * A stored round whose subject relations OpenRegister did not keep still
	 * resolves to the meeting it was opened in; the subject chain wins when it
	 * resolves.
	 *
	 * @return void
	 */
	public function testAStoredRoundWithoutRelationsResolvesToItsOwnMeeting(): void {
		$this->objects = [
			'motion-1' => ['decisionType' => 'motion', 'meeting' => 'meeting-1'],
			'round-a'  => ['meeting' => 'meeting-2'],
			'round-b'  => ['meeting' => ['id' => 'meeting-3']],
			'round-c'  => ['meeting' => 'meeting-9', 'relations' => [['schema' => 'motion', 'id' => 'motion-1']]],
			'round-d'  => ['meeting' => ''],
		];
		$guard = $this->guard();

		self::assertSame(expected: 'meeting-2', actual: $guard->resolveMeetingIdFromVotingRound(votingRoundId: 'round-a'));
		self::assertSame(expected: 'meeting-3', actual: $guard->resolveMeetingIdFromVotingRound(votingRoundId: 'round-b'));
		self::assertSame(expected: 'meeting-1', actual: $guard->resolveMeetingIdFromVotingRound(votingRoundId: 'round-c'));
		self::assertNull(actual: $guard->resolveMeetingIdFromVotingRound(votingRoundId: 'round-d'));
	}//end testAStoredRoundWithoutRelationsResolvesToItsOwnMeeting()

	/**
	 * Only a motion or amendment subject is checked against the meeting, whatever else the request names.
	 *
	 * @return void
	 */
	public function testASubjectTypeOutsideMotionAndAmendmentIsNotChecked(): void {
		$this->objects = [
			'motion-1' => ['decisionType' => 'motion', 'meeting' => 'meeting-other'],
		];
		$guard = $this->guard();
		$params = ['meetingId' => 'meeting-1', 'motionId' => 'motion-1'];

		self::assertNull(actual: $guard->requireSubjectInMeeting(params: $params + ['subjectType' => 'agenda']));
		self::assertNull(actual: $guard->requireSubjectInMeeting(params: ['meetingId' => '', 'motionId' => 'motion-1']));
		self::assertNull(actual: $guard->requireSubjectInMeeting(params: ['meetingId' => 'meeting-1', 'motionId' => '']));
		self::assertNotNull(actual: $guard->requireSubjectInMeeting(params: $params));
	}//end testASubjectTypeOutsideMotionAndAmendmentIsNotChecked()

	/**
	 * A revote of a round on another subject is refused; a revote of a round on
	 * this subject, an unknown round and a plain open pass.
	 *
	 * @return void
	 */
	public function testARevoteOfARoundOnAnotherSubjectIsRefused(): void {
		$this->objects = [
			'motion-1'    => ['decisionType' => 'motion', 'meeting' => 'meeting-1'],
			'round-same'  => ['relations' => [['schema' => 'motion', 'id' => 'motion-1']]],
			'round-other' => ['relations' => [['schema' => 'motion', 'id' => 'motion-2']]],
		];
		$guard = $this->guard();
		$open  = ['meetingId' => 'meeting-1', 'motionId' => 'motion-1', 'subjectType' => 'motion'];

		self::assertNull(actual: $guard->requireSubjectInMeeting(params: $open));
		self::assertNull(actual: $guard->requireSubjectInMeeting(params: $open + ['revoteOfRound' => '']));
		self::assertNull(actual: $guard->requireSubjectInMeeting(params: $open + ['revoteOfRound' => 'round-same']));
		self::assertNull(actual: $guard->requireSubjectInMeeting(params: $open + ['revoteOfRound' => 'round-gone']));

		$refusal = $guard->requireSubjectInMeeting(params: $open + ['revoteOfRound' => 'round-other']);
		self::assertSame(expected: 403, actual: $refusal->getStatus());
		self::assertSame(expected: ['message' => 'The revoted round is not a round on this motion'], actual: $refusal->getData());
	}//end testARevoteOfARoundOnAnotherSubjectIsRefused()
}//end class
