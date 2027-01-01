<?php

/**
 * Decidiq WrittenRoundOpeners.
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
 * @spec openspec/changes/members-open-written-rounds/specs/generic-body-configuration/spec.md
 */

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use Throwable;

/**
 * Who may open a written round on a body: the body configuration's
 * `writtenRoundOpeners` setting. `presiding` (the default) keeps it to the
 * chair, vice-chair and secretary; `members` lets every entitled member open one.
 *
 * @spec openspec/changes/members-open-written-rounds/specs/generic-body-configuration/spec.md
 */
class WrittenRoundOpeners {

	/**
	 * Only the presiding roles open a written round.
	 */
	public const PRESIDING = 'presiding';

	/**
	 * Every entitled member opens a written round.
	 */
	public const MEMBERS = 'members';

	/**
	 * Constructor.
	 *
	 * @param WrittenRoundStore $store Reads the body's governance configuration.
	 */
	public function __construct(
		private readonly WrittenRoundStore $store,
	) {
	}//end __construct()

	/**
	 * The body's setting; `presiding` when it has no configuration, no
	 * setting, an unknown value, or the configuration cannot be read.
	 *
	 * @param string $bodyId The body's id.
	 *
	 * @return string `presiding` or `members`.
	 *
	 * @spec openspec/changes/members-open-written-rounds/specs/generic-body-configuration/spec.md
	 */
	public function forBody(string $bodyId): string {
		try {
			$configurations = $this->store->findAll(schema: 'body-governance-configuration', filters: ['governanceBody' => $bodyId]);
		} catch (Throwable) {
			return self::PRESIDING;
		}

		foreach ($configurations as $configuration) {
			if (($configuration['writtenRoundOpeners'] ?? null) === self::MEMBERS) {
				return self::MEMBERS;
			}
		}

		return self::PRESIDING;
	}//end forBody()
}//end class
