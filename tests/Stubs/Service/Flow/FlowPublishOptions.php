<?php

/**
 * Declaration stub of OpenRegister's Service\Flow\FlowPublishOptions.
 *
 * Mirrors ONLY what decidiq uses, with the real signature taken from
 * ConductionNL/openregister (main). OpenRegister is a sibling app, not
 * a composer dependency; the real one wins whenever it is loaded.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Who publishes a flow version, and how its number is bumped.
 */
final class FlowPublishOptions {
	public function __construct(
		public readonly ?string $publishedBy = null,
		public readonly ?string $bump = null,
	) {
	}
}//end class
