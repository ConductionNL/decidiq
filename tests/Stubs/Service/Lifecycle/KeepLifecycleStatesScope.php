<?php

// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Test stub for OCA\OpenRegister\Service\Lifecycle\KeepLifecycleStatesScope.
 *
 * Stands in for the real class only when the OpenRegister app is not
 * installed. Signatures and behaviour are copied from
 * ConductionNL/openregister@main, lib/Service/Lifecycle/KeepLifecycleStatesScope.php:
 * run() nests a static depth around the callable, isActive() reads it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * A scope in which a create keeps the lifecycle state it carries (test stub).
 */
final class KeepLifecycleStatesScope {

	/**
	 * Nesting depth of active scopes.
	 *
	 * @var integer
	 */
	private static int $depth = 0;

	/**
	 * A static scope holder; not instantiated.
	 */
	private function __construct() {
	}//end __construct()

	/**
	 * Run a callable in which creates keep their lifecycle state.
	 *
	 * @param callable $operation The work to run.
	 *
	 * @return mixed Whatever the callable returns.
	 */
	public static function run(callable $operation): mixed {
		self::$depth++;
		try {
			$result = $operation();
		} finally {
			self::$depth--;
		}

		return $result;
	}//end run()

	/**
	 * Whether a create now keeps its lifecycle state.
	 *
	 * @return bool
	 */
	public static function isActive(): bool {
		return self::$depth !== 0;
	}//end isActive()
}//end class
