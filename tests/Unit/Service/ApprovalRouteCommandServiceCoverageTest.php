<?php

/**
 * ApprovalRouteCommandService paths the flow test leaves out: command
 * validation, the provenance re-check on an existing route, the retired
 * stage engine refusals, and the outcome read from stages and runs.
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
 * @spec openspec/specs/approval-route-events/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalRouteCommandService;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\RegisterObjectStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\Decidiq\Service\RouteActionRules;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Decidiq\Service\ApprovalRouteCommandService::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowSubject::class)]
#[CoversClass(RouteActionRules::class)]
#[CoversClass(\OCA\Decidiq\Service\ApprovalRunOutcome::class)]
#[UsesClass(\OCA\Decidiq\Service\ObjectRef::class)]
class ApprovalRouteCommandServiceCoverageTest extends TestCase {
	/** @var RegisterObjectStore&MockObject */
	private RegisterObjectStore&MockObject $store;

	/** @var ApprovalRouteService&MockObject */
	private ApprovalRouteService&MockObject $engine;

	/**
	 * Fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store  = $this->createMock(RegisterObjectStore::class);
		$this->engine = $this->createMock(ApprovalRouteService::class);
	}//end setUp()

	/**
	 * A two-step template.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		return ['name' => 'Parafering', 'steps' => ['a' => ['order' => 1], 'b' => ['order' => 2]]];
	}//end template()

	/**
	 * A missing key, name or steps refuses the command before anything is read.
	 *
	 * @return void
	 */
	public function testIncompleteCommandsAreRefused(): void {
		$this->store->expects($this->never())->method('findAll');
		$this->store->expects($this->never())->method('save');
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine);

		$cases = [
			['', 'ref', self::template(), 'needs both sourceApp and externalReference'],
			['dossiq', '', self::template(), 'needs both sourceApp and externalReference'],
			['dossiq', 'ref', ['name' => '  ', 'steps' => [['order' => 1]]], 'needs a name'],
			['dossiq', 'ref', ['name' => 'X'], 'declares no steps'],
			['dossiq', 'ref', ['name' => 'X', 'steps' => 'one'], 'declares no steps'],
		];
		foreach ($cases as [$app, $ref, $template, $message]) {
			try {
				$service->holdRoute($app, $ref, $template);
				$this->fail('Expected a refusal: ' . $message);
			} catch (RuntimeException $e) {
				$this->assertStringContainsString($message, $e->getMessage());
			}
		}
	}//end testIncompleteCommandsAreRefused()

	/**
	 * A re-run updates the route whose provenance really matches, not the first
	 * row a dropped filter returns, and the optional descriptors are stored.
	 *
	 * @return void
	 */
	public function testReRunUpdatesTheMatchingRoute(): void {
		$this->store->method('findAll')->willReturn([
			['id' => 'other-app', 'sourceApp' => 'zaakiq', 'externalReference' => 'ref'],
			['id' => 'other-ref', 'sourceApp' => 'dossiq', 'externalReference' => 'other'],
			['@self' => ['id' => 'route-3'], 'sourceApp' => 'dossiq', 'externalReference' => 'ref'],
		]);
		$saved = [];
		$this->store->method('save')->willReturnCallback(
			static function (string $schema, array $object, ?string $uuid = null) use (&$saved): array {
				$saved[] = ['schema' => $schema, 'object' => $object, 'uuid' => $uuid];
				return ['id' => (string)$uuid] + $object;
			}
		);
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine);

		$template = self::template() + ['subjectType' => ' case ', 'description' => '', 'active' => false, 'isDefault' => 1];
		$result   = $service->holdRoute('dossiq', 'ref', $template);

		$this->assertSame(['id' => 'route-3', 'created' => false, 'stageCount' => 0], $result);
		$this->assertSame('approval-route', $saved[0]['schema']);
		$this->assertSame('route-3', $saved[0]['uuid']);
		$this->assertSame(
			[
				'name' => 'Parafering',
				'steps' => [['order' => 1], ['order' => 2]],
				'active' => false,
				'isDefault' => true,
				'sourceApp' => 'dossiq',
				'externalReference' => 'ref',
				'subjectType' => 'case',
			],
			$saved[0]['object']
		);
	}//end testReRunUpdatesTheMatchingRoute()

	/**
	 * A new route is created when no row matches both halves of the key.
	 *
	 * @return void
	 */
	public function testNoMatchingRowCreatesARoute(): void {
		$this->store->method('findAll')->willReturn([['id' => 'x', 'sourceApp' => 'dossiq', 'externalReference' => 'other']]);
		$this->store->expects($this->once())->method('save')
			->with('approval-route', $this->anything(), null)
			->willReturn(['id' => 'route-new']);
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine);

		$this->assertSame(['id' => 'route-new', 'created' => true, 'stageCount' => 0], $service->holdRoute('dossiq', 'ref', self::template()));
	}//end testNoMatchingRowCreatesARoute()

	/**
	 * A stored route without an id is an error.
	 *
	 * @return void
	 */
	public function testAStoredRouteWithoutIdIsRefused(): void {
		$this->store->method('findAll')->willReturn([]);
		$this->store->method('save')->willReturn(['name' => 'Parafering']);
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister returned an approval route with no id');
		$service->holdRoute('dossiq', 'ref', self::template());
	}//end testAStoredRouteWithoutIdIsRefused()

	/**
	 * Without OpenRegister flows a subject cannot travel the route.
	 *
	 * @return void
	 */
	public function testASubjectWithoutFlowsIsRefused(): void {
		$this->store->method('findAll')->willReturn([]);
		$this->store->method('save')->willReturn(['id' => 'route-1']);
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Approval routes run on OpenRegister flows');
		$service->holdRoute('dossiq', 'ref', self::template(), 'subject-1');
	}//end testASubjectWithoutFlowsIsRefused()

	/**
	 * A subject without a schema travels as a decision.
	 *
	 * @return void
	 */
	public function testASubjectWithoutSchemaTravelsAsADecision(): void {
		$this->store->method('findAll')->willReturn([]);
		$this->store->method('save')->willReturnCallback(static fn (string $schema, array $object, ?string $uuid = null): array => ['id' => 'route-1'] + $object);
		$this->engine->method('runStepsFor')->willReturn([['run' => 'r-0', 'route' => 'route-0', 'status' => 'active']]);
		$this->engine->method('stagesFor')->willReturn([]);
		$flows = $this->createMock(ApprovalRouteFlowStarter::class);
		$flows->expects($this->once())->method('send')->with(
			$this->anything(),
			$this->callback(static fn (array $request): bool => $request['subjectSchema'] === 'decision' && $request['subject'] === 'subject-1')
		)->willReturn([]);
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine, flows: $flows);

		$this->assertSame(2, $service->holdRoute('dossiq', 'ref', self::template(), 'subject-1')['stageCount']);
	}//end testASubjectWithoutSchemaTravelsAsADecision()

	/**
	 * An action on a subject with no open step, or no subject, is refused.
	 *
	 * @return void
	 */
	public function testAnActionWithNothingOpenIsRefused(): void {
		$this->engine->method('runStepsFor')->willReturn([['run' => 'r-1', 'status' => 'approved', 'task' => 't']]);
		$gateway = $this->createMock(ApprovalFlowGateway::class);
		$gateway->expects($this->never())->method('completeTask');
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine, gateway: $gateway);

		foreach ([['subject' => 'subject-1'], []] as $action) {
			try {
				$service->recordAction($action + ['actor' => 'sanne', 'action' => 'approved']);
				$this->fail('Expected a refusal.');
			} catch (RuntimeException $e) {
				$this->assertSame('This subject has no step waiting on a person; there is nothing to act on.', $e->getMessage());
			}
		}
	}//end testAnActionWithNothingOpenIsRefused()

	/**
	 * An anonymous actor is not the person a named step waits on.
	 *
	 * @return void
	 */
	public function testAnAnonymousActorIsRefused(): void {
		$this->engine->method('runStepsFor')->willReturn([['run' => 'r-1', 'status' => 'active', 'task' => 't-1', 'assignedPerson' => 'sanne']]);
		$gateway = $this->createMock(ApprovalFlowGateway::class);
		$gateway->expects($this->never())->method('completeTask');
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine, gateway: $gateway);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage(' is not the person this step waits on.');
		$service->recordAction(['subject' => 'subject-1', 'actor' => '', 'action' => 'approved']);
	}//end testAnAnonymousActorIsRefused()

	/**
	 * Without run steps the outcome is the last decided stage's.
	 *
	 * @return void
	 */
	public function testFinalOutcomeFromStages(): void {
		$this->engine->method('runStepsFor')->willReturn([]);
		$this->engine->method('stagesFor')->willReturn([
			['outcome' => 'approved'],
			['outcome' => 'rejected'],
			['outcome' => ''],
			[],
		]);
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine);

		$this->assertSame('rejected', $service->finalOutcomeOf('subject-1'));
	}//end testFinalOutcomeFromStages()

	/**
	 * No stages and no steps give no outcome.
	 *
	 * @return void
	 */
	public function testFinalOutcomeWithoutAnything(): void {
		$this->engine->method('runStepsFor')->willReturn([]);
		$this->engine->method('stagesFor')->willReturn([]);
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine);

		$this->assertSame('', $service->finalOutcomeOf('subject-1'));
	}//end testFinalOutcomeWithoutAnything()

	/**
	 * The newest run counts, older runs are skipped, and an open step in it
	 * means no outcome yet.
	 *
	 * @return void
	 */
	public function testFinalOutcomeFromNewestRun(): void {
		$this->engine->method('stagesFor')->willReturn([['outcome' => 'stage-outcome']]);
		$this->engine->method('runStepsFor')->willReturnOnConsecutiveCalls(
			[
				['run' => 'r-1', 'status' => 'rejected', 'decidedAt' => '2026-12-09'],
				['run' => 'r-2', 'status' => 'approved', 'decidedAt' => '2026-12-01'],
				['run' => 'r-2', 'status' => 'cancelled', 'decidedAt' => '2026-12-05'],
			],
			[
				['run' => 'r-1', 'status' => 'approved'],
				['run' => 'r-2', 'status' => 'active'],
				['run' => 'r-2', 'status' => 'approved', 'decidedAt' => '2026-12-01'],
			]
		);
		$service = new ApprovalRouteCommandService(store: $this->store, engine: $this->engine);

		$this->assertSame('approved', $service->finalOutcomeOf('subject-1'));
		$this->assertSame('', $service->finalOutcomeOf('subject-1'));
	}//end testFinalOutcomeFromNewestRun()
}//end class
