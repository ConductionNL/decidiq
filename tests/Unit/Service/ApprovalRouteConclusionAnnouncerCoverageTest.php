<?php

/**
 * ApprovalRouteConclusionAnnouncer paths the run conclusion test leaves
 * out: the clearance answer, internal and unknown routes, open steps, and a
 * failure while announcing.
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
 * @spec openspec/specs/parafering-route-runtime/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Event\ApprovalRouteConcludedEvent;
use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalRouteConclusionAnnouncer;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\Decidiq\Service\SubjectClearanceService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Decidiq\Service\ApprovalRouteConclusionAnnouncer::class)]
#[UsesClass(\OCA\Decidiq\Event\ApprovalRouteConcludedEvent::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowSubject::class)]
#[UsesClass(\OCA\Decidiq\Service\SubjectClearanceService::class)]
class ApprovalRouteConclusionAnnouncerCoverageTest extends TestCase {
	/** @var ApprovalRouteService&MockObject */
	private ApprovalRouteService&MockObject $engine;

	/** @var RegisterObjectStore&MockObject */
	private RegisterObjectStore&MockObject $store;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface&MockObject $logger;

	/**
	 * Dispatched events.
	 *
	 * @var list<Event>
	 */
	private array $announced = [];

	/**
	 * Fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->announced = [];
		$this->engine    = $this->createMock(ApprovalRouteService::class);
		$this->store     = $this->createMock(RegisterObjectStore::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The announcer for a run on doc-1.
	 *
	 * @param SubjectClearanceService|null $clearance The clearance service.
	 *
	 * @return ApprovalRouteConclusionAnnouncer
	 */
	private function announcer(?SubjectClearanceService $clearance = null): ApprovalRouteConclusionAnnouncer {
		$flows = $this->createMock(ApprovalFlowGateway::class);
		$flows->method('approvalRunSubject')->willReturn(['subject' => 'doc-1', 'schema' => 'document']);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $e): void {
				$this->announced[] = $e;
			}
		);

		return new ApprovalRouteConclusionAnnouncer(
			engine: $this->engine,
			store: $this->store,
			dispatcher: $dispatcher,
			logger: $this->logger,
			clearanceService: $clearance,
			flows: $flows,
		);
	}//end announcer()

	/**
	 * A decided step of run-1 on route-7.
	 *
	 * @param string $status The step status.
	 * @param string $route  The route id.
	 *
	 * @return array<string, mixed>
	 */
	private static function step(string $status, string $route = 'route-7'): array {
		return ['run' => 'run-1', 'route' => $route, 'sequence' => 1, 'status' => $status, 'decidedBy' => 'sanne', 'decidedAt' => '2026-12-07T09:00:00+00:00'];
	}//end step()

	/**
	 * The conclusion carries the clearance with its reason; open steps are no action.
	 *
	 * @return void
	 */
	public function testClearanceIsCarriedWithItsReason(): void {
		$this->engine->method('runStepsFor')->willReturn([self::step('approved'), ['run' => 'run-1', 'route' => 'route-7', 'status' => 'active']]);
		$this->engine->method('routesWithStagesFor')->with('doc-1')->willReturn([]);
		$this->store->method('find')->with('approval-route', 'route-7')->willReturn(['sourceApp' => 'dossiq', 'externalReference' => 'v-1']);

		$this->announcer(new SubjectClearanceService())->announceRunEnded(run: 'run-1');

		$this->assertCount(1, $this->announced);
		$event = $this->announced[0];
		$this->assertInstanceOf(ApprovalRouteConcludedEvent::class, $event);
		$this->assertCount(1, $event->getActions());
		$this->assertSame(
			['cleared' => true, 'waitingOn' => [], 'reason' => 'Every required sign-off has been given.'],
			$event->getClearance()
		);
	}//end testClearanceIsCarriedWithItsReason()

	/**
	 * A clearance that cannot be worked out is an empty answer, not a cleared one.
	 *
	 * @return void
	 */
	public function testClearanceFailureCarriesNoAnswer(): void {
		$this->engine->method('runStepsFor')->willReturn([self::step('approved')]);
		$this->engine->method('routesWithStagesFor')->willThrowException(new RuntimeException('down'));
		$this->store->method('find')->willReturn(['sourceApp' => 'dossiq', 'externalReference' => 'v-1']);
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: could not work out the clearance for a concluded route',
			['subject' => 'doc-1', 'error' => 'down']
		);

		$this->announcer(new SubjectClearanceService())->announceRunEnded(run: 'run-1');

		$this->assertCount(1, $this->announced);
		$this->assertSame([], $this->announced[0]->getClearance());
	}//end testClearanceFailureCarriesNoAnswer()

	/**
	 * An internal route, an unknown route and a route-less step announce nothing.
	 *
	 * @return void
	 */
	public function testInternalOrUnknownRoutesAnnounceNothing(): void {
		$this->engine->method('runStepsFor')->willReturnOnConsecutiveCalls(
			[self::step('approved', 'route-internal')],
			[self::step('approved', 'route-gone')],
			[['run' => 'run-1', 'route' => '', 'status' => 'approved']]
		);
		$this->store->method('find')->willReturnCallback(
			static fn (string $schema, string $uuid): ?array => $uuid === 'route-internal' ? ['externalReference' => 'x'] : null
		);
		$announcer = $this->announcer();

		$announcer->announceRunEnded(run: 'run-1');
		$announcer->announceRunEnded(run: 'run-1');
		$announcer->announceRunEnded(run: 'run-1');

		$this->assertSame([], $this->announced);
	}//end testInternalOrUnknownRoutesAnnounceNothing()

	/**
	 * A failure while announcing is logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailureIsLogged(): void {
		$this->engine->method('runStepsFor')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')->with(
			'Decidiq: could not announce a concluded approval run',
			['run' => 'run-1', 'error' => 'db down']
		);

		$this->announcer()->announceRunEnded(run: 'run-1');

		$this->assertSame([], $this->announced);
	}//end testAFailureIsLogged()
}//end class
