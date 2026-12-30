<?php

/**
 * Decidiq GovernanceBodyRequestedListener
 *
 * Maps an inbound cross-app GovernanceBodyRequestedEvent onto
 * GovernanceBodyCommandService, writes the resolved id back onto the dispatched
 * instance for the synchronous producer, and announces the outcome as
 * GovernanceBodyCreatedEvent so a producer that dispatched asynchronously can
 * pick it up by correlation.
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
 * @spec openspec/specs/governance-body-events/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Event\GovernanceBodyCreatedEvent;
use OCA\Decidiq\Event\GovernanceBodyRequestedEvent;
use OCA\Decidiq\Kernel\Contracts\GovernanceBodyCommandServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Handles GovernanceBodyRequestedEvent by delegating to the command service.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/governance-body-events/spec.md
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class GovernanceBodyRequestedListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param GovernanceBodyCommandServiceInterface $commandService The idempotent upsert engine.
	 * @param IEventDispatcher $dispatcher Dispatcher for the conclusion event.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly GovernanceBodyCommandServiceInterface $commandService,
		private readonly IEventDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a GovernanceBodyRequestedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-body-events/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof GovernanceBodyRequestedEvent === false) {
			return;
		}

		$result = $this->upsertBody(event: $event);
		if ($result === null) {
			return;
		}

		$this->answer(event: $event, result: $result);
		$this->announce(event: $event, result: $result);

	}//end handle()

	/**
	 * Create or match the requested body, or log why not.
	 *
	 * The producer sees isHandled() === false and decides what to do. Nothing
	 * is rethrown: an exception out of handle() aborts the whole dispatch, so
	 * an unrelated listener on the same event would stop running because this
	 * one failed.
	 *
	 * @param GovernanceBodyRequestedEvent $event The command
	 *
	 * @return array{id: string, created: bool}|null The result, null on failure.
	 */
	private function upsertBody(GovernanceBodyRequestedEvent $event): ?array {
		try {
			return $this->commandService->upsert(
				sourceApp: $event->getSourceApp(),
				externalReference: $event->getExternalReference(),
				body: ($event->getAttributes() + [
					'name' => $event->getName(),
					'bodyType' => $event->getBodyType(),
					'domain' => $event->getDomain(),
					'active' => $event->isActive(),
				]),
				members: $event->getMembers(),
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: GovernanceBodyRequestedEvent not handled',
				[
					'sourceApp' => $event->getSourceApp(),
					'externalReference' => $event->getExternalReference(),
					'exception' => $e,
				]
			);
			return null;
		}//end try
	}//end upsertBody()

	/**
	 * Write the result slots on the command and log that it was handled.
	 *
	 * @param GovernanceBodyRequestedEvent      $event  The command
	 * @param array{id: string, created: bool} $result The upsert result
	 *
	 * @return void
	 */
	private function answer(GovernanceBodyRequestedEvent $event, array $result): void {
		$event->setGovernanceBodyId($result['id']);
		$event->setCreated($result['created']);
		$event->setHandled(true);

		$this->logger->info(
			'Decidiq: handled GovernanceBodyRequestedEvent',
			[
				'sourceApp' => $event->getSourceApp(),
				'externalReference' => $event->getExternalReference(),
				'governanceBodyId' => $result['id'],
				'created' => $result['created'],
			]
		);
	}//end answer()

	/**
	 * Announce the created or matched body to every listener.
	 *
	 * @param GovernanceBodyRequestedEvent      $event  The command
	 * @param array{id: string, created: bool} $result The upsert result
	 *
	 * @return void
	 */
	private function announce(GovernanceBodyRequestedEvent $event, array $result): void {
		$this->dispatcher->dispatchTyped(
			new GovernanceBodyCreatedEvent(
				governanceBodyId: $result['id'],
				sourceApp: $event->getSourceApp(),
				externalReference: $event->getExternalReference(),
				created: $result['created'],
				correlationId: $event->getCorrelationId(),
			)
		);
	}//end announce()

}//end class
