<?php

/**
 * Decidiq After-Save Subscriptions
 *
 * The after-save (created/updated/deleted) object listeners Decidiq subscribes
 * with a fixed schema list, with the schema each one declares interest in.
 * Kept apart from {@see ObjectListenerRegistrar} so the registrar does not
 * accumulate a class reference for every listener it subscribes (PHPMD
 * CouplingBetweenObjects), as {@see SaveGuardSubscriptions} does for the
 * before-save guards.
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

use OCA\Decidiq\Listener\AgendaItemChangeListener;
use OCA\Decidiq\Listener\AgendaItemConfidentialityListener;
use OCA\Decidiq\Listener\ConfidentialityLapseListener;
use OCA\Decidiq\Listener\ConfidentialityPublishedListener;
use OCA\Decidiq\Listener\GovernanceRoleProjectionListener;
use OCA\Decidiq\Listener\GoverningDocumentCurrentDateListener;
use OCA\Decidiq\Listener\ImplementationUpdateListener;
use OCA\Decidiq\Listener\MeetingFolderListener;
use OCA\Decidiq\Listener\MembershipAccountListener;
use OCA\Decidiq\Listener\PlanningCycleCreatedListener;
use OCA\Decidiq\Listener\RatificationPlacedReportListener;
use OCA\Decidiq\Listener\RatificationPlacementListener;
use OCA\Decidiq\Listener\RoomSystemMessageListener;
use OCA\Decidiq\Listener\TechnicalQuestionListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;

/**
 * The after-save listener subscriptions with a fixed schema list.
 *
 * Each declared schema list is the handler's own schema guard (its literal or
 * its constants), so the declaration can never be narrower than the guard it
 * fronts. The two lists keep the order register() has always subscribed them
 * in: the room system feed, whose schemas are computed, sits between them.
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */
final class AfterSaveSubscriptions {

	/**
	 * Subscribed before the room system feed: meeting folders, the governance
	 * role projection, technical questions and room system messages.
	 *
	 * @var list<array{event: string, listener: string, schemas: list<string>}>
	 */
	public const BEFORE_FEED = [
		// Meeting folders. Registered globally it was constructed and invoked
		// on every object create on the instance; schema-only is exactly the
		// guard the handler already applies.
		['event' => ObjectCreatedEvent::class, 'listener' => MeetingFolderListener::class, 'schemas' => ['meeting']],
		// Body members (one-place-for-body-members, REQ-GBD-014): a person's
		// account is copied onto their memberships.
		['event' => ObjectCreatedEvent::class, 'listener' => MembershipAccountListener::class, 'schemas' => [MembershipAccountListener::SCHEMA_PERSON]],
		['event' => ObjectUpdatedEvent::class, 'listener' => MembershipAccountListener::class, 'schemas' => [MembershipAccountListener::SCHEMA_PERSON]],
		// Governance role projection: the listener's own slug lists (a
		// deletion also for a body, whose scope groups go with it).
		[
			'event'    => ObjectCreatedEvent::class,
			'listener' => GovernanceRoleProjectionListener::class,
			'schemas'  => GovernanceRoleProjectionListener::WRITE_SCHEMAS,
		],
		[
			'event'    => ObjectUpdatedEvent::class,
			'listener' => GovernanceRoleProjectionListener::class,
			'schemas'  => GovernanceRoleProjectionListener::WRITE_SCHEMAS,
		],
		[
			'event'    => ObjectDeletedEvent::class,
			'listener' => GovernanceRoleProjectionListener::class,
			'schemas'  => GovernanceRoleProjectionListener::DELETE_SCHEMAS,
		],
		// Technical questions (motions-technical-questions-to-officials, mot-17):
		// assigning tells the official, answering tells the member who asked.
		[
			'event'    => ObjectCreatedEvent::class,
			'listener' => TechnicalQuestionListener::class,
			'schemas'  => [TechnicalQuestionListener::SCHEMA_AGENDA_ITEM],
		],
		[
			'event'    => ObjectUpdatedEvent::class,
			'listener' => TechnicalQuestionListener::class,
			'schemas'  => [TechnicalQuestionListener::SCHEMA_AGENDA_ITEM],
		],
		// Room system messages (live-room-conference-system-link, liv-22): a
		// speaker marking or desk vote integriq stored is applied at once.
		[
			'event'    => ObjectCreatedEvent::class,
			'listener' => RoomSystemMessageListener::class,
			'schemas'  => [RoomSystemMessageListener::SCHEMA_MESSAGE],
		],
	];

