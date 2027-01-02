<?php

/**
 * Unit tests for the participation counts of a voting round and the manual reminder.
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
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\VotingReminderAudience;
use OCA\Decidiq\Service\VotingRoundParticipation;
use OCA\Decidiq\Service\VotingRoundResults;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IConfig;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Invited and voted counts, and the reminder that reaches only the members who have not voted.
 */
#[CoversClass(\OCA\Decidiq\Service\VotingRoundParticipation::class)]
class VotingRoundParticipationTest extends TestCase {

	private const ROUND = 'round-1';

	/**
	 * Reads the round and counts its ballots.
	 *
	 * @var VotingRoundResults&MockObject
	 */
	private VotingRoundResults&MockObject $results;

	/**
	 * Resolves members and non-voters.
	 *
	 * @var VotingReminderAudience&MockObject
	 */
	private VotingReminderAudience&MockObject $audience;

	/**
	 * Translation factory double.
	 *
	 * @var IFactory&MockObject
	 */
	private IFactory&MockObject $l10nFactory;

	/**
	 * The languages the factory was asked for, in order.
	 *
	 * @var array<int, string|null>
	 */
	private array $languages = [];

	/**
	 * The notification service double; records who was sent a reminder.
	 *
	 * @var object
	 */
	private object $notifications;

	/**
	 * Service under test.
	 *
	 * @var VotingRoundParticipation
	 */
	private VotingRoundParticipation $service;

	/**
	 * Build the service over doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->results  = $this->createMock(VotingRoundResults::class);
		$this->audience = $this->createMock(VotingReminderAudience::class);

		$this->notifications = new class {

			/**
			 * Users that were sent a notification.
			 *
			 * @var array<int, string>
			 */
			public array $sentTo = [];

			/**
			 * Users whose notification must fail.
			 *
			 * @var array<int, string>
			 */
			public array $failFor = [];

			/**
			 * Titles that were sent, by user.
			 *
			 * @var array<string, string>
			 */
			public array $titles = [];

