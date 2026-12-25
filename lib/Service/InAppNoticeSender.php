<?php

/**
 * Decidiq In-App Notice Sender
 *
 * Sends one in-app notification as decidiq through Nextcloud's notification manager.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-002-preference-aware-in-app-notices-are-sent-as-decidiq
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTime;
use OCA\Decidiq\Kernel\AppIdentity;
use OCP\Notification\IManager as INotificationManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * In-app notification delivery for NotificationPreferenceService (fail-soft).
 *
 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-002-preference-aware-in-app-notices-are-sent-as-decidiq
 */
class InAppNoticeSender {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (resolves the notification manager lazily)
	 * @param LoggerInterface    $logger    The logger
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-002-preference-aware-in-app-notices-are-sent-as-decidiq
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Send one in-app notification as decidiq; decidiq's notifier renders it.
	 *
	 * @param string $recipientId Recipient NC UID
	 * @param array{subject?: string, parameters?: array<string, mixed>, objectType?: string, objectId?: string} $inApp The notice
	 *
	 * @return int 1 on success, 0 on failure
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-002-preference-aware-in-app-notices-are-sent-as-decidiq
	 */
	public function send(string $recipientId, array $inApp): int {
		try {
			$manager = $this->container->get(INotificationManager::class);
			$notification = $manager->createNotification();
			$notification->setApp(AppIdentity::APP_ID)
				->setUser($recipientId)
				->setDateTime(new DateTime())
				->setObject((string)($inApp['objectType'] ?? 'decidiq'), (string)($inApp['objectId'] ?? $recipientId))
				->setSubject((string)($inApp['subject'] ?? 'decidiq_message'), (array)($inApp['parameters'] ?? []));
			$manager->notify($notification);
			return 1;
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: in-app notification failed',
				['recipientId' => $recipientId, 'error' => $e->getMessage()]
			);
			return 0;
		}

	}//end send()
}//end class
