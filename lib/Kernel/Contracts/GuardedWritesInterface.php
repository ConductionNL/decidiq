<?php

/**
 * Contract of GuardedWrites
 *
 * The public surface of GuardedWrites that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Decidiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Kernel\Contracts;

/**
 * Contract of GuardedWrites.
 *
 * @category Kernel
 * @package  OCA\Decidiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/decidiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface GuardedWritesInterface {

	/**
	 * Run writes decidiq's own guard has already authorised, past OpenRegister's RBAC.
	 *
	 * @param callable $operation The writes.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @spec openspec/specs/parafering-route-runtime/spec.md#requirement-req-prr-007-the-signer-on-turn-advances-the-route-past-the-registers-update-rule
	 */
	public function run(callable $operation): mixed;
}//end interface
