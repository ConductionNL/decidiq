<?php

/**
 * Unit tests for AgendaService: the default BOB phase and the notice
 * suppression while a reorder writes its items.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AgendaNotices;
use OCA\Decidiq\Service\AgendaService;
use OCA\Decidiq\Service\NotificationPreferenceService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\PublicationEventRecorder;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Decidiq\Tests\Support\LegacyObjectArgs;
use OCA\Decidiq\Support\RegisterOptions;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for the agenda phase and order paths.
 */
#[CoversClass(\OCA\Decidiq\Service\AgendaService::class)]
#[UsesClass(\OCA\Decidiq\Service\AgendaRules::class)]
#[UsesClass(\OCA\Decidiq\Service\AgendaNotices::class)]
#[UsesClass(RegisterOptions::class)]
class AgendaServicePhaseAndOrderTest extends TestCase {

	/**
	 * The object service double.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The service under test.
	 *
	 * @var AgendaService
	 */
	private AgendaService $service;

	/**
	 * Build the service over doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->service = new AgendaService(
			objectService: $this->objects,
			notices: new AgendaNotices(preferences: $this->createMock(NotificationPreferenceService::class), l10nFactory: $this->createMock(IFactory::class), logger: $this->logger),
			logger: $this->logger,
			participantResolver: $this->createMock(ParticipantResolver::class),
			eventRecorder: $this->createMock(PublicationEventRecorder::class),
		);
	}//end setUp()

	/**
	 * An item without a status is in beeldvorming and moves to oordeelsvorming,
	 * and the log names both phases.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-live-management/spec.md#scenario-chair-advances-bob-phase
	 */
	public function testAnItemWithoutStatusAdvancesFromBeeldvorming(): void {
		$item = $this->createMock(ObjectEntity::class);
		$item->method('getObject')->willReturn(['title' => 'No status']);
		$this->objects->method('find')->willReturn($item);
		$this->objects->expects($this->once())->method('patchObject')->with(...LegacyObjectArgs::with(method: 'patchObject', expected: [
				'objectId' => 'ai-1',
				'data' => ['phase' => 'oordeelsvorming'],
				'register' => 'decidiq',
				'schema' => 'agenda-item',
			]));
		$this->logger->expects($this->once())->method('info')->with(
			'BOB phase advanced for agenda item {id}: {from} to {to}',
			['id' => 'ai-1', 'from' => 'beeldvorming', 'to' => 'oordeelsvorming']
		);

		$this->service->advanceBobPhase('ai-1');
	}//end testAnItemWithoutStatusAdvancesFromBeeldvorming()

	/**
	 * The declared phase wins over a legacy status, and the next phase is
	 * written to `phase` alone (REQ-LIV-010).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-agenda-item-phase-is-declared/specs/agenda-live-management/spec.md#requirement-req-liv-010-the-agenda-item-declares-its-phase
	 */
	public function testTheDeclaredPhaseWinsOverALegacyStatus(): void {
		$item = $this->createMock(ObjectEntity::class);
		$item->method('getObject')->willReturn(['itemType' => 'decision', 'phase' => 'oordeelsvorming', 'status' => 'beeldvorming']);
		$this->objects->method('find')->willReturn($item);
		$this->objects->expects($this->once())->method('patchObject')->with(...LegacyObjectArgs::with(method: 'patchObject', expected: [
				'objectId' => 'ai-1',
				'data' => ['phase' => 'besluitvorming'],
				'register' => 'decidiq',
				'schema' => 'agenda-item',
			]));

		$this->service->advanceBobPhase('ai-1');
	}//end testTheDeclaredPhaseWinsOverALegacyStatus()

	/**
	 * An item from before the upgrade, whose phase is still in `status`,
	 * advances from that phase.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-agenda-item-phase-is-declared/specs/agenda-live-management/spec.md#requirement-req-liv-010-the-agenda-item-declares-its-phase
	 */
	public function testALegacyStatusPhaseStillAdvances(): void {
		$item = $this->createMock(ObjectEntity::class);
		$item->method('getObject')->willReturn(['itemType' => 'decision', 'status' => 'besluitvorming']);
		$this->objects->method('find')->willReturn($item);
		$this->objects->expects($this->once())->method('patchObject')->with(...LegacyObjectArgs::with(method: 'patchObject', expected: [
				'objectId' => 'ai-1',
				'data' => ['phase' => 'completed'],
				'register' => 'decidiq',
				'schema' => 'agenda-item',
			]));

		$this->service->advanceBobPhase('ai-1');
	}//end testALegacyStatusPhaseStillAdvances()

	/**
	 * An informational item has no BOB phase: advancing it is refused and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-live-management/spec.md#scenario-informational-items-do-not-show-bob-phase
	 */
	public function testAnInformationalItemHasNoPhaseToAdvance(): void {
		$item = $this->createMock(ObjectEntity::class);
		$item->method('getObject')->willReturn(['itemType' => 'informational', 'phase' => 'beeldvorming']);
		$this->objects->method('find')->willReturn($item);
		$this->objects->expects($this->never())->method('patchObject');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Informational agenda items do not have a BOB phase.');
		$this->service->advanceBobPhase('ai-1');
	}//end testAnInformationalItemHasNoPhaseToAdvance()

	/**
	 * A completed item cannot be advanced, and nothing is written.
	 *
	 * @return void
	 */
	public function testACompletedPhaseIsFinal(): void {
		$item = $this->createMock(ObjectEntity::class);
		$item->method('getObject')->willReturn(['itemType' => 'decision', 'phase' => 'completed']);
		$this->objects->method('find')->willReturn($item);
		$this->objects->expects($this->never())->method('patchObject');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('This agenda item is already in its final phase.');
		$this->service->advanceBobPhase('ai-1');
	}//end testACompletedPhaseIsFinal()

	/**
	 * While a reorder writes its items the service says it is suppressing item notices, and not after.
	 *
	 * @return void
	 */
	public function testReorderSuppressesItemNoticesWhileItWrites(): void {
		$this->objects->method('findAll')->willReturn([['id' => 'ai-1'], ['id' => 'ai-2']]);
		$seen = [];
		$this->objects->method('patchObject')->willReturnCallback(
			function () use (&$seen): ObjectEntity {
				$seen[] = $this->service->isSuppressingItemNotices();
				return $this->createMock(ObjectEntity::class);
			}
		);

		$this->service->reorderItems('m-1', ['ai-2', 'ai-1']);

		self::assertSame([true, true], $seen);
		self::assertFalse($this->service->isSuppressingItemNotices());
	}//end testReorderSuppressesItemNoticesWhileItWrites()

	/**
	 * A reorder writes each item with the app's authority, so a non-admin
	 * chair who passed the guard can move items other people created.
	 *
	 * @return void
	 */
	public function testReorderWritesEachItemPastTheSchemaRights(): void {
		$this->objects->method('findAll')->willReturn([['id' => 'ai-1'], ['id' => 'ai-2']]);
		$writes = [];
		$this->objects->method('patchObject')->willReturnCallback(
			function (object $patch, bool $_rbac=true, bool $_multitenancy=true) use (&$writes): ObjectEntity {
				$writes[] = [$patch->objectId, $patch->data, $_rbac, $_multitenancy];
				return $this->createMock(ObjectEntity::class);
			}
		);

		$this->service->reorderItems('m-1', ['ai-2', 'ai-1']);

		self::assertSame(
			[
				['ai-2', ['orderNumber' => 1], false, false],
				['ai-1', ['orderNumber' => 2], false, false],
			],
			$writes
		);
	}//end testReorderWritesEachItemPastTheSchemaRights()
}//end class
