<?php

/**
 * Ratification Placed Report Listener
 *
 * When an agenda item that ratifies a decision is saved on a meeting, the
 * urgent decision counts as reported to the ratifying body: its report date
 * is set, unless an earlier step already set it. Covers every way the item
 * gets there (the urgency flow placing it, the secretariat moving it, a
 * later placement sweep) because it listens to the item, not to the caller.
 * An item whose kind declares a `reportsOnDecision` reference field (a
 * letter from the executive to the body, configured per organisation) counts
 * as the report as soon as that field names the decision.
 * The write is an invariant of the procedure, not the saver's right, so it
 * runs without RBAC, under the urgency write grant.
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
 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md#requirement-req-021-the-report-to-the-ratifying-body-is-recorded-once
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Decidiq\Service\RatifyingBodyReport;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sets an urgent decision's report date when an agenda item reports it to the body.
 *
 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md#requirement-req-021-the-report-to-the-ratifying-body-is-recorded-once
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class RatificationPlacedReportListener implements IEventListener {

	/**
	 * The schema whose saves this listener reads.
	 *
	 * @var string
	 */
	public const SCHEMA_AGENDA_ITEM = 'agenda-item';

	/**
	 * The type field by which an item's kind says the item reports a decision.
	 *
	 * @var string
	 */
	public const TYPE_FIELD_REPORTS_ON = 'reportsOnDecision';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface          $objectService  OpenRegister's object service.
	 * @param ListenerSchemaResolverInterface $schemaResolver Tells an agenda item from other objects.
	 * @param RatifyingBodyReport             $report         Sets the report date once.
	 * @param LoggerInterface                 $logger         Logs a failed write.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly RatifyingBodyReport $report,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an agenda item's after-save event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md#requirement-req-021-the-report-to-the-ratifying-body-is-recorded-once
	 * @listener-placement inline correctness — the report date is an invariant of the procedure and is
	 *   read the moment the item is placed, so it is set in the same request; one bounded write per placed
	 *   item.
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatedEvent === false && $event instanceof ObjectUpdatedEvent === false) {
			return;
		}

		$item = $this->agendaItemOf(event: $event);
		if ($item === null) {
			return;
		}

		foreach ($this->reportedDecisions(item: $item) as $decisionId) {
			$this->stampLogged(decisionId: $decisionId);
		}
	}//end handle()

	/**
	 * The agenda item row the event is about, or null when it is another schema.
	 *
	 * @param ObjectCreatedEvent|ObjectUpdatedEvent $event The created or updated event.
	 *
	 * @return array<string, mixed>|null
	 */
	private function agendaItemOf(ObjectCreatedEvent|ObjectUpdatedEvent $event): ?array {
		$entity = $event->getObject();
		if ($entity === null) {
			return null;
		}

		$item = (new EntityPayloadReader())->payloadOf(entity: $entity);
		if ($this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: self::SCHEMA_AGENDA_ITEM, row: $item) === false) {
			return null;
		}

		return $item;
	}//end agendaItemOf()

	/**
	 * Stamp one decision's report date; a failure is logged, never thrown.
	 *
	 * @param string $decisionId The decision id.
	 *
	 * @return void
	 */
	private function stampLogged(string $decisionId): void {
		try {
			$this->stamp(decisionId: $decisionId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: the report date of an urgent decision was not set when an agenda item reported it',
				['decision' => $decisionId, 'exception' => $e->getMessage()]
			);
		}
	}//end stampLogged()

	/**
	 * The decisions an agenda item reports to the ratifying body.
	 *
	 * A ratification item reports its decision once it is on a meeting; an
	 * item whose kind declares the type field `reportsOnDecision` reports the
	 * decision that field names, on or off a meeting.
	 *
	 * @param array<string, mixed> $item The agenda item.
	 *
	 * @return list<string> The decision ids, without duplicates.
	 *
	 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md#requirement-req-021-the-report-to-the-ratifying-body-is-recorded-once
	 */
	public function reportedDecisions(array $item): array {
		$reference = new RelationReference();
		$decisions = [];

		$ratified = $reference->idOf(value: ($item['ratifiesDecision'] ?? null));
		if ($ratified !== null && $reference->idOf(value: ($item['meeting'] ?? null)) !== null) {
			$decisions[] = $ratified;
		}

		$typeFields = $item['typeFields'] ?? null;
		if (is_array($typeFields) === true) {
			$letter = $reference->idOf(value: ($typeFields[self::TYPE_FIELD_REPORTS_ON] ?? null));
			if ($letter !== null && in_array($letter, $decisions, true) === false) {
				$decisions[] = $letter;
			}
		}

		return $decisions;
	}//end reportedDecisions()

	/**
	 * Set the decision's report date when it is urgent and not yet reported.
	 *
	 * @param string $decisionId The decision the item ratifies.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md#requirement-req-021-the-report-to-the-ratifying-body-is-recorded-once
	 */
	private function stamp(string $decisionId): void {
		$entity = $this->objectService->find(
			id: $decisionId,
			options: (new RegisterOptions())->find(schema: 'decision'),
			_rbac: false,
			_multitenancy: false
		);
		if ($entity === null) {
			return;
		}

		$decision = (new EntityPayloadReader())->payloadOf(entity: $entity);
		if ($this->report->isDue(decision: $decision) === false) {
			return;
		}

		$stamped = $this->report->stamped(decision: $decision);
		$this->report->granted(
			decisionId: $decisionId,
			save: fn (): mixed => $this->objectService->saveObject(
				object: $stamped,
				options: (new RegisterOptions())->save(schema: 'decision', uuid: $decisionId),
				_rbac: false,
				_multitenancy: false
			)
		);
	}//end stamp()
}//end class
