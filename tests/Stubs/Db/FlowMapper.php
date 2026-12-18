<?php

/**
 * Declaration stub of OpenRegister's Db\FlowMapper.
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
class FlowMapper {
	/**
	 * Find a flow by its uuid, unscoped.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return object The flow.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException Always, in this stub.
	 */
	public function findByUuid(string $uuid): object {
		throw new \OCP\AppFramework\Db\DoesNotExistException("Flow $uuid not found");
	}
}//end class
