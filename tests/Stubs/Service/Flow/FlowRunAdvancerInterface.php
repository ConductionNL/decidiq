<?php

/**
 * Declaration stub of OpenRegister's Service\Flow\FlowRunAdvancerInterface.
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

use OCA\OpenRegister\Db\FlowRun;

/**
 * Advances one run as far as it goes before its next pause.
 */
interface FlowRunAdvancerInterface {
	/**
	 * @param FlowRun $run     The run.
	 * @param bool    $rethrow Whether a failure is rethrown instead of recorded on the run.
	 *
	 * @return FlowRun The run, in the state it reached.
	 */
	public function advance(FlowRun $run, bool $rethrow = false): FlowRun;
}//end interface
