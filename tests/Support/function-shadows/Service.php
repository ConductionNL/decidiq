<?php

/**
 * Shadows for the file reads of OCA\Decidiq\Service, its Settings helpers
 * and OCA\Decidiq\Settings.
 *
 * Each delegates to FunctionShadow, which calls the real global function
 * unless a test installed an override.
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

namespace OCA\Decidiq\Service {

	use OCA\Decidiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of file_exists().
	 *
	 * @param string $filename The path.
	 *
	 * @return bool
	 */
	function file_exists(string $filename): bool {
		return FunctionShadow::call('file_exists', [$filename]);
	}//end file_exists()

	/**
	 * Shadow of file_get_contents().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(mixed ...$args): string|false {
		return FunctionShadow::call('file_get_contents', $args);
	}//end file_get_contents()

	/**
	 * Shadow of glob().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return array<int, string>|false
	 */
	function glob(mixed ...$args): array|false {
		return FunctionShadow::call('glob', $args);
	}//end glob()

	/**
	 * Shadow of fopen().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed A stream resource, or false.
	 */
	function fopen(mixed ...$args): mixed {
		return FunctionShadow::call('fopen', $args);
	}//end fopen()
}

namespace OCA\Decidiq\Service\Settings {

	use OCA\Decidiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of file_get_contents().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(mixed ...$args): string|false {
		return FunctionShadow::call('file_get_contents', $args);
	}//end file_get_contents()

	/**
	 * Shadow of glob().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return array<int, string>|false
	 */
	function glob(mixed ...$args): array|false {
		return FunctionShadow::call('glob', $args);
	}//end glob()
}

namespace OCA\Decidiq\Settings {

	use OCA\Decidiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of is_readable().
	 *
	 * @param string $filename The path.
	 *
	 * @return bool
	 */
	function is_readable(string $filename): bool {
		return FunctionShadow::call('is_readable', [$filename]);
	}//end is_readable()

	/**
	 * Shadow of file_get_contents().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(mixed ...$args): string|false {
		return FunctionShadow::call('file_get_contents', $args);
	}//end file_get_contents()
}
