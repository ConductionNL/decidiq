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
 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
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
 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
 */
final class ApprovalFlowSubject {
	/**
	 * The route fields a flow can keep current on its subject.
	 */
	public const ROUTE_FIELDS = ['approvalRouteStatus', 'approvalCurrentOrder'];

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
	 * Constructor.
	 *
	 * @param string       $register   The subject's register slug.
	 * @param string       $schema     The subject's schema slug.
	 * @param list<string> $properties The property names the subject's schema declares.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public function __construct(
		public readonly string $register,
		public readonly string $schema,
		array $properties,
	) {
		$this->routeFields = array_values(array_intersect(self::ROUTE_FIELDS, $properties));
	}//end __construct()

	/**
	 * A decision, whose schema declares every route field.
	 *
	 * @return self The subject.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public static function decision(): self {
		return new self(register: self::DECISION_REGISTER, schema: self::DECISION_SCHEMA, properties: self::ROUTE_FIELDS);
	}//end decision()

	/**
	 * Whether this is the decision subject with every route field, the shape every flow compiled before had.
	 *
	 * @return bool True for a decision.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public function isDecision(): bool {
		return $this->register === self::DECISION_REGISTER
			&& $this->schema === self::DECISION_SCHEMA
			&& $this->routeFields === self::ROUTE_FIELDS;
	}//end isDecision()

	/**
	 * The given route field values cut down to the fields this subject declares.
	 *
	 * @param array<string, mixed> $values The route field values the flow would write.
	 *
	 * @return array<string, mixed> The values it may write; empty when the schema declares none.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public function writable(array $values): array {
		return array_intersect_key($values, array_flip($this->routeFields));
	}//end writable()
}//end class
