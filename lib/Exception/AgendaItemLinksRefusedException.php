<?php

/**
 * Decidiq Agenda Item Links Refused Exception
 *
 * Thrown when the links of an agenda item cannot be stored: a link to
 * another site, an address that is not plain http or https, or too many links.
 *
 * @category Exception
 * @package  OCA\Decidiq\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Exception;

use RuntimeException;

/**
 * Carries the message the caller sees; the links refusal is always a 400.
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
 */
class AgendaItemLinksRefusedException extends RuntimeException {
	/**
	 * The HTTP status of the refusal.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
	 */
	public function getStatus(): int {
		return 400;
	}//end getStatus()
}//end class
