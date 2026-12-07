<?php

/**
 * Declaration stub of OpenRegister's Db\FlowRunSubjectScope.
 *
 * Mirrors ONLY the members decidiq calls, with the real signatures taken from
 * ConductionNL/openregister@0618e49c (main). OpenRegister is a sibling app, not
 * a composer dependency; the real class wins whenever it is loaded.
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
 * Declaration stub.
 */
class FlowRunSubjectScope {
	/**
	 * @param string|null $organisation The caller's organisation uuid.
	 * @param string|null $subject      The subject object uuid.
	 */
	public function __construct(
		public ?string $organisation = null,
		public ?string $subject = null,
	) {
	}
}//end class
