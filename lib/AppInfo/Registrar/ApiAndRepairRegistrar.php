<?php

/**
 * Decidiq ApiAndRepairRegistrar
 *
 * Registers the API contract middleware and binds the value migration's
 * database port.
 *
 * @category AppInfo
 * @package  OCA\Decidiq\AppInfo\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\AppInfo\Registrar;

use OCA\Decidiq\Middleware\ApiContractMiddleware;
use OCA\Decidiq\Repair\DbValueMigrationGateway;
use OCA\Decidiq\Repair\ValueMigrationGateway;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The API contract middleware and the value migration's database port.
 *
 * Extracted from {@see \OCA\Decidiq\AppInfo\Application} so the bootstrap
 * class does not carry a class reference for each (PHPMD
 * CouplingBetweenObjects). Application calls it first, so the middleware stays
 * the first one registered.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1
 */
class ApiAndRepairRegistrar {

	/**
	 * Register the middleware and bind the port.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1
	 */
	public function register(IRegistrationContext $context): void {
		// The API contract (version header, deprecation of unversioned paths,
		// problem details). Registered first: Nextcloud runs afterController in
		// reverse order, so it sees the final response of every other middleware.
		$context->registerMiddleware(class: ApiContractMiddleware::class);

		// The value migration talks to the database through a three-method port
		// rather than IDBConnection, because decidiq's unit environment cannot
		// double that connection at all (no doctrine/dbal). Bind the port here.
		$context->registerService(
			ValueMigrationGateway::class,
			static fn ($c): ValueMigrationGateway => $c->get(DbValueMigrationGateway::class)
		);
	}//end register()
}//end class
