<?php

/**
 * Unit tests for the standing agenda of a meeting series (REQ-MSR-006).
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
 * @spec openspec/specs/meeting-series/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AgendaItemCopier;
use OCA\Decidiq\Service\AuditLogService;
use OCA\Decidiq\Service\MeetingSeriesService;
use OCA\Decidiq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A weekly series names the "Weekly" agenda template; every generated meeting starts with its items.
 *
 * @spec openspec/specs/meeting-series/spec.md
 */
class MeetingSeriesStandingAgendaTest extends TestCase {

	/**
	 * The uuid of the "Weekly" agenda template.
	 *
	 * @var string
	 */
	private const TEMPLATE = '3b6f0e0e-52c7-4c0b-a1a3-0a1e6b0c9d11';

	/**
	 * The message of the last generateSeries answer.
	 *
	 * @var string
	 */
	private string $lastMessage = '';

	/**
	 * The four standing items of the "Weekly" template.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function weeklyItems(): array {
		return [
			['title' => 'Opening', 'itemType' => 'informational', 'estimatedDuration' => 5],
			['title' => 'Action list', 'itemType' => 'informational'],
			['title' => 'Decisions by mail since last meeting', 'itemType' => 'decision', 'isFormality' => true],
			['title' => 'Any other business', 'itemType' => 'informational'],
		];

	}//end weeklyItems()

	/**
	 * Generate a weekly series for a meeting that has a one-off item and, when given, a standing agenda.
	 *
	 * @param string|null $standing The standing agenda uuid the template meeting names
	 *
	 * @return array<int, array{schema: string, row: array<string, mixed>}> Everything saved
	 */
	private function generate(?string $standing, bool $expectSuccess = true): array {
		$saved = [];
		$meeting = ['id' => 'm-01', 'title' => 'Weekly', 'scheduledDate' => '2026-10-05T11:00:00+02:00', 'lifecycle' => 'scheduled'];

		$template = ['id' => self::TEMPLATE, 'name' => 'Weekly', 'items' => $this->weeklyItems()];
		$oneOff = ['id' => 'i-9', 'meeting' => 'm-01', 'title' => 'Budget 2027', 'itemType' => 'decision', 'orderNumber' => 1];

		$entity = function (array $row): ObjectEntity {
			$entity = $this->createMock(ObjectEntity::class);
			$entity->method('jsonSerialize')->willReturn($row);
			$entity->method('getObject')->willReturn($row);
			return $entity;
		};

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, mixed ...$rest) use ($meeting, $template, $entity): ?ObjectEntity {
				$rest = array_slice(LegacyObjectArgs::positional(method: 'find', args: [$id, ...$rest]), 1);
				return match ($id) {
					'm-01' => $entity($meeting),
					self::TEMPLATE => $entity($template),
					default => null,
				};
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			fn (array $config): array => (($config['filters']['schema'] ?? '') === 'agenda-item') ? [$entity($oneOff)] : []
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved, $entity): ObjectEntity {
				$schema = $options->target->schema;
				$row = array_merge(['id' => ($options->uuid ?? ($schema . '-' . (count($saved) + 1)))], $object);
				$saved[] = ['schema' => $schema, 'row' => $row];
				return $entity($row);
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$result = (new MeetingSeriesService($container, new NullLogger(), $this->createMock(AuditLogService::class)))->generateSeries(
			'm-01',
			['frequency' => 'weekly', 'interval' => 1, 'until' => '2026-10-19', 'standingAgenda' => ($standing ?? '')],
			'griffier'
		);
		$this->assertSame($expectSuccess, $result['success']);
		$this->lastMessage = (string)($result['message'] ?? '');

		return $saved;

	}//end generate()

	/**
	 * The agenda items saved for one generated meeting.
	 *
	 * @param array<int, array{schema: string, row: array<string, mixed>}> $saved Everything saved
	 * @param string                                                       $id    The meeting id
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function itemsOf(array $saved, string $id): array {
		return array_values(array_map(
			static fn (array $s): array => $s['row'],
			array_filter($saved, static fn (array $s): bool => $s['schema'] === 'agenda-item' && $s['row']['meeting'] === $id)
		));

	}//end itemsOf()

	/**
	 * The generated meetings: everything saved as a meeting except the template.
	 *
	 * @param array<int, array{schema: string, row: array<string, mixed>}> $saved Everything saved
	 *
	 * @return array<int, string> Their ids
	 */
	private function generatedMeetings(array $saved): array {
		return array_values(array_map(
			static fn (array $s): string => $s['row']['id'],
			array_filter($saved, static fn (array $s): bool => $s['schema'] === 'meeting' && $s['row']['id'] !== 'm-01')
		));

	}//end generatedMeetings()

