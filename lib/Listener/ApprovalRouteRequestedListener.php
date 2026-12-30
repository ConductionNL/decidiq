<?php

/**
 * Decidiq ApprovalRouteRequestedListener
 *
 * Maps an inbound cross-app ApprovalRouteRequestedEvent onto
 * ApprovalRouteCommandService and writes the result back onto the dispatched
 * instance for the synchronous producer.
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
 * @spec openspec/specs/approval-route-events/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Event\ApprovalRouteRequestedEvent;
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteCommandServiceInterface;
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteServiceInterface;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Handles ApprovalRouteRequestedEvent by delegating to the command service.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/approval-route-events/spec.md
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class ApprovalRouteRequestedListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ApprovalRouteCommandServiceInterface $commandService The idempotent upsert engine.
	 * @param LoggerInterface             $logger         Logger.
	 * @param ApprovalRouteServiceInterface        $engine         The route engine, for a
	 *        route held from named people rather than from a template.
	 * @param ApprovalRouteFlowStarter|null $flows Sends a route from named people as a flow run; null refuses it.
	 */
	public function __construct(
		private readonly ApprovalRouteCommandServiceInterface $commandService,
		private readonly LoggerInterface $logger,
		private readonly ApprovalRouteServiceInterface $engine,
		private readonly ?ApprovalRouteFlowStarter $flows = null,
	) {
	}//end __construct()

	/**
	 * Handle an ApprovalRouteRequestedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ApprovalRouteRequestedEvent === false) {
			return;
		}

		$result = $this->holdRequestedRoute(event: $event);
		if ($result === null) {
			return;
		}

		$this->answer(event: $event, result: $result);

	}//end handle()

	/**
	 * Hold the requested route, or log why not.
	 *
	 * A producer that names PEOPLE rather than steps gets the ad-hoc path: no
	 * template row is written, because a template nobody reuses on every
	 * document review is a register full of them. That path answers the event
	 * itself, so it yields no result here.
	 *
	 * Never rethrown: an exception out of handle() aborts the whole dispatch,
	 * so an unrelated listener on the same event would stop running because
	 * this one failed. The producer sees isHandled().
	 *
	 * @param ApprovalRouteRequestedEvent $event The command
	 *
	 * @return array{id: string, created: bool, stageCount: int}|null The result, null when there is none to write.
	 */
	private function holdRequestedRoute(ApprovalRouteRequestedEvent $event): ?array {
		try {
			if ($event->getActors() !== [] && $event->getSubject() !== '') {
				$this->handleAdhoc(event: $event);
				return null;
			}

			return $this->holdTemplateRoute(event: $event);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: ApprovalRouteRequestedEvent not handled',
				[
					'sourceApp' => $event->getSourceApp(),
					'externalReference' => $event->getExternalReference(),
					'exception' => $e,
				]
			);
			return null;
		}//end try
	}//end holdRequestedRoute()

	/**
	 * Hold a route from the steps the producer named, as a reusable template.
	 *
	 * @param ApprovalRouteRequestedEvent $event The command
	 *
	 * @return array{id: string, created: bool, stageCount: int} The held route.
	 */
	private function holdTemplateRoute(ApprovalRouteRequestedEvent $event): array {
		return $this->commandService->holdRoute(
			sourceApp: $event->getSourceApp(),
			externalReference: $event->getExternalReference(),
			template: [
				'name' => $event->getName(),
				'steps' => $event->getSteps(),
				'subjectType' => $event->getSubjectType(),
				'description' => $event->getDescription(),
				'isDefault' => $event->isDefault(),
			],
			subject: $event->getSubject(),
			subjectSchema: $event->getSubjectSchema(),
		);
	}//end holdTemplateRoute()

	/**
	 * Write the result slots on the command and log that it was handled.
	 *
	 * @param ApprovalRouteRequestedEvent                         $event  The command
	 * @param array{id: string, created: bool, stageCount: int} $result The held route
	 *
	 * @return void
	 */
	private function answer(ApprovalRouteRequestedEvent $event, array $result): void {
		$event->setRouteId($result['id']);
		$event->setCreated($result['created']);
		$event->setStageCount($result['stageCount']);
		$event->setHandled(true);

		$this->logger->info(
			'Decidiq: handled ApprovalRouteRequestedEvent',
			[
				'sourceApp' => $event->getSourceApp(),
				'externalReference' => $event->getExternalReference(),
				'routeId' => $result['id'],
				'created' => $result['created'],
				'stageCount' => $result['stageCount'],
			]
		);
	}//end answer()

	/**
	 * Hold a route from the people the producer named, with no template.
	 *
	 * @param ApprovalRouteRequestedEvent $event The command.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-008)
	 */
	private function handleAdhoc(ApprovalRouteRequestedEvent $event): void {
		if ($this->flows === null) {
			// The stage engine that held a route from named people without
			// OpenRegister's flows was retired (retire-the-stage-approval-engine 9.1).
			throw new RuntimeException('Approval routes run on OpenRegister flows, which this installation does not offer.');
		}

		$steps = self::endorsementSteps(named: $event->getActors());
		$this->sendAdhoc(event: $event, steps: $steps);
		$this->markAdhocHeld(event: $event, stageCount: count($steps));

	}//end handleAdhoc()

	/**
	 * Send the subject along the route from named people, unless such a run is still open on it.
	 *
	 * One run per travel, as holdRoute() does for a template route: a
	 * subject whose route from named people is still open starts nothing.
	 *
	 * @param ApprovalRouteRequestedEvent      $event The request.
	 * @param list<array<string, mixed>>       $steps One endorsement step per named person.
	 *
	 * @return void
	 */
	private function sendAdhoc(ApprovalRouteRequestedEvent $event, array $steps): void {
		if ($this->hasOpenRun(subject: $event->getSubject()) === true) {
			return;
		}

		$this->flows?->send(
			route: ['name' => self::adhocRouteName(event: $event), 'origin' => 'adhoc', 'steps' => $steps],
			request: [
				'subject'       => $event->getSubject(),
				'subjectSchema' => $event->getSubjectSchema(),
				'nominations'   => [],
				'requester'     => '',
				'deadline'      => $event->getDeadline(),
			]
		);

	}//end sendAdhoc()

	/**
	 * The ad-hoc route's name: the one asked for, else `Review`.
	 *
	 * @param ApprovalRouteRequestedEvent $event The request.
	 *
	 * @return string The route name.
	 */
	private static function adhocRouteName(ApprovalRouteRequestedEvent $event): string {
		$routeName = $event->getName();
		if ($routeName === '') {
			return 'Review';
		}

		return $routeName;

	}//end adhocRouteName()

	/**
	 * Answer the request as held, and log it.
	 *
	 * No route id, because there is no route row. Carrying the producer's
	 * own reference back would read as an id this app can be asked about,
	 * and it cannot.
	 *
	 * @param ApprovalRouteRequestedEvent $event      The request.
	 * @param integer                     $stageCount The number of endorsement steps.
	 *
	 * @return void
	 */
	private function markAdhocHeld(ApprovalRouteRequestedEvent $event, int $stageCount): void {
		$event->setRouteId('');
		$event->setCreated(true);
		$event->setStageCount($stageCount);
		$event->setHandled(true);

		$this->logger->info(
			'Decidiq: held an ad-hoc approval route from named people',
			['sourceApp' => $event->getSourceApp(), 'externalReference' => $event->getExternalReference(), 'stageCount' => $stageCount]
		);

	}//end markAdhocHeld()

	/**
	 * One endorsement step per distinct, non-empty named person, in order.
	 *
	 * @param array<int, mixed> $named The people the producer named.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function endorsementSteps(array $named): array {
		$named  = array_map('strval', $named);
		$actors = array_values(array_unique(array_filter($named, static fn (string $actor): bool => trim($actor) !== '')));
		$steps  = [];
		foreach ($actors as $index => $actor) {
			$steps[] = ['order' => ($index + 1), 'stageType' => 'endorsement', 'actorType' => 'person', 'actor' => $actor];
		}

		return $steps;
	}//end endorsementSteps()

	/**
	 * Whether a subject already has an active step of a run.
	 *
	 * @param string $subject The subject id.
	 *
	 * @return bool
	 */
	private function hasOpenRun(string $subject): bool {
		$open = array_filter(
			$this->engine->runStepsFor(subject: $subject),
			static fn (array $step): bool => ($step['status'] ?? '') === 'active'
		);

		return $open !== [];
	}//end hasOpenRun()

}//end class
