<?php

/**
 * Decidiq: one use of an authority, as an asking app reports it.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;

/**
 * Who used which act on which subject, for how much and when.
 *
 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
 */
final class AuthorityUse {

	/**
	 * Constructor.
	 *
	 * @param string                 $actor      The Nextcloud account that acted.
	 * @param string                 $act        The act key.
	 * @param string                 $subject    The id of the object acted on, in the asking app.
	 * @param float|null             $amount     The amount in euro, or null when the act has none.
	 * @param string                 $subjectApp The app the subject lives in.
	 * @param DateTimeImmutable|null $moment     When the act was performed; now when null.
	 */
	public function __construct(
		public readonly string $actor,
		public readonly string $act,
		public readonly string $subject,
		public readonly ?float $amount=null,
		public readonly string $subjectApp='',
		public readonly ?DateTimeImmutable $moment=null,
	) {
	}//end __construct()
}//end class
