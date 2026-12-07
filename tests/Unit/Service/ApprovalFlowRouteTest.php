<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\ApprovalFlowRoute;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A route as the caller sent it, prepared for the flow compiler.
 *
 * @covers \OCA\Decidiq\Service\ApprovalFlowRoute
 * @uses   \OCA\Decidiq\Service\ApprovalNomination
 * @uses   \OCA\Decidiq\Service\ApprovalRouteStepMapper
 * @uses   \OCA\Decidiq\Service\WorkingDayDeadlineSplitter
 *
 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
 */
class ApprovalFlowRouteTest extends TestCase {

	/**
	 * A preparer whose group manager says who is in which group.
	 *
	 * @param array<string, list<string>> $members The members, by group.
	 *
	 * @return ApprovalFlowRoute The preparer.
	 */
	private function prepare(array $members=[]): ApprovalFlowRoute {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $user, string $group): bool => in_array(needle: $user, haystack: ($members[$group] ?? []), strict: true)
		);

		return new ApprovalFlowRoute(groups: $groups);
	}//end prepare()

	/**
	 * An ad-hoc route is one mandatory endorsement per named person, each once, in the order first named.
	 *
	 * @return void
	 */
	public function testAnAdhocRouteIsOneEndorsementPerNamedPerson(): void {
		$route = [
			'origin' => 'adhoc',
			'name'   => 'Collegiale toets',
			'steps'  => [['order' => 2, 'actor' => 'wouter'], ['order' => 1, 'actor' => 'sanne'], ['order' => 3, 'actor' => 'sanne']],
		];

		$prepared = $this->prepare()->forFlow(route: $route, request: []);

		$this->assertSame(expected: 'adhoc', actual: $prepared['origin']);
		$this->assertSame(expected: 'Collegiale toets', actual: $prepared['name']);
		$this->assertSame(expected: ['sanne', 'wouter'], actual: array_column($prepared['steps'], 'actor'));
		$this->assertSame(expected: [1, 2], actual: array_column($prepared['steps'], 'order'));
		$this->assertSame(expected: ['endorsement', 'endorsement'], actual: array_column($prepared['steps'], 'stageType'));
		$this->assertSame(expected: [], actual: array_column($prepared['steps'], 'dueAt'), message: 'no deadline, no due dates');
	}//end testAnAdhocRouteIsOneEndorsementPerNamedPerson()

	/**
	 * A deadline for the whole ad-hoc route is divided over its steps, the last due at the deadline.
	 *
	 * @return void
	 */
	public function testAnAdhocDeadlineIsDividedOverTheSteps(): void {
		$route = ['origin' => 'adhoc', 'steps' => [['actor' => 'sanne'], ['actor' => 'wouter']]];

		$prepared = $this->prepare()->forFlow(
			route: $route,
			request: ['deadline' => '2026-12-18T17:00:00+01:00', 'now' => new DateTimeImmutable('2026-12-07T09:00:00+01:00')]
		);
		$dueAt    = array_column($prepared['steps'], 'dueAt');

		$this->assertCount(expectedCount: 2, haystack: $dueAt);
		$this->assertLessThan(expected: $dueAt[1], actual: $dueAt[0]);
		$this->assertSame(expected: '2026-12-18', actual: substr(string: $dueAt[1], offset: 0, length: 10));
	}//end testAnAdhocDeadlineIsDividedOverTheSteps()

	/**
	 * An ad-hoc route naming nobody, or with an unreadable deadline, is refused.
	 *
	 * @return void
	 */
	public function testAnAdhocRouteNeedsAPersonAndAReadableDeadline(): void {
		try {
			$this->prepare()->forFlow(route: ['origin' => 'adhoc', 'steps' => [['actor' => ' ']]], request: []);
			$this->fail(message: 'a route naming nobody must be refused');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'A route held from named people needs at least one person.', actual: $e->getMessage());
		}

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'That deadline could not be read as a date.');
		$this->prepare()->forFlow(route: ['origin' => 'adhoc', 'steps' => [['actor' => 'sanne']]], request: ['deadline' => 'next week-ish']);
	}//end testAnAdhocRouteNeedsAPersonAndAReadableDeadline()

	/**
	 * A nominated approver is the person on their step; the group stays off the compiled step.
	 *
	 * @return void
	 */
	public function testANomineeIsThePersonOnTheirStep(): void {
		$route = [
			'id'          => 'route-1',
			'nominations' => [1 => 'mallory'],
			'steps'       => [
				['order' => 1, 'stageType' => 'endorsement', 'actorType' => 'role', 'actor' => 'juristen', 'nominationGroup' => 'juristen'],
				['order' => 2, 'stageType' => 'decisive', 'actorType' => 'body', 'actor' => 'college'],
			],
		];

		$prepared = $this->prepare(members: ['juristen' => ['lisa']])->forFlow(
			route: $route,
			request: ['nominations' => [1 => 'lisa'], 'requester' => 'sanne']
		);

		$this->assertArrayNotHasKey(key: 'nominations', array: $prepared, message: 'nominees in the route body are not used');
		$this->assertSame(expected: 'person', actual: $prepared['steps'][0]['actorType']);
		$this->assertSame(expected: 'lisa', actual: $prepared['steps'][0]['actor']);
		$this->assertSame(expected: 'sanne', actual: $prepared['steps'][0]['nominatedBy']);
		$this->assertArrayNotHasKey(key: 'nominationGroup', array: $prepared['steps'][0]);
		$this->assertSame(expected: $route['steps'][1], actual: $prepared['steps'][1]);
	}//end testANomineeIsThePersonOnTheirStep()

	/**
	 * A nominee outside the step's group is refused before anything is compiled.
	 *
	 * @return void
	 */
	public function testANomineeOutsideTheGroupIsRefused(): void {
		$route = ['steps' => [['order' => 1, 'label' => 'Juridische toets', 'actor' => 'juristen', 'nominationGroup' => 'juristen']]];

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Juridische toets" takes an approver from the group juristen, and mallory is not in it.');
		$this->prepare(members: ['juristen' => ['lisa']])->forFlow(route: $route, request: ['nominations' => ['1' => 'mallory']]);
	}//end testANomineeOutsideTheGroupIsRefused()

	/**
	 * An open old-engine stage refuses the send; concluded stages are history.
	 *
	 * @return void
	 */
	public function testOnlyAnOpenOldEngineStageRefusesTheSend(): void {
		$prepare = $this->prepare();
		$prepare->refuseOpenStages(stages: [['status' => 'completed'], ['status' => 'rejected']]);

		foreach (['active', 'pending'] as $status) {
			try {
				$prepare->refuseOpenStages(stages: [['status' => 'completed'], ['status' => $status]]);
				$this->fail(message: $status.' must refuse the send');
			} catch (RuntimeException $e) {
				$this->assertStringContainsString(needle: 'started before routes ran as flows', haystack: $e->getMessage());
			}
		}
	}//end testOnlyAnOpenOldEngineStageRefusesTheSend()
}//end class
