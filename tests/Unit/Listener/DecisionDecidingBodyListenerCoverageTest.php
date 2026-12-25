<?php

/**
 * Edge-case tests for DecisionDecidingBodyListener.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCP\EventDispatcher\Event;
use OCA\Decidiq\Listener\DecisionDecidingBodyListener;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A creating event that carries no object.
 */
#[CoversClass(\OCA\Decidiq\Listener\DecisionDecidingBodyListener::class)]
class DecisionDecidingBodyListenerCoverageTest extends TestCase {

	/**
	 * A creating event without an object fills nothing and reads nothing.
	 *
	 * @return void
	 */
	public function testAnEventWithoutAnObjectFillsNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::never())->method('find');
		$objects->expects(self::never())->method('findAll');
		$event = new Event();

		(new DecisionDecidingBodyListener($objects, new NullLogger()))->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAnEventWithoutAnObjectFillsNothing()
}//end class
