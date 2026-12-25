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
	 * @param ApprovalFlowSubject $home    Where the subject lives; a decision by default.
	 *
	 * @return string The run's uuid.
	 *
	 * @throws RuntimeException When OpenRegister refuses the run.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function startRun(string $flowId, string $subject, ApprovalFlowSubject $home=new ApprovalFlowSubject()): string;

	/**
	 * A subject's register and schema, with the route and send fields its schema declares.
	 *
	 * @param string $register The subject's register slug.
	 * @param string $schema   The subject's schema slug.
	 *
	 * @return ApprovalFlowSubject The subject; one that declares no field when the schema cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function subjectOf(string $register, string $schema): ApprovalFlowSubject;

	/**
	 * The open tasks that approval-route runs raised on one subject.
	 *
	 * Each row is one task that is not terminal, raised by a run of a compiled
	 * approval-route flow: `run`, `flow` (the flow's name, which carries the
	 * route id), `node` (`step-<order>-<slot>`), `title`, `assignee` and
	 * `dueAt` (ISO 8601 or ''). The caller checks that its user may see the
	 * subject before it asks.
	 *
	 * @param string $subject The subject's uuid.
	 *
	 * @return list<array{run: string, flow: string, node: string, title: string, assignee: string, dueAt: string}> The open tasks.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function openRouteTasksOn(string $subject): array;

	/**
	 * Every task approval-route runs raised on one subject, open and finished, oldest first.
	 *
	 * The rows of openRouteTasksOn(), plus `uuid`, `terminal`, `outcome`,
	 * `decidedBy`, `decidedAt` and `createdAt` (ISO 8601 or ''), `comment`, and
	 * `lapsed` (the task ended on its deadline), `candidates` (the user ids
	 * besides the assignee who may complete it) and `outcomes` (what the task
	 * may complete with). The caller checks that its
	 * user may see the subject before it asks.
	 *
	 * @param string $subject The subject's uuid.
	 *
	 * @return list<array<string, mixed>> The tasks.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function routeTasksOn(string $subject): array;

	/**
	 * The subject of an approval-route run, or null for any other run.
	 *
	 * @param string $run The run's uuid.
	 *
	 * @return array{subject: string, schema: string, flow: string}|null The run's subject, its schema and its flow's name.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function approvalRunSubject(string $run): ?array;

	/**
	 * Complete a step task as a named person, the way the task inbox completes it.
	 *
	 * OpenRegister decides whether the person may: the task's assignee or a
	 * candidate completes it, anybody else is refused with its reason.
	 *
	 * @param string               $task    The task's uuid.
	 * @param string               $outcome The outcome (`approved`, `rejected`, `returned`, `advised`).
	 * @param string               $comment The reason; OpenRegister requires one on a rejection or a return.
	 * @param array<string, mixed> $answers Form answers, such as `returnToStep`.
	 * @param string               $actor   Who completes it.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister refuses the completion.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function completeTask(string $task, string $outcome, string $comment, array $answers, string $actor): void;

	/**
	 * Hand a step task to a mandated delegate, in the name of the person it waits on.
	 *
	 * The task keeps naming that person as `onBehalfOf` and carries the mandate;
	 * OpenRegister refuses a delegate who cannot read the subject.
	 *
	 * @param string $task     The task's uuid.
	 * @param string $delegate Who signs under the mandate.
	 * @param string $mandate  The mandate reference relied on.
	 * @param string $assignee The person the task waits on.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister refuses the delegation.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function delegateTask(string $task, string $delegate, string $mandate, string $assignee): void;
}//end interface
