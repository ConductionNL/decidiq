<?php

/**
 * The object an approval route's flow runs on, as the compiler needs to know it.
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
 * Where a run's subject lives and which of the route fields its schema declares.
 *
 * A route runs on a decision, an agenda item, a motion or a subject of another
 * app. The flow keeps the subject's route fields current only where its schema
 * declares them; OpenRegister refuses a write of a property the schema lacks, so
 * a subject without them gets no write at all.
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
final class ApprovalFlowSubject {
	/**
	 * The route fields a flow can keep current on its subject.
	 */
	public const ROUTE_FIELDS = ['approvalRouteStatus', 'approvalCurrentOrder'];

	/**
	 * The fields a send records on its subject besides the route fields: the run, the route and the engine.
	 */
	public const SEND_FIELDS = ['approvalRun', 'approvalRoute', 'approvalEngine'];

	/**
	 * The fields an intake step's verdict writes onto its subject (REQ-DWP-004).
	 */
	public const VERDICT_FIELDS = ['ontvankelijkheid', 'ontvankelijkheidGround', 'ontvankelijkheidDecidedBy'];

	/**
	 * The register and schema of the subject every route ran on before other subjects compiled.
	 */
	public const DECISION_REGISTER = 'decidiq';
	public const DECISION_SCHEMA   = 'decision';

	/**
	 * The route fields this subject's schema declares, in ROUTE_FIELDS order.
	 *
	 * @var list<string>
	 */
	public readonly array $routeFields;

	/**
	 * Every route, send and verdict field this subject's schema declares.
	 *
	 * @var list<string>
	 */
	private readonly array $declared;

	/**
	 * Constructor. With no arguments, a decision, whose schema declares every route field.
	 *
	 * @param string       $register   The subject's register slug.
	 * @param string       $schema     The subject's schema slug.
	 * @param list<string> $properties The property names the subject's schema declares.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function __construct(
		public readonly string $register=self::DECISION_REGISTER,
		public readonly string $schema=self::DECISION_SCHEMA,
		array $properties=[...self::ROUTE_FIELDS, ...self::SEND_FIELDS, ...self::VERDICT_FIELDS],
	) {
		$this->routeFields = array_values(array_intersect(self::ROUTE_FIELDS, $properties));
		$this->declared    = array_values(
			array_intersect([...self::ROUTE_FIELDS, ...self::SEND_FIELDS, ...self::VERDICT_FIELDS], $properties)
		);
	}//end __construct()

	/**
	 * Whether this is the decision subject with every route field, the shape every flow compiled before had.
	 *
	 * @return bool True for a decision.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function isDecision(): bool {
		return $this->register === self::DECISION_REGISTER
			&& $this->schema === self::DECISION_SCHEMA
			&& $this->routeFields === self::ROUTE_FIELDS;
	}//end isDecision()

	/**
	 * What this subject adds to a compiled flow's key: nothing for a decision, so the
	 * flows stored for decisions are reused; otherwise its register, schema and route fields,
	 * since another subject compiles to other writes.
	 *
	 * @return string The suffix, empty for a decision.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function flowKeySuffix(): string {
		if ($this->isDecision() === true) {
			return '';
		}

		return sprintf(':%s.%s:%s', $this->register, $this->schema, implode(',', $this->routeFields));
	}//end flowKeySuffix()

	/**
	 * The given route, send and verdict field values cut down to the fields this subject declares.
	 *
	 * @param array<string, mixed> $values The field values the flow or the send would write.
	 *
	 * @return array<string, mixed> The values it may write; empty when the schema declares none.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function writable(array $values): array {
		return array_intersect_key($values, array_flip($this->declared));
	}//end writable()

	/**
	 * The flow node that keeps this subject's route fields current, or a pass-through when its schema declares none.
	 *
	 * The run's item is the subject, so the write matches it by its own id. The
	 * written object goes under `routeWrite`, leaving the outcomes on the item for
	 * the exits that read them. With no declared route field the node is a merge
	 * with one branch, which passes the item on unchanged and keeps the node's
	 * place in the graph.
	 *
	 * @param string               $id     The node id.
	 * @param array<string, mixed> $values The route field values the flow would write.
	 *
	 * @return array<string, mixed> The node.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function routeWriteNode(string $id, array $values): array {
		$fields = $this->writable(values: $values);
		if ($fields === []) {
			return ['id' => $id, 'type' => ApprovalRouteFlowCompiler::TYPE_MERGE, 'config' => []];
		}

		return [
			'id'     => $id,
			'type'   => ApprovalRouteFlowCompiler::TYPE_WRITE,
			'config' => [
				'register'  => $this->register,
				'schema'    => $this->schema,
				'operation' => 'update',
				'match'     => ['uuid' => '{{id}}'],
				'fields'    => $fields,
				'output'    => 'routeWrite',
			],
		];
	}//end routeWriteNode()
}//end class
