<?php

/**
 * The version write path calls the governing-document version rules before a version is saved.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Listener\GoverningDocumentVersionGuardListener;
use OCA\Decidiq\Listener\Registrar\ObjectListenerRegistrar;
use OCA\Decidiq\Service\GoverningDocumentConsolidationService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\Decidiq\Tests\Support\ObjectSubscriptions;
use OCA\Decidiq\Service\GoverningDocument\GoverningDocumentProjection;
use OCA\Decidiq\Service\GoverningDocument\GoverningDocumentRules;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Through the listener and the real rules; deleting the call site or the
 * subscription turns a test red, not only deleting the rule.
 */
#[CoversClass(\OCA\Decidiq\Listener\GoverningDocumentVersionGuardListener::class)]
#[CoversClass(\OCA\Decidiq\Service\GoverningDocumentConsolidationService::class)]
#[CoversClass(\OCA\Decidiq\Listener\Registrar\ObjectListenerRegistrar::class)]
#[UsesClass(\OCA\Decidiq\Listener\EntityPayloadReader::class)]
#[UsesClass(\OCA\Decidiq\Listener\SaveGuardEvent::class)]
#[CoversClass(GoverningDocumentProjection::class)]
#[CoversClass(GoverningDocumentRules::class)]
class GoverningDocumentVersionGuardListenerTest extends TestCase {

	/**
	 * An entity double carrying a record.
	 *
	 * @param array<string, mixed> $row  The record.
	 * @param string|null          $uuid Its uuid, when it has one.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row, ?string $uuid = null): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($row);
		$entity->method('jsonSerialize')->willReturn($row);
		$entity->method('getUuid')->willReturn($uuid);
		return $entity;
	}//end entity()

	/**
	 * The listener over a document whose version 1 is in effect from 2022-01-01.
	 *
	 * @param bool $broken Whether reading the versions fails.
	 *
	 * @return GoverningDocumentVersionGuardListener
	 */
	private function listener(bool $broken = false): GoverningDocumentVersionGuardListener {
		$objects = $this->createMock(ObjectServiceInterface::class);
		if ($broken === true) {
			$objects->method('findAll')->willThrowException(new \RuntimeException('database gone'));
		} else {
			$objects->method('findAll')->willReturn(
				['results' => [['id' => 'v1', 'document' => 'doc', 'versionNumber' => 1, 'effectiveDate' => '2022-01-01', 'status' => 'in-effect']]]
			);
		}

		// One decision exists: `besluit`.
		$decisions = ['besluit' => $this->entity(row: ['id' => 'besluit'])];
		$objects->method('find')->willReturnCallback(
			static fn (int|string $id): ?ObjectEntity => ($decisions[(string)$id] ?? null)
		);

		return new GoverningDocumentVersionGuardListener(new GoverningDocumentConsolidationService($objects), new NullLogger());
	}//end listener()

	/**
	 * An amendment without its decision is stopped before it is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governing-documents-register/spec.md#scenario-amendment-version-without-enacting-decision-refused
	 */
	public function testAnAmendmentWithoutItsDecisionIsStoppedBeforeItIsSaved(): void {
		$event = new ObjectCreatingEvent($this->entity(['_schemaSlug' => 'governing-document-versie', 'document' => 'doc', 'versionNumber' => 2, 'status' => 'draft']));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertStringContainsString('must name the decision that enacted it', (string)$event->getErrors()['message']);
	}//end testAnAmendmentWithoutItsDecisionIsStoppedBeforeItIsSaved()

	public function testPuttingAVersionInEffectOutOfOrderIsStoppedOnUpdate(): void {
		$new = $this->entity(['document' => 'doc', 'versionNumber' => 2, 'effectiveDate' => '2021-06-01', 'status' => 'in-effect', 'determinedBy' => 'besluit'], 'v2');
		$event = new ObjectUpdatingEvent($new, $this->entity([], 'v2'));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertStringContainsString('is not after 2022-01-01', (string)$event->getErrors()['message']);
	}//end testPuttingAVersionInEffectOutOfOrderIsStoppedOnUpdate()

