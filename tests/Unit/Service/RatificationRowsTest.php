<?php

/**
 * Unit tests for the stateless row readers of the ratification writes.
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

use OCA\Decidiq\Service\RatificationRows;
use PHPUnit\Framework\TestCase;

/**
 * Ids, relation references, result envelopes and the stage scan.
 *
 * @covers \OCA\Decidiq\Service\RatificationRows
 */
class RatificationRowsTest extends TestCase {

	/**
	 * The reader under test.
	 *
	 * @var RatificationRows
	 */
	private RatificationRows $reader;

	/**
	 * A fresh reader.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader = new RatificationRows();
	}//end setUp()

	/**
	 * The stage scan stops at the ratifying stage and keeps the last sequence before it.
	 *
	 * @return void
	 */
	public function testStageScanFindsTheRatifyingStageAndTheLastSequence(): void {
		$ratifying = ['stageType' => 'ratifying', 'sequence' => 3];
		$scan      = $this->reader->stageScan(stages: [['sequence' => 1], ['sequence' => 2], $ratifying]);
		$this->assertSame($ratifying, $scan['ratifying']);
		$this->assertSame(2, $scan['last']);

		$none = $this->reader->stageScan(stages: [['sequence' => 4], ['sequence' => 2]]);
		$this->assertNull($none['ratifying']);
		$this->assertSame(4, $none['last']);
	}//end testStageScanFindsTheRatifyingStageAndTheLastSequence()

	/**
	 * A findAll result is read from its envelope or as a plain list.
	 *
	 * @return void
	 */
	public function testRowsReadsAnEnvelopeOrAList(): void {
		$this->assertSame([['a' => 1]], $this->reader->rows(result: ['results' => [['a' => 1]]]));
		$this->assertSame([['a' => 1]], $this->reader->rows(result: [['a' => 1]]));
		$entity = new class() implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['b' => 2];
			}
		};
		$this->assertSame([['b' => 2]], $this->reader->rows(result: [$entity]));
	}//end testRowsReadsAnEnvelopeOrAList()

	/**
	 * The id is read from @self, then id, then uuid; relations from a string or {id}.
	 *
	 * @return void
	 */
	public function testIdAndRelationReferences(): void {
		$this->assertSame('s', $this->reader->idOf(row: ['@self' => ['id' => 's'], 'id' => 'i']));
		$this->assertSame('i', $this->reader->idOf(row: ['id' => 'i', 'uuid' => 'u']));
		$this->assertSame('u', $this->reader->idOf(row: ['id' => '', 'uuid' => 'u']));
		$this->assertSame('', $this->reader->idOf(row: []));
		$this->assertSame('x', $this->reader->refOf(value: 'x'));
		$this->assertSame('y', $this->reader->refOf(value: ['id' => 'y']));
		$this->assertSame('', $this->reader->refOf(value: ['id' => ['n']]));
		$this->assertSame(['k' => 1], $this->reader->withoutMeta(row: ['k' => 1, '@self' => ['id' => 'z']]));
	}//end testIdAndRelationReferences()
}//end class
