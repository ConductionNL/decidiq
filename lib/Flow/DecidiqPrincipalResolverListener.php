<?php

/**
 * Decidiq principal resolver listener.
 *
 * Hands OpenRegister's flow engine the principal type decidiq owns:
 * `position`, a position on a governance body whose holder answers a step
 * (flow-typed-principals 8.1).
 *
 * @category Flow
 * @package  OCA\Decidiq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/person-and-membership/spec.md#requirement-a-flow-step-can-name-a-position
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Flow;

use OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Registers the position resolver with the engine.
 *
 * @spec openspec/specs/person-and-membership/spec.md#requirement-a-flow-step-can-name-a-position
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class DecidiqPrincipalResolverListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param PositionPrincipalResolver $resolver The `position` resolver.
	 * @param LoggerInterface           $logger   Says why the type was not offered.
	 */
	public function __construct(
		private readonly PositionPrincipalResolver $resolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Register the resolver when the engine asks for them.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/person-and-membership/spec.md#requirement-a-flow-step-can-name-a-position
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof RegisterPrincipalResolversEvent) === false) {
			return;
		}

		try {
			$event->registerResolver(resolver: $this->resolver);
		} catch (Throwable $e) {
			// Another app already claims `position`: the engine keeps the first
			// claim, and this instance boots without decidiq's.
			$this->logger->warning(
				'Decidiq: the position principal type was not offered to the flow engine',
				['error' => $e->getMessage()]
			);
		}
	}//end handle()
}//end class
