<?php

/**
 * The two things decidiq asks of OpenRegister's flow engine for an approval route.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use RuntimeException;

/**
 * Stores a compiled route and starts runs of it.
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 */
interface ApprovalFlowGateway {
	/**
	 * The published flow for a compiled route, stored and published the first time it is asked for.
	 *
	 * @param array<string, mixed> $document The compiled flow; its `name` is the key.
	 *
	 * @return string The flow's uuid.
	 *
	 * @throws RuntimeException When OpenRegister refuses the flow.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-001-a-route-template-compiles-to-a-flow-of-user-tasks
	 */
	public function publishedFlowFor(array $document): string;

	/**
	 * Queue one run of a flow with a subject: a decision, an agenda item, or another app's object.
	 *
	 * @param string              $flowId  The flow.
	 * @param string              $subject The subject's uuid.
	 * @param ApprovalFlowSubject $on      Where the subject lives; a decision by default.
	 *
	 * @return string The run's uuid.
	 *
	 * @throws RuntimeException When OpenRegister refuses the run.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public function startRun(string $flowId, string $subject, ApprovalFlowSubject $on=new ApprovalFlowSubject()): string;

	/**
	 * A subject's register and schema, with the route and send fields its schema declares.
	 *
	 * @param string $register The subject's register slug.
	 * @param string $schema   The subject's schema slug.
	 *
	 * @return ApprovalFlowSubject The subject; one that declares no field when the schema cannot be read.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public function subjectOf(string $register, string $schema): ApprovalFlowSubject;
}//end interface