	public function testATracedAmendmentIsSaved(): void {
		$event = new ObjectCreatingEvent($this->entity(['document' => 'doc', 'versionNumber' => 2, 'status' => 'draft', 'determinedBy' => 'besluit']));

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testATracedAmendmentIsSaved()

	/**
	 * An amendment naming a decision that does not exist is stopped before it is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register/specs/governing-documents-register/spec.md#requirement-req-gdr-002-governingdocumentversie-traced-to-its-enacting-decision
	 */
	public function testAnAmendmentNamingAMissingDecisionIsStoppedBeforeItIsSaved(): void {
		$row   = ['document' => 'doc', 'versionNumber' => 2, 'status' => 'draft', 'determinedBy' => 'besluit-gone'];
		$event = new ObjectCreatingEvent($this->entity(row: $row));

		$this->listener()->handle(event: $event);

		self::assertTrue(condition: $event->isPropagationStopped());
		self::assertStringContainsString(needle: 'besluit-gone does not exist', haystack: (string)$event->getErrors()['message']);
	}//end testAnAmendmentNamingAMissingDecisionIsStoppedBeforeItIsSaved()

	public function testUnreadableVersionsStopTheSave(): void {
		$event = new ObjectCreatingEvent($this->entity(['document' => 'doc', 'versionNumber' => 2, 'determinedBy' => 'besluit']));

		$this->listener(broken: true)->handle($event);

		self::assertTrue($event->isPropagationStopped());
	}//end testUnreadableVersionsStopTheSave()

	public function testAnotherSchemaIsLeftAlone(): void {
		$event = new ObjectCreatingEvent($this->entity(['_schemaSlug' => 'decision', 'document' => 'doc', 'versionNumber' => 1]));

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAnotherSchemaIsLeftAlone()

	/**
	 * Editing the effective date of a sealed version is stopped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governing-documents-register/spec.md#scenario-editing-a-sealed-version-refused
	 */
	public function testEditingTheEffectiveDateOfASealedVersionIsStopped(): void {
		$sealed = ['document' => 'doc', 'versionNumber' => 1, 'effectiveDate' => '2022-01-01', 'status' => 'in-effect', 'notary' => 'mr. A. de Wit'];
		$edited = array_merge($sealed, ['effectiveDate' => '2022-02-01']);
		$event = new ObjectUpdatingEvent($this->entity($edited, 'v1'), $this->entity($sealed, 'v1'));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertStringContainsString('is in effect and sealed, so its effectiveDate cannot change', (string)$event->getErrors()['message']);
	}//end testEditingTheEffectiveDateOfASealedVersionIsStopped()

	public function testReplacingASealedVersionWithItsFieldsUntouchedIsSaved(): void {
		$sealed = ['document' => 'doc', 'versionNumber' => 1, 'effectiveDate' => '2022-01-01', 'status' => 'in-effect'];
		$event = new ObjectUpdatingEvent(
			$this->entity(array_merge($sealed, ['status' => 'replaced', 'expiryDate' => '2024-01-01']), 'v1'),
			$this->entity($sealed, 'v1')
		);

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testReplacingASealedVersionWithItsFieldsUntouchedIsSaved()

	public function testTheRegistrarSubscribesTheGuardToVersionSaves(): void {
		$subscribed = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('addServiceListener')->willReturnCallback(
			function (string $event, string $listener) use (&$subscribed): void {
				$subscribed[] = [$event, $listener];
			}
		);

		(new ObjectListenerRegistrar(logger: new NullLogger()))->register($dispatcher);
		$subscribed = ObjectSubscriptions::with(serviceListeners: $subscribed);

		self::assertContains([ObjectCreatingEvent::class, GoverningDocumentVersionGuardListener::class], $subscribed);
		self::assertContains([ObjectUpdatingEvent::class, GoverningDocumentVersionGuardListener::class], $subscribed);
	}//end testTheRegistrarSubscribesTheGuardToVersionSaves()
}//end class