	/**
	 * Subscribed after the room system feed and before goal progress: work
	 * that starts on create, governing documents, agenda change notices,
	 * confidentiality and the urgent decision's report date.
	 *
	 * @var list<array{event: string, listener: string, schemas: list<string>}>
	 */
	public const AFTER_FEED = [
		// A planning cycle made from a template gets its steps
		// (planning-cycle-generate-from-template, pla-12).
		[
			'event'    => ObjectCreatedEvent::class,
			'listener' => PlanningCycleCreatedListener::class,
			'schemas'  => [PlanningCycleCreatedListener::SCHEMA_PLANNING_CYCLE],
		],
		// Pending ratifications (urgent-decision-procedure, REQ-004): a new
		// regular meeting of the ratifying body takes them on its agenda.
		[
			'event'    => ObjectCreatedEvent::class,
			'listener' => RatificationPlacementListener::class,
			'schemas'  => [RatificationPlacementListener::SCHEMA_MEETING],
		],
		// Implementation progress (followup-implementation-progress,
		// REQ-FUP-002): the newest update sets the decision's status.
		[
			'event'    => ObjectCreatedEvent::class,
			'listener' => ImplementationUpdateListener::class,
			'schemas'  => [ImplementationUpdateListener::SCHEMA_UPDATE],
		],
		// Governing documents (governing-documents-register, REQ-GDR-006): a
		// version put in effect writes its date onto its document.
		['event' => ObjectCreatedEvent::class, 'listener' => GoverningDocumentCurrentDateListener::class, 'schemas' => ['governing-document-versie']],
		['event' => ObjectUpdatedEvent::class, 'listener' => GoverningDocumentCurrentDateListener::class, 'schemas' => ['governing-document-versie']],
		// Agenda change notices (#1396).
		[
			'event'    => ObjectCreatedEvent::class,
			'listener' => AgendaItemChangeListener::class,
			'schemas'  => [AgendaItemChangeListener::SCHEMA_AGENDA_ITEM],
		],
		[
			'event'    => ObjectUpdatedEvent::class,
			'listener' => AgendaItemChangeListener::class,
			'schemas'  => [AgendaItemChangeListener::SCHEMA_AGENDA_ITEM],
		],
		[
			'event'    => ObjectDeletedEvent::class,
			'listener' => AgendaItemChangeListener::class,
			'schemas'  => [AgendaItemChangeListener::SCHEMA_AGENDA_ITEM],
		],
		// A non-public agenda item closes its papers, and an imposed item
		// restriction closes the item (REQ-ACP-003/004).
		[
			'event'    => ObjectCreatedEvent::class,
			'listener' => AgendaItemConfidentialityListener::class,
			'schemas'  => [AgendaItemConfidentialityListener::SCHEMA_AGENDA_ITEM, AgendaItemConfidentialityListener::SCHEMA_RESTRICTION],
		],
		[
			'event'    => ObjectUpdatedEvent::class,
			'listener' => AgendaItemConfidentialityListener::class,
			'schemas'  => [AgendaItemConfidentialityListener::SCHEMA_AGENDA_ITEM, AgendaItemConfidentialityListener::SCHEMA_RESTRICTION],
		],
		// Confidentiality lapse (confidentiality-term-and-lapse, REQ-EMB-021):
		// a meeting that closes without ratifying, or a clerk recording "not
		// ratified" on the item, lapses the restriction put to the body.
		[
			'event'    => ObjectUpdatedEvent::class,
			'listener' => ConfidentialityLapseListener::class,
			'schemas'  => [ConfidentialityLapseListener::SCHEMA_MEETING, ConfidentialityLapseListener::SCHEMA_AGENDA_ITEM],
		],
		// A lifted restriction stops waiting once its item or decision is
		// public (embargo-geheimhouding REQ-EMB-006).
		[
			'event'    => ObjectUpdatedEvent::class,
			'listener' => ConfidentialityPublishedListener::class,
			'schemas'  => [ConfidentialityPublishedListener::SCHEMA_AGENDA_ITEM, ConfidentialityPublishedListener::SCHEMA_DECISION],
		],
		// A ratification item placed on a meeting sets the urgent decision's
		// report date, once (urgent-decisions-register REQ-021).
		[
			'event'    => ObjectCreatedEvent::class,
			'listener' => RatificationPlacedReportListener::class,
			'schemas'  => [RatificationPlacedReportListener::SCHEMA_AGENDA_ITEM],
		],
		[
			'event'    => ObjectUpdatedEvent::class,
			'listener' => RatificationPlacedReportListener::class,
			'schemas'  => [RatificationPlacedReportListener::SCHEMA_AGENDA_ITEM],
		],
	];
}//end class
