<?php

/**
 * Unit tests for WrittenRoundLinkSender: each member is sent their own two answer links.
 *
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\InAppNoticeSender;
use OCA\Decidiq\Service\NotificationPreferenceService;
use OCA\Decidiq\Service\VoterTokenSecret;
use OCA\Decidiq\Service\WrittenRoundAnswerLinks;
use OCA\Decidiq\Service\WrittenRoundLinkSender;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(WrittenRoundLinkSender::class)]
#[UsesClass(WrittenRoundAnswerLinks::class)]
#[AllowMockObjectsWithoutExpectations]
class WrittenRoundLinkSenderTest extends TestCase {

	/**
	 * Notifications sent, as [recipient, inApp].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $notices = [];

	/**
	 * Mails sent, as [to, subject, body].
	 *
	 * @var list<array{0: list<string>, 1: string, 2: string}>
	 */
	private array $mails = [];

	/**
	 * The links service, secret `s3cret`, before the deadline.
	 *
	 * @param TestCase $test The test making the stubs.
	 *
	 * @return WrittenRoundAnswerLinks
	 */
	private static function links(TestCase $test): WrittenRoundAnswerLinks {
		$secret = $test->createStub(VoterTokenSecret::class);
		$secret->method('value')->willReturn('s3cret');
		$urls = $test->createStub(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://cloud.example' . $path);
		$time = $test->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn((new DateTimeImmutable('2026-03-09T09:00:00Z'))->getTimestamp());

		return new WrittenRoundAnswerLinks(secret: $secret, urls: $urls, time: $time);
	}//end links()

	/**
	 * The sender, with mail addresses per user and an optional failing mailer.
	 *
	 * @param array<string, string|null> $addresses The governance email per user.
	 * @param bool                       $mailFails Whether the mailer throws.
	 * @param LoggerInterface|null       $logger    The logger.
	 *
	 * @return WrittenRoundLinkSender
	 */
	private function sender(array $addresses, bool $mailFails=false, ?LoggerInterface $logger=null): WrittenRoundLinkSender {
		$inApp = $this->createMock(InAppNoticeSender::class);
		$inApp->method('send')->willReturnCallback(
			function (string $recipientId, array $inApp): int {
				$this->notices[] = [$recipientId, $inApp];
				return 1;
			}
		);
		$preferences = $this->createMock(NotificationPreferenceService::class);
		$preferences->method('getGovernanceEmail')->willReturnCallback(static fn (string $personId): ?string => ($addresses[$personId] ?? null));
		$mailer = $this->createMock(IMailer::class);
		$mailer->method('createMessage')->willReturnCallback(fn (): IMessage => $this->message());
		$mailer->method('send')->willReturnCallback(
			function (IMessage $message) use ($mailFails): array {
				if ($mailFails === true) {
					throw new RuntimeException('could not send to the address in the body');
				}

				return [];
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				NotificationPreferenceService::class => $preferences,
				IMailer::class => $mailer,
			}
		);

		return new WrittenRoundLinkSender(
			links: self::links(test: $this),
			inApp: $inApp,
			container: $container,
			logger: ($logger ?? $this->createStub(LoggerInterface::class)),
		);
	}//end sender()

	/**
	 * A mail message that records what is put on it.
	 *
	 * @return IMessage
	 */
	private function message(): IMessage {
		$record  = ['to' => [], 'subject' => '', 'body' => ''];
		$message = $this->createMock(IMessage::class);
		$message->method('setTo')->willReturnCallback(function (array $to) use (&$record, $message): IMessage {
			$record['to'] = $to;
			return $message;
		});
		$message->method('setSubject')->willReturnCallback(function (string $subject) use (&$record, $message): IMessage {
			$record['subject'] = $subject;
			return $message;
		});
		$message->method('setPlainBody')->willReturnCallback(function (string $body) use (&$record, $message): IMessage {
			$record['body'] = $body;
			$this->mails[]  = [$record['to'], $record['subject'], $body];
			return $message;
		});

		return $message;
	}//end message()

	/**
	 * A round of three members.
	 *
	 * @return array<string, mixed>
	 */
	private static function round(): array {
		return [
			'id' => 'r-1',
			'decision' => 'd-auditor',
			'votingDeadline' => '2026-03-13T17:00:00+01:00',
			'electorate' => [
				['membership' => 'm-janneke', 'userId' => 'janneke'],
				['membership' => 'm-jan', 'userId' => 'jan'],
				['membership' => 'm-mark', 'userId' => 'mark'],
			],
		];
	}//end round()

	public function testEachMemberGetsANotificationAndAMailWithOnlyTheirOwnLinks(): void {
		$sender = $this->sender(addresses: ['janneke' => 'janneke@example.org', 'jan' => 'jan@example.org', 'mark' => 'mark@example.org']);

		$reached = $sender->send(round: self::round(), notice: ['title' => 'A decision is waiting for your answer: Auditor', 'message' => 'Answer before Friday.']);

		$this->assertSame(3, $reached);
		$this->assertSame(['janneke', 'jan', 'mark'], array_column($this->notices, 0));
		$this->assertSame([['janneke@example.org'], ['jan@example.org'], ['mark@example.org']], array_column($this->mails, 0));
		$all = self::links(test: $this)->linksFor(round: self::round());
		foreach ($all as $index => $own) {
			$notice = $this->notices[$index][1];
			$this->assertSame('decidiq_message', $notice['subject']);
			$this->assertSame('decisions/d-auditor?answer=1', $notice['parameters']['link']);
			$this->assertSame(['voting-round', 'r-1'], [$notice['objectType'], $notice['objectId']]);
			foreach ([$notice['parameters']['message'], $this->mails[$index][2]] as $text) {
				$this->assertStringStartsWith('Answer before Friday.', $text);
				$this->assertStringContainsString($own['inAppLink'], $text);
				$this->assertStringContainsString($own['portalLink'], $text);
				foreach ($all as $other) {
					if ($other['userId'] !== $own['userId']) {
						$this->assertStringNotContainsString($other['portalLink'], $text);
					}
				}
			}

			$this->assertSame('A decision is waiting for your answer: Auditor', $this->mails[$index][1]);
		}
	}//end testEachMemberGetsANotificationAndAMailWithOnlyTheirOwnLinks()

	public function testAMemberWithoutAnAddressStillGetsTheNotification(): void {
		$reached = $this->sender(addresses: ['jan' => 'jan@example.org'])->send(round: self::round(), notice: ['title' => 'T', 'message' => 'M']);

		$this->assertSame(3, $reached);
		$this->assertCount(3, $this->notices);
		$this->assertSame([['jan@example.org']], array_column($this->mails, 0));
	}//end testAMemberWithoutAnAddressStillGetsTheNotification()

	public function testAFailedMailIsLoggedWithoutTheLink(): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context=[]) use (&$logged): void {
				$logged[] = $message . ' ' . json_encode($context);
			}
		);

		$reached = $this->sender(addresses: ['mark' => 'mark@example.org'], mailFails: true, logger: $logger)->send(round: self::round(), notice: ['title' => 'T', 'message' => 'M']);

		$this->assertSame(3, $reached);
		$this->assertCount(1, $logged);
		$token = self::links(test: $this)->token(round: ['id' => 'r-1', 'votingDeadline' => '2026-03-13T17:00:00+01:00'], membership: 'm-mark');
		$this->assertStringNotContainsString($token, $logged[0]);
		$this->assertStringNotContainsString('could not send', $logged[0]);
		$this->assertStringContainsString('RuntimeException', $logged[0]);
	}//end testAFailedMailIsLoggedWithoutTheLink()

	public function testTheTextCarriesBothLinksAfterTheMessage(): void {
		$this->assertSame(
			"M\n\nAnswer in Nextcloud: https://a\nAnswer on the portal: https://b",
			WrittenRoundLinkSender::withLinks(message: 'M', link: ['inAppLink' => 'https://a', 'portalLink' => 'https://b'])
		);
	}//end testTheTextCarriesBothLinksAfterTheMessage()
}//end class
