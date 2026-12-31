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
	 * @param array<string, mixed> $round   The saved round, with its id, decision, electorate and deadline.
	 * @param string               $title   The notice title.
	 * @param string               $message The notice text the links are added to.
	 *
	 * @return int The number of members who got at least one of the two.
	 */
	public function send(array $round, string $title, string $message): int {
		$reached = 0;
		foreach ($this->links->linksFor(round: $round) as $link) {
			$text = self::withLinks(message: $message, inAppLink: $link['inAppLink'], portalLink: $link['portalLink']);
			$sent = $this->inApp->send(
				recipientId: $link['userId'],
				inApp: [
					'subject' => 'decidiq_message',
					'parameters' => [
						'title' => $title,
						'message' => $text,
						'link' => sprintf('decisions/%s?answer=1', rawurlencode((string)($round['decision'] ?? ''))),
					],
					'objectType' => 'voting-round',
					'objectId' => (string)$round['id'],
				]
			);
			$sent += $this->mail(userId: $link['userId'], title: $title, text: $text);
			if ($sent > 0) {
				$reached++;
			}
		}

		return $reached;
	}//end send()

	/**
	 * The notice text followed by the member's two links.
	 *
	 * @param string $message    The notice text.
	 * @param string $inAppLink  The decision page with the answer panel open.
	 * @param string $portalLink The portal answer page with the member's token.
	 *
	 * @return string The text with both links.
	 */
	public static function withLinks(string $message, string $inAppLink, string $portalLink): string {
		return $message . "\n\nAnswer in Nextcloud: " . $inAppLink . "\nAnswer on the portal: " . $portalLink;
	}//end withLinks()

	/**
	 * Mails one member, when the member has a governance email address.
	 *
	 * @param string $userId The member's Nextcloud user id.
	 * @param string $title  The subject.
	 * @param string $text   The body with the member's links.
	 *
	 * @return int 1 when the mail was sent, 0 otherwise.
	 */
	private function mail(string $userId, string $title, string $text): int {
		try {
			$address = $this->container->get(NotificationPreferenceService::class)->getGovernanceEmail(personId: $userId);
			if ($address === null) {
				return 0;
			}

			$mailer  = $this->container->get(IMailer::class);
			$message = $mailer->createMessage();
			$message->setTo([$address]);
			$message->setSubject($title);
			$message->setPlainBody($text);
			$mailer->send($message);
			return 1;
		} catch (Throwable $e) {
			// The exception text can quote the body, and the body carries the token: log its class only.
			$this->logger->warning('Decidiq: written round answer mail failed', ['userId' => $userId, 'error' => $e::class]);
			return 0;
		}
	}//end mail()
}//end class
