<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Listener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/decidiq
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Event\ApprovalRouteRequestedEvent;
use OCA\Decidiq\Listener\ApprovalRouteRequestedListener;
use OCA\Decidiq\Service\ApprovalRouteCommandService;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A route request that names people and a subject is held ad hoc, without a
 * template; one that names people without a subject still goes the template way.
 */
#[CoversClass(\OCA\Decidiq\Listener\ApprovalRouteRequestedListener::class)]
#[UsesClass(\OCA\Decidiq\Event\ApprovalRouteRequestedEvent::class)]
class ApprovalRouteRequestedAdhocTest extends TestCase {

	/**
	 * A route request.
	 *
	 * @param string             $name    The route name.
	 * @param string             $subject The subject.
	 * @param array<int, string> $actors  The named people.
	 *
	 * @return ApprovalRouteRequestedEvent
	 */
	private function event(string $name, string $subject, array $actors): ApprovalRouteRequestedEvent {
		return new ApprovalRouteRequestedEvent(
			'dossiq',
			'pr-7',
			$name,
			[],
			'',
			'',
			false,
			$subject,
			'proposal',
			'admin',
			'corr-7',
			$actors,
			'2026-12-01'
		);
	}//end event()

	/**
	 * An engine whose subject has no open run step.
	 *
	 * @param list<array<string, mixed>> $steps The subject's run steps.
	 *
	 * @return ApprovalRouteService The double.
	 */
	private function engine(array $steps = []): ApprovalRouteService {
		$engine = $this->getMockBuilder(ApprovalRouteService::class)->disableOriginalConstructor()->onlyMethods(['runStepsFor'])->getMock();
		$engine->method('runStepsFor')->willReturn($steps);

		return $engine;
	}//end engine()

	/**
	 * Named people and a subject send an ad-hoc route as one run: one endorsement step per person, the deadline with it.
	 *
	 * @return void
	 */
	public function testNamedPeopleAndASubjectAreSentAsOneRun(): void {
		$flows = $this->createMock(ApprovalRouteFlowStarter::class);
		$flows->expects($this->once())->method('send')
			->with(
				$this->callback(static fn (array $route): bool => $route['origin'] === 'adhoc' && $route['name'] === 'Juridische toets' && array_column($route['steps'], 'actor') === ['alice', 'bob'] && array_column($route['steps'], 'order') === [1, 2]),
				$this->callback(static fn (array $request): bool => $request['subject'] === 'voorstel-7' && $request['subjectSchema'] === 'proposal' && $request['deadline'] === '2026-12-01')
			)
			->willReturn(['run' => 'run-1', 'flow' => 'flow-1']);
		$event = $this->event(name: 'Juridische toets', subject: 'voorstel-7', actors: ['alice', 'bob', 'alice', '']);

		(new ApprovalRouteRequestedListener($this->createMock(ApprovalRouteCommandService::class), $this->createMock(LoggerInterface::class), $this->engine(), $flows))->handle($event);

		$this->assertSame(['', true, 2, true], [$event->getRouteId(), $event->isCreated(), $event->getStageCount(), $event->isHandled()]);
	}//end testNamedPeopleAndASubjectAreSentAsOneRun()

	/**
	 * An unnamed ad-hoc route is called Review; one already open on the subject starts nothing new.
	 *
	 * @return void
	 */
	public function testAnUnnamedRouteIsCalledReviewAndAnOpenOneIsNotSentTwice(): void {
		$flows = $this->createMock(ApprovalRouteFlowStarter::class);
		$flows->expects($this->once())->method('send')->with($this->callback(static fn (array $route): bool => $route['name'] === 'Review'))->willReturn(['run' => 'r', 'flow' => 'f']);
		(new ApprovalRouteRequestedListener($this->createMock(ApprovalRouteCommandService::class), $this->createMock(LoggerInterface::class), $this->engine(), $flows))
			->handle($this->event(name: '', subject: 'voorstel-7', actors: ['alice']));

		$again = $this->createMock(ApprovalRouteFlowStarter::class);
		$again->expects($this->never())->method('send');
		$event = $this->event(name: '', subject: 'voorstel-7', actors: ['alice']);
		(new ApprovalRouteRequestedListener($this->createMock(ApprovalRouteCommandService::class), $this->createMock(LoggerInterface::class), $this->engine([['status' => 'active', 'task' => 't1']]), $again))->handle($event);

		$this->assertTrue($event->isHandled());
	}//end testAnUnnamedRouteIsCalledReviewAndAnOpenOneIsNotSentTwice()

	/**
	 * Named people without a subject hold a template through the command service.
	 *
	 * @return void
	 */
	public function testNamedPeopleWithoutASubjectUseTheTemplate(): void {
		$flows = $this->createMock(ApprovalRouteFlowStarter::class);
		$flows->expects($this->never())->method('send');
		$commands = $this->createMock(ApprovalRouteCommandService::class);
		$commands->expects($this->once())->method('holdRoute')->willReturn(['id' => 'ar-9', 'created' => false, 'stageCount' => 1]);
		$event = $this->event(name: 'Paraaf', subject: '', actors: ['alice']);

		(new ApprovalRouteRequestedListener($commands, $this->createMock(LoggerInterface::class), $this->engine(), $flows))->handle($event);

		$this->assertSame(['ar-9', false, 1, true], [$event->getRouteId(), $event->isCreated(), $event->getStageCount(), $event->isHandled()]);
	}//end testNamedPeopleWithoutASubjectUseTheTemplate()

	/**
	 * A refused send, or an installation without flows, is logged and left unhandled.
	 *
	 * @return void
	 */
	public function testARefusedOrImpossibleSendIsLoggedAndLeftUnhandled(): void {
		$flows = $this->createMock(ApprovalRouteFlowStarter::class);
		$flows->method('send')->willThrowException(new RuntimeException('The subject to send for approval was not found.'));

		foreach ([$flows, null] as $starter) {
			$logger = $this->createMock(LoggerInterface::class);
			$logger->expects($this->once())->method('error');
			$event = $this->event(name: 'Paraaf', subject: 'voorstel-7', actors: ['alice']);

			(new ApprovalRouteRequestedListener($this->createMock(ApprovalRouteCommandService::class), $logger, $this->engine(), $starter))->handle($event);

			$this->assertFalse($event->isHandled());
		}
	}//end testARefusedOrImpossibleSendIsLoggedAndLeftUnhandled()

	/**
	 * Any other event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$flows = $this->createMock(ApprovalRouteFlowStarter::class);
		$flows->expects($this->never())->method('send');
		$commands = $this->createMock(ApprovalRouteCommandService::class);
		$commands->expects($this->never())->method('holdRoute');

		(new ApprovalRouteRequestedListener($commands, $this->createMock(LoggerInterface::class), $this->engine(), $flows))->handle(new Event());
	}//end testAnotherEventIsIgnored()
}//end class
