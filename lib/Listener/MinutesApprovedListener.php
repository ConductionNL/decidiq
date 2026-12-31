<?php

/**
 * Decidiq MinutesApprovedListener
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-system-exchange/spec.md#requirement-req-csdx-004-approving-the-minutes-produces-a-decision-list-document
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\CaseSystemExchangeServiceInterface;
use OCA\Decidiq\Kernel\Contracts\DecisionListServiceInterface;
use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * When minutes reach approved, and again at signed, renders the decision
 * list into the meeting folder. At approved, when an administrator turned on
 * case_system_send_on_approval, also queues the meeting file for the case
 * system. Listening on the object event catches every path a lifecycle
 * change takes, the minutes controller and a direct object save alike.
 *
 * @spec openspec/specs/case-system-exchange/spec.md#requirement-req-csdx-004-approving-the-minutes-produces-a-decision-list-document
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class MinutesApprovedListener implements IEventListener {
	/**
	 * The schema this listener handles.
	 */
	public const SCHEMA_MINUTES = 'minutes';

	/**
	 * The app-config switch for sending on approval.
	 */
	public const SEND_ON_APPROVAL = 'case_system_send_on_approval';

	/**
	 * Constructor.
	 *
	 * @param DecisionListServiceInterface       $decisionList   The decision list.
	 * @param CaseSystemExchangeServiceInterface $exchange       The meeting file send.
	 * @param ListenerSchemaResolverInterface    $schemaResolver Schema matching.
	 * @param IAppConfig                $appConfig      App config.
	 * @param LoggerInterface           $logger         Logger.
	 *
	 * @spec openspec/specs/case-system-exchange/spec.md#requirement-req-csdx-004-approving-the-minutes-produces-a-decision-list-document
	 */
	public function __construct(
		private readonly DecisionListServiceInterface $decisionList,
		private readonly CaseSystemExchangeServiceInterface $exchange,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a minutes update.
	 *
	 * @param Event $event The event.
	 *
	 * @spec openspec/specs/case-system-exchange/spec.md#requirement-req-csdx-004-approving-the-minutes-produces-a-decision-list-document
	 *
	 * @return void
	 */
	#[Override]
	public function handle(Event $event): void {
		$minutes = $this->approvedOrSigned(event: $event);
		if ($minutes === null) {
			return;
		}

		$meetingId = (string)$minutes['meeting'];
		try {
			$this->decisionList->render(meetingId: $meetingId, minutes: $minutes);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: the decision list could not be rendered', ['meeting' => $meetingId, 'exception' => $e->getMessage()]);
		}

		if ($minutes['lifecycle'] === 'approved' && $this->appConfig->getValueString(AppIdentity::APP_ID, self::SEND_ON_APPROVAL, '') === 'true') {
			$this->sendOnApproval(meetingId: $meetingId);
		}
	}//end handle()

	/**
	 * The minutes of this event when they just reached approved or signed, with a meeting.
	 *
	 * @param object $event The event.
	 *
	 * @spec openspec/specs/case-system-exchange/spec.md#requirement-req-csdx-004-approving-the-minutes-produces-a-decision-list-document
	 *
	 * @return array<string,mixed>|null
	 */
	private function approvedOrSigned(object $event): ?array {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return null;
		}

		$minutes = $this->minutesRow(event: $event);
		if ($minutes === null || $this->becameFinal(event: $event, minutes: $minutes) === false) {
			return null;
		}

		return $minutes;
	}//end approvedOrSigned()

	/**
	 * The minutes row an update event carries, or null for another schema.
	 *
	 * @param ObjectUpdatedEvent $event The update event
	 *
	 * @return array<string,mixed>|null
	 */
	private function minutesRow(ObjectUpdatedEvent $event): ?array {
		$entity = $event->getNewObject();
		if ($entity === null) {
			return null;
		}

		$minutes = $entity->getObject();
		if ($this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: self::SCHEMA_MINUTES, row: $minutes) === false) {
			return null;
		}

		return $minutes;
	}//end minutesRow()

	/**
	 * Whether the update moved the minutes into approved or signed with a meeting.
	 *
	 * @param ObjectUpdatedEvent  $event   The update event
	 * @param array<string,mixed> $minutes The new minutes row
	 *
	 * @return bool
	 */
	private function becameFinal(ObjectUpdatedEvent $event, array $minutes): bool {
		$lifecycle = (string)($minutes['lifecycle'] ?? '');
		$before    = (string)(($event->getOldObject()?->getObject() ?? [])['lifecycle'] ?? '');
		if ($lifecycle === $before || in_array($lifecycle, ['approved', 'signed'], true) === false) {
			return false;
		}

		return (string)($minutes['meeting'] ?? '') !== '';
	}//end becameFinal()

	/**
	 * Queue the meeting file for the case system, logging a refusal.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @spec openspec/specs/case-system-exchange/spec.md#requirement-req-csdx-005-the-meeting-file-goes-back-to-the-case-system-after-approval
	 *
	 * @return void
	 */
	private function sendOnApproval(string $meetingId): void {
		try {
			$this->exchange->requestSend(meetingId: $meetingId, userId: 'system');
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: the meeting file was not sent on approval', ['meeting' => $meetingId, 'exception' => $e->getMessage()]);
		}
	}//end sendOnApproval()
}//end class
