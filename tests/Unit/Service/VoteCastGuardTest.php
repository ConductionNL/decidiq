<?php

/**
 * Tests for VoteCastGuard.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/voting-system/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Kernel\Contracts\NotificationPreferenceServiceInterface;
use OCA\Decidiq\Service\AmendmentOrderService;
use OCA\Decidiq\Service\NotificationPreferenceService;
use OCA\Decidiq\Service\ObjectRelationFilter;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\VoteCastGuard;
use OCA\Decidiq\Service\VoterTokenSecret;
use OCA\Decidiq\Service\VotingErrorResponder;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The pre-cast checks: an open round, meeting membership, a proxy grant, and
 * one proxy per delegator per round.
 */
#[CoversClass(\OCA\Decidiq\Service\VoteCastGuard::class)]
#[UsesClass(\OCA\Decidiq\Service\ObjectRelationFilter::class)]
#[UsesClass(\OCA\Decidiq\Service\VotingErrorResponder::class)]
#[UsesClass(\OCA\Decidiq\Service\ParticipantResolver::class)]
#[UsesClass(\OCA\Decidiq\Service\BodyRosterReader::class)]
class VoteCastGuardTest extends TestCase {

	/**
	 * The object store.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The voter token secret.
	 *
	 * @var VoterTokenSecret&MockObject
	 */
	private VoterTokenSecret&MockObject $tokens;

	/**
	 * The participant resolver.
	 *
	 * @var ParticipantResolver&MockObject
	 */
	private ParticipantResolver&MockObject $participants;