			/**
			 * Record one notification, or fail for the configured users.
			 *
			 * @param string $userId   Recipient
			 * @param string $title    Title
			 * @param string $message  Message
			 * @param string $deepLink Link
			 *
			 * @return void
			 */
			public function sendNotification(string $userId, string $title, string $message, string $deepLink): void {
				if (in_array($userId, $this->failFor, true) === true) {
					throw new \RuntimeException('down');
				}

				$this->sentTo[]         = $userId;
				$this->titles[$userId] = $title;
			}
		};

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $uid): string => ($uid === 'dutch-member' ? 'nl' : '')
		);

		$this->languages   = [];
		$this->l10nFactory = $this->createMock(IFactory::class);
		$this->l10nFactory->method('get')->willReturnCallback(
			function (string $app, ?string $lang = null): IL10N {
				$this->languages[] = $lang;
				$l10n = $this->createMock(IL10N::class);
				$l10n->method('t')->willReturnCallback(fn (string $text): string => (($lang === 'nl' ? 'NL: ' : '') . $text));

				return $l10n;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				'OpenRegisterNotificationService' => $this->notifications,
				IConfig::class => $config,
				IFactory::class => $this->l10nFactory,
				default => new \stdClass(),
			}
		);

		$this->service = new VotingRoundParticipation(
			results: $this->results,
			audience: $this->audience,
			objectService: $this->createMock(ObjectServiceInterface::class),
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * Thirty members and twelve ballots read as 30 invited and 12 voted.
	 *
	 * @return void
	 */
	public function testDistributionCountsInvitedMembersAndCastBallots(): void {
		$this->results->method('findRound')->willReturn(['id' => self::ROUND]);
		$this->results->method('liveCounts')->willReturn(['votesFor' => 7, 'votesAgainst' => 4, 'votesAbstain' => 1, 'cast' => 12]);
		$this->audience->method('memberUserIds')->willReturn(array_map(static fn (int $n): string => 'user' . $n, range(1, 30)));

		self::assertSame(['invited' => 30, 'voted' => 12], $this->service->distribution(votingRoundId: self::ROUND));
	}//end testDistributionCountsInvitedMembersAndCastBallots()

	/**
	 * The distribution holds the two counts and nothing else: no value and no voter.
	 *
	 * @return void
	 */
	public function testDistributionExposesOnlyTheTwoCounts(): void {
		$this->results->method('findRound')->willReturn(['id' => self::ROUND, 'isSecret' => true]);
		$this->results->method('liveCounts')->willReturn(['votesFor' => 1, 'votesAgainst' => 0, 'votesAbstain' => 0, 'cast' => 1]);
		$this->audience->method('memberUserIds')->willReturn(['alice', 'bob']);

		self::assertSame(['invited', 'voted'], array_keys((array)$this->service->distribution(votingRoundId: self::ROUND)));
	}//end testDistributionExposesOnlyTheTwoCounts()

	/**
	 * A round that does not exist has no distribution and no reminder.
	 *
	 * @return void
	 */
	public function testAnUnknownRoundHasNoDistributionAndNoReminder(): void {
		$this->results->method('findRound')->willReturn(null);
		$this->results->method('liveCounts')->willReturn(null);
		$this->notifications->failFor = [];

		self::assertNull($this->service->distribution(votingRoundId: self::ROUND));
		self::assertNull($this->service->remind(votingRoundId: self::ROUND));
		self::assertSame([], $this->notifications->sentTo);
	}//end testAnUnknownRoundHasNoDistributionAndNoReminder()

	/**
	 * A user is invited when the round's member list holds their id, and an unknown round has no answer.
	 *
	 * @return void
	 */
	public function testIsInvitedReadsTheMemberList(): void {
		$this->results->method('findRound')->willReturnOnConsecutiveCalls(['id' => self::ROUND], ['id' => self::ROUND], null);
		$this->audience->method('memberUserIds')->willReturn(['carol', 'dave']);

		self::assertTrue($this->service->isInvited(votingRoundId: self::ROUND, uid: 'carol'));
		self::assertFalse($this->service->isInvited(votingRoundId: self::ROUND, uid: 'mallory'));
		self::assertNull($this->service->isInvited(votingRoundId: self::ROUND, uid: 'carol'));
	}//end testIsInvitedReadsTheMemberList()

	/**
	 * Only the members who have not voted are reminded, and the count is what went out.
	 *
	 * @return void
	 */
	public function testRemindSendsToTheMembersWhoHaveNotVoted(): void {
		$this->results->method('findRound')->willReturn(['id' => self::ROUND]);
		$this->audience->method('pendingUserIds')->willReturn(['carol', 'dave']);

		self::assertSame(2, $this->service->remind(votingRoundId: self::ROUND));
		self::assertSame(['carol', 'dave'], $this->notifications->sentTo);
	}//end testRemindSendsToTheMembersWhoHaveNotVoted()

	/**
	 * Each member is reminded in the language they have set, and a member with none gets the request language.
	 *
	 * @return void
	 */
	public function testTheReminderIsWrittenInTheMembersOwnLanguage(): void {
		$this->results->method('findRound')->willReturn(['id' => self::ROUND]);
		$this->audience->method('pendingUserIds')->willReturn(['dutch-member', 'carol']);

		self::assertSame(2, $this->service->remind(votingRoundId: self::ROUND));
		self::assertSame(['nl', null], $this->languages);
		self::assertSame('NL: Your vote is still open', $this->notifications->titles['dutch-member']);
		self::assertSame('Your vote is still open', $this->notifications->titles['carol']);
	}//end testTheReminderIsWrittenInTheMembersOwnLanguage()

	/**
	 * A notification that fails is not counted and does not stop the others.
	 *
	 * @return void
	 */
	public function testAFailedNotificationIsNotCountedAndTheRestGoOut(): void {
		$this->results->method('findRound')->willReturn(['id' => self::ROUND]);
		$this->audience->method('pendingUserIds')->willReturn(['carol', 'dave', 'erin']);
		$this->notifications->failFor = ['dave'];

		self::assertSame(2, $this->service->remind(votingRoundId: self::ROUND));
		self::assertSame(['carol', 'erin'], $this->notifications->sentTo);
	}//end testAFailedNotificationIsNotCountedAndTheRestGoOut()

	/**
	 * A closed round is never reminded.
	 *
	 * @return void
	 */
	public function testAClosedRoundSendsNoReminder(): void {
		$this->results->method('findRound')->willReturn(['id' => self::ROUND, 'closedAt' => '2020-01-01T10:00:00Z']);
		$this->audience->expects(self::never())->method('pendingUserIds');

		self::assertSame(0, $this->service->remind(votingRoundId: self::ROUND));
		self::assertSame([], $this->notifications->sentTo);
	}//end testAClosedRoundSendsNoReminder()
}//end class
