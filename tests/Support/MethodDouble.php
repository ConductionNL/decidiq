<?php

/**
 * Mock target for collaborators whose type the code under test does not name.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Support;

/**
 * Carries the loosely-typed methods tests configure on a mock. PHPUnit 12 removed
 * MockBuilder::addMethods(), so a test mocks this interface instead of stdClass.
 */
interface MethodDouble {

	/**
	 * @param mixed ...$arguments The arguments.
	 *
	 * @return mixed
	 */
	public function createFolder(mixed ...$arguments): mixed;

	/**
	 * @param mixed ...$arguments The arguments.
	 *
	 * @return mixed
	 */
	public function get(mixed ...$arguments): mixed;

	/**
	 * @param mixed ...$arguments The arguments.
	 *
	 * @return mixed
	 */
	public function delete(mixed ...$arguments): mixed;

	/**
	 * @param mixed ...$arguments The arguments.
	 *
	 * @return mixed
	 */
	public function append(mixed ...$arguments): mixed;

}//end interface
