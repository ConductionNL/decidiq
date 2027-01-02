<?php

/**
 * Unit tests for WrittenRoundPortalAnswer: a member answers through their own portal link only.
 *
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Kernel\Contracts\AuditLogServiceInterface;
use OCA\Decidiq\Service\VoterTokenSecret;
use OCA\Decidiq\Service\WrittenRoundAnswerer;
use OCA\Decidiq\Service\WrittenRoundAnswerLinks;
use OCA\Decidiq\Service\WrittenRoundCloser;
use OCA\Decidiq\Service\WrittenRoundPortalAnswer;
use OCA\Decidiq\Service\WrittenRoundPortalLink;
use OCA\Decidiq\Service\WrittenRoundStore;
use OCA\Decidiq\Tests\Unit\Support\WrittenRoundWorld;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WrittenRoundPortalAnswer::class)]
#[UsesClass(WrittenRoundAnswerLinks::class)]
#[UsesClass(WrittenRoundStore::class)]
#[UsesClass(WrittenRoundPortalLink::class)]
#[AllowMockObjectsWithoutExpectations]
class WrittenRoundPortalAnswerTest extends TestCase {

	private const DEADLINE = '2026-03-13T17:00:00+01:00';

	/**
	 * Answers stored through the answer service, as [round, user, value].
	 *
	 * @var list<array{0: string, 1: string, 2: string}>
	 */
	private array $answered = [];

	/**
	 * Audit entries appended, as [actor, action, uids, payload].
	 *
	 * @var list<array{0: string, 1: string, 2: array, 3: array}>
	 */
	private array $audited = [];

	/**
	 * The links service at the given moment.
	 *
	 * @param string $now The current time.
	 *
	 * @return WrittenRoundAnswerLinks
	 */
	private function links(string $now='2026-03-09T09:00:00Z'): WrittenRoundAnswerLinks {
		$secret = $this->createStub(VoterTokenSecret::class);
		$secret->method('value')->willReturn('s3cret');
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn((new DateTimeImmutable($now))->getTimestamp());

		return new WrittenRoundAnswerLinks(secret: $secret, urls: $this->createStub(IURLGenerator::class), time: $time);
	}//end links()

	/**
	 * The written round with its stored link hashes, optionally closed.
	 *
	 * @param bool $closed Whether the round closed adopted.
	 *
	 * @return array<string, mixed>
	 */
	private function round(bool $closed=false): array {
		$round = [
			'id' => 'r-1',
			'procedure' => 'written',
			'decision' => 'd-auditor',
			'governanceBody' => 'board',
			'votingDeadline' => self::DEADLINE,
			'electorate' => [
				['membership' => 'm-jan', 'userId' => 'jan'],
				['membership' => 'm-mark', 'userId' => 'mark'],
			],
			'closedAt' => $closed === true ? '2026-03-10T10:00:00+00:00' : null,
			'result' => $closed === true ? 'adopted' : null,
		];
		$round['answerLinks'] = $this->links()->storedLinks(round: $round);

		return $round;
	}//end round()

	/**
	 * The service over one round, at the given moment.
	 *
	 * @param array<string, mixed>|null $round The round, or null for none.
	 * @param string                    $now   The current time.
	 *
	 * @return WrittenRoundPortalAnswer
	 */
	private function portal(?array $round, string $now='2026-03-09T09:00:00Z'): WrittenRoundPortalAnswer {
		$answerer = $this->createMock(WrittenRoundAnswerer::class);
		$answerer->method('writtenRound')->willReturnCallback(static fn (string $id): ?array => ($id === 'r-1' ? $round : null));
		$answerer->method('answer')->willReturnCallback(
			function (string $roundId, string $userId, string $value): array {
				$this->answered[] = [$roundId, $userId, $value];
				return ['vote' => ['id' => 'v-1', 'value' => $value], 'round' => ['id' => $roundId]];
			}
		);
		$closer = $this->createMock(WrittenRoundCloser::class);
		$closer->method('isOpen')->willReturnCallback(static fn (array $r): bool => ($r['closedAt'] ?? null) === null);
		$closer->method('answersOf')->willReturn(['m-mark' => ['value' => 'for', 'castAt' => '2026-03-10T10:00:00+00:00'], 'm-jan' => ['value' => 'against', 'castAt' => '']]);
		$audit = $this->createMock(AuditLogServiceInterface::class);
		$audit->method('append')->willReturnCallback(
			function (string $actor, string $action, array $objectUids, array $payload=[]): array {
				$this->audited[] = [$actor, $action, $objectUids, $payload];
				return ['success' => true, 'entry' => null, 'message' => ''];
			}
		);
		$world = new WrittenRoundWorld(test: $this);
		$world->put('decision', ['id' => 'd-auditor', 'title' => 'Appoint the external auditor for 2026']);
		$world->put('governance-body', ['id' => 'board', 'name' => 'Supervisory board']);

		return new WrittenRoundPortalAnswer(
			answerer: $answerer,
			closer: $closer,
			store: new WrittenRoundStore(objectService: $world->objectService()),
			links: $this->links(now: $now),
			audit: $audit,
		);
	}//end portal()

	/**
	 * Mark's token for round r-1.
	 *
	 * @return string
	 */
	private function markToken(): string {
		return $this->links()->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-mark');
	}//end markToken()

	public function testTheMemberAnswersThroughTheirOwnLinkAndTheChannelIsAudited(): void {
		$result = $this->portal(round: $this->round())->answer(link: new WrittenRoundPortalLink(roundId: 'r-1', token: $this->markToken(), nextcloudUserId: 'mark'), value: 'for');

		$this->assertSame([['r-1', 'mark', 'for']], $this->answered);
		$this->assertSame('for', $result['vote']['value']);
		$this->assertSame([['mark', 'vote', ['v-1', 'r-1'], ['channel' => 'portal', 'note' => 'answered through the portal', 'membership' => 'm-mark']]], $this->audited);
		$this->assertStringNotContainsString($this->markToken(), (string)json_encode($this->audited));
	}//end testTheMemberAnswersThroughTheirOwnLinkAndTheChannelIsAudited()

	/**
	 * The uses of a link that are refused.
	 *
	 * @return array<string, array{0: string, 1: string|null, 2: string}>
	 */
	public static function refusals(): array {
		return [
			'someone else signed in' => ['r-1', 'jan', 'mark'],
			'nobody signed in' => ['r-1', null, 'mark'],
			'an empty account' => ['r-1', '', 'mark'],
			'another round' => ['r-2', 'mark', 'mark'],
			'a token of another member' => ['r-1', 'mark', 'jan'],
		];
	}//end refusals()

	#[DataProvider('refusals')]
	public function testAnyOtherUseIsRefusedAndStoresNothing(string $roundId, ?string $signedIn, string $tokenOf): void {
		$token  = $this->links()->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-' . $tokenOf);
		$portal = $this->portal(round: $this->round());

		try {
			$portal->answer(link: new WrittenRoundPortalLink(roundId: $roundId, token: $token, nextcloudUserId: $signedIn), value: 'for');
			$this->fail('the answer was accepted');
		} catch (AccessDeniedException $e) {
			$this->assertSame('This answer link is not valid for you.', $e->getMessage());
		}

		$this->assertSame([], $this->answered);
		$this->assertSame([], $this->audited);
	}//end testAnyOtherUseIsRefusedAndStoresNothing()

	public function testAfterTheDeadlineTheLinkTakesNoAnswer(): void {
		$this->expectException(AccessDeniedException::class);
		$this->portal(round: $this->round(), now: '2026-03-13T16:00:00Z')->answer(link: new WrittenRoundPortalLink(roundId: 'r-1', token: $this->markToken(), nextcloudUserId: 'mark'), value: 'for');
	}//end testAfterTheDeadlineTheLinkTakesNoAnswer()

	public function testTheMemberReadsTheDecisionAndOnlyTheirOwnAnswer(): void {
		$read = $this->portal(round: $this->round())->read(link: new WrittenRoundPortalLink(roundId: 'r-1', token: $this->markToken(), nextcloudUserId: 'mark'));

		$this->assertSame(
			[
				'roundId' => 'r-1',
				'decisionTitle' => 'Appoint the external auditor for 2026',
				'decisionText' => '',
				'body' => 'Supervisory board',
				'deadline' => self::DEADLINE,
				'answered' => 2,
				'electorate' => 2,
				'open' => true,
				'myAnswer' => 'for',
				'result' => null,
			],
			$read
		);
		$this->assertStringNotContainsString('against', (string)json_encode($read));
	}//end testTheMemberReadsTheDecisionAndOnlyTheirOwnAnswer()

	public function testAClosedRoundShowsTheResultEvenAfterTheDeadline(): void {
		$read = $this->portal(round: $this->round(closed: true), now: '2026-03-14T09:00:00Z')->read(link: new WrittenRoundPortalLink(roundId: 'r-1', token: $this->markToken(), nextcloudUserId: 'mark'));

		$this->assertFalse($read['open']);
		$this->assertSame('adopted', $read['result']);
	}//end testAClosedRoundShowsTheResultEvenAfterTheDeadline()

	public function testReadingIsAlsoPersonal(): void {
		$this->expectException(AccessDeniedException::class);
		$this->portal(round: $this->round())->read(link: new WrittenRoundPortalLink(roundId: 'r-1', token: $this->markToken(), nextcloudUserId: 'jan'));
	}//end testReadingIsAlsoPersonal()
}//end class
