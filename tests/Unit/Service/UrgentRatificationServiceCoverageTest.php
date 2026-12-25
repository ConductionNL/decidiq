<?php

/**
 * Unit tests for UrgentRatificationService on pending stages whose decision
 * cannot be read, relation values in object form, and unparseable dates.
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
 * @spec openspec/specs/urgent-decision-procedure/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTime;
use OCA\Decidiq\Service\UrgentRatificationService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A pending stage is placed only when its decision can be read.
 */
#[CoversClass(\OCA\Decidiq\Service\UrgentRatificationService::class)]
#[UsesClass(\OCA\Decidiq\Service\RatificationRows::class)]
class UrgentRatificationServiceCoverageTest extends TestCase {

	/**
	 * The service at 2026-06-02 10:00 UTC.
	 *
	 * @return UrgentRatificationService
	 */
	private function service(): UrgentRatificationService {
		$time = $this->createMock(type: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-06-02T10:00:00+00:00'));
		return new UrgentRatificationService(timeFactory: $time);
	}//end service()

	/**
	 * An object service answering envelopes, with decisions that throw, are
	 * gone or exist.
	 *
	 * @return object
	 */
	private function objects(): object {
		return new class {
			/**
			 * Saves: [schema, object, uuid].
			 *
			 * @var list<array{0: string, 1: array<string, mixed>, 2: string|null}>
			 */
			public array $saves = [];

			/**
			 * @param array<string, mixed> $config The query
			 *
			 * @return array<string, mixed>
			 */
			public function findAll(array $config=[]): array {
				if ($config['filters']['schema'] !== 'decision-stage') {
					return ['results' => []];
				}

				return [
					'results' => [
						['id' => 's-throw', 'decision' => 'dec-throw', 'placementPending' => true],
						['id' => 's-gone', 'decision' => ['id' => 'dec-gone'], 'placementPending' => true],
						['id' => 's-none', 'decision' => ['title' => 'no id'], 'placementPending' => true],
						// Already handled: a stage that left 'pending' is not placed again.
						['id' => 's-done', 'decision' => ['id' => 'dec-1'], 'placementPending' => true, 'status' => 'completed'],
						['id' => 's-ok', 'decision' => ['id' => 'dec-1'], 'placementPending' => true, '@self' => ['id' => 's-ok']],
					],
				];
			}

			/**
			 * @param string|int $id      The id
			 * @param mixed      $options The options
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string|int $id, mixed $options=null): ?array {
				return match ($id) {
					'dec-throw' => throw new RuntimeException('denied'),
					'dec-1' => ['id' => 'dec-1', 'title' => 'Noodverordening'],
					default => null,
				};
			}

			/**
			 * @param array<string, mixed> $object  The object
			 * @param mixed                $options The options
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options=null): array {
				$this->saves[] = [(string)$options->target->schema, $object, $options->uuid];
				return ['id' => ($options->uuid ?? 'new-' . count($this->saves))] + $object;
			}
		};
	}//end objects()

	/**
	 * Only the stage whose decision can be read is placed; the body may be
	 * named as a relation object.
	 *
	 * @return void
	 */
	public function testOnlyStagesWithAReadableDecisionArePlaced(): void {
		$objects = $this->objects();
		$meeting = ['id' => 'raad-1', 'governanceBody' => ['id' => 'body-raad'], 'meetingType' => 'regular', 'scheduledDate' => '2026-06-18T19:30:00+02:00'];

		self::assertSame(expected: 1, actual: $this->service()->placePending(objectService: $objects, meeting: $meeting));
		self::assertSame(expected: ['agenda-item', 'decision-stage'], actual: array_column($objects->saves, 0));
		self::assertSame(expected: 'Ratification: Noodverordening', actual: $objects->saves[0][1]['title']);
		self::assertSame(expected: 's-ok', actual: $objects->saves[1][2]);
		self::assertArrayNotHasKey(key: '@self', array: $objects->saves[1][1]);
	}//end testOnlyStagesWithAReadableDecisionArePlaced()

	/**
	 * A body that is not a scalar, or a date that does not parse, places nothing.
	 *
	 * @return void
	 */
	public function testAnUnnamedBodyOrUnparseableDatePlacesNothing(): void {
		$objects = $this->objects();

		self::assertSame(
			expected: 0,
			actual: $this->service()->placePending(objectService: $objects, meeting: ['governanceBody' => ['id' => ['nested']], 'meetingType' => 'regular', 'scheduledDate' => '2026-06-18'])
		);
		self::assertSame(
			expected: 0,
			actual: $this->service()->placePending(objectService: $objects, meeting: ['governanceBody' => 'body-raad', 'meetingType' => 'regular', 'scheduledDate' => 'next tuesdayish'])
		);
		self::assertSame(expected: [], actual: $objects->saves);
	}//end testAnUnnamedBodyOrUnparseableDatePlacesNothing()

	/**
	 * A decision without an id cannot be ratified.
	 *
	 * @return void
	 */
	public function testADecisionWithoutAnIdIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The urgency policy names no ratifying body.');

		$this->service()->appendRatification(objectService: $this->objects(), decision: ['id' => '', 'uuid' => null], policy: ['ratifyingBody' => 'body-raad']);
	}//end testADecisionWithoutAnIdIsRefused()
}//end class
