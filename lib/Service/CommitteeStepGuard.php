<?php

/**
 * Decidiq committee step kind.
 *
 * A route step of kind `committee` is decided by a governance body in a
 * meeting, not by one person signing off. The stage approval engine that
 * refused a single actor's completing act on such a step was retired
 * (retire-the-stage-approval-engine); the committee step is now a flow node
 * (ApprovalCommitteeStep), so only the step kind it is recognised by remains.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-010)
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Names the step kind a governance body decides.
 *
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-010)
 */
final class CommitteeStepGuard {
	/**
	 * The step kind a governance body decides.
	 *
	 * @var string
	 */
	public const STEP_KIND_COMMITTEE = 'committee';
}//end class
