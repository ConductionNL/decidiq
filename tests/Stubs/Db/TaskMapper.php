<?php

/**
 * Declaration stub of OpenRegister's Db\TaskMapper.
 *
 * Mirrors ONLY the members decidiq calls, with the real signatures taken from
 * ConductionNL/openregister@0618e49c (main). OpenRegister is a sibling app, not
 * a composer dependency; the real class wins whenever it is loaded. Behaviour
 * lives in OpenRegister and is tested there; tests here double it.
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
class TaskMapper {
	/**
	 * Every task on one object, open and finished, oldest first.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array<int, object> The tasks.
	 */
	public function findByObjectUuid(string $objectUuid): array {
		return [];
	}
}//end class
