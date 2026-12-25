<?php

/**
 * The toedeling write path calls the ondermandaat guard before a toedeling is saved.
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
 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-003-ondermandaat-chains-are-permitted-displayed-and-cycle-free
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Listener\OndermandaatGuardListener;
use OCA\Decidiq\Listener\Registrar\ObjectListenerRegistrar;
use OCA\Decidiq\Listener\Registrar\SaveGuardSubscriptions;
use OCA\Decidiq\Service\OndermandaatGuardService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\Decidiq\Tests\Support\ObjectSubscriptions;

/**
 * Through the listener and the real guard; deleting the call site or the
 * subscription turns a test red, not only deleting the guard.
 */
#[CoversClass(\OCA\Decidiq\Listener\OndermandaatGuardListener::class)]
#[CoversClass(\OCA\Decidiq\Service\OndermandaatGuardService::class)]
#[CoversClass(\OCA\Decidiq\Service\AnyOfFieldsGuard::class)]
#[CoversClass(\OCA\Decidiq\Listener\Registrar\ObjectListenerRegistrar::class)]
#[CoversClass(\OCA\Decidiq\Listener\Registrar\SaveGuardSubscriptions::class)]
#[UsesClass(\OCA\Decidiq\Listener\EntityPayloadReader::class)]
#[UsesClass(\OCA\Decidiq\Listener\SaveGuardEvent::class)]
class OndermandaatGuardListenerTest extends TestCase {

	/**
	 * A delegans and a delegataris, which every saved toedeling names.
	 *
	 * @var array<string, mixed>
	 */
	private const PARTIES = ['delegatingBody' => 'college', 'delegateRole' => 'gemeentesecretaris'];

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
	 * The listener over a permitting mandaat and a forbidding delegatie.
	 *
	 * @param bool $broken Whether reading a parent fails.
	 *
	 * @return OndermandaatGuardListener
	 */
	private function listener(bool $broken = false): OndermandaatGuardListener {
		$objects = $this->createMock(ObjectServiceInterface::class);
		if ($broken === true) {
			$objects->method('find')->willThrowException(new \RuntimeException('database gone'));
		} else {
			$objects->method('find')->willReturnCallback(
				fn (mixed ...$args): ObjectEntity => $this->entity(
					[
						'mandaat' => ['id' => 'mandaat', 'subMandatePermitted' => true],
						'delegatie' => ['id' => 'delegatie', 'subMandatePermitted' => false],
						'child' => ['id' => 'child', 'subMandatePermitted' => true, 'parentAllocation' => 'mandaat'],
					][$args[0]]
				)
			);
		}

		return new OndermandaatGuardListener(new OndermandaatGuardService($objects), new NullLogger());
	}//end listener()

	public function testAnOndermandaatUnderAForbiddingParentIsStoppedBeforeItIsSaved(): void {
		$event = new ObjectCreatingEvent($this->entity(self::PARTIES + ['_schemaSlug' => 'bevoegdheidstoedeling', 'parentAllocation' => 'delegatie']));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(['message' => 'The toedeling was not saved: its parent does not permit ondermandaat.'], $event->getErrors());
	}//end testAnOndermandaatUnderAForbiddingParentIsStoppedBeforeItIsSaved()

	public function testReparentingAStoredToedelingIntoALoopIsStoppedOnUpdate(): void {
		$event = new ObjectUpdatingEvent($this->entity(self::PARTIES + ['parentAllocation' => 'child'], 'mandaat'), $this->entity([], 'mandaat'));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertStringContainsString('may not loop', (string)$event->getErrors()['message']);
	}//end testReparentingAStoredToedelingIntoALoopIsStoppedOnUpdate()

