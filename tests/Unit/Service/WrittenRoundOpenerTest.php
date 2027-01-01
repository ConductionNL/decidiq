<?php

/**
 * Tests for WrittenRoundOpener.
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec openspec/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Service\GovernanceScopeGuard;
use OCA\Decidiq\Service\NotificationPreferenceService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\VoterTokenSecret;
use OCA\Decidiq\Service\VotingOpenedNotifier;
use OCA\Decidiq\Service\WrittenElectorateResolver;
use OCA\Decidiq\Service\WrittenRoundAnswerLinks;
use OCA\Decidiq\Service\WrittenRoundOpener;
use OCA\Decidiq\Service\WrittenRoundOpenerGuard;
use OCA\Decidiq\Service\WrittenRoundOpeners;
use OCA\Decidiq\Service\WrittenRoundStore;
use OCA\Decidiq\Tests\Unit\Support\WrittenRoundWorld;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Who may put a decision in writing, on which decision, and what the round stores.
 */
#[CoversClass(\OCA\Decidiq\Service\WrittenRoundOpener::class)]
#[UsesClass(\OCA\Decidiq\Service\WrittenRoundStore::class)]
#[UsesClass(\OCA\Decidiq\Service\WrittenElectorateResolver::class)]
#[UsesClass(\OCA\Decidiq\Service\GovernanceScopeGuard::class)]
#[UsesClass(\OCA\Decidiq\Service\WrittenRoundOpenerGuard::class)]
#[UsesClass(\OCA\Decidiq\Service\WrittenRoundOpeners::class)]
#[UsesClass(\OCA\Decidiq\Service\VotingOpenedNotifier::class)]
#[UsesClass(\OCA\Decidiq\Service\WrittenRoundAnswerLinks::class)]
class WrittenRoundOpenerTest extends TestCase {

	/**
	 * The in-memory register.
	 *
	 * @var WrittenRoundWorld
	 */
	private WrittenRoundWorld $world;

	/**
	 * Group checks asked: [user, group].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $groupChecks = [];

	/**
	 * Notifications dispatched: [uid, title, deepLink].
	 *
	 * @var list<array{0: string, 1: string, 2: string}>
	 */
	private array $notified = [];

