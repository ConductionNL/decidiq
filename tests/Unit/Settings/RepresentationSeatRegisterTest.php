<?php

/**
 * A representation seat is a position, as the shipped register declares it.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/configurable-types-domain-model/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * A representation composition seats its delegates through a position, and
 * the delegate's tenure is an ordinary position hold.
 *
 * @spec openspec/specs/configurable-types-domain-model/spec.md
 */
class RepresentationSeatRegisterTest extends TestCase {

	/**
	 * Scenario: A representation seat is a position. A `representation`
	 * composition with seats names a PositionType on the composite as its
	 * seatPosition; the delegate holds it through a PositionHold on that
	 * position, whose hold type may be interim.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configurable-types-domain-model/spec.md
	 */
	public function testARepresentationSeatIsHeldThroughAPositionHold(): void {
		$composition = MergedRegisterSchema::forSlug(slug: 'governance-body-composition')['properties'];
		$hold        = MergedRegisterSchema::forSlug(slug: 'position-hold')['properties'];
		$position    = MergedRegisterSchema::forSlug(slug: 'position-type')['properties'];

		self::assertContains(needle: 'representation', haystack: $composition['compositionType']['enum']);
		self::assertSame(expected: 'integer', actual: $composition['seats']['type']);
		self::assertSame(expected: 'position-type', actual: $composition['seatPosition']['$ref']);
		self::assertSame(expected: 'boolean', actual: $position['isRepresentationSeat']['type']);

		self::assertSame(expected: 'position-type', actual: $hold['position']['$ref']);
		self::assertSame(expected: 'Membership', actual: $hold['membership']['$ref']);

		$seated = MergedRegisterSchema::violations(
			slug: 'governance-body-composition',
			payload: [
				'composite'       => 'body-1',
				'component'       => 'body-2',
				'compositionType' => 'representation',
				'seats'           => 2,
				'seatPosition'    => 'position-1',
			]
		);
		$seatRefusals = array_filter(
			$seated,
			static fn (string $line): bool => str_contains($line, 'seat') || str_contains($line, 'compositionType')
		);
		self::assertSame(expected: [], actual: array_values($seatRefusals));

		$interim = MergedRegisterSchema::violations(
			slug: 'position-hold',
			payload: ['membership' => 'm-1', 'position' => 'position-1', 'holdType' => 'interim']
		);
		self::assertSame(expected: [], actual: array_values(array_filter($interim, static fn (string $line): bool => str_contains($line, 'holdType'))));

	}//end testARepresentationSeatIsHeldThroughAPositionHold()
}//end class
