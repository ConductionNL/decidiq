<?php

/**
 * An intake step of an approval route, compiled to a user task that yields an admissibility verdict.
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
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Shapes an intake step's task and wires what its verdict does.
 *
 * The task offers `ontvankelijk` and `niet-ontvankelijk` and asks for the
 * ground the verdict rests on; OpenRegister refuses to complete it without
 * one, and names the field. `ontvankelijk` writes the verdict onto the subject
 * and walks on; `niet-ontvankelijk` writes it and ends the run
 * `ended-at-intake`, so no later step opens (REQ-DWP-004). The verdict lands on
 * the subject only where its schema declares the verdict fields.
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
final class ApprovalIntakeStep {
	/**
	 * The route status a run that intake refused ends with.
	 */
	public const STATUS_ENDED_AT_INTAKE = AdmissibilityVerdictService::OUTCOME_ENDED_AT_INTAKE;

	/**
	 * The verdicts, as task outcomes.
	 */
	public const ADMISSIBLE   = AdmissibilityVerdictService::ONTVANKELIJK;
	public const INADMISSIBLE = AdmissibilityVerdictService::NIET_ONTVANKELIJK;

	/**
	 * The subject's property the ground is asked as; the answer stays on the task.
	 */
	public const GROUND_FIELD = 'ontvankelijkheidGround';

	/**
	 * The concluding write and end of a run that intake refused.
	 */
	public const ROUTE_NODE = 'route-ended-at-intake';
	public const END_NODE   = 'end-ended-at-intake';

	/**
	 * A step's task node, shaped as an intake task when the step is an intake step.
	 *
	 * Only the outcomes, the form and the exits change: the title, the performer,
	 * the due date and the outcome key stay what the compiler made them.
	 *
	 * @param array<string, mixed> $node The compiled task node.
	 * @param array<string, mixed> $step The route step it was compiled from.
	 *
	 * @return array<string, mixed> The node.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function shaped(array $node, array $step): array {
		if ((string)($step['stepKind'] ?? '') !== AdmissibilityVerdictService::STEP_KIND_INTAKE) {
			return $node;
		}

		$key = (string)($node['config']['outcomeKey'] ?? '');

		$node['config']['outcomes']   = [self::ADMISSIBLE, self::INADMISSIBLE];
		$node['config']['formKind']   = 'fields';
		$node['config']['formSchema'] = ApprovalFlowSubject::DECISION_SCHEMA;
		$node['config']['formFields'] = [['field' => self::GROUND_FIELD, 'required' => true, 'answer' => true]];

		// The admissible verdict is the else, since OpenRegister refuses a node whose exits are all conditional.
		$node['exits'] = [
			['id' => self::INADMISSIBLE, 'condition' => ['==' => [['var' => 'json.'.$key.'.outcome'], self::INADMISSIBLE]]],
			['id' => self::ADMISSIBLE],
		];

		return $node;
	}//end shaped()

	/**
	 * The document with every intake task wired to its verdicts.
	 *
	 * The compiler leads an intake task like any step; its approve edge says
	 * where the route walks on. That edge becomes the admissible verdict's way
	 * on, the inadmissible verdict ends the run, and the step's return and
	 * reject edges are dropped, since an intake task offers neither.
	 *
	 * @param array<string, mixed> $document The compiled flow.
	 * @param ApprovalFlowSubject  $subject  What the run runs on.
	 *
	 * @return array<string, mixed> The flow.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function wired(array $document, ApprovalFlowSubject $subject): array {
		$intakes = array_values(array_filter($document['nodes'], [$this, 'isIntakeTask']));
		if ($intakes === []) {
			return $document;
		}

		foreach ($intakes as $node) {
			$document = $this->wiredOne(document: $document, node: $node, subject: $subject);
		}

		$document['nodes'][] = $subject->routeWriteNode(
			id: self::ROUTE_NODE,
			values: ['approvalRouteStatus' => self::STATUS_ENDED_AT_INTAKE, 'approvalCurrentOrder' => null]
		);
		$document['nodes'][] = ['id' => self::END_NODE, 'type' => ApprovalRouteFlowCompiler::TYPE_END, 'config' => []];
		$document['edges'][] = ['id' => self::ROUTE_NODE.'>'.self::END_NODE, 'from' => self::ROUTE_NODE, 'to' => self::END_NODE];

		return $document;
	}//end wired()

	/**
	 * Whether a node is an intake task: a user task whose outcomes are the verdicts.
	 *
	 * @param array<string, mixed> $node The node.
	 *
	 * @return bool True for an intake task.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function isIntakeTask(array $node): bool {
		return ($node['type'] ?? '') === ApprovalRouteFlowCompiler::TYPE_TASK
			&& in_array(self::INADMISSIBLE, (array)($node['config']['outcomes'] ?? []), true) === true;
	}//end isIntakeTask()

	/**
	 * One intake task's verdict writes and edges.
	 *
	 * @param array<string, mixed> $document The flow so far.
	 * @param array<string, mixed> $node     The intake task node.
	 * @param ApprovalFlowSubject  $subject  What the run runs on.
	 *
	 * @return array<string, mixed> The flow.
	 */
	private function wiredOne(array $document, array $node, ApprovalFlowSubject $subject): array {
		$id     = (string)$node['id'];
		$key    = (string)($node['config']['outcomeKey'] ?? '');
		$onward = null;
		$kept   = [];
		foreach ($document['edges'] as $edge) {
			if ($edge['from'] !== $id) {
				$kept[] = $edge;
				continue;
			}

			if (($edge['fromExit'] ?? null) === ApprovalRouteFlowCompiler::OUTCOME_APPROVED) {
				$onward = $edge['to'];
			}
		}

		$admitted = $id.'-'.self::ADMISSIBLE;
		$refused  = $id.'-'.self::INADMISSIBLE;

		$document['nodes'][] = $this->verdictNode(id: $admitted, verdict: self::ADMISSIBLE, key: $key, subject: $subject);
		$document['nodes'][] = $this->verdictNode(id: $refused, verdict: self::INADMISSIBLE, key: $key, subject: $subject);

		$kept[] = ['id' => $id.'>'.$admitted.':'.self::ADMISSIBLE, 'from' => $id, 'to' => $admitted, 'fromExit' => self::ADMISSIBLE];
		$kept[] = ['id' => $id.'>'.$refused.':'.self::INADMISSIBLE, 'from' => $id, 'to' => $refused, 'fromExit' => self::INADMISSIBLE];
		$kept[] = ['id' => $admitted.'>'.implode('+', (array)$onward), 'from' => $admitted, 'to' => $onward];
		$kept[] = ['id' => $refused.'>'.self::ROUTE_NODE, 'from' => $refused, 'to' => self::ROUTE_NODE];

		$document['edges'] = $kept;

		return $document;
	}//end wiredOne()

	/**
	 * The write of a verdict, its ground and who gave it onto the subject.
	 *
	 * The ground and the person are read from the completed task's outcome bag;
	 * a value the bag lacks is left out rather than failing the run.
	 *
	 * @param string              $id      The node id.
	 * @param string              $verdict The verdict.
	 * @param string              $key     The intake task's outcome key.
	 * @param ApprovalFlowSubject $subject What the run runs on.
	 *
	 * @return array<string, mixed> The node: a write, or a pass-through when the subject declares no verdict field.
	 */
	private function verdictNode(string $id, string $verdict, string $key, ApprovalFlowSubject $subject): array {
		$node = $subject->routeWriteNode(
			id: $id,
			values: [
				'ontvankelijkheid'          => $verdict,
				self::GROUND_FIELD          => '{{'.$key.'.answers.'.self::GROUND_FIELD.'}}',
				'ontvankelijkheidDecidedBy' => '{{'.$key.'.completedBy}}',
			]
		);
		if ($node['type'] === ApprovalRouteFlowCompiler::TYPE_WRITE) {
			$node['config']['onMissing'] = 'omit';
		}

		return $node;
	}//end verdictNode()
}//end class
