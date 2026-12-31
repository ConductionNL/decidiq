<?php

/**
 * Edge-case tests for GoverningDocumentCurrentDateListener.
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
use OCA\Decidiq\Kernel\Contracts\GoverningDocumentConsolidatorInterface;
use OCA\Decidiq\Listener\GoverningDocumentCurrentDateListener;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Events without an object, and events that are not after-save events.
 */
#[CoversClass(\OCA\Decidiq\Listener\GoverningDocumentCurrentDateListener::class)]
class GoverningDocumentCurrentDateListenerCoverageTest extends TestCase {

	/**
	 * A created event without an object, and a before-save event, record nothing.
	 *
	 * @return void
	 */
	public function testNoObjectOrAnotherEventRecordsNothing(): void {
		$consolidation = $this->createMock(GoverningDocumentConsolidatorInterface::class);
		$consolidation->expects(self::never())->method('recordCurrentEffectiveDate');
		$listener = new GoverningDocumentCurrentDateListener($consolidation, new NullLogger());

		$entity = new ObjectEntity();
		$entity->setObject(['document' => 'doc', 'status' => 'in-effect', 'effectiveDate' => '2026-01-01']);
		$creating = new ObjectCreatingEvent($entity);
		$listener->handle(new Event());
		$listener->handle($creating);

		self::assertFalse($creating->isPropagationStopped());
	}//end testNoObjectOrAnotherEventRecordsNothing()
}//end class
