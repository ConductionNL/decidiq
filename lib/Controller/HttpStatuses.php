<?php

/**
 * The HTTP status codes the controllers answer with.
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
 *   exercised through the controllers that answer with these codes
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCP\AppFramework\Http;

/**
 * Nextcloud's HTTP status codes as constants of the controller itself, so a
 * controller answers with self::STATUS_* and does not depend on the Http class
 * only to name a number.
 */
trait HttpStatuses {

	public const STATUS_OK = Http::STATUS_OK;

	public const STATUS_CREATED = Http::STATUS_CREATED;

	public const STATUS_ACCEPTED = Http::STATUS_ACCEPTED;

	public const STATUS_PARTIAL_CONTENT = Http::STATUS_PARTIAL_CONTENT;

	public const STATUS_BAD_REQUEST = Http::STATUS_BAD_REQUEST;

	public const STATUS_UNAUTHORIZED = Http::STATUS_UNAUTHORIZED;

	public const STATUS_FORBIDDEN = Http::STATUS_FORBIDDEN;

	public const STATUS_NOT_FOUND = Http::STATUS_NOT_FOUND;

	public const STATUS_CONFLICT = Http::STATUS_CONFLICT;

	public const STATUS_REQUEST_ENTITY_TOO_LARGE = Http::STATUS_REQUEST_ENTITY_TOO_LARGE;

	public const STATUS_REQUEST_RANGE_NOT_SATISFIABLE = Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE;

	public const STATUS_UNPROCESSABLE_ENTITY = Http::STATUS_UNPROCESSABLE_ENTITY;

	public const STATUS_INTERNAL_SERVER_ERROR = Http::STATUS_INTERNAL_SERVER_ERROR;

	public const STATUS_SERVICE_UNAVAILABLE = Http::STATUS_SERVICE_UNAVAILABLE;
}//end trait
