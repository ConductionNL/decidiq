<?php

/**
 * decidiq's part of the frankendesk example set: the demo-sized way a
 * policy brief goes from submission to a recorded decision (English movie).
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
 * The route and the draft decision of the La Frankendesk movie.
 */
class ExampleSetFrankendeskRouteTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/example-sets/frankendesk.json';

	/**
	 * The fragment's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$data = json_decode((string) file_get_contents(self::FRAGMENT), true);
		$this->assertIsArray($data);
		$this->assertSame('frankendesk', $data['set']);
		$this->assertSame(['dossiq'], $data['after'], 'the decision looks up the dossiq case, so dossiq installs first');
		return array_column($data['objects'], null, 'key');
	}//end objects()

	/**
	 * Matteo advises, then Lukas signs off: two steps that name their people.
	 *
	 * @return void
	 */
	public function testTheRouteIsAdviceThenADecisionByNamedPeople(): void {
		$route = $this->objects()['fd-route-policy-brief-advice-sign-off'];
		$this->assertSame('approval-route', $route['schema']);
		$this->assertSame('decision', $route['data']['subjectType']);
		$this->assertTrue($route['data']['active']);
		$steps = $route['data']['steps'];
		$this->assertSame(['advisory', 'decisive'], array_column($steps, 'stageType'));
		$this->assertSame(['person', 'person'], array_column($steps, 'actorType'));
		$this->assertSame(['{{cast:matteo.uid}}', '{{cast:lukas.uid}}'], array_column($steps, 'actor'));
		$this->assertArrayNotHasKey('slug', $route['data'], 'slug is no approval-route property and is not kept');
	}//end testTheRouteIsAdviceThenADecisionByNamedPeople()

	/**
	 * The route compiles to a flow the engine accepts: two user tasks.
	 *
	 * @return void
	 */
	public function testTheRouteCompiles(): void {
		$route = $this->objects()['fd-route-policy-brief-advice-sign-off']['data'];
		$route['id'] = 'route-fd';
		$flow = (new ApprovalRouteFlowCompiler(new ApprovalRouteFlowCapabilities(ApprovalRouteFlowCapabilities::ALL)))->compile($route);
		$tasks = array_filter($flow['nodes'], static fn (array $node): bool => $node['type'] === ApprovalRouteFlowCompiler::TYPE_TASK);
		$this->assertCount(2, $tasks);
	}//end testTheRouteCompiles()

	/**
	 * The decision is Inês's draft about the hot-desking policy case.
	 *
	 * @return void
	 */
	public function testTheDecisionIsInesDraftOnThePolicyCase(): void {
		$decision = $this->objects()['fd-decision-hot-desking-policy'];
		$this->assertSame('{{cast:ines.uid}}', $decision['owner']);
		$this->assertSame('draft', $decision['data']['lifecycle']);
		$this->assertSame('policy', $decision['data']['decisionType']);
		$this->assertSame(['identifier' => '2026-0421'], $decision['lookups']['case']['where']);
		$this->assertSame('{{lookup:case}}', $decision['data']['subjectId']);
	}//end testTheDecisionIsInesDraftOnThePolicyCase()
}//end class
