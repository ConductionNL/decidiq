<?php

/**
 * Stub of OpenRegister's NotAuthorizedException for unit tests.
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

/**
 * What OpenRegister's PermissionHandler throws when RBAC refuses the acting user.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Exception
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 */
class NotAuthorizedException extends Exception {

	/**
	 * HTTP 403 Forbidden unless the thrower names another code.
	 *
	 * @var integer
	 */
	protected $code = 403;
}//end class
