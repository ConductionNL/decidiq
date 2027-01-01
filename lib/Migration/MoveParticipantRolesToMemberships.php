<?php

/**
 * Decidiq repair step: move participant roles to memberships
 *
 * @category Migration
 * @package  OCA\Decidiq\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Migration;

use OCA\Decidiq\Service\ParticipantRolesToMemberships;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns body-level participant roles into membership roles, once, before the
 * role scopes are projected from the memberships. Idempotent and
 * non-destructive: it never deletes a participant.
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 */
class MoveParticipantRolesToMemberships implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param ParticipantRolesToMemberships $migration Moves the roles
	 * @param LoggerInterface               $logger    Diagnostic logger
	 */
	public function __construct(
		private readonly ParticipantRolesToMemberships $migration,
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
		return 'Move Decidiq body roles from participants to memberships';
	}//end getName()

	/**
	 * Move the roles and report the counts; an unavailable register is a warning.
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
			$counts = $this->migration->run();
			$output->info(
				sprintf(
					'Body roles moved to memberships: %d updated, %d created, %d participants without a matching person, '
					. '%d matching more than one person, %d memberships without a body.',
					$counts['updated'],
					$counts['created'],
					$counts['unmatched'],
					$counts['ambiguous'],
					$counts['bodyless']
				)
			);
		} catch (Throwable $e) {
			// Fail soft: OpenRegister may not yet be initialised at repair time.
			$this->logger->warning('Decidiq: moving participant roles to memberships skipped', ['exception' => $e->getMessage()]);
			$output->warning('Moving participant roles to memberships skipped: ' . $e->getMessage());
		}
	}//end run()
}//end class
