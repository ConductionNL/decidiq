<?php

/**
 * Sends each member of a written round a notification and a mail with that member's own two answer links.
 *
 * The notice goes to the member only, never to a delegate, because the portal link
 * answers for the member's own membership. A member without an email address still
 * gets the Nextcloud notification. A link is never written to a log line.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCP\Mail\IMailer;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Delivers the personal answer links of a written round, one member at a time.
 */
class WrittenRoundLinkSender {

	/**
	 * Constructor.
	 *
	 * @param WrittenRoundAnswerLinks $links     Derives each member's two links.
	 * @param InAppNoticeSender       $inApp     Sends the Nextcloud notification.
	 * @param ContainerInterface      $container Resolves the mailer and the member's governance email lazily.
	 * @param LoggerInterface         $logger    Logs a failed delivery, without the link.
	 */
	public function __construct(
		private readonly WrittenRoundAnswerLinks $links,
		private readonly InAppNoticeSender $inApp,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Sends every linked member their own notification and mail.
	 *
	 * @param array<string, mixed>                                      $round  The saved round, with its id, decision, electorate and deadline.
	 * @param array{title: string, message: string, deepLink?: string} $notice The notice title and the text the links are added to.
	 *
	 * @return int The number of members who got at least one of the two.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public function send(array $round, array $notice): int {
		$context = [
			'title' => (string)$notice['title'],
			'message' => (string)$notice['message'],
			'roundId' => (string)($round['id'] ?? ''),
			'path' => sprintf('decisions/%s?answer=1', rawurlencode((string)($round['decision'] ?? ''))),
		];

		$reached = 0;
		foreach ($this->links->linksFor(round: $round) as $link) {
			if ($this->deliver(delivery: self::delivery(link: $link, context: $context)) > 0) {
				$reached++;
			}
		}

		return $reached;
	}//end send()

	/**
	 * The notice text followed by the member's two links.
	 *
	 * @param string                                       $message The notice text.
	 * @param array{inAppLink: string, portalLink: string} $link    The member's links.
	 *
	 * @return string The text with both links.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	public static function withLinks(string $message, array $link): string {
		return $message . "\n\nAnswer in Nextcloud: " . $link['inAppLink'] . "\nAnswer on the portal: " . $link['portalLink'];
	}//end withLinks()

	/**
	 * One member's delivery: who, the title, the text with their links, and where the notification points.
	 *
	 * @param array<string, string> $link    The member's links.
	 * @param array<string, string> $context The notice and the round it is about.
	 *
	 * @return array<string, string> The delivery.
	 */
	private static function delivery(array $link, array $context): array {
		return [
			'userId' => (string)$link['userId'],
			'title' => $context['title'],
			'text' => self::withLinks(message: $context['message'], link: $link),
			'path' => $context['path'],
			'roundId' => $context['roundId'],
		];
	}//end delivery()

	/**
	 * Sends one member the notification and the mail.
	 *
	 * @param array<string, string> $delivery The delivery.
	 *
	 * @return int How many of the two went out.
	 */
	private function deliver(array $delivery): int {
		$sent = $this->inApp->send(
			recipientId: $delivery['userId'],
			inApp: [
				'subject' => 'decidiq_message',
				'parameters' => ['title' => $delivery['title'], 'message' => $delivery['text'], 'link' => $delivery['path']],
				'objectType' => 'voting-round',
				'objectId' => $delivery['roundId'],
			]
		);

		return $sent + $this->mail(delivery: $delivery);
	}//end deliver()

	/**
	 * Mails one member, when the member has a governance email address.
	 *
	 * @param array<string, string> $delivery The delivery.
	 *
	 * @return int 1 when the mail was sent, 0 otherwise.
	 */
	private function mail(array $delivery): int {
		try {
			$address = $this->container->get(NotificationPreferenceService::class)->getGovernanceEmail(personId: $delivery['userId']);
			if ($address === null) {
				return 0;
			}

			$mailer  = $this->container->get(IMailer::class);
			$message = $mailer->createMessage()->setTo([$address])->setSubject($delivery['title'])->setPlainBody($delivery['text']);
			$mailer->send($message);
			return 1;
		} catch (Throwable $e) {
			// The exception text can quote the body, and the body carries the token: log its class only.
			$this->logger->warning('Decidiq: written round answer mail failed', ['userId' => $delivery['userId'], 'error' => $e::class]);
			return 0;
		}
	}//end mail()
}//end class
