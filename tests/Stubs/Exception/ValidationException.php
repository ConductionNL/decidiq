<?php

/**
 * Stub of OpenRegister's ValidationException for unit tests.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use Exception;
use Throwable;

/**
 * What OpenRegister's save path throws when an object fails schema or business validation.
 *
 * Same constructor shape as the real class (message, code, previous, errors); the Opis
 * ValidationError the real one carries is not needed by any decidiq test, so it is untyped here.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Exception
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 */
class ValidationException extends Exception {

	/**
	 * Build the exception.
	 *
	 * @param string         $message  The validation failure
	 * @param int            $code     The error code
	 * @param Throwable|null $previous The cause
	 * @param mixed          $errors   The detailed validation errors (Opis ValidationError in OpenRegister)
	 *
	 * @return void
	 */
	public function __construct(
		string $message,
		int $code=0,
		?Throwable $previous=null,
		private readonly mixed $errors=null,
	) {
		parent::__construct(message: $message, code: $code, previous: $previous);
	}//end __construct()

	/**
	 * The detailed validation errors, if any.
	 *
	 * @return mixed
	 */
	public function getErrors(): mixed {
		return $this->errors;
	}//end getErrors()
}//end class
