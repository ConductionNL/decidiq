<?php

/**
 * Test stub of OpenRegister's KeepLifecycleStatesScope.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * A scope in which a create keeps the lifecycle state it carries (stub).
 */
final class KeepLifecycleStatesScope {

	/**
	 * Nesting depth of active scopes.
	 *
	 * @var integer
	 */
	private static int $depth = 0;

	/**
	 * Run a callable inside the scope.
	 *
	 * @param callable $operation The work to run.
	 *
	 * @return mixed Whatever the callable returns.
	 */
	public static function run(callable $operation): mixed {
		self::$depth++;
		try {
			return $operation();
		} finally {
			self::$depth--;
		}
	}//end run()

	/**
	 * Whether the scope is active.
	 *
	 * @return bool
	 */
	public static function isActive(): bool {
		return self::$depth !== 0;
	}//end isActive()
}//end class
