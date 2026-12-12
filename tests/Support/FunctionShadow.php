<?php

/**
 * Namespaced function shadows for unit tests.
 *
 * PHP resolves an unqualified function call inside a namespace to that
 * namespace's function first and only then to the global one. The files in
 * tests/Support/function-shadows/ declare such functions for the lib
 * namespaces that read files, each delegating to this class, which runs the
 * real global function unless a test installed an override. That lets a test
 * reach the "the file could not be read" arms a real checkout never takes.
 * Ported from openregister's tests/Support/FunctionShadow.php.
 *
 * The shadows load from the unit bootstrap, before any lib code runs: PHP
 * caches a call site's resolved function on its first call, so a shadow
 * declared later would never be seen by a call site that already ran.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Support;

/**
 * The registry of overrides the namespaced shadows consult.
 */
final class FunctionShadow {

	/**
	 * Overrides per global function name: fn(array $args, callable $real): mixed.
	 *
	 * @var array<string, callable>
	 */
	private static array $overrides = [];

	/**
	 * Install an override for a function until reset().
	 *
	 * @param string   $name     The global function name, e.g. `file_get_contents`.
	 * @param callable $override fn(array $args, callable $real): mixed.
	 *
	 * @return void
	 */
	public static function override(string $name, callable $override): void {
		self::$overrides[$name] = $override;
	}//end override()

	/**
	 * Remove every override.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$overrides = [];
	}//end reset()

	/**
	 * Run a function through its override, or the real one when none is set.
	 *
	 * @param string            $name The global function name.
	 * @param array<int, mixed> $args The call's arguments.
	 *
	 * @return mixed
	 */
	public static function call(string $name, array $args): mixed {
		$real = static fn (mixed ...$realArgs): mixed => ('\\' . $name)(...$realArgs);
		if (isset(self::$overrides[$name]) === true) {
			return (self::$overrides[$name])($args, $real);
		}

		return $real(...$args);
	}//end call()

	/**
	 * Declare every namespaced shadow.
	 *
	 * @return void
	 */
	public static function loadShadows(): void {
		foreach ((glob(__DIR__ . '/function-shadows/*.php') ?: []) as $file) {
			require_once $file;
		}
	}//end loadShadows()
}//end class
