<?php

/**
 * Writes decidiq's own guard has authorised, run past OpenRegister's RBAC.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 * @spec openspec/specs/parafering-route-runtime/spec.md#requirement-req-prr-007-the-signer-on-turn-advances-the-route-past-the-registers-update-rule
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\GuardedWritesInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * The approval runtime decides who may act on a stage (its assignee, their
 * substitute, a delegate under mandate); the register only lets decidiq
 * administrators update a stage. So the stage writes an authorised act makes
 * run as the system, once the guard has said yes. Only for that: reads, and
 * the guard itself, stay the caller's.
 *
 * @spec openspec/specs/parafering-route-runtime/spec.md#requirement-req-prr-007-the-signer-on-turn-advances-the-route-past-the-registers-update-rule
 */
class GuardedWrites implements GuardedWritesInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister, which runs the operation as the system.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Run writes decidiq's own guard has already authorised, past OpenRegister's RBAC.
	 *
	 * @param callable $operation The writes.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @spec openspec/specs/parafering-route-runtime/spec.md#requirement-req-prr-007-the-signer-on-turn-advances-the-route-past-the-registers-update-rule
	 */
	#[\Override]
	public function run(callable $operation): mixed {
		return $this->objectService->runAsSystem($operation);
	}//end run()
}//end class