	public function testAPermittedOndermandaatIsSaved(): void {
		$event = new ObjectCreatingEvent($this->entity(self::PARTIES + ['parentAllocation' => 'mandaat']));

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAPermittedOndermandaatIsSaved()

	public function testAnUnreadableParentStopsTheSave(): void {
		$event = new ObjectCreatingEvent($this->entity(self::PARTIES + ['parentAllocation' => 'mandaat']));

		$this->listener(broken: true)->handle($event);

		self::assertTrue($event->isPropagationStopped());
	}//end testAnUnreadableParentStopsTheSave()

	/**
	 * The renamed schema is guarded, and so is the old Dutch slug.
	 *
	 * @return void
	 */
	public function testBothTheRenamedAndTheOldSchemaAreGuarded(): void {
		foreach (['authority-delegation', 'Authority-Delegation', 'bevoegdheidstoedeling'] as $slug) {
			$event = new ObjectCreatingEvent($this->entity(self::PARTIES + ['_schemaSlug' => $slug, 'parentAllocation' => 'delegatie']));

			$this->listener()->handle($event);

			self::assertTrue($event->isPropagationStopped(), $slug);
		}
	}//end testBothTheRenamedAndTheOldSchemaAreGuarded()

	/**
	 * A toedeling naming no delegataris is stopped, and the message names what is missing.
	 *
	 * @return void
	 */
	public function testAToedelingWithoutADelegatarisIsStoppedBeforeItIsSaved(): void {
		$event = new ObjectCreatingEvent($this->entity(['_schemaSlug' => 'authority-delegation', 'delegatingBody' => 'college', 'delegateRole' => '  ']));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(
			['message' => 'The toedeling was not saved: name the delegataris (a governing body, a role or a person).'],
			$event->getErrors()
		);
	}//end testAToedelingWithoutADelegatarisIsStoppedBeforeItIsSaved()

	/**
	 * An update that clears both parties is stopped, naming both.
	 *
	 * @return void
	 */
	public function testAnUpdateThatClearsBothPartiesIsStopped(): void {
		$event = new ObjectUpdatingEvent($this->entity(['delegatingBody' => null, 'delegatePerson' => []], 'mandaat'), $this->entity(self::PARTIES, 'mandaat'));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(
			['message' => 'The toedeling was not saved: name the delegans (a governing body or a description) and the delegataris (a governing body, a role or a person).'],
			$event->getErrors()
		);
	}//end testAnUpdateThatClearsBothPartiesIsStopped()

	/**
	 * A reference object counts as a named party, and so do the old Dutch field names.
	 *
	 * @return void
	 */
	public function testPartiesNamedByReferenceOrByTheOldFieldNamesAreSaved(): void {
		foreach ([
			['delegatingDescription' => 'burgemeester', 'delegatePerson' => ['id' => 'person-1']],
			['delegans' => 'college', 'delegatarisBody' => 'afdeling-samenleving'],
		] as $parties) {
			$event = new ObjectCreatingEvent($this->entity($parties));

			$this->listener()->handle($event);

			self::assertFalse($event->isPropagationStopped(), json_encode($parties));
		}
	}//end testPartiesNamedByReferenceOrByTheOldFieldNamesAreSaved()

	/**
	 * Withdrawing a delegation without the revoking decision is stopped; with it, it is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-002-declarative-status-lifecycle-with-intrekking-traced-to-a-revoking-decision
	 */
	public function testAWithdrawalMustNameTheRevokingDecision(): void {
		$stored = $this->entity(row: self::PARTIES + ['status' => 'effective'], uuid: 'mandaat');

		$untraced = new ObjectUpdatingEvent($this->entity(row: self::PARTIES + ['status' => 'withdrawn'], uuid: 'mandaat'), $stored);
		$this->listener()->handle(event: $untraced);
		self::assertTrue(condition: $untraced->isPropagationStopped());
		self::assertSame(
			expected: ['message' => 'The delegation was not withdrawn: name the decision that revoked it (withdrawnBy).'],
			actual: $untraced->getErrors()
		);

		$traced = new ObjectUpdatingEvent(
			$this->entity(row: self::PARTIES + ['status' => 'withdrawn', 'withdrawnBy' => 'intrekkingsbesluit-2026'], uuid: 'mandaat'),
			$stored
		);
		$this->listener()->handle(event: $traced);
		self::assertFalse(condition: $traced->isPropagationStopped());
	}//end testAWithdrawalMustNameTheRevokingDecision()

	/**
	 * The revoking decision may be named by reference: its id or uuid traces
	 * the withdrawal, a reference without either does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-002-declarative-status-lifecycle-with-intrekking-traced-to-a-revoking-decision
	 */
	public function testAWithdrawalMayNameTheRevokingDecisionByReference(): void {
		$stored = $this->entity(row: self::PARTIES + ['status' => 'effective'], uuid: 'mandaat');

		foreach ([['id' => 'intrekkingsbesluit-2026'], ['uuid' => 'intrekkingsbesluit-2026']] as $reference) {
			$traced = new ObjectUpdatingEvent($this->entity(row: self::PARTIES + ['status' => 'withdrawn', 'withdrawnBy' => $reference], uuid: 'mandaat'), $stored);
			$this->listener()->handle(event: $traced);
			self::assertFalse(condition: $traced->isPropagationStopped());
		}

		$untraced = new ObjectUpdatingEvent($this->entity(row: self::PARTIES + ['status' => 'withdrawn', 'withdrawnBy' => ['title' => 'Intrekking']], uuid: 'mandaat'), $stored);
		$this->listener()->handle(event: $untraced);
		self::assertTrue(condition: $untraced->isPropagationStopped());
	}//end testAWithdrawalMayNameTheRevokingDecisionByReference()

	/**
	 * A delegation already withdrawn before the save, and a lapse, are not judged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-002-declarative-status-lifecycle-with-intrekking-traced-to-a-revoking-decision
	 */
	public function testAnEarlierWithdrawalAndALapseAreLeftAlone(): void {
		$already = new ObjectUpdatingEvent(
			$this->entity(row: self::PARTIES + ['status' => 'withdrawn', 'publicationDate' => '2026-01-01'], uuid: 'mandaat'),
			$this->entity(row: self::PARTIES + ['status' => 'withdrawn'], uuid: 'mandaat')
		);
		$this->listener()->handle(event: $already);
		self::assertFalse(condition: $already->isPropagationStopped());

		$lapse = new ObjectUpdatingEvent(
			$this->entity(row: self::PARTIES + ['status' => 'lapsed'], uuid: 'mandaat'),
			$this->entity(row: self::PARTIES + ['status' => 'effective'], uuid: 'mandaat')
		);
		$this->listener()->handle(event: $lapse);
		self::assertFalse(condition: $lapse->isPropagationStopped());
	}//end testAnEarlierWithdrawalAndALapseAreLeftAlone()

	public function testAnotherSchemaIsLeftAlone(): void {
		$event = new ObjectCreatingEvent($this->entity(['_schemaSlug' => 'decision', 'parentAllocation' => 'delegatie']));

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAnotherSchemaIsLeftAlone()

	public function testTheRegistrarSubscribesTheGuardToToedelingSaves(): void {
		$subscribed = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('addServiceListener')->willReturnCallback(
			function (string $event, string $listener) use (&$subscribed): void {
				$subscribed[] = [$event, $listener];
			}
		);

		(new ObjectListenerRegistrar(logger: new NullLogger()))->register($dispatcher);
		$subscribed = ObjectSubscriptions::with(serviceListeners: $subscribed);

		self::assertContains([ObjectCreatingEvent::class, OndermandaatGuardListener::class], $subscribed);
		self::assertContains([ObjectUpdatingEvent::class, OndermandaatGuardListener::class], $subscribed);
	}//end testTheRegistrarSubscribesTheGuardToToedelingSaves()

	/**
	 * The subscription names the renamed schema, so saves on it reach the guard.
	 *
	 * @return void
	 */
	public function testTheSubscriptionCoversTheRenamedSchema(): void {
		$guarded = array_values(
			array_filter(
				SaveGuardSubscriptions::ALL,
				static fn (array $row): bool => $row['listener'] === OndermandaatGuardListener::class
			)
		);

		self::assertCount(2, $guarded);
		foreach ($guarded as $row) {
			self::assertSame(OndermandaatGuardService::SCHEMAS, $row['schemas']);
		}
	}//end testTheSubscriptionCoversTheRenamedSchema()
}//end class
