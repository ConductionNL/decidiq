<?php

/**
 * Decidiq Portal Create Schema Identifier
 *
 * Tells which guarded schema a row created through the portal belongs to,
 * by its schema hint or, failing that, by its required field signature.
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-citizen-create-actions/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Listener;

/**
 * Schema identification for PortalCreateOpenParentGuardListener.
 */
class PortalCreateSchemaIdentifier {

	/**
	 * The schema slug this listener recognises as a consultation reaction.
	 *
	 * @var string
	 */
	public const SCHEMA_CONSULTATION_REACTION = 'consultation-reaction';

	/**
	 * The schema slug this listener recognises as a budget proposal.
	 *
	 * @var string
	 */
	public const SCHEMA_BUDGET_PROPOSAL = 'budget-proposal';

	/**
	 * The schema slug this listener recognises as a resident's advisory vote.
	 *
	 * @var string
	 */
	public const SCHEMA_CITIZEN_VOTE = 'citizen-vote';

	/**
	 * The required, jointly distinctive fields that identify each guarded
	 * schema on a raw row (tier 2, see the class docblock).
	 *
	 * @var array<string, array<int, string>>
	 */
	private const SIGNATURES = [
		self::SCHEMA_CONSULTATION_REACTION => ['moderationStatus', 'submitterId', 'body'],
		// The schema's own required fields: `submitter` is optional, so a
		// signature naming it let a create without one skip every check here.
		self::SCHEMA_BUDGET_PROPOSAL => ['title', 'requestedAmount', 'status'],
		self::SCHEMA_CITIZEN_VOTE => ['voterId', 'voteValue', 'motionId'],
	];

	/**
	 * Constructor.
	 *
	 * @param MotionAdviceGuard $motionAdvice Decides whether a citizen vote is an advice on a motion.
	 */
	public function __construct(
		private readonly MotionAdviceGuard $motionAdvice,
	) {
	}//end __construct()

	/**
	 * Which guarded schema a row belongs to, or '' when none: the row's own
	 * schema hint, then the entity's, then the field signature. A citizen
	 * vote without a motion is an advisory vote on a budget proposal, which
	 * AdvisoryVoteService guards itself, so it is not one of ours.
	 *
	 * @param object $entity The OR object entity.
	 * @param array<string, mixed> $row The raw object data.
	 *
	 * @return string The schema slug, or ''.
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	public function identifySchema(object $entity, array $row): string {
		$schema = $this->schemaSlugFromRow(row: $row);
		if ($schema === '') {
			$schema = $this->schemaSlugFromEntity(entity: $entity);
		}

		if (array_key_exists($schema, self::SIGNATURES) === false) {
			$schema = $this->detectSchemaBySignature(row: $row);
		}

		if ($schema === self::SCHEMA_CITIZEN_VOTE && $this->motionAdvice->appliesTo(row: $row) === false) {
			return '';
		}

		return $schema;
	}//end identifySchema()

	/**
	 * Tier 1a: resolve the schema slug from the raw object payload's own
	 * schema-hint keys (the same row-key candidates
	 * `SubmissionDeadlineListener`/`MeetingFolderListener` use for
	 * `ObjectCreatingEvent`/`ObjectCreatedEvent` elsewhere in this codebase).
	 * Returns '' when none resolve, in which case the caller falls back to
	 * {@see detectSchemaBySignature()}.
	 *
	 * @param array<string, mixed> $row Serialized payload.
	 *
	 * @return string Schema slug, or '' when unresolvable.
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function schemaSlugFromRow(array $row): string {
		$candidates = [
			$row['_schemaSlug'] ?? null,
			$row['_schema'] ?? null,
			$row['schema'] ?? null,
		];
		foreach ($candidates as $candidate) {
			if (is_string($candidate) === true && $candidate !== '') {
				return strtolower($candidate);
			}
		}

		return '';
	}//end schemaSlugFromRow()

	/**
	 * Tier 1b: resolve the schema slug from the entity's own accessor methods
	 * (matches `SubmissionDeadlineListener`/`MeetingFolderListener`'s
	 * fallback). Note: the REAL `ObjectEntity::getSchema()` returns the
	 * schema's numeric database id, not its slug (verified against
	 * `MagicMapper` at HEAD), so in practice this tier only ever resolves via
	 * a (currently hypothetical) `getSchemaSlug()` method; it is kept for
	 * forward-compatibility and codebase consistency, not because it fires
	 * today.
	 *
	 * @param object $entity The OR object entity.
	 *
	 * @return string Schema slug, or '' when unresolvable.
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function schemaSlugFromEntity(object $entity): string {
		$slug = self::getterSlug(entity: $entity, getter: 'getSchemaSlug');
		if ($slug !== '') {
			return $slug;
		}

		return self::getterSlug(entity: $entity, getter: 'getSchema');
	}//end schemaSlugFromEntity()

	/**
	 * The lower-cased non-empty string a getter of the entity returns, or ''.
	 *
	 * @param object $entity The entity.
	 * @param string $getter The getter, asked only when the entity has it.
	 *
	 * @return string The slug, or ''.
	 */
	private static function getterSlug(object $entity, string $getter): string {
		if (method_exists($entity, $getter) === false) {
			return '';
		}

		$value = $entity->{$getter}();
		if (is_string($value) === true && $value !== '') {
			return strtolower($value);
		}

		return '';
	}//end getterSlug()

	/**
	 * Tier 2: identify whether a row is a `consultation-reaction`,
	 * `budget-proposal` or `citizen-vote` create by its required,
	 * jointly-distinctive field signature (see class docblock for why schema
	 * slugs are usually unavailable at this lifecycle point).
	 *
	 * @param array<string, mixed> $row The raw (pre-render) object data.
	 *
	 * @return string The recognised schema slug, or '' when none matches.
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function detectSchemaBySignature(array $row): string {
		foreach (self::SIGNATURES as $schema => $fields) {
			if (array_diff_key(array_flip($fields), $row) === []) {
				return $schema;
			}
		}

		return '';
	}//end detectSchemaBySignature()
}//end class
