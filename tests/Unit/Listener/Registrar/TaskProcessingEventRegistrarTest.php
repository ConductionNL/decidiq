<?php

/**
 * Unit tests for TaskProcessingEventRegistrar: both task outcome events are
 * wired to the paper summary listener, and nothing else is registered.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-agenda-ai-paper-summaries/specs/agenda-ai-paper-summaries/spec.md#requirement-req-aps-004-the-ai-result-lands-as-a-draft-and-long-papers-are-summarised-in-parts
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener\Registrar;

use OCA\Decidiq\Listener\PaperSummaryTaskListener;
use OCA\Decidiq\Listener\Registrar\TaskProcessingEventRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\TaskProcessing\Events\TaskFailedEvent;
use OCP\TaskProcessing\Events\TaskSuccessfulEvent;
use PHPUnit\Framework\TestCase;

final class TaskProcessingEventRegistrarTest extends TestCase {

	/**
	 * The success and the failure event each reach the paper summary listener, once.
	 *
	 * @return void
	 */
	public function testBothOutcomeEventsAreWiredToThePaperSummaryListener(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->expects($this->exactly(2))
			->method('registerEventListener')
			->willReturnCallback(
				static function (string $event, string $listener, int $priority = 0) use (&$registered, $context): IRegistrationContext {
					$registered[$event] = $listener;
					return $context;
				}
			);

		(new TaskProcessingEventRegistrar())->register($context);

		$this->assertSame(
			[
				TaskSuccessfulEvent::class => PaperSummaryTaskListener::class,
				TaskFailedEvent::class     => PaperSummaryTaskListener::class,
			],
			$registered
		);
	}//end testBothOutcomeEventsAreWiredToThePaperSummaryListener()

	/**
	 * Registering through a context that forbids every other call completes, so only listeners are registered.
	 *
	 * @return void
	 */
	public function testNothingButEventListenersIsRegistered(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->never())->method('registerService');
		$context->expects($this->never())->method('registerServiceAlias');
		$context->expects($this->never())->method('registerMiddleware');
		$context->method('registerEventListener')->willReturnSelf();

		(new TaskProcessingEventRegistrar())->register($context);

		$this->assertTrue(class_exists(PaperSummaryTaskListener::class));
	}//end testNothingButEventListenersIsRegistered()
}//end class
