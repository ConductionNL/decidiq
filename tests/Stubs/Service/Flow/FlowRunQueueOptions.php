<?php

/**
 * Declaration stub of OpenRegister's Service\Flow\FlowRunQueueOptions.
 *
 * Mirrors ONLY what decidiq uses, with the real signature taken from
 * ConductionNL/openregister@a65ae347 (main). OpenRegister is a sibling app, not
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
 * What a queued run is about, how it was triggered, and whose rights it runs with.
 */
final class FlowRunQueueOptions {
	/**
	 * @param array<string, mixed>|null $subject The subject reference.
	 * @param string                    $trigger How the run was triggered.
	 * @param array<string, mixed>      $context Run-level context.
	 * @param string|null               $user    The acting user.
	 */
	public function __construct(
		public readonly ?array $subject = null,
		public readonly string $trigger = 'manual',
		public readonly array $context = [],
		public readonly ?string $user = null,
	) {
	}//end __construct()
}//end class
