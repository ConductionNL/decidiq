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

use OCA\Decidiq\Listener\ApprovalBasisChangeListener;
use OCA\Decidiq\Listener\StepThresholdChangeListener;
use OCA\Decidiq\Listener\CommitteeStepAgendaListener;
use OCA\Decidiq\Listener\ConfidentialityLapseListener;
use OCA\Decidiq\Listener\ConfidentialityPublishedListener;
use OCA\Decidiq\Listener\AgendaItemChangeListener;
use OCA\Decidiq\Listener\GoalProgressRefreshListener;
use OCA\Decidiq\Listener\GoverningDocumentCurrentDateListener;
use OCA\Decidiq\Listener\ImplementationUpdateListener;
use OCA\Decidiq\Listener\PlanningCycleCreatedListener;
use OCA\Decidiq\Listener\RatificationPlacementListener;
use OCA\Decidiq\Listener\RoomSystemFeedListener;
use OCA\Decidiq\Listener\RoomSystemMessageListener;
use OCA\Decidiq\Listener\TechnicalQuestionListener;
use OCA\Decidiq\Listener\GovernanceRoleProjectionListener;
use OCA\Decidiq\Listener\MeetingFolderListener;
use OCA\Decidiq\Listener\MinutesApprovedListener;
use OCA\Decidiq\Listener\AgendaItemConfidentialityListener;
use OCA\Decidiq\Listener\RatificationPlacedReportListener;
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
	private const SUBSCRIPTION = '\\OCA\\OpenRegister\\Event\\ObjectEventSubscription';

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
	 * Subscribe every decidiq object-lifecycle listener.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	public function register(IEventDispatcher $dispatcher): void {
		$this->subscribeMeetingsAndQuestions(dispatcher: $dispatcher);
		$this->subscribeRoomSystem(dispatcher: $dispatcher);
		$this->subscribeCreatedWork(dispatcher: $dispatcher);

		$this->registerGoverningDocuments(dispatcher: $dispatcher);

		// Agenda change notices (#1396). Declared interest is the handler's
		// own schema guard verbatim, AgendaItemChangeListener::SCHEMA_AGENDA_ITEM.
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $agendaEvent) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $agendaEvent,
				listener: AgendaItemChangeListener::class,
				registers: null,
				schemas: [AgendaItemChangeListener::SCHEMA_AGENDA_ITEM]
			);
		}

		$this->subscribeConfidentiality(dispatcher: $dispatcher);
		$this->subscribeUrgentReport(dispatcher: $dispatcher);

		$this->subscribeStaleApprovals(dispatcher: $dispatcher);

		$this->subscribeGoalProgress(dispatcher: $dispatcher);

		// Platform-case-system-document-exchange (plt-24): minutes reaching
		// approved or signed render the decision list, and may send the
		// meeting file. Declared interest is the handler's own schema guard.
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: MinutesApprovedListener::class,
			registers: null,
			schemas: [MinutesApprovedListener::SCHEMA_MINUTES]
		);

		// Before-save guards (SaveGuardSubscriptions): submission deadline,
		// meeting defaults, submission window and document details.
		foreach (SaveGuardSubscriptions::ALL as $guard) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $guard['event'],
				listener: $guard['listener'],
				registers: null,
				schemas: $guard['schemas']
			);
		}

	}//end register()

	/**
	 * Meeting folders, the governance role projection and technical questions,
	 * in the order register() has always subscribed them.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	private function subscribeMeetingsAndQuestions(IEventDispatcher $dispatcher): void {
		// Declares its schema interest at subscription time instead of
		// re-deriving it on every dispatch: the handler's first guard is
		// `resolveSchemaSlug(...) !== MeetingFolderListener::SCHEMA_MEETING`
		// (= the `meeting` schema slug). Registered globally it was
		// constructed and invoked on every object create on the instance —
		// a larpingapp character create reached `handle()` and bailed at that
		// guard. No register is declared: schema-only is exactly the guard
		// the handler already applies, and stays correct if a Decidiq
		// deployment ever splits meetings across registers.
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: MeetingFolderListener::class,
			registers: null,
			schemas: ['meeting']
		);

		// Same narrowing as MeetingFolderListener above. The declared slug lists
		// are the listener's own constants (a deletion also for a body, whose
		// scope groups go with it), so the declaration cannot be narrower than
		// the guard it fronts.
		foreach ([
			ObjectCreatedEvent::class => GovernanceRoleProjectionListener::ROSTER_SCHEMAS,
			ObjectUpdatedEvent::class => GovernanceRoleProjectionListener::ROSTER_SCHEMAS,
			ObjectDeletedEvent::class => GovernanceRoleProjectionListener::DELETE_SCHEMAS,
		] as $rosterEvent => $rosterSchemas) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $rosterEvent,
				listener: GovernanceRoleProjectionListener::class,
				registers: null,
				schemas: $rosterSchemas
			);
		}

		// Technical questions (motions-technical-questions-to-officials, mot-17):
		// assigning tells the official, answering tells the member who asked.
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $questionEvent) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $questionEvent,
				listener: TechnicalQuestionListener::class,
				registers: null,
				schemas: [TechnicalQuestionListener::SCHEMA_AGENDA_ITEM]
			);
		}
	}//end subscribeMeetingsAndQuestions()

	/**
	 * Planning cycles from a template, pending ratifications and implementation
	 * progress: work that starts when an object is created.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	private function subscribeCreatedWork(IEventDispatcher $dispatcher): void {
		// A planning cycle made from a template gets its steps
		// (planning-cycle-generate-from-template, pla-12). Declared interest is
		// the handler's own schema guard.
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: PlanningCycleCreatedListener::class,
			registers: null,
			schemas: [PlanningCycleCreatedListener::SCHEMA_PLANNING_CYCLE]
		);

		// Pending ratifications (urgent-decision-procedure, REQ-004): a new
		// regular meeting of the ratifying body takes them on its agenda.
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: RatificationPlacementListener::class,
			registers: null,
			schemas: [RatificationPlacementListener::SCHEMA_MEETING]
		);

		// Implementation progress (followup-implementation-progress,
		// REQ-FUP-002): the newest update sets the decision's status.
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: ImplementationUpdateListener::class,
			registers: null,
			schemas: [ImplementationUpdateListener::SCHEMA_UPDATE]
		);
	}//end subscribeCreatedWork()

	/**
	 * Governing documents (governing-documents-register, REQ-GDR-006): a
	 * version put in effect writes its date onto its document, which the
	 * register lists. Declared interest is the version schema.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 *
	 * @return void
	 */
	private function registerGoverningDocuments(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $versionEvent) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $versionEvent,
				listener: GoverningDocumentCurrentDateListener::class,
				registers: null,
				schemas: ['governing-document-versie']
			);
		}
	}//end registerGoverningDocuments()

	/**
	 * Room system messages (live-room-conference-system-link, liv-22): a speaker
	 * marking or desk vote integriq stored is applied at once. Declared interest
	 * is the handler's own schema guard.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-live-room-conference-system-link/specs/room-system-link/spec.md#requirement-req-rcsl-004-a-speaker-marking-becomes-a-speech-on-the-members-engagement-record
	 */
	private function subscribeRoomSystem(IEventDispatcher $dispatcher): void {
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: RoomSystemMessageListener::class,
			registers: null,
			schemas: [RoomSystemMessageListener::SCHEMA_MESSAGE]
		);

		// The agenda, the speakers and closed rounds' totals go back to the
		// room (REQ-RCSL-007); the feed sends nothing while no room is linked.
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $event) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $event,
				listener: RoomSystemFeedListener::class,
				registers: null,
				schemas: array_keys(RoomSystemFeedListener::HANDLERS)
			);
		}
	}//end subscribeRoomSystem()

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
				registers: null,
				schemas: array_keys(GoalProgressRefreshListener::CONTRIBUTORS)
			);
		}
	}//end subscribeGoalProgress()

	/**
	 * Subscribe the confidentiality listeners.
	 *
	 * A non-public agenda item closes its papers, and an imposed item
	 * restriction closes the item (REQ-ACP-003/004). A restriction put to a
	 * body that does not ratify it lapses (REQ-EMB-021). A lifted restriction
	 * stops awaiting publication when its target is published (REQ-EMB-006).
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers
	 * @spec openspec/changes/archive/2026-11-24-confidentiality-term-and-lapse
	 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-006-geheimhoudingenregister-overview-and-awaiting-bekrachtiging-kpi
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-003)
	 */
	private function subscribeConfidentiality(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $confidentialityEvent) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $confidentialityEvent,
				listener: AgendaItemConfidentialityListener::class,
				registers: null,
				schemas: [AgendaItemConfidentialityListener::SCHEMA_AGENDA_ITEM, AgendaItemConfidentialityListener::SCHEMA_RESTRICTION]
			);
		}

		// Confidentiality lapse (confidentiality-term-and-lapse, REQ-EMB-021):
		// a meeting that closes without ratifying, or a clerk recording "not
		// ratified" on the item, lapses the restriction put to the body.
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: ConfidentialityLapseListener::class,
			registers: null,
			schemas: [ConfidentialityLapseListener::SCHEMA_MEETING, ConfidentialityLapseListener::SCHEMA_AGENDA_ITEM]
		);

		// A lifted restriction stops waiting once its item or decision is
		// public (embargo-geheimhouding REQ-EMB-006, the awaiting-publication tile).
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: ConfidentialityPublishedListener::class,
			registers: null,
			schemas: [ConfidentialityPublishedListener::SCHEMA_AGENDA_ITEM, ConfidentialityPublishedListener::SCHEMA_DECISION]
		);
	}//end subscribeConfidentiality()

	/**
	 * Stale approvals (the-decision-as-a-walked-process, REQ-DWP-003).
	 *
	 * A route's subject can be an object of any schema in any register (a
	 * decision here, a document or case in the host app), so this one is
	 * declared for every update. The listener skips the route's own rows
	 * first, and the service stops after one stage read on a subject whose
	 * stages declare no approval basis.
	 *
	 * Beside it, a changed step threshold recomputes its step and is recorded
	 * (REQ-DWP-002): that listener reads decision-stage updates only.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-003)
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-002)
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-010)
	 */
	private function subscribeStaleApprovals(IEventDispatcher $dispatcher): void {
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: ApprovalBasisChangeListener::class,
			registers: null,
			schemas: null
		);
		$this->subscribe(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: StepThresholdChangeListener::class,
			registers: null,
			schemas: [StepThresholdChangeListener::SCHEMA]
		);

		// A committee step goes on its body's agenda and returns with the
		// body's decision (REQ-DWP-010).
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $committeeEvent) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $committeeEvent,
				listener: CommitteeStepAgendaListener::class,
				registers: null,
				schemas: CommitteeStepAgendaListener::SCHEMAS
			);
		}
	}//end subscribeStaleApprovals()

	/**
	 * A ratification item placed on a meeting sets the urgent decision's
	 * report date, once (urgent-decisions-register REQ-021).
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md#requirement-req-021-the-report-to-the-ratifying-body-is-recorded-once
	 */
	private function subscribeUrgentReport(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $placedEvent) {
			$this->subscribe(
				dispatcher: $dispatcher,
				event: $placedEvent,
				listener: RatificationPlacedReportListener::class,
				registers: null,
				schemas: [RatificationPlacedReportListener::SCHEMA_AGENDA_ITEM]
			);
		}
	}//end subscribeUrgentReport()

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
	 * @param array<int,string>|null $registers Register slugs the listener reacts to, or null for all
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
		?array $registers,
		?array $schemas,
	): void {
		$subscription = self::SUBSCRIPTION;
		if (class_exists($subscription) === true) {
			$subscription::subscribe(
				dispatcher: $dispatcher,
				event: $event,
				listener: $listener,
				registers: $registers,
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
}//end class
