<?php

/**
 * A route that ran as a flow is announced once, when its run ends.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Event\ApprovalRouteConcludedEvent;
use OCA\Decidiq\Listener\ApprovalRunEndedListener;
use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalRouteConclusionAnnouncer;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Task 2.2 of retire-the-stage-approval-engine.
 */
class ApprovalRunConclusionTest extends TestCase {
	/**
	 * An announcer over one run's steps, collecting what it dispatches.
	 *
	 * @param list<array<string, mixed>> $steps     The subject's run steps.
	 * @param array<string, mixed>|null  $ran       What the gateway says the run ran on.
	 * @param array<int, Event>          $announced Collector.
	 *
	 * @return ApprovalRouteConclusionAnnouncer
	 */
	private function announcer(array $steps, ?array $ran, array &$announced): ApprovalRouteConclusionAnnouncer {
		$engine = $this->createMock(ApprovalRouteService::class);
		$engine->method('runStepsFor')->willReturn($steps);
		$engine->method('stagesFor')->willReturn([]);

		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('find')->willReturn(['id' => 'route-7', 'sourceApp' => 'dossiq', 'externalReference' => 'voorstel-12']);

		$flows = $this->createMock(ApprovalFlowGateway::class);
		$flows->method('approvalRunSubject')->willReturn($ran);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (Event $e) use (&$announced): void {
				$announced[] = $e;
			}
		);

		return new ApprovalRouteConclusionAnnouncer(
			engine: $engine,
			store: $store,
			dispatcher: $dispatcher,
			logger: $this->createMock(LoggerInterface::class),
			flows: $flows,
		);
	}

	/**
	 * Two steps of run-1 (and one of an earlier run, which is not this run's record).
	 *
	 * @param string $lastOutcome The second step's outcome.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function steps(string $lastOutcome): array {
		return [
			['run' => 'run-0', 'route' => 'route-7', 'sequence' => 1, 'status' => 'returned', 'decidedBy' => 'old', 'decidedAt' => '2026-12-01T09:00:00+00:00', 'comment' => ''],
			['run' => 'run-1', 'route' => 'route-7', 'sequence' => 1, 'status' => 'approved', 'decidedBy' => 'sanne', 'decidedAt' => '2026-12-07T09:00:00+00:00', 'comment' => 'Akkoord'],
			['run' => 'run-1', 'route' => 'route-7', 'sequence' => 2, 'status' => $lastOutcome, 'decidedBy' => 'pieter', 'decidedAt' => '2026-12-07T10:00:00+00:00', 'comment' => ''],
		];
	}

	/**
	 * The ended run's route is announced to its producer, with this run's record only.
	 *
	 * @return void
	 */
	public function testAnEndedRunIsAnnouncedWithItsRecord(): void {
		$announced = [];
		$this->announcer(steps: self::steps('rejected'), ran: ['subject' => 'doc-1', 'schema' => 'document', 'flow' => 'decidiq-approval-route:route-7:v1'], announced: $announced)
			->announceRunEnded(run: 'run-1');

		$this->assertCount(1, $announced);
		$event = $announced[0];
		$this->assertInstanceOf(ApprovalRouteConcludedEvent::class, $event);
		$this->assertSame('doc-1', $event->getSubject());
		$this->assertSame('dossiq', $event->getSourceApp());
		$this->assertSame('rejected', $event->getOutcome());
		$this->assertSame('pieter', $event->getActor());
		$this->assertSame('voorstel-12', $event->getCorrelationId());
		$this->assertSame(['sanne', 'pieter'], array_column($event->getActions(), 'actor'));
	}

	/**
	 * A run that ended on an inadmissible intake verdict is announced as ended at intake.
	 *
	 * @return void
	 */
	public function testAnInadmissibleIntakeEndsAtIntake(): void {
		$announced = [];
		$this->announcer(steps: self::steps('niet-ontvankelijk'), ran: ['subject' => 'doc-1', 'schema' => 'document', 'flow' => 'decidiq-approval-route:route-7:v1'], announced: $announced)
			->announceRunEnded(run: 'run-1');

		$this->assertSame('ended-at-intake', $announced[0]->getOutcome());
	}

	/**
	 * Another flow's run, or a run with no step outcome, announces nothing.
	 *
	 * @return void
	 */
	public function testNothingIsAnnouncedForOtherRunsOrRunsWithoutAnOutcome(): void {
		$announced = [];
		$this->announcer(steps: self::steps('approved'), ran: null, announced: $announced)->announceRunEnded(run: 'run-1');
		$this->announcer(steps: [], ran: ['subject' => 'doc-1', 'schema' => 'document', 'flow' => 'decidiq-approval-route:route-7:v1'], announced: $announced)->announceRunEnded(run: 'run-1');

		$this->assertSame([], $announced);
	}

	/**
	 * The listener hands OpenRegister's run uuid to the announcer.
	 *
	 * @return void
	 */
	public function testTheListenerHandsTheRunToTheAnnouncer(): void {
		$announcer = $this->createMock(\OCA\Decidiq\Kernel\Contracts\ApprovalRouteConclusionAnnouncerInterface::class);
		$announcer->expects($this->once())->method('announceRunEnded')->with('run-1');

		$event = new class extends Event {
			public function getRunUuid(): string {
				return 'run-1';
			}
		};

		(new ApprovalRunEndedListener($announcer))->handle($event);
		(new ApprovalRunEndedListener($announcer))->handle(new Event());
	}

	/**
	 * OpenRegister may dispatch a run's end twice; the producer hears of it once.
	 *
	 * @return void
	 */
	public function testARunEndDispatchedTwiceIsAnnouncedOnce(): void {
		$stored = [];
		$config = $this->createMock(\OCP\IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$stored): string {
				return ($stored[$key] ?? $default);
			}
		);
		$config->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);

		$engine = $this->createMock(ApprovalRouteService::class);
		$engine->method('runStepsFor')->willReturn(self::steps('approved'));
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('find')->willReturn(['id' => 'route-7', 'sourceApp' => 'dossiq', 'externalReference' => 'voorstel-12']);
		$flows = $this->createMock(ApprovalFlowGateway::class);
		$flows->method('approvalRunSubject')->willReturn(['subject' => 'doc-1', 'schema' => 'document', 'flow' => 'decidiq-approval-route:route-7:v1']);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped');

		$announcer = new ApprovalRouteConclusionAnnouncer(
			engine: $engine,
			store: $store,
			dispatcher: $dispatcher,
			logger: $this->createMock(LoggerInterface::class),
			flows: $flows,
			appConfig: $config,
		);
		$announcer->announceRunEnded(run: 'run-1');
		$announcer->announceRunEnded(run: 'run-1');
	}
}