	/**
	 * Set up the board, its members and a proposed decision without a meeting.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->world = new WrittenRoundWorld(test: $this);
		foreach (['janneke' => 'chair', 'jan' => 'secretary', 'mark' => 'member'] as $user => $role) {
			$this->world->put('person', ['id' => 'p-' . $user, 'name' => ucfirst($user), 'nextcloudUserId' => $user]);
			$this->world->put('membership', ['id' => 'm-' . $user, 'governanceBody' => 'board', 'person' => 'p-' . $user, 'role' => $role, 'votingWeight' => 1, 'startDate' => '2025-01-01']);
		}

		$this->world->put('decision', ['id' => 'd-auditor', 'title' => 'Appoint the external auditor for 2026', 'lifecycle' => 'proposed']);
	}//end setUp()

	/**
	 * The opener, with `jan` the only signatory of the board, at 9 March 2026 09:00 UTC.
	 *
	 * @param WrittenRoundAnswerLinks|null $answerLinks The answer-link service, or null for none.
	 *
	 * @return WrittenRoundOpener
	 */
	private function opener(?WrittenRoundAnswerLinks $answerLinks=null): WrittenRoundOpener {
		$objects = $this->world->objectService();
		$groups  = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(
			function (string $user, string $group): bool {
				$this->groupChecks[] = [$user, $group];
				return $user === 'jan' && $group === 'decidesk:body:board:signatory';
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn((new DateTimeImmutable('2026-03-09T09:00:00Z'))->getTimestamp());
		$store = new WrittenRoundStore(objectService: $objects);
		$preferences = $this->createMock(NotificationPreferenceService::class);
		$preferences->method('dispatch')->willReturnCallback(
			function (string $personId, string $eventType, string $title, string $message, string $deepLink=''): int {
				$this->notified[] = [$personId, $title, $deepLink];
				return 1;
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($preferences): object {
				if ($id === NotificationPreferenceService::class) {
					return $preferences;
				}

				throw new \RuntimeException('not in this test: ' . $id);
			}
		);

		return new WrittenRoundOpener(
			store: $store,
			electorate: new WrittenElectorateResolver(store: $store),
			guard: new WrittenRoundOpenerGuard(
				scopes: new GovernanceScopeGuard(groupManager: $groups, logger: new NullLogger(), objectService: $objects),
				openers: new WrittenRoundOpeners(store: $store),
			),
			time: $time,
			notifier: new VotingOpenedNotifier(container: $container, logger: new NullLogger(), participantResolver: $this->createMock(ParticipantResolver::class)),
			answerLinks: $answerLinks,
		);
	}//end opener()

	/**
	 * A valid request.
	 *
	 * @param array<string, mixed> $extra Overrides.
	 *
	 * @return array<string, mixed>
	 */
	private static function request(array $extra=[]): array {
		return array_merge(['procedure' => 'written', 'decisionId' => 'd-auditor', 'governanceBodyId' => 'board', 'votingDeadline' => '2026-03-13T17:00:00+01:00'], $extra);
	}//end request()

	/**
	 * The secretary sends a resolution to the board (REQ-WRS-001, first scenario).
	 *
	 * @return void
	 */
	public function testTheSecretaryOpensAWrittenRound(): void {
		$round = $this->opener()->open(params: self::request(), userId: 'jan');

		$this->assertSame([['jan', 'decidesk:body:board:signatory']], $this->groupChecks);
		$this->assertSame('written', $round['procedure']);
		$this->assertSame('d-auditor', $round['decision']);
		$this->assertSame('board', $round['governanceBody']);
		$this->assertSame('unanimous', $round['writtenRule']);
		$this->assertSame('2026-03-13T17:00:00+01:00', $round['votingDeadline']);
		$this->assertSame('2026-03-09T09:00:00+00:00', $round['openedAt']);
		$this->assertNull($round['closedAt']);
		$this->assertSame(['janneke', 'jan', 'mark'], $round['electorateUserIds']);
		$this->assertSame(
			['membership' => 'm-janneke', 'person' => 'p-janneke', 'userId' => 'janneke', 'votingWeight' => 1.0],
			$round['electorate'][0]
		);
		$this->assertArrayNotHasKey('decisionStage', $round);
		$this->assertCount(1, $this->world->savesOf('voting-round'));
		$title = 'A decision is waiting for your answer: Appoint the external auditor for 2026';
		$this->assertSame(
			[['janneke', $title, '/decisions/d-auditor'], ['jan', $title, '/decisions/d-auditor'], ['mark', $title, '/decisions/d-auditor']],
			$this->notified
		);
	}//end testTheSecretaryOpensAWrittenRound()

	/**
	 * Each member's answer-link hash is stored on the round once it has its id (REQ-WRS-008-S1).
	 *
	 * @return void
	 */
	public function testTheRoundKeepsAnAnswerLinkHashPerMember(): void {
		$secret = $this->createMock(VoterTokenSecret::class);
		$secret->method('value')->willReturn('s3cret');
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnArgument(0);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn((new DateTimeImmutable('2026-03-09T09:00:00Z'))->getTimestamp());
		$links = new WrittenRoundAnswerLinks(secret: $secret, urls: $urls, time: $time);

		$round = $this->opener(answerLinks: $links)->open(params: self::request(), userId: 'jan');

		$this->assertCount(2, $this->world->savesOf('voting-round'));
		$this->assertSame(['m-janneke', 'm-jan', 'm-mark'], array_column($round['answerLinks'], 'membership'));
		$this->assertSame(['janneke', 'jan', 'mark'], array_column($round['answerLinks'], 'userId'));
		$token = $links->token(round: ['id' => (string)$round['id'], 'votingDeadline' => '2026-03-13T17:00:00+01:00'], membership: 'm-mark');
		$this->assertSame(hash('sha256', $token), $round['answerLinks'][2]['tokenHash']);
		$this->assertStringNotContainsString($token, json_encode($round));
		$this->assertSame('m-mark', $links->memberForToken(round: $round, token: $token)['membership']);
	}//end testTheRoundKeepsAnAnswerLinkHashPerMember()

	/**
	 * An ordinary member is refused and nothing is stored (second scenario).
	 *
	 * @return void
	 */
	public function testAMemberOutsideTheSignatoryScopeIsRefused(): void {
		try {
			$this->opener()->open(params: self::request(), userId: 'mark');
			$this->fail('An ordinary member opened a written round.');
		} catch (AccessDeniedException $e) {
			$this->assertStringContainsString('chair, vice-chair or secretary', $e->getMessage());
		}

		$this->assertSame([], $this->world->saves);
		$this->assertSame([], $this->notified);
	}//end testAMemberOutsideTheSignatoryScopeIsRefused()

	/**
	 * Where the body lets its members open a round, an ordinary member does, and
	 * is listed and notified like everyone else: opening is no answer (REQ-WRS-007-S1, S3).
	 *
	 * @return void
	 */
	public function testAMemberOpensWhereTheBodyAllowsIt(): void {
		$this->world->put('body-governance-configuration', ['id' => 'c-board', 'governanceBody' => 'board', 'writtenRoundOpeners' => 'members']);

		$round = $this->opener()->open(params: self::request(), userId: 'mark');

		$this->assertSame(['janneke', 'jan', 'mark'], $round['electorateUserIds']);
		$this->assertCount(1, $this->world->savesOf('voting-round'));
		$this->assertContains('mark', array_column($this->notified, 0));
		$this->assertCount(3, $this->notified);
	}//end testAMemberOpensWhereTheBodyAllowsIt()

	/**
	 * With `members`, someone outside the round's electorate is still refused.
	 *
	 * @return void
	 */
	public function testANonMemberIsRefusedEvenWhereMembersMayOpen(): void {
		$this->world->put('body-governance-configuration', ['id' => 'c-board', 'governanceBody' => 'board', 'writtenRoundOpeners' => 'members']);

		$this->expectException(AccessDeniedException::class);
		$this->opener()->open(params: self::request(), userId: 'stranger');
	}//end testANonMemberIsRefusedEvenWhereMembersMayOpen()

	/**
	 * The creator of a draft decision puts it in writing in one step: it moves to proposed (REQ-WRS-007-S4).
	 *
	 * @return void
	 */
	public function testTheCreatorPutsADraftInWritingInOneStep(): void {
		$this->world->put('body-governance-configuration', ['id' => 'c-board', 'governanceBody' => 'board', 'writtenRoundOpeners' => 'members']);
		$this->world->put('decision', ['id' => 'd-lease', 'title' => 'Sign the office lease', 'lifecycle' => 'draft', '@self' => ['owner' => 'mark']]);

		$round = $this->opener()->open(params: self::request(['decisionId' => 'd-lease']), userId: 'mark');

		$this->assertSame('d-lease', $round['decision']);
		$saved = $this->world->savesOf('decision')[0];
		$this->assertSame(expected: 'proposed', actual: $saved['lifecycle']);
		$this->assertSame(expected: 'Mark', actual: $saved['proposer'], message: 'the creator is named as the one who submitted it');
	}//end testTheCreatorPutsADraftInWritingInOneStep()

	/**
	 * A draft that already names its proposer keeps that name when it is put in writing.
	 *
	 * @return void
	 */
	public function testADraftKeepsTheProposerItNames(): void {
		$this->world->put('body-governance-configuration', ['id' => 'c-board', 'governanceBody' => 'board', 'writtenRoundOpeners' => 'members']);
		$this->world->put('decision', ['id' => 'd-lease', 'lifecycle' => 'draft', 'proposer' => 'Marleen', '@self' => ['owner' => 'mark']]);

		$this->opener()->open(params: self::request(['decisionId' => 'd-lease']), userId: 'mark');

		$this->assertSame(expected: 'Marleen', actual: $this->world->savesOf('decision')[0]['proposer']);
	}//end testADraftKeepsTheProposerItNames()

	/**
	 * An open round marks its decision, so the decision page can say it is being decided in writing.
	 *
	 * @return void
	 */
	public function testAnOpenRoundMarksTheDecisionAsDecidedInWriting(): void {
		$this->world->put('decision', ['id' => 'd-lease', 'title' => 'Sign the office lease', 'lifecycle' => 'proposed']);

		$round = $this->opener()->open(params: self::request(['decisionId' => 'd-lease']), userId: 'jan');

		$saved = $this->world->savesOf('decision')[0];
		$this->assertSame('open', $saved['writtenRoundState']);
		$this->assertSame($round['votingDeadline'], $saved['writtenRoundDeadline']);
		$this->assertSame('proposed', $saved['lifecycle']);
	}//end testAnOpenRoundMarksTheDecisionAsDecidedInWriting()

	/**
	 * REQ-WRS-007-S3: opening a round is not an answer. The opener is in the electorate,
	 * is notified like the others and no vote is saved for anyone.
	 *
	 * @return void
	 */
	public function testOpeningARoundIsNotAnAnswerForTheOpener(): void {
		$this->world->put('body-governance-configuration', ['id' => 'c-board', 'governanceBody' => 'board', 'writtenRoundOpeners' => 'members']);

		$round = $this->opener()->open(params: self::request(), userId: 'mark');

		$this->assertContains('mark', $round['electorateUserIds']);
		$this->assertContains('mark', array_column($this->notified, 0));
		$this->assertSame([], $this->world->savesOf('vote'));
		$this->assertNull($round['closedAt']);
	}//end testOpeningARoundIsNotAnAnswerForTheOpener()

	/**
	 * Someone else's draft cannot be put in writing, and nothing is saved.
	 *
	 * @return void
	 */
	public function testSomeoneElsesDraftIsRefused(): void {
		$this->world->put('body-governance-configuration', ['id' => 'c-board', 'governanceBody' => 'board', 'writtenRoundOpeners' => 'members']);
		$this->world->put('decision', ['id' => 'd-lease', 'lifecycle' => 'draft', '@self' => ['owner' => 'janneke']]);

		try {
			$this->opener()->open(params: self::request(['decisionId' => 'd-lease']), userId: 'mark');
			$this->fail('A draft of another user must be refused.');
		} catch (InvalidArgumentException) {
			$this->assertSame([], $this->world->savesOf('decision'));
			$this->assertSame([], $this->world->savesOf('voting-round'));
		}
	}//end testSomeoneElsesDraftIsRefused()

	/**
	 * A member without a Nextcloud account blocks the open and is named (third scenario).
	 *
	 * @return void
	 */
	public function testAMemberWhoCannotAnswerBlocksTheOpen(): void {
		$this->world->put('person', ['id' => 'p-mark', 'name' => 'Mark van den Berg']);

		try {
			$this->opener()->open(params: self::request(), userId: 'jan');
			$this->fail('A round opened with an unreachable member.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('These members have no Nextcloud account and cannot answer: Mark van den Berg', $e->getMessage());
		}

		$this->assertSame([], $this->world->saves);
	}//end testAMemberWhoCannotAnswerBlocksTheOpen()

	/**
	 * Every malformed request is a 400 with its reason, before any lookup.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function badRequests(): array {
		return [
			'a meeting' => [['meetingId' => 'meeting-1'], 'A written round has no meeting: leave meetingId out.'],
			'no body' => [['governanceBodyId' => ''], 'decisionId and governanceBodyId are required for a written round.'],
			'no decision' => [['decisionId' => ''], 'decisionId and governanceBodyId are required for a written round.'],
			'no deadline' => [['votingDeadline' => ''], 'votingDeadline is required for a written round.'],
			'a past deadline' => [['votingDeadline' => '2026-03-09T08:59:00Z'], 'The deadline of a written round must be in the future.'],
			'an unknown rule' => [['writtenRule' => 'most'], 'writtenRule must be one of: unanimous, threshold'],
			'an unknown threshold' => [['writtenRule' => 'threshold', 'voteThreshold' => 'most'], 'voteThreshold must be one of: '],
			'an unreadable deadline' => [['votingDeadline' => 'next week-ish'], 'votingDeadline is required for a written round.'],
		];
	}//end badRequests()

	/**
	 * A malformed request is refused with its reason and stores nothing.
	 *
	 * @param array<string, mixed> $extra   The bad part.
	 * @param string               $message The reason.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('badRequests')]
	public function testABadRequestIsRefused(array $extra, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		try {
			$this->opener()->open(params: self::request(extra: $extra), userId: 'jan');
		} finally {
			$this->assertSame([], $this->groupChecks);
			$this->assertSame([], $this->world->saves);
		}
	}//end testABadRequestIsRefused()

	/**
	 * A decision of a meeting, or one past deliberation, is not put in writing.
	 *
	 * @return void
	 */
	public function testTheDecisionMustBeOpenAndWithoutAMeeting(): void {
		$this->world->put('decision', ['id' => 'd-meeting', 'lifecycle' => 'proposed', 'meeting' => 'meeting-1']);
		$this->world->put('decision', ['id' => 'd-decided', 'lifecycle' => 'decided']);

		foreach (['d-meeting' => 'belongs to a meeting', 'd-decided' => 'Only a proposed or deliberating decision', 'd-missing' => 'does not exist'] as $decision => $reason) {
			try {
				$this->opener()->open(params: self::request(extra: ['decisionId' => $decision]), userId: 'jan');
				$this->fail($decision . ' was put in writing.');
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString($reason, $e->getMessage());
			}
		}

		$this->assertSame([], $this->world->saves);
	}//end testTheDecisionMustBeOpenAndWithoutAMeeting()

	/**
	 * The decision's active vote stage for the same body is resolved by the round;
	 * a stage of another body or one not active is not.
	 *
	 * @return void
	 */
	public function testTheActiveVoteStageOfTheBodyIsLinked(): void {
		$this->world->put('decision-stage', ['id' => 's-other', 'decision' => 'd-auditor', 'status' => 'active', 'method' => 'vote', 'assignedBody' => 'other']);
		$this->world->put('decision-stage', ['id' => 's-pending', 'decision' => 'd-auditor', 'status' => 'pending', 'method' => 'vote', 'assignedBody' => 'board']);
		$this->world->put('decision-stage', ['id' => 's-board', 'decision' => 'd-auditor', 'status' => 'active', 'method' => 'vote', 'assignedBody' => 'board']);

		$round = $this->opener()->open(params: self::request(extra: ['writtenRule' => 'threshold', 'voteThreshold' => 'qualified-majority-two-thirds']), userId: 'jan');

		$this->assertSame('s-board', $round['decisionStage']);
		$this->assertSame('threshold', $round['writtenRule']);
		$this->assertSame('qualified-majority-two-thirds', $round['voteThreshold']);
	}//end testTheActiveVoteStageOfTheBodyIsLinked()

	/**
	 * A body without active members cannot be asked in writing.
	 *
	 * @return void
	 */
	public function testABodyWithoutActiveMembersIsRefused(): void {
		foreach (['janneke', 'jan', 'mark'] as $user) {
			unset($this->world->rows['membership']['m-' . $user]);
		}

		try {
			$this->opener()->open(params: self::request(), userId: 'jan');
			$this->fail('A round opened without an electorate.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('The body has no active members who can answer in writing.', $e->getMessage());
		}

		$this->assertSame([], $this->world->saves);
	}//end testABodyWithoutActiveMembersIsRefused()
}//end class
