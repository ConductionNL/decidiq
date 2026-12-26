<?php

/**
 * Unit tests for PicksFirstSet.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Support;

use OCA\Decidiq\Support\PicksFirstSet;
use PHPUnit\Framework\TestCase;

/**
 * The first key that is set and not null wins, like a `??` chain.

 * The named-parameter sniff is for calls into our own code. These are PHPUnit
 * assertions and anonymous-class methods, so it does not apply (the same
 * exemption FilinqPdfTest takes).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class PicksFirstSetTest extends TestCase {

	/**
	 * Read through the trait's private static helper.
	 *
	 * @param array $from The array.
	 * @param array $keys The keys.
	 *
	 * @return mixed
	 */
	private function pick(array $from, array $keys): mixed {
		$probe = new class () {
			use PicksFirstSet;

			/**
			 * Expose the helper.
			 *
			 * @param array $from The array.
			 * @param array $keys The keys.
			 *
			 * @return mixed
			 */
			public static function run(array $from, array $keys): mixed {
				return self::firstSet($from, $keys);
			}//end run()
		};

		return $probe::run($from, $keys);
	}//end pick()

	/**
	 * Keys are tried in order of preference.
	 *
	 * @return void
	 */
	public function testTheFirstKeyThatIsSetWins(): void {
		self::assertSame('b', $this->pick(['x' => 'a', 'y' => 'b'], ['y', 'x']));
		self::assertSame('a', $this->pick(['x' => 'a', 'y' => 'b'], ['x', 'y']));
	}//end testTheFirstKeyThatIsSetWins()

	/**
	 * A null value counts as not set, so the next key is read.
	 *
	 * @return void
	 */
	public function testANullValueFallsThroughToTheNextKey(): void {
		self::assertSame('b', $this->pick(['x' => null, 'y' => 'b'], ['x', 'y']));
	}//end testANullValueFallsThroughToTheNextKey()

	/**
	 * Falsy values that are not null still win.
	 *
	 * @return void
	 */
	public function testFalsyButSetValuesStillWin(): void {
		self::assertSame(0, $this->pick(['x' => 0, 'y' => 'b'], ['x', 'y']));
		self::assertSame('', $this->pick(['x' => '', 'y' => 'b'], ['x', 'y']));
	}//end testFalsyButSetValuesStillWin()

	/**
	 * Nothing set gives null.
	 *
	 * @return void
	 */
	public function testNothingSetGivesNull(): void {
		self::assertNull($this->pick(['x' => 'a'], ['q']));
		self::assertNull($this->pick([], ['q']));
		self::assertNull($this->pick(['x' => 'a'], []));
	}//end testNothingSetGivesNull()
}//end class
