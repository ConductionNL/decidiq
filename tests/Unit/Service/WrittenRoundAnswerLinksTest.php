<?php

/**
 * Unit tests for WrittenRoundAnswerLinks: deriving, storing and verifying a member's answer links.
 *
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\VoterTokenSecret;
use OCA\Decidiq\Service\WrittenRoundAnswerLinks;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\WrittenRoundAnswerLinks::class)]
class WrittenRoundAnswerLinksTest extends TestCase {

	private const DEADLINE = '2026-03-13T17:00:00+01:00';

	/**
	 * The service with secret `s3cret`, at the given moment.
	 *
	 * @param string $now The current time.
	 *
	 * @return WrittenRoundAnswerLinks
	 */
	private function links(string $now='2026-03-09T09:00:00Z'): WrittenRoundAnswerLinks {
		$secret = $this->createStub(VoterTokenSecret::class);
		$secret->method('value')->willReturn('s3cret');
		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://cloud.example' . $path);
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn((new DateTimeImmutable($now))->getTimestamp());

		return new WrittenRoundAnswerLinks(secret: $secret, urls: $urls, time: $time);
	}//end links()

	/**
	 * A round of three members, without its stored links.
	 *
	 * @return array<string, mixed>
	 */
	private static function round(): array {
		return [
			'id' => 'r-1',
			'decision' => 'd-auditor',
			'votingDeadline' => self::DEADLINE,
			'electorate' => [
				['membership' => 'm-janneke', 'person' => 'p-janneke', 'userId' => 'janneke', 'votingWeight' => 1.0],
				['membership' => 'm-jan', 'person' => 'p-jan', 'userId' => 'jan', 'votingWeight' => 1.0],
				['membership' => 'm-mark', 'person' => 'p-mark', 'userId' => 'mark', 'votingWeight' => 1.0],
			],
		];
	}//end round()

	/**
	 * The round as saved at open, with its link hashes.
	 *
	 * @param WrittenRoundAnswerLinks $links The service.
	 *
	 * @return array<string, mixed>
	 */
	private static function stored(WrittenRoundAnswerLinks $links): array {
		$round = self::round();
		$round['answerLinks'] = $links->storedLinks(round: $round);
		return $round;
	}//end stored()

	public function testTheTokenIsAnHmacOverRoundMembershipAndDeadline(): void {
		$links = $this->links();

		$this->assertSame(
			hash_hmac('sha256', 'written-answer:r-1:m-mark:' . self::DEADLINE, 's3cret'),
			$links->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-mark')
		);
		$this->assertNotSame(
			$links->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-mark'),
			$links->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-jan')
		);
		$this->assertNotSame(
			$links->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-mark'),
			$links->token(round: ['id' => 'r-1', 'votingDeadline' => '2026-03-14T17:00:00+01:00'], membership: 'm-mark')
		);
	}//end testTheTokenIsAnHmacOverRoundMembershipAndDeadline()

	public function testOnlyTheHashOfEachTokenIsStored(): void {
		$links  = $this->links();
		$stored = $links->storedLinks(round: self::round());

		$this->assertSame(['m-janneke', 'm-jan', 'm-mark'], array_column($stored, 'membership'));
		$this->assertSame(['janneke', 'jan', 'mark'], array_column($stored, 'userId'));
		$token = $links->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-jan');
		$this->assertSame(hash('sha256', $token), $stored[1]['tokenHash']);
		$this->assertStringNotContainsString($token, (string)json_encode($stored));
	}//end testOnlyTheHashOfEachTokenIsStored()

	public function testAMemberWithoutAccountOrMembershipGetsNoLink(): void {
		$round = self::round();
		$round['electorate'][] = ['membership' => 'm-guest', 'userId' => ''];
		$round['electorate'][] = ['membership' => '', 'userId' => 'loose'];
		$round['electorate'][] = 'not-a-member';

		$this->assertCount(3, $this->links()->storedLinks(round: $round));
		$this->assertNull($this->links()->linkFor(round: $round, userId: 'loose'));
	}//end testAMemberWithoutAccountOrMembershipGetsNoLink()

	public function testARoundWithoutIdOrDeadlineHasNoLinks(): void {
		$withoutId = self::round();
		unset($withoutId['id']);
		$withoutDeadline = self::round();
		$withoutDeadline['votingDeadline'] = '';

		$this->assertSame([], $this->links()->storedLinks(round: $withoutId));
		$this->assertSame([], $this->links()->linksFor(round: $withoutDeadline));
	}//end testARoundWithoutIdOrDeadlineHasNoLinks()

	public function testEachMemberHasAnInAppAndAPortalLink(): void {
		$links = $this->links();
		$all   = $links->linksFor(round: self::round());
		$mark  = $links->linkFor(round: self::round(), userId: 'mark');

		$this->assertCount(3, $all);
		$this->assertSame($all[2], $mark);
		$this->assertSame('https://cloud.example/apps/decidiq/decisions/d-auditor?answer=1', $mark['inAppLink']);
		$this->assertSame(
			'https://cloud.example/apps/portaliq/written-answer/r-1/' . $links->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-mark'),
			$mark['portalLink']
		);
		$this->assertNotSame($all[0]['portalLink'], $mark['portalLink']);
	}//end testEachMemberHasAnInAppAndAPortalLink()

	public function testAValidTokenNamesItsOwnMember(): void {
		$links = $this->links();
		$round = self::stored(links: $links);

		$member = $links->memberForToken(round: $round, token: $links->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-mark'));

		$this->assertSame('m-mark', $member['membership']);
		$this->assertSame('mark', $member['userId']);
	}//end testAValidTokenNamesItsOwnMember()

	public function testAWrongOrMalformedTokenNamesNobody(): void {
		$links = $this->links();
		$round = self::stored(links: $links);

		$this->assertNull($links->memberForToken(round: $round, token: str_repeat('a', 64)));
		$this->assertNull($links->memberForToken(round: $round, token: 'not-a-token'));
		$this->assertNull($links->memberForToken(round: $round, token: strtoupper($links->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-mark'))));
		$this->assertNull($links->memberForToken(round: $round, token: $links->token(round: ['id' => 'r-2', 'votingDeadline' => self::DEADLINE], membership: 'm-mark')));
	}//end testAWrongOrMalformedTokenNamesNobody()

	public function testATokenWithoutItsStoredHashNamesNobody(): void {
		$links = $this->links();
		$token = $links->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-mark');
		$round = self::stored(links: $links);
		$round['answerLinks'][2]['tokenHash'] = hash('sha256', 'something else');

		$this->assertNull($links->memberForToken(round: self::round(), token: $token));
		$this->assertNull($links->memberForToken(round: $round, token: $token));
	}//end testATokenWithoutItsStoredHashNamesNobody()

	public function testATokenDiesAtTheDeadline(): void {
		$open  = $this->links(now: '2026-03-13T15:59:59Z');
		$token = $open->token(round: ['id' => 'r-1', 'votingDeadline' => self::DEADLINE], membership: 'm-mark');
		$round = self::stored(links: $open);

		$this->assertNotNull($open->memberForToken(round: $round, token: $token));
		$this->assertNull($this->links(now: '2026-03-13T16:00:00Z')->memberForToken(round: $round, token: $token));
		$this->assertSame('m-mark', $this->links(now: '2026-03-13T16:00:00Z')->memberForToken(round: $round, token: $token, answering: false)['membership']);
		$round['votingDeadline'] = 'not a date';
		$this->assertNull($open->memberForToken(round: $round, token: $token));
	}//end testATokenDiesAtTheDeadline()
}//end class
