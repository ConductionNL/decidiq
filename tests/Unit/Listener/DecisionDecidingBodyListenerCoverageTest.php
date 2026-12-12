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

use OCA\Decidiq\Listener\DecisionDecidingBodyListener;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A creating event that carries no object.
 *
 * @covers \OCA\Decidiq\Listener\DecisionDecidingBodyListener
 */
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
		$event = new ObjectCreatingEvent(null);

		(new DecisionDecidingBodyListener($objects, new NullLogger()))->handle($event);

		self::assertSame([], $event->getModifiedData());
	}//end testAnEventWithoutAnObjectFillsNothing()
}//end class
