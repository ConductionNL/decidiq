<?php

/**
 * decidiq's part of the voorbeeldzaken example set: the demo-sized way a
 * policy note goes from submission to a recorded decision.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Service\ApprovalRouteFlowCapabilities;
use OCA\Decidiq\Service\ApprovalRouteFlowCompiler;
use PHPUnit\Framework\TestCase;

/**
 * The route and the draft decision of the ministry movie.
 */
class ExampleSetVoorbeeldzakenRouteTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/example-sets/voorbeeldzaken.json';

	/**
	 * The fragment's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$data = json_decode((string) file_get_contents(self::FRAGMENT), true);
		$this->assertIsArray($data);
		$this->assertSame('voorbeeldzaken', $data['set']);
		$this->assertSame(['dossiq'], $data['after'], 'the decision looks up the dossiq case, so dossiq installs first');
		return array_column($data['objects'], null, 'key');
	}//end objects()

	/**
	 * Daan advises, then Hans decides: two steps that name their people.
	 *
	 * @return void
	 */
	public function testTheRouteIsAdviceThenADecisionByNamedPeople(): void {
		$route = $this->objects()['mvz-route-nota-advies-vaststelling'];
		$this->assertSame('approval-route', $route['schema']);
		$this->assertSame('decision', $route['data']['subjectType']);
		$this->assertTrue($route['data']['active']);
		$steps = $route['data']['steps'];
		$this->assertSame(['advisory', 'decisive'], array_column($steps, 'stageType'));
		$this->assertSame(['person', 'person'], array_column($steps, 'actorType'));
		$this->assertSame(['{{cast:daan.uid}}', '{{cast:hans.uid}}'], array_column($steps, 'actor'));
		$this->assertArrayNotHasKey('slug', $route['data'], 'slug is no approval-route property and is not kept');
	}//end testTheRouteIsAdviceThenADecisionByNamedPeople()

	/**
	 * The route compiles to a flow the engine accepts: two user tasks.
	 *
	 * @return void
	 */
	public function testTheRouteCompiles(): void {
		$route = $this->objects()['mvz-route-nota-advies-vaststelling']['data'];
		$route['id'] = 'route-mvz';
		$flow = (new ApprovalRouteFlowCompiler(new ApprovalRouteFlowCapabilities(ApprovalRouteFlowCapabilities::ALL)))->compile($route);
		$tasks = array_filter($flow['nodes'], static fn (array $node): bool => $node['type'] === ApprovalRouteFlowCompiler::TYPE_TASK);
		$this->assertCount(2, $tasks);
	}//end testTheRouteCompiles()

	/**
	 * The decision is Wouter's draft about the Wdto policy note case.
	 *
	 * @return void
	 */
	public function testTheDecisionIsWoutersDraftOnTheWdtoCase(): void {
		$decision = $this->objects()['mvz-besluit-nota-wdto'];
		$this->assertSame('{{cast:wouter.uid}}', $decision['owner']);
		$this->assertSame('draft', $decision['data']['lifecycle']);
		$this->assertSame('policy', $decision['data']['decisionType']);
		$this->assertSame(['identifier' => 'MVZ-2026-4021'], $decision['lookups']['case']['where']);
		$this->assertSame('{{lookup:case}}', $decision['data']['subjectId']);
	}//end testTheDecisionIsWoutersDraftOnTheWdtoCase()
}//end class
