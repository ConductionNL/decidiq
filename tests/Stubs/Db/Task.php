<?php

/**
 * Declaration stub of OpenRegister's Db\Task.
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

namespace OCA\OpenRegister\Db;

/**
 * A user task. Only the vocabularies decidiq reads are declared, with the
 * values OpenRegister main ships.
 */
class Task {
	public const OUTCOME_BEHAVIOURS = ['skip', 'error', 'dead_letter'];

	public const ROUTING_STRATEGIES = [
		'single-role',
		'or-set',
		'hierarchical',
		'round-robin',
		'least-loaded',
	];
}//end class
