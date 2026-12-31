<?php

/**
 * PositionPrincipalResolver: whoever holds a position today answers a flow step.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/person-and-membership/spec.md#requirement-a-flow-step-can-name-a-position
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Flow;

use OCA\Decidiq\Flow\DecidiqPrincipalResolverListener;
use OCA\Decidiq\Flow\PositionPrincipalResolver;
use OCA\Decidiq\Tests\Unit\Support\WrittenRoundWorld;
use OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The `position` type resolves a position-type id to the users holding it on the day.
 */
#[CoversClass(\OCA\Decidiq\Flow\PositionPrincipalResolver::class)]
#[CoversClass(\OCA\Decidiq\Flow\DecidiqPrincipalResolverListener::class)]
class PositionPrincipalResolverTest extends TestCase {

	/**
	 * The in-memory register.
	 *
	 * @var WrittenRoundWorld
	 */
	private WrittenRoundWorld $world;

	/**
	 * A chair held by Fatima since January, held by Joost until yesterday, a vice-chair held by Pieter from next month,
	 * and a chair hold of a person without a Nextcloud account.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->world = new WrittenRoundWorld(test: $this);
		$this->world->rows['person'] = [
			'p-fatima' => ['id' => 'p-fatima', 'nextcloudUserId' => 'fatima'],
			'p-joost'  => ['id' => 'p-joost', 'nextcloudUserId' => 'joost'],
			'p-pieter' => ['id' => 'p-pieter', 'nextcloudUserId' => 'pieter'],
			'p-extern' => ['id' => 'p-extern'],
		];
		$this->world->rows['membership'] = [
			'm-fatima' => ['id' => 'm-fatima', 'person' => 'p-fatima'],
			'm-joost'  => ['id' => 'm-joost', 'person' => ['id' => 'p-joost']],
			'm-pieter' => ['id' => 'm-pieter', 'person' => 'p-pieter'],
			'm-extern' => ['id' => 'm-extern', 'person' => 'p-extern'],
		];
		$this->world->rows['position-hold'] = [
			'h1' => ['id' => 'h1', 'position' => 'chair', 'membership' => 'm-fatima', 'startDate' => '2026-01-01'],
			'h2' => ['id' => 'h2', 'position' => 'chair', 'membership' => 'm-joost', 'startDate' => '2022-01-01', 'endDate' => '2026-12-04'],
			'h3' => ['id' => 'h3', 'position' => 'vice-chair', 'membership' => 'm-pieter', 'startDate' => '2027-01-01'],
			'h4' => ['id' => 'h4', 'position' => 'chair', 'membership' => 'm-extern', 'startDate' => '2026-01-01'],
		];
	}//end setUp()

	/**
	 * The resolver judging holds on a fixed day.
	 *
	 * @param string $today The day, Y-m-d.
	 *
	 * @return PositionPrincipalResolver The resolver.
	 */
	private function resolver(string $today = '2026-12-05'): PositionPrincipalResolver {
		return new PositionPrincipalResolver(objectService: $this->world->objectService(), today: $today);
	}//end resolver()

	/**
	 * The type is `position`.
	 *
	 * @return void
	 */
	public function testTheTypeIsPosition(): void {
		$this->assertSame(expected: 'position', actual: $this->resolver()->type());
	}//end testTheTypeIsPosition()

	/**
	 * Today's holder with an account answers; an ended hold and a holder without an account do not.
	 *
	 * @return void
	 */
	public function testTodaysHolderAnswers(): void {
		$this->assertSame(expected: ['fatima'], actual: $this->resolver()->resolve(id: ' chair '));
		$this->assertSame(
			expected: ['register' => 'decidiq', 'schema' => 'position-hold', 'position' => 'chair'],
			actual: $this->world->queries[0]['filters']
		);
	}//end testTodaysHolderAnswers()

	/**
	 * The holder follows the day: on the last day of a hold it still counts, the day after it does not.
	 *
	 * @return void
	 */
	public function testTheHolderFollowsTheDay(): void {
		$this->assertSame(expected: ['fatima', 'joost'], actual: $this->resolver(today: '2026-12-04')->resolve(id: 'chair'));
		$this->assertSame(expected: [], actual: $this->resolver()->resolve(id: 'vice-chair'));
		$this->assertSame(expected: ['pieter'], actual: $this->resolver(today: '2027-01-01')->resolve(id: 'vice-chair'));
	}//end testTheHolderFollowsTheDay()

