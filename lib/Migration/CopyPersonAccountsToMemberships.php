<?php

/**
 * Decidiq repair step: copy each person's account onto their memberships
 *
 * @category Migration
 * @package  OCA\Decidiq\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Migration;

use OCA\Decidiq\Service\MembershipAccounts;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Gives every membership saved before memberships carried an account the account
 * of its person, so the read and create rules admit the body's members. Idempotent.
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 */
class CopyPersonAccountsToMemberships implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param MembershipAccounts $accounts Copies the accounts
	 * @param LoggerInterface    $logger   Diagnostic logger
	 */
	public function __construct(
		private readonly MembershipAccounts $accounts,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	#[Override]
	public function getName(): string {
		return 'Copy Decidiq person accounts onto their memberships';
	}//end getName()

	/**
	 * Copy the accounts and report the count; an unavailable register is a warning.
	 *
	 * @param IOutput $output Repair output
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	#[Override]
	public function run(IOutput $output): void {
		try {
			$output->info(sprintf('Person accounts copied onto memberships: %d updated.', $this->accounts->backfill()));
		} catch (Throwable $e) {
			// Fail soft: OpenRegister may not yet be initialised at repair time.
			$this->logger->warning('Decidiq: copying person accounts onto memberships skipped', ['exception' => $e->getMessage()]);
			$output->warning('Copying person accounts onto memberships skipped: ' . $e->getMessage());
		}
	}//end run()
}//end class
