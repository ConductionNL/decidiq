<?php

/**
 * Decidiq Object Listener Registrar
 *
 * Subscribes decidiq's OpenRegister object-lifecycle listeners with their
 * schema interest declared up front, so an uninterested listener is neither
 * constructed nor invoked.
 *
 * Extracted from {@see \OCA\Decidiq\AppInfo\Application} so the bootstrap
 * class stops accumulating a class reference for every listener and event it
 * subscribes (PHPMD CouplingBetweenObjects); the imports move with the
 * subscriptions.
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Listener\Registrar;

use OCA\Decidiq\Listener\GoalProgressRefreshListener;
use OCA\Decidiq\Listener\MinutesApprovedListener;
use OCA\Decidiq\Listener\PlannedAgendaTopicRefreshListener;
use OCA\Decidiq\Listener\RoomSystemFeedListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;

/**
 * Filtered object-lifecycle listener subscriptions.
 *
 * MUST be driven from boot(), never from register(). Nextcloud enables each
 * app's own autoloader immediately before calling that app's register(), so
 * during register() OpenRegister's classes are only autoloadable to apps that
 * happen to be registered after it — the class_exists() guard below would then
 * resolve differently purely by app load order and silently fall back to an
 * unfiltered registration. boot() runs only after every app's register() has
 * completed, so the guard is order-independent there.
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */
class ObjectListenerRegistrar {

	/**
	 * FQCN of OpenRegister's filtered-subscription helper.
	 *
	 * Referenced as a string, never imported: the class only exists when
	 * openregister is installed.
	 *
	 * @var string
	 */
	private const SUBSCRIPTION = 'OCA\\OpenRegister\\Event\\ObjectEventSubscription';

	/**
	 * Construct the ObjectListenerRegistrar.
	 *
	 * @param LoggerInterface $logger Logger used for the unfiltered-fallback warning
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Subscribe every decidiq object-lifecycle listener, in the order register()
	 * has always subscribed them.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	public function register(IEventDispatcher $dispatcher): void {
		$this->subscribeAll(dispatcher: $dispatcher, subscriptions: AfterSaveSubscriptions::BEFORE_FEED);
		$this->subscribeRoomSystemFeed(dispatcher: $dispatcher);
		$this->subscribeAll(dispatcher: $dispatcher, subscriptions: AfterSaveSubscriptions::AFTER_FEED);
		$this->subscribeGoalProgress(dispatcher: $dispatcher);

		// Platform-case-system-document-exchange (plt-24): minutes reaching
		// approved or signed render the decision list, and may send the
		// meeting file. Declared interest is the handler's own schema guard.
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: MinutesApprovedListener::class,
			schemas: [MinutesApprovedListener::SCHEMA_MINUTES]
		);

		// Before-save guards (SaveGuardSubscriptions): submission deadline,
		// meeting defaults, submission window and document details.
		$this->subscribeAll(dispatcher: $dispatcher, subscriptions: SaveGuardSubscriptions::ALL);

	}//end register()

	/**
	 * Subscribe a table of subscriptions, in its order.
	 *
	 * @param IEventDispatcher                                                 $dispatcher    The live event dispatcher.
	 * @param list<array{event: string, listener: string, schemas: list<string>}> $subscriptions The subscriptions.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	private function subscribeAll(IEventDispatcher $dispatcher, array $subscriptions): void {
		foreach ($subscriptions as $subscription) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $subscription['event'],
				listener: $subscription['listener'],
				schemas: $subscription['schemas']
			);
		}
	}//end subscribeAll()

	/**
	 * The room system feed (live-room-conference-system-link, REQ-RCSL-007):
	 * the agenda, the speakers and closed rounds' totals go back to the room;
	 * the feed sends nothing while no room is linked. Its schemas are the keys
	 * of its own handler map, so it cannot sit in a constant table.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-live-room-conference-system-link/specs/room-system-link/spec.md#requirement-req-rcsl-004-a-speaker-marking-becomes-a-speech-on-the-members-engagement-record
	 */
	private function subscribeRoomSystemFeed(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $event) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $event,
				listener: RoomSystemFeedListener::class,
				schemas: array_keys(RoomSystemFeedListener::HANDLERS)
			);
		}
	}//end subscribeRoomSystemFeed()

	/**
	 * Goal progress (goals-linked-to-decisions REQ-013): a contribution that
	 * changes re-saves the goals it points at, so their rates follow.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 *
	 * @return void
	 */
	private function subscribeGoalProgress(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $goalEvent) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $goalEvent,
				listener: GoalProgressRefreshListener::class,
				schemas: array_keys(GoalProgressRefreshListener::CONTRIBUTORS)
			);
			// A track re-saves its topic so the topic's track counts are materialised (REQ-LTAT-001).
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $goalEvent,
				listener: PlannedAgendaTopicRefreshListener::class,
				schemas: [PlannedAgendaTopicRefreshListener::SCHEMA]
			);
		}
	}//end subscribeGoalProgress()

	/**
	 * Register an object-lifecycle listener that declares its interest up front.
	 *
	 * OpenRegister's `ObjectEventSubscription` records the register/schema slugs
	 * a listener reacts to and routes dispatches through a single shared proxy,
	 * so an uninterested listener is neither constructed nor invoked. When
	 * OpenRegister is absent — Decidiq carries no hard dependency on it — this
	 * degrades to the plain global registration it replaced, which is exactly
	 * the behaviour every listener had before.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param string $event OpenRegister event class name
	 * @param string $listener Listener class name
	 * @param array<int,string>|null $schemas Schema slugs the listener reacts to, or null for all
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	private function subscribe(
		IEventDispatcher $dispatcher,
		string $event,
		string $listener,
		?array $schemas,
	): void {
		$subscription = $this->subscriptionClass();
		if (class_exists($subscription) === true) {
			$subscription::subscribe(
				dispatcher: $dispatcher,
				event: $event,
				listener: $listener,
				registers: null,
				schemas: $schemas
			);
			return;
		}

		// Loud on purpose. This fallback is correct but UNFILTERED, and while it
		// was silent it was indistinguishable from a working narrowing.
		$this->logger->warning(
			'OpenRegister ObjectEventSubscription unavailable: ' . $listener
			. ' fell back to an UNFILTERED registration for ' . $event
			. ' and will be invoked on every object write instance-wide.',
			['app' => 'decidiq']
		);

		$dispatcher->addServiceListener($event, $listener);

	}//end subscribe()

	/**
	 * The subscription helper's class name, as a plain string.
	 *
	 * The class only exists when OpenRegister is installed, so it is looked
	 * up at runtime and not typed as a class-string.
	 *
	 * @return string The class name
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	private function subscriptionClass(): string {
		return self::SUBSCRIPTION;
	}//end subscriptionClass()
}//end class
