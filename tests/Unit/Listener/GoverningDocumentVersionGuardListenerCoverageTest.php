<?php

/**
 * Edge-case tests for GoverningDocumentVersionGuardListener.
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
use OCA\Decidiq\Listener\GoverningDocumentVersionGuardListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An event without an object, and a check that fails unexpectedly.
 */
#[CoversClass(\OCA\Decidiq\Listener\GoverningDocumentVersionGuardListener::class)]
#[UsesClass(\OCA\Decidiq\Listener\SaveGuardEvent::class)]
#[UsesClass(\OCA\Decidiq\Listener\EntityPayloadReader::class)]
class GoverningDocumentVersionGuardListenerCoverageTest extends TestCase {

	/**
	 * An event that carries no object is not checked.
	 *
	 * @return void
	 */
	public function testAnEventWithoutAnObjectIsNotChecked(): void {
		$consolidation = $this->createMock(GoverningDocumentConsolidatorInterface::class);
		$consolidation->expects(self::never())->method('assertAcceptable');
		$listener = new GoverningDocumentVersionGuardListener($consolidation, $this->createMock(LoggerInterface::class));

		$event = new Event();
		$listener->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAnEventWithoutAnObjectIsNotChecked()

	/**
	 * An unexpected failure of the check is logged and refuses the save.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureRefusesTheSave(): void {
		$consolidation = $this->createMock(GoverningDocumentConsolidatorInterface::class);
		$consolidation->expects(self::once())->method('assertAcceptable')
			->with(['document' => 'doc', 'versionNumber' => 2, 'id' => 'v2'])
			->willThrowException(new RuntimeException('database gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with('Decidiq: a governing-document version could not be checked', ['error' => 'database gone']);
		$listener = new GoverningDocumentVersionGuardListener($consolidation, $logger);

		$entity = new ObjectEntity();
		$entity->setUuid('v2');
		$entity->setObject(['document' => 'doc', 'versionNumber' => 2]);
		$event = new ObjectCreatingEvent($entity);
		$listener->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(
			'The version was not saved: it could not be checked against the other versions of its document. Try again in a moment.',
			$event->getErrors()['message']
		);
	}//end testAnUnexpectedFailureRefusesTheSave()
}//end class
