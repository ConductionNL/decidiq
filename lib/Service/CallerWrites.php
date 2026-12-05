<?php

/**
 * Writes run as the caller: the guarded-writes runner of a service built without one.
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

/**
 * Runs the operation as it is, as the caller. The default where no container
 * hands {@see GuardedWrites} in (a service built by hand in a unit test).
 *
 * @spec openspec/specs/parafering-route-runtime/spec.md#requirement-req-prr-007-the-signer-on-turn-advances-the-route-past-the-registers-update-rule
 */
final class CallerWrites implements GuardedWritesInterface {

	/**
	 * Run the operation as the caller.
	 *
	 * @param callable $operation The writes.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @spec openspec/specs/parafering-route-runtime/spec.md#requirement-req-prr-007-the-signer-on-turn-advances-the-route-past-the-registers-update-rule
	 */
	#[\Override]
	public function run(callable $operation): mixed {
		return $operation();
	}//end run()
}//end class