	/**
	 * Scenario REQ-MSR-006-S1: every generated meeting has the four standing items in order.
	 * Scenario REQ-MSR-006-S2: the one-off item of the first meeting does not recur.
	 *
	 * @return void
	 */
	public function testEveryMeetingStartsWithTheStandingItemsAndNotTheOneOffItem(): void {
		$saved = $this->generate(standing: self::TEMPLATE);
		$meetings = $this->generatedMeetings(saved: $saved);
		$this->assertCount(2, $meetings);
		foreach ($meetings as $id) {
			$items = $this->itemsOf(saved: $saved, id: $id);
			$this->assertSame(
				['Opening', 'Action list', 'Decisions by mail since last meeting', 'Any other business'],
				array_column($items, 'title')
			);
			$this->assertSame([1, 2, 3, 4], array_column($items, 'orderNumber'));
		}

	}//end testEveryMeetingStartsWithTheStandingItemsAndNotTheOneOffItem()

	/**
	 * Scenario REQ-MSR-006-S3: copied standing items keep their recurring flag.
	 *
	 * @return void
	 */
	public function testCopiedStandingItemsAreFlaggedRecurring(): void {
		$saved = $this->generate(standing: self::TEMPLATE);
		$items = $this->itemsOf(saved: $saved, id: $this->generatedMeetings(saved: $saved)[0]);
		$this->assertSame([true, true, true, true], array_column($items, 'isRecurring'));
		$this->assertSame(5, $items[0]['estimatedDuration']);
		$template = array_values(array_filter($saved, static fn (array $s): bool => $s['schema'] === 'meeting' && $s['row']['id'] === 'm-01'))[0];
		$this->assertSame(self::TEMPLATE, $template['row']['standingAgenda']);
		$this->assertTrue($items[2]['isFormality']);

	}//end testCopiedStandingItemsAreFlaggedRecurring()

	/**
	 * A series that names no standing agenda still copies the first meeting's agenda.
	 *
	 * @return void
	 */
	public function testASeriesWithoutAStandingAgendaCopiesTheFirstMeetingsAgenda(): void {
		$saved = $this->generate(standing: null);
		$items = $this->itemsOf(saved: $saved, id: $this->generatedMeetings(saved: $saved)[0]);
		$this->assertSame(['Budget 2027'], array_column($items, 'title'));
		$this->assertSame([], array_filter($saved, static fn (array $s): bool => $s['schema'] === 'meeting' && isset($s['row']['standingAgenda'])));

	}//end testASeriesWithoutAStandingAgendaCopiesTheFirstMeetingsAgenda()

	/**
	 * A standing agenda id that names no template is refused and nothing is saved.
	 *
	 * @return void
	 */
	public function testAnUnknownStandingAgendaIsRefusedBeforeAnythingIsSaved(): void {
		$saved = $this->generate(standing: '00000000-0000-4000-8000-000000000000', expectSuccess: false);
		$this->assertSame([], $saved);
		$this->assertSame('No agenda template has that id.', $this->lastMessage);

	}//end testAnUnknownStandingAgendaIsRefusedBeforeAnythingIsSaved()

	/**
	 * Entries without a title are left out and the order closes the gap.
	 *
	 * @return void
	 */
	public function testStandingEntriesWithoutATitleAreSkipped(): void {
		$payloads = (new AgendaItemCopier())->standingPayloads(
			entries: [['title' => 'Opening'], ['title' => '  '], ['itemType' => 'decision'], ['title' => 'Close']],
			toMeetingId: 'm-2'
		);
		$this->assertSame(['Opening', 'Close'], array_column($payloads, 'title'));
		$this->assertSame([1, 2], array_column($payloads, 'orderNumber'));
		$this->assertSame(['m-2', 'm-2'], array_column($payloads, 'meeting'));

	}//end testStandingEntriesWithoutATitleAreSkipped()
}//end class
