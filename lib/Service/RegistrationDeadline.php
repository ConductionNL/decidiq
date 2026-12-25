<?php

/**
 * Registration Deadline
 *
 * Whether a speaking request is held to the registration deadline.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Enforced refuses a registration after the deadline; Waived, the secretariat's
 * override, stores it and marks it `registeredAfterDeadline`.
 */
enum RegistrationDeadline {
	case Enforced;
	case Waived;
}//end enum
