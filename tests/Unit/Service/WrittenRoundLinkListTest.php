<?php

/**
 * Unit tests for WrittenRoundLinkList: the opener's view of every member's answer links.
 *
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Service\GovernanceScopeGuard;
use OCA\Decidiq\Service\VoterTokenSecret;
use OCA\Decidiq\Service\WrittenRoundAnswerer;
use OCA\Decidiq\Service\WrittenRoundAnswerLinks;
use OCA\Decidiq\Service\WrittenRoundCloser;
use OCA\Decidiq\Service\WrittenRoundLinkList;
use OCA\Decidiq\Service\WrittenRoundStore;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WrittenRoundLinkList::class)]
#[UsesClass(WrittenRoundAnswerLinks::class)]
#[UsesClass(WrittenRoundStore::class)]
#[AllowMockObjectsWithoutExpectations]
class WrittenRoundLinkListTest extends TestCase {

	/**
	 * Signatory checks made, as [user, body, scope].
	 *
	 * @var list<array{0: string, 1: string, 2: string}>
	 */
	private array $checks = [];

	/**
	 * The list service over one round, with `jan` the board's only signatory.
	 *
	 * @param array<string, mixed>|null $round   The written round, or null for none.
	 * @param bool                      $open    Whether the round is open.
	 * @param array<string, array>      $answers The answers per membership.
	 *
	 * @return array{0: WrittenRoundLinkList, 1: WrittenRoundAnswerLinks}
	 */
	private function list(?array $round, bool $open=true, array $answers=[]): array {
		$answerer = $this->createMock(WrittenRoundAnswerer::class);
		$answerer->method('writtenRound')->willReturn($round);
		$closer = $this->createMock(WrittenRoundCloser::class);
		$closer->method('answersOf')->willReturn($answers);
		$closer->method('isOpen')->willReturn($open);
		$scopes = $this->createMock(GovernanceScopeGuard::class);
		$scopes->method('isInBodyScope')->willReturnCallback(
			function (string $userId, string $bodyId, string $scope): bool {
				$this->checks[] = [$userId, $bodyId, $scope];
				return $userId === 'jan' && $bodyId === 'board' && $scope === 'signatory';
			}
		);
		$secret = $this->createStub(VoterTokenSecret::class);
		$secret->method('value')->willReturn('s3cret');
		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnArgument(0);
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn((new DateTimeImmutable('2026-03-09T09:00:00Z'))->getTimestamp());
		$links = new WrittenRoundAnswerLinks(secret: $secret, urls: $urls, time: $time);

		return [
			new WrittenRoundLinkList(
				answerer: $answerer,
				closer: $closer,
				store: new WrittenRoundStore(objectService: $this->createStub(ObjectServiceInterface::class)),
				scopes: $scopes,
				links: $links,
			),
			$links,
		];
	}//end list()

	/**
	 * A written round of two members on the board.
	 *
	 * @return array<string, mixed>
	 */
	private static function round(): array {
		return [
			'id' => 'r-1',
			'procedure' => 'written',
			'decision' => 'd-auditor',
			'governanceBody' => 'board',
			'votingDeadline' => '2026-03-13T17:00:00+01:00',
			'electorate' => [
				['membership' => 'm-jan', 'userId' => 'jan'],
				['membership' => 'm-mark', 'userId' => 'mark'],
			],
		];
	}//end round()

	public function testTheSignatorySeesEveryMembersLinksAndAnswer(): void {
		[$list, $links] = $this->list(round: self::round(), answers: ['m-mark' => ['value' => 'for', 'castAt' => '2026-03-10T10:00:00+00:00']]);

		$result = $list->forSignatory(roundId: 'r-1', userId: 'jan');

		$this->assertSame([['jan', 'board', 'signatory']], $this->checks);
		$this->assertSame('r-1', $result['roundId']);
		$this->assertTrue($result['open']);
		$this->assertSame(['jan', 'mark'], array_column($result['links'], 'userId'));
		$this->assertSame([null, 'for'], array_column($result['links'], 'answer'));
		$this->assertSame($links->linkFor(round: self::round(), userId: 'mark')['portalLink'], $result['links'][1]['portalLink']);
		$this->assertSame('/apps/decidiq/decisions/d-auditor?answer=1', $result['links'][0]['inAppLink']);
	}//end testTheSignatorySeesEveryMembersLinksAndAnswer()

	public function testThePlainMemberWhoOpenedTheRoundSeesTheLinks(): void {
		$round = self::round() + ['@self' => ['owner' => 'mark']];
		[$list] = $this->list(round: $round, answers: ['m-jan' => ['value' => 'for']]);

		$result = $list->forSignatory(roundId: 'r-1', userId: 'mark');

		$this->assertSame([], $this->checks);
		$this->assertSame(['jan', 'mark'], array_column($result['links'], 'userId'));
		$this->assertSame(['for', null], array_column($result['links'], 'answer'));
	}//end testThePlainMemberWhoOpenedTheRoundSeesTheLinks()

	public function testAnotherPlainMemberOfARoundSomeoneElseOpenedIsRefused(): void {
		$round = self::round() + ['@self' => ['owner' => 'jan']];
		[$list] = $this->list(round: $round);

		$this->expectException(AccessDeniedException::class);
		$list->forSignatory(roundId: 'r-1', userId: 'mark');
	}//end testAnotherPlainMemberOfARoundSomeoneElseOpenedIsRefused()

	public function testAnEmptyUserIsNeverTheOpenerOfARoundWithoutOwner(): void {
		[$list] = $this->list(round: self::round());

		$this->expectException(AccessDeniedException::class);
		$list->forSignatory(roundId: 'r-1', userId: '');
	}//end testAnEmptyUserIsNeverTheOpenerOfARoundWithoutOwner()

	public function testAClosedRoundSaysSo(): void {
		[$list] = $this->list(round: self::round(), open: false);

		$this->assertFalse($list->forSignatory(roundId: 'r-1', userId: 'jan')['open']);
	}//end testAClosedRoundSaysSo()

	public function testAMemberWhoIsNoSignatoryIsRefused(): void {
		[$list] = $this->list(round: self::round());

		$this->expectException(AccessDeniedException::class);
		$list->forSignatory(roundId: 'r-1', userId: 'mark');
	}//end testAMemberWhoIsNoSignatoryIsRefused()

	public function testARoundWithoutBodyIsRefused(): void {
		$round = self::round();
		unset($round['governanceBody']);
		[$list] = $this->list(round: $round);

		$this->expectException(AccessDeniedException::class);
		$list->forSignatory(roundId: 'r-1', userId: 'jan');
	}//end testARoundWithoutBodyIsRefused()

	public function testNoWrittenRoundIsNull(): void {
		[$list] = $this->list(round: null);

		$this->assertNull($list->forSignatory(roundId: 'r-404', userId: 'jan'));
		$this->assertSame([], $this->checks);
	}//end testNoWrittenRoundIsNull()
}//end class