	/**
	 * An unknown position and an empty id resolve to nobody.
	 *
	 * @return void
	 */
	public function testNobodyForAnUnknownPositionOrAnEmptyId(): void {
		$this->assertSame(expected: [], actual: $this->resolver()->resolve(id: 'treasurer'));
		$this->assertSame(expected: [], actual: $this->resolver()->resolve(id: ''));
	}//end testNobodyForAnUnknownPositionOrAnEmptyId()

	/**
	 * A hold runs from its start date through its end date.
	 *
	 * @return void
	 */
	public function testAHoldRunsFromStartThroughEnd(): void {
		$hold = ['startDate' => '2026-01-01', 'endDate' => '2026-06-30T00:00:00+00:00'];

		$this->assertFalse(condition: PositionPrincipalResolver::holdsOn(hold: $hold, day: '2025-12-31'));
		$this->assertTrue(condition: PositionPrincipalResolver::holdsOn(hold: $hold, day: '2026-06-30'));
		$this->assertFalse(condition: PositionPrincipalResolver::holdsOn(hold: $hold, day: '2026-07-01'));
		$this->assertFalse(condition: PositionPrincipalResolver::holdsOn(hold: [], day: '2026-07-01'));
	}//end testAHoldRunsFromStartThroughEnd()

	/**
	 * A hold whose membership or person is missing, or whose reference is unreadable, names nobody.
	 *
	 * @return void
	 */
	public function testABrokenChainOfReferencesNamesNobody(): void {
		$this->world->rows['membership']['m-orphan'] = ['id' => 'm-orphan', 'person' => 'p-gone'];
		$this->world->rows['membership']['m-odd']    = ['id' => 'm-odd', 'person' => ['id' => ['nested']]];
		$this->world->rows['position-hold'] = [
			'h1' => ['id' => 'h1', 'position' => 'clerk', 'membership' => 'm-gone', 'startDate' => '2026-01-01'],
			'h2' => ['id' => 'h2', 'position' => 'clerk', 'membership' => 'm-orphan', 'startDate' => '2026-01-01'],
			'h3' => ['id' => 'h3', 'position' => 'clerk', 'membership' => 'm-odd', 'startDate' => '2026-01-01'],
			'h4' => ['id' => 'h4', 'position' => 'clerk', 'startDate' => '2026-01-01'],
			'h5' => ['id' => 'h5', 'position' => 'clerk', 'membership' => 'm-pieter', 'startDate' => '2026-01-01'],
		];

		$this->assertSame(['pieter'], $this->resolver()->resolve('clerk'));
	}//end testABrokenChainOfReferencesNamesNobody()

	/**
	 * The listener registers the resolver on the engine's event and ignores other events.
	 *
	 * @return void
	 */
	public function testTheListenerContributesThePositionType(): void {
		$resolver = $this->resolver();
		$listener = new DecidiqPrincipalResolverListener(resolver: $resolver, logger: new NullLogger());

		// OpenRegister's real event takes its registry and hands every
		// contribution to it; the test stub keeps them in its own $resolvers.
		$registryClass = 'OCA\\OpenRegister\\Service\\Flow\\Principal\\PrincipalResolverRegistry';
		$registry      = null;
		if (property_exists(object_or_class: RegisterPrincipalResolversEvent::class, property: 'resolvers') === false) {
			$registry = new $registryClass($this->createMock(IEventDispatcher::class), new NullLogger());
			$event    = new RegisterPrincipalResolversEvent(registry: $registry);
		} else {
			$event = new RegisterPrincipalResolversEvent();
		}

		$listener->handle(event: new Event());
		$listener->handle(event: $event);
		$listener->handle(event: $event);

		if ($registry !== null) {
			$this->assertSame(expected: ['position'], actual: $registry->types());
			return;
		}

		$this->assertSame(expected: ['position' => $resolver], actual: $event->resolvers);
	}//end testTheListenerContributesThePositionType()
}//end class
