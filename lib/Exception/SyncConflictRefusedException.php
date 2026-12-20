<?php

/**
 * Decidiq Sync Conflict Refused Exception
 *
 * A sync conflict report or resolution that may not go ahead, with the HTTP
 * status the controller answers: 400 for bad input, 401 without a user, 403
 * outside the secretariat, 404 for an unknown conflict, binding or object,
 * 409 for a conflict that is already resolved.
 *
 * @category Exception
 * @package  OCA\Decidiq\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Exception;
use RuntimeException;

/**
 * A refused sync conflict report or resolution and its HTTP status.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
class SyncConflictRefusedException extends RuntimeException {
	/**
	 * Constructor.
	 *
	 * @param string $message The reason, shown to the secretariat
	 * @param int $status The HTTP status to answer
	 *
	 * @return void
	 */
	public function __construct(string $message, int $status=400) {
		parent::__construct(message: $message, code: $status);
	}//end __construct()

	/**
	 * The HTTP status to answer.
	 *
	 * @return int The status.
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	public function getStatus(): int {
		return $this->getCode();
	}//end getStatus()
}//end class
