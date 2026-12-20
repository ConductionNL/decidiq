<?php

/**
 * Lets an unknown OpenRegister object reach the API contract middleware.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the controllers whose catch-all it fronts
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * A controller's catch-all calls passMissingObject() first, so an unknown
 * OpenRegister object is rethrown and ApiContractMiddleware answers 404,
 * instead of the catch-all turning it into a 500.
 */
trait MissingObjectPassThrough {

	/**
	 * Rethrow the exception when it is an unknown OpenRegister object.
	 *
	 * @param Throwable $e The exception a catch-all caught.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When $e is one; ApiContractMiddleware answers 404.
	 *
	 * @spec exclude infrastructure utility; exercised through its callers
	 */
	private function passMissingObject(Throwable $e): void {
		if ($e instanceof DoesNotExistException) {
			throw $e;
		}
	}//end passMissingObject()
}//end trait
