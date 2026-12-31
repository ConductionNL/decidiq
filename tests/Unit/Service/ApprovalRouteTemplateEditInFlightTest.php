<?php

/**
 * An edited template does not rewrite a sign-off in flight (REQ-ARE-003).
 *
 * A producer that re-sends its route template with a changed step list, and
 * names no subject, updates the stored template and nothing else: no run is
 * sent, no step task is completed or handed on, and no run of a subject
 * already travelling the route is read or touched. A subject's run keeps the
 * steps it was sent with.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/approval-route-events/spec.md#requirement-req-are-003-a-command-may-also-start-a-subject-travelling
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalRouteCommandService;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\ObjectRef;
use OCA\Decidiq\Service\RegisterObjectStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Re-sending a template without a subject updates the template only.
 */
#[CoversClass(ApprovalRouteCommandService::class)]
#[UsesClass(ObjectRef::class)]
class ApprovalRouteTemplateEditInFlightTest extends TestCase {

	/**
	 * A step of the template.
	 *
	 * @param int    $order The step's position.
	 * @param string $actor The person the step waits on.
	 *
	 * @return array<string, mixed>
	 */
	private static function step(int $order, string $actor): array {
		return ['order' => $order, 'actorType' => 'person', 'actor' => $actor];
	}//end step()

	/**
	 * A four-step template sent for a stored three-step route updates that route and starts nothing.
	 *
	 * @return void
	 */
	public function testAnEditedTemplateWithoutASubjectTouchesNoRun(): void {
		$stored = [
			'id'                => 'route-7',
			'sourceApp'         => 'dossiq',
			'externalReference' => 'voorstel-12',
			'name'              => 'Parafering',
			'steps'             => [self::step(order: 1, actor: 'sanne'), self::step(order: 2, actor: 'pieter'), self::step(order: 3, actor: 'annemiek')],
		];

		$saved = [];
		$store = $this->createMock(type: RegisterObjectStore::class);
		$store->method('findAll')->willReturn([$stored]);
		$store->expects($this->once())->method('save')->willReturnCallback(
			static function (string $schema, array $object, ?string $uuid = null) use (&$saved): array {
				$saved = ['schema' => $schema, 'uuid' => $uuid, 'steps' => $object['steps']];
				return (['id' => (string)$uuid] + $object);
			}
		);

		$engine = $this->createMock(type: ApprovalRouteService::class);
		$engine->expects($this->never())->method('runStepsFor');
		$engine->expects($this->never())->method('stagesFor');

		$flows = $this->createMock(type: ApprovalRouteFlowStarter::class);
		$flows->expects($this->never())->method('send');

		$gateway = $this->createMock(type: ApprovalFlowGateway::class);
		$gateway->expects($this->never())->method('completeTask');
		$gateway->expects($this->never())->method('delegateTask');

		$service = new ApprovalRouteCommandService(store: $store, engine: $engine, flows: $flows, gateway: $gateway);

		$answer = $service->holdRoute(
			sourceApp: 'dossiq',
			externalReference: 'voorstel-12',
			template: [
				'name'  => 'Parafering',
				'steps' => [
					self::step(order: 1, actor: 'sanne'),
					self::step(order: 2, actor: 'pieter'),
					self::step(order: 3, actor: 'annemiek'),
					self::step(order: 4, actor: 'directeur'),
				],
			]
		);

		$this->assertSame(expected: ['id' => 'route-7', 'created' => false, 'stageCount' => 0], actual: $answer);
		$this->assertSame(expected: 'route-7', actual: $saved['uuid'], message: 'the stored route is updated, not a second one made');
		$this->assertCount(expectedCount: 4, haystack: $saved['steps'], message: 'the template itself takes the new step');
	}//end testAnEditedTemplateWithoutASubjectTouchesNoRun()
}//end class
