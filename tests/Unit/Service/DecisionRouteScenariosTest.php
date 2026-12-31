<?php

/**
 * Scenarios of the decision-route spec that are not a page: route completion
 * and the substitute of an approver who is away.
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
 * @spec openspec/specs/decision-route/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\ApprovalAbsences;
use OCA\Decidiq\Service\ApprovalFlowRoute;
use OCA\Decidiq\Service\ApprovalRouteFlowCapabilities;
use OCA\Decidiq\Service\ApprovalRouteFlowCompiler;
use OCA\Decidiq\Service\NotificationPreferenceService;
use OCA\Decidiq\Service\OpenRegisterNotificationPreferenceSync;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Decision-route scenarios proven below the page.
 *
 * @spec openspec/specs/decision-route/spec.md
 */
class DecisionRouteScenariosTest extends TestCase {

	/**
	 * The shipped routeComplete expression of Decision.
	 *
	 * @return array<string, mixed>
	 */
	private static function routeCompleteExpression(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/decidesk_register.json'),
			true
		);

		return $register['components']['schemas']['Decision']['x-openregister-calculations']['routeComplete']['expression'];
	}//end routeCompleteExpression()

	/**
	 * Evaluate a calculation node with the operators the shipped expression uses.
	 *
	 * @param mixed $node The node.
	 * @param array<string, mixed> $aggregates The @aggregate values.
	 *
	 * @return mixed The value.
	 */
	private static function evaluate(mixed $node, array $aggregates): mixed {
		if (is_array($node) === false) {
			return $node;
		}

		$op = array_key_first($node);
		$args = $node[$op];
		if ($op === 'prop') {
			return $aggregates[substr($args, strlen('@aggregate.'))] ?? null;
		}

		$values = array_map(static fn ($arg) => self::evaluate($arg, $aggregates), $args);

		return match ($op) {
			'and' => array_reduce($values, static fn ($carry, $v) => $carry && (bool)$v, true),
			'gt' => $values[0] > $values[1],
			'gte' => $values[0] >= $values[1],
			'+' => array_sum($values),
			default => throw new RuntimeException('operator not expected in routeComplete: ' . $op),
		};
	}//end evaluate()

	/**
	 * Scenario: routeComplete when all stages are resolved. Three stages, decided
	 * or skipped, make the shipped expression true; one still active, or no route
	 * at all, keeps it false.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md#requirement-declarative-route-progress-and-currentstage
	 */
	public function testRouteCompleteWhenAllStagesAreResolved(): void {
		$expression = self::routeCompleteExpression();

		self::assertTrue(self::evaluate($expression, ['stageCount' => 3, 'decidedStageCount' => 2, 'skippedStageCount' => 1]));
		self::assertTrue(self::evaluate($expression, ['stageCount' => 3, 'decidedStageCount' => 3, 'skippedStageCount' => 0]));
		self::assertFalse(self::evaluate($expression, ['stageCount' => 3, 'decidedStageCount' => 2, 'skippedStageCount' => 0]));
		self::assertFalse(self::evaluate($expression, ['stageCount' => 0, 'decidedStageCount' => 0, 'skippedStageCount' => 0]), 'no route is not a complete route');

	}//end testRouteCompleteWhenAllStagesAreResolved()

	/**
	 * Preferences where Anna is away from 1 to 14 August 2026 with Pieter as her substitute.
	 *
	 * @return NotificationPreferenceService
	 */
	private function annaAwayWithPieter(): NotificationPreferenceService {
		$preferences = $this->getMockBuilder(NotificationPreferenceService::class)
			->setConstructorArgs(
				[
					$this->createMock(ContainerInterface::class),
					$this->createMock(LoggerInterface::class),
					$this->createMock(OpenRegisterNotificationPreferenceSync::class),
				]
			)
			->onlyMethods(['findPreference'])
			->getMock();
		$preferences->method('findPreference')->willReturnCallback(
			static fn (string $personId): ?array => $personId === 'anna' ? ['delegate' => 'pieter', 'delegationFrom' => '2026-08-01', 'delegationUntil' => '2026-08-14'] : null
		);

		return $preferences;
	}//end annaAwayWithPieter()

	/**
	 * The task node a compiled flow gives a step.
	 *
	 * @param array<string, mixed> $flow The flow.
	 * @param string $id The node id.
	 *
	 * @return array<string, mixed>
	 */
	private static function node(array $flow, string $id): array {
		foreach ($flow['nodes'] as $node) {
			if ($node['id'] === $id) {
				return $node;
			}
		}

		self::fail('No node ' . $id);
	}//end node()

	/**
	 * A two-step route whose second step is Anna's.
	 *
	 * @return array<string, mixed>
	 */
	private static function routeToAnna(): array {
		return [
			'id' => 'route-anna',
			'name' => 'Voorstel via Anna',
			'steps' => [
				['order' => 1, 'stageType' => 'advisory', 'actorType' => 'body', 'actor' => 'college', 'label' => 'College'],
				['order' => 2, 'stageType' => 'endorsement', 'actorType' => 'person', 'actor' => 'anna', 'label' => 'Anna'],
			],
		];
	}//end routeToAnna()

	/**
	 * Scenario: Pieter approves for Anna. A proposal reaching Anna's step on
	 * 5 August names Pieter as substitute, offers the step's task to both, and
	 * notifies both; on 20 August, after her absence, it is Anna's alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md#requirement-req-ras-001-a-substitute-approves-while-someone-is-away
	 */
	public function testPieterApprovesForAnna(): void {
		$preferences = $this->annaAwayWithPieter();
		$flowRoute = new ApprovalFlowRoute(absences: new ApprovalAbsences($preferences));
		$compiler = new ApprovalRouteFlowCompiler(new ApprovalRouteFlowCapabilities([]));

		$during = $flowRoute->withSubstitutes(self::routeToAnna(), new DateTimeImmutable('2026-08-05T10:00:00Z'));
		self::assertSame('pieter', $during['steps'][1]['substitute']);
		self::assertArrayNotHasKey('substitute', $during['steps'][0], 'a body step has no substitute');

		$config = self::node($compiler->compile($during), 'step-2-1')['config'];
		self::assertSame(['anna', 'pieter'], $config['candidateUsers'], 'both may sign; whoever signs first closes the step');
		self::assertArrayNotHasKey('assignee', $config);

		$after = $flowRoute->withSubstitutes(self::routeToAnna(), new DateTimeImmutable('2026-08-20T10:00:00Z'));
		self::assertArrayNotHasKey('substitute', $after['steps'][1]);
		self::assertSame('anna', self::node($compiler->compile($after), 'step-2-1')['config']['assignee']);

		// Both are notified: during an absence that covers today, Anna's notices go to her and Pieter.
		$today = new DateTimeImmutable();
		$now = $this->getMockBuilder(NotificationPreferenceService::class)
			->setConstructorArgs(
				[
					$this->createMock(ContainerInterface::class),
					$this->createMock(LoggerInterface::class),
					$this->createMock(OpenRegisterNotificationPreferenceSync::class),
				]
			)
			->onlyMethods(['findPreference'])
			->getMock();
		$now->method('findPreference')->willReturn(
			['delegate' => 'pieter', 'delegationFrom' => $today->modify('-2 days')->format('Y-m-d'), 'delegationUntil' => $today->modify('+7 days')->format('Y-m-d')]
		);
		self::assertSame(['anna', 'pieter'], $now->getNotificationRecipients('anna'));

	}//end testPieterApprovesForAnna()

	/**
	 * Scenario: The substitute signs. The step's task is offered to Anna and
	 * Pieter only, so an approval by Jan, who is neither, has no task to complete.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md#requirement-req-ras-002-the-server-lets-a-steps-substitute-act
	 */
	public function testTheSubstituteSignsAndNobodyElse(): void {
		$route = self::routeToAnna();
		$route['steps'][1][ApprovalRouteFlowCompiler::SUBSTITUTE_KEY] = 'pieter';

		$config = self::node((new ApprovalRouteFlowCompiler(new ApprovalRouteFlowCapabilities([])))->compile($route), 'step-2-1')['config'];

		self::assertContains('pieter', $config['candidateUsers']);
		self::assertContains('anna', $config['candidateUsers']);
		self::assertNotContains('jan', $config['candidateUsers']);
		self::assertArrayNotHasKey('candidateRole', $config, 'a role pool would let anyone holding it sign');

	}//end testTheSubstituteSignsAndNobodyElse()
}//end class