	/**
	 * The amendment order service, which resolves a round's meeting.
	 *
	 * @var AmendmentOrderService&MockObject
	 */
	private AmendmentOrderService&MockObject $amendmentOrder;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects        = $this->createMock(ObjectServiceInterface::class);
		$this->container      = $this->createMock(ContainerInterface::class);
		$this->logger         = $this->createMock(LoggerInterface::class);
		$this->tokens         = $this->createMock(VoterTokenSecret::class);
		$this->participants   = $this->createMock(ParticipantResolver::class);
		$this->amendmentOrder = $this->createMock(AmendmentOrderService::class);
	}//end setUp()

	/**
	 * The guard under test.
	 *
	 * @return VoteCastGuard
	 */
	private function guard(): VoteCastGuard {
		return new VoteCastGuard(
			container: $this->container,
			logger: $this->logger,
			relationFilter: new ObjectRelationFilter(),
			tokens: $this->tokens,
			participantResolver: $this->participants,
			amendmentOrder: $this->amendmentOrder,
			objectService: $this->objects,
		);
	}//end guard()

	/**
	 * An entity serialising to the given array.
	 *
	 * @param array<string, mixed> $data The serialised object
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $data): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * Assert the callable throws a RuntimeException with exactly this message.
	 *
	 * @param string   $message The expected message
	 * @param callable $call    The call
	 *
	 * @return void
	 */
	private function assertRefused(string $message, callable $call): void {
		try {
			$call();
		} catch (RuntimeException $e) {
			self::assertSame($message, $e->getMessage());
			return;
		}

		self::fail('Expected a refusal: '.$message);
	}//end assertRefused()

	/**
	 * Only a round that exists, has opened and has not closed is open for votes.
	 *
	 * @return void
	 */
	public function testLoadOpenRoundRefusesUnknownClosedAndUnopenedRounds(): void {
		$rounds = [
			'open'     => ['id' => 'open', 'openedAt' => '2026-03-09T09:00:00+00:00', 'closedAt' => '2999-01-01T00:00:00+00:00'],
			'closed'   => ['id' => 'closed', 'openedAt' => '2026-03-09T09:00:00+00:00', 'closedAt' => '2026-03-09T10:00:00+00:00'],
			'unopened' => ['id' => 'unopened', 'openedAt' => null],
			// Closed just now: closing stamps the current second, and a cast in
			// that same second must already be refused.
			'just'     => ['id' => 'just', 'openedAt' => '2026-03-09T09:00:00+00:00', 'closedAt' => date(DATE_ATOM)],
		];
		$this->objects->method('find')->willReturnCallback(
			function (string $id, $options) use ($rounds) {
				self::assertSame('decidiq', $options->register);
				self::assertSame('voting-round', $options->schema);
				return isset($rounds[$id]) === true ? $this->entity($rounds[$id]) : null;
			}
		);
		$guard = $this->guard();

		self::assertSame($rounds['open'], $guard->loadOpenRound(votingRoundId: 'open'));
		$this->assertRefused('Voting round not found.', fn () => $guard->loadOpenRound(votingRoundId: 'nope'));
		$this->assertRefused('The voting round is closed.', fn () => $guard->loadOpenRound(votingRoundId: 'closed'));
		$this->assertRefused('The voting round has not been opened yet.', fn () => $guard->loadOpenRound(votingRoundId: 'unopened'));
		$this->assertRefused('The voting round is closed.', fn () => $guard->loadOpenRound(votingRoundId: 'just'));
	}//end testLoadOpenRoundRefusesUnknownClosedAndUnopenedRounds()

	/**
	 * A vote on a round whose closedAt has passed is answered 400 with the
	 * catalogue's refusal, in the reader's language, and nothing is written.
	 *
	 * @spec openspec/specs/vote-casting/spec.md#scenario-vote-is-rejected-after-round-closes
	 *
	 * @return void
	 */
	public function testAVoteOnAClosedRoundIsAnswered400WithTheTranslatedRefusal(): void {
		$closed = ['id' => 'closed', 'openedAt' => '2026-03-09T09:00:00+00:00', 'closedAt' => '2026-03-09T10:00:00+00:00'];
		$this->objects->method('find')->willReturn($this->entity(data: $closed));
		$this->objects->expects(self::never())->method('saveObject');
		$this->objects->expects(self::never())->method('saveObjects');

		$dutch = $this->createMock(type: IL10N::class);
		$dutch->method('t')->willReturnCallback(
			static fn (string $text): string => [
				'The voting round is closed.' => 'De stemronde is gesloten.',
			][$text] ?? $text
		);
		$guard = new VoteCastGuard(
			container: $this->container,
			logger: $this->logger,
			relationFilter: new ObjectRelationFilter(),
			tokens: $this->tokens,
			participantResolver: $this->participants,
			amendmentOrder: $this->amendmentOrder,
			objectService: $this->objects,
			l10n: $dutch,
		);
		$responder = new VotingErrorResponder(logger: $this->logger, l10n: $dutch);

		$response = $responder->badRequest(
			function () use ($guard): JSONResponse {
				$guard->loadOpenRound(votingRoundId: 'closed');
				return new JSONResponse(['recorded' => true], 201);
			}
		);

		self::assertSame(expected: 400, actual: $response->getStatus());
		self::assertSame(expected: ['message' => 'De stemronde is gesloten.'], actual: $response->getData());
	}//end testAVoteOnAClosedRoundIsAnswered400WithTheTranslatedRefusal()

	/**
	 * A round with a meeting admits only that meeting's participants; a round
	 * without one admits anyone.
	 *
	 * @return void
	 */
	public function testMeetingMembership(): void {
		$this->amendmentOrder->method('resolveMeetingIdForRound')->willReturnCallback(
			fn (array $round) => ($round['meeting'] ?? null)
		);
		$this->participants->expects(self::exactly(2))
			->method('resolveMeetingParticipants')
			->with('m-1')
			->willReturn([['id' => 'p-1'], ['id' => 'p-2']]);
		$guard = $this->guard();

		$guard->assertMeetingMembership(round: [], participantId: 'outsider');
		$guard->assertMeetingMembership(round: ['meeting' => 'm-1'], participantId: 'p-2');
		$this->assertRefused(
			'This participant is not a member of the meeting.',
			fn () => $guard->assertMeetingMembership(round: ['meeting' => 'm-1'], participantId: 'outsider')
		);
	}//end testMeetingMembership()

	/**
	 * The caller votes under their row in the round's meeting: a participant row,
	 * an owner-only row, or the row an active membership gives; nobody else has one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#scenario-a-member-of-a-memberships-only-body-votes-in-a-meeting-round
	 */
	public function testTheCallerVotesUnderTheirRowInTheMeeting(): void {
		$this->amendmentOrder->method('resolveMeetingIdForRound')->willReturnCallback(
			fn (array $round) => ($round['meeting'] ?? null)
		);
		$this->participants->method('resolveMeetingParticipants')->willReturn(
			[
				['id' => 'participant-ann', 'nextcloudUserId' => 'ann'],
				['id' => 'participant-owned', 'owner' => 'olga'],
				['id' => 'membership-bob', 'nextcloudUserId' => 'bob', 'membership' => 'membership-bob'],
			]
		);
		$accounts = new ParticipantResolver(logger: $this->logger, objectService: $this->objects);
		$this->participants->method('accountOf')->willReturnCallback(fn (array $row): string => $accounts->accountOf(row: $row));
		$guard = $this->guard();

		$this->assertSame('participant-ann', $guard->casterIn(round: ['meeting' => 'm-1'], nextcloudUid: 'ann'));
		$this->assertSame('participant-owned', $guard->casterIn(round: ['meeting' => 'm-1'], nextcloudUid: 'olga'));
		$this->assertSame('membership-bob', $guard->casterIn(round: ['meeting' => 'm-1'], nextcloudUid: 'bob'));
		$this->assertNull($guard->casterIn(round: ['meeting' => 'm-1'], nextcloudUid: 'carol'));
		$this->assertNull($guard->casterIn(round: [], nextcloudUid: 'ann'), 'A round without a meeting has no electorate to look in.');
	}//end testTheCallerVotesUnderTheirRowInTheMeeting()

	/**
	 * A Proxy note from the delegator to the participant is a grant; other
	 * notes and other pairs are not.
	 *
	 * @return void
	 */
	public function testAProxyNoteIsAGrant(): void {
		$this->container->expects(self::never())->method('get');
		$round = [
			'notes' => [
				['title' => 'Remark', 'body' => json_encode(['fromParticipantId' => 'd-1', 'toParticipantId' => 'p-1'])],
				['title' => 'Proxy', 'body' => json_encode(['fromParticipantId' => 'd-1', 'toParticipantId' => 'p-1'])],
			],
		];

		$this->guard()->assertGrant(round: $round, participantId: 'p-1', delegatorId: 'd-1', callerUid: null);
		$this->addToAssertionCount(1);
	}//end testAProxyNoteIsAGrant()

	/**
	 * Without a grant, an absence delegation earns the "volmacht required"
	 * explanation, checked for the participant and then for the caller.
	 *
	 * @return void
	 */
	public function testAnAbsenceDelegationIsNotAGrant(): void {
		$prefs = $this->createMock(NotificationPreferenceService::class);
		$prefs->method('hasActiveDelegationTo')->willReturnCallback(
			fn (string $delegatorId, string $delegateId) => ($delegatorId === 'd-1' && $delegateId === 'caller')
		);
		$this->container->method('get')->with(NotificationPreferenceServiceInterface::class)->willReturn($prefs);
		$round = ['notes' => [['title' => 'Proxy', 'body' => json_encode(['fromParticipantId' => 'd-1', 'toParticipantId' => 'someone-else'])]]];
		$guard = $this->guard();

		try {
			$guard->assertGrant(round: $round, participantId: 'p-1', delegatorId: 'd-1', callerUid: 'caller');
			self::fail('An absence delegation must not grant voting rights.');
		} catch (RuntimeException $e) {
			self::assertStringStartsWith('Delegation does not include voting rights.', $e->getMessage());
		}

		$this->assertRefused(
			'No valid proxy found: the participant has not received a proxy from this grantor.',
			fn () => $guard->assertGrant(round: $round, participantId: 'p-1', delegatorId: 'd-1', callerUid: '')
		);
	}//end testAnAbsenceDelegationIsNotAGrant()

	/**
	 * An absence delegation to the casting participant itself earns the explanation without asking about the caller.
	 *
	 * @return void
	 */
	public function testAnAbsenceDelegationToTheParticipantIsNotAGrant(): void {
		$prefs = $this->createMock(NotificationPreferenceService::class);
		$prefs->expects(self::once())->method('hasActiveDelegationTo')->with('d-1', 'p-1')->willReturn(true);
		$this->container->method('get')->with(NotificationPreferenceServiceInterface::class)->willReturn($prefs);

		try {
			$this->guard()->assertGrant(round: ['notes' => []], participantId: 'p-1', delegatorId: 'd-1', callerUid: 'caller');
			self::fail('An absence delegation must not grant voting rights.');
		} catch (RuntimeException $e) {
			self::assertStringStartsWith('Delegation does not include voting rights.', $e->getMessage());
		}
	}//end testAnAbsenceDelegationToTheParticipantIsNotAGrant()

	/**
	 * A failing or unexpected preference service falls back to the plain refusal.
	 *
	 * @return void
	 */
	public function testAFailingDelegationLookupStillRefuses(): void {
		$this->container->method('get')->willReturnOnConsecutiveCalls(
			new \stdClass(),
			$this->throwException(new RuntimeException('container down'))
		);
		$this->logger->expects(self::once())->method('debug')->with(
			'Decidiq: delegation consult failed',
			['error' => 'container down']
		);
		$guard = $this->guard();
		$plain = 'No valid proxy found: the participant has not received a proxy from this grantor.';

		$this->assertRefused($plain, fn () => $guard->assertGrant(round: [], participantId: 'p-1', delegatorId: 'd-1', callerUid: 'caller'));
		$this->assertRefused($plain, fn () => $guard->assertGrant(round: [], participantId: 'p-1', delegatorId: 'd-1', callerUid: 'caller'));
	}//end testAFailingDelegationLookupStillRefuses()

	/**
	 * In a secret round the delegator's token finds an earlier proxy vote.
	 *
	 * @return void
	 */
	public function testASecretRoundFindsAnEarlierProxyByToken(): void {
		$this->tokens->method('delegatorToken')->with('d-1', 'r-1')->willReturn('tok');
		$this->objects->expects(self::exactly(2))->method('setRegister')->with('decidiq')->willReturnSelf();
		$this->objects->expects(self::exactly(2))->method('setSchema')->with('vote')->willReturnSelf();
		$this->objects->expects(self::exactly(2))
			->method('findAll')
			->with(['filters' => ['_relations.relations' => 'r-1', 'delegatorToken' => 'tok']])
			->willReturnOnConsecutiveCalls(
				[$this->entity(['relations' => [['schema' => 'voting-round', 'id' => 'r-1']]])],
				[$this->entity(['relations' => [['schema' => 'voting-round', 'id' => 'other']]])]
			);
		$guard = $this->guard();

		$this->assertRefused(
			'A proxy vote is already registered for this participant in this voting round.',
			fn () => $guard->assertNotAlreadyRegistered(votingRoundId: 'r-1', delegatorId: 'd-1', isSecret: true)
		);
		$guard->assertNotAlreadyRegistered(votingRoundId: 'r-1', delegatorId: 'd-1', isSecret: true);
	}//end testASecretRoundFindsAnEarlierProxyByToken()

	/**
	 * In an open round a proxy vote naming the delegator as delegator blocks a
	 * second one; other relations do not.
	 *
	 * @return void
	 */
	public function testAnOpenRoundFindsAnEarlierProxyByDelegatorRelation(): void {
		$this->tokens->expects(self::never())->method('delegatorToken');
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		$round   = ['schema' => 'voting-round', 'id' => 'r-1'];
		$harmless = $this->entity(['relations' => [$round, 'flat', ['schema' => 'participant', 'id' => 'd-1', 'type' => 'voter'], ['schema' => 'participant', 'id' => 'd-2', 'type' => 'delegator']]]);
		$blocking = $this->entity(['relations' => [$round, ['schema' => 'participant', 'id' => 'd-1', 'type' => 'delegator']]]);
		$this->objects->method('findAll')
			->with(['filters' => ['_relations.relations' => 'r-1', 'isProxy' => true]])
			->willReturnOnConsecutiveCalls([$harmless], [$harmless, $blocking]);
		$guard = $this->guard();

		$guard->assertNotAlreadyRegistered(votingRoundId: 'r-1', delegatorId: 'd-1', isSecret: false);
		$this->assertRefused(
			'A proxy vote is already registered for this participant in this voting round.',
			fn () => $guard->assertNotAlreadyRegistered(votingRoundId: 'r-1', delegatorId: 'd-1', isSecret: false)
		);
	}//end testAnOpenRoundFindsAnEarlierProxyByDelegatorRelation()
}//end class
