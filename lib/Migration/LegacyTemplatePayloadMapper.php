<?php

/**
 * Decidiq legacy template payload mapper
 *
 * Maps one legacy `process-template` or `vve-decision-template` row to the
 * unified `decision-template` payload (migration.md steps 3 and 4). Split out
 * of MigrateLegacyTemplatesToDecisionTemplate, which keeps the traversal,
 * the idempotency indexes and the counting.
 *
 * @category Migration
 * @package  OCA\Decidiq\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/migration.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Migration;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Legacy template row -> decision-template payload.
 *
 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/migration.md
 */
final class LegacyTemplatePayloadMapper {

	/**
	 * The decidesk register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'decidiq';

	/**
	 * The legacy process-template schema slug.
	 *
	 * @var string
	 */
	private const SOURCE_PROCESS_TEMPLATE = 'process-template';

	/**
	 * The legacy vve-decision-template schema slug.
	 *
	 * @var string
	 */
	private const SOURCE_VVE_DECISION_TEMPLATE = 'vve-decision-template';

	/**
	 * Constructor.
	 *
	 * @param object          $objectService OpenRegister's ObjectService (resolves body slugs).
	 * @param LoggerInterface $logger        Logger.
	 */
	public function __construct(
		private readonly object $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The decision-template payload for a row of either legacy schema.
	 *
	 * @param string              $sourceSchema The legacy schema slug.
	 * @param array<string,mixed> $source       The legacy row.
	 *
	 * @return array<string,mixed> The decision-template payload.
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/migration.md
	 */
	public function map(string $sourceSchema, array $source): array {
		$uuid = (string)($source['id'] ?? $source['uuid'] ?? '');
		if ($sourceSchema === self::SOURCE_PROCESS_TEMPLATE) {
			return $this->mapProcessTemplate(source: $source, uuid: $uuid);
		}

		return $this->mapVveDecisionTemplate(source: $source, uuid: $uuid);

	}//end map()

	/**
	 * Map a legacy `process-template` object to a `decision-template` payload
	 * (migration.md step 3). Every carried-forward field is copied verbatim;
	 * `decisionType`/`templateCategory` are left absent (generic default).
	 *
	 * @param array<string,mixed> $source The legacy process-template object.
	 * @param string $uuid The source object's UUID.
	 *
	 * @return array<string,mixed> The decision-template payload.
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/migration.md
	 */
	private function mapProcessTemplate(array $source, string $uuid): array {
		$payload = [
			'name' => ($source['name'] ?? ''),
			'description' => ($source['description'] ?? ''),
			'context' => ($source['context'] ?? null),
			'builtIn' => ($source['builtIn'] ?? false),
			'initialState' => ($source['initialState'] ?? null),
			'stateMachine' => ($source['stateMachine'] ?? null),
			'votingRule' => ($source['votingRule'] ?? null),
			'quorumRequired' => ($source['quorumRequired'] ?? null),
			'quorumRule' => ($source['quorumRule'] ?? null),
			'allowDecideWithoutVote' => ($source['allowDecideWithoutVote'] ?? null),
			'checklist' => [],
			'migratedFrom' => [
				'sourceSchema' => self::SOURCE_PROCESS_TEMPLATE,
				'sourceUuid' => $uuid,
			],
		];

		if (isset($source['urgencyPolicy']) === true) {
			$payload['urgencyPolicy'] = $this->resolveUrgencyPolicyRefs(
				policy: (array)$source['urgencyPolicy'],
			);
		}

		return $payload;
	}//end mapProcessTemplate()

	/**
	 * Resolve slug-shaped body references inside an urgencyPolicy to UUIDs.
	 *
	 * `urgencyPolicy.ratifyingBody` declares `format: uuid`, and its own
	 * description says seed refs "are stored by slug and mapped to UUID at
	 * import". The IMPORTER does that mapping; this migration did not — it
	 * copied the policy through verbatim, so a seeded template carrying
	 * `gemeenteraad-amsterdam` was rejected by format validation.
	 *
	 * This was invisible until the runAsSystem fix landed: every template
	 * previously failed on the identity error first, so the 2 that fail on
	 * their DATA only became reachable once the other 12 started succeeding.
	 * Fixing an outer error is what made the inner one observable.
	 *
	 * An unresolvable slug is left AS IS rather than blanked. The save then
	 * fails loudly with the same format message, which is a better outcome than
	 * silently dropping the body a template says must ratify its urgent
	 * decisions.
	 *
	 * @param array<string, mixed> $policy The source urgencyPolicy.
	 *
	 * @return array<string, mixed> The policy with body refs resolved.
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/tasks.md
	 */
	private function resolveUrgencyPolicyRefs(array $policy): array {
		$ref = (string)($policy['ratifyingBody'] ?? '');
		if ($ref === '' || $this->looksLikeUuid(value: $ref) === true) {
			return $policy;
		}

		$uuid = $this->bodyUuidForSlug(slug: $ref);
		if ($uuid !== null) {
			$policy['ratifyingBody'] = $uuid;
		}

		return $policy;
	}//end resolveUrgencyPolicyRefs()

	/**
	 * Whether a value is already a UUID.
	 *
	 * @param string $value The value.
	 *
	 * @return bool True when it is UUID-shaped.
	 */
	private function looksLikeUuid(string $value): bool {
		return (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1);
	}//end looksLikeUuid()

	/**
	 * The GovernanceBody UUID for a slug, or null when it cannot be resolved.
	 *
	 * @param string $slug The body slug.
	 *
	 * @return string|null The uuid, or null.
	 */
	private function bodyUuidForSlug(string $slug): ?string {
		$objectService = $this->objectService;
		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema('governance-body');
			// THE SLUG LIVES IN `@self`, NOT IN THE OBJECT BODY.
			//
			// A seeded `slug:` key is an import-time identifier that OpenRegister
			// keeps as metadata; it is NOT a stored property. Filtering
			// `['slug' => …]` therefore matches nothing — measured on a live
			// instance: that filter returned 0 rows, and scanning all 60
			// governance bodies found no object carrying `slug` as a field at
			// all, while `['@self' => ['slug' => …]]` returned exactly 1.
			$rows = $objectService->findAll(
				['filters' => ['@self' => ['slug' => $slug]], 'limit' => 1]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: could not resolve a governance-body slug during template migration',
				['slug' => $slug, 'error' => $e->getMessage()]
			);
			return null;
		}

		foreach (($rows ?? []) as $row) {
			$body = (new MigratedObjectNormaliser())->toArray(entity: $row);
			$uuid = (string)($body['id'] ?? $body['uuid'] ?? '');
			if ($uuid !== '') {
				return $uuid;
			}
		}

		return null;
	}//end bodyUuidForSlug()

	/**
	 * Map a legacy `vve-decision-template` object to a `decision-template`
	 * payload (migration.md step 4): `decisionCategory` -> `templateCategory`,
	 * `defaultVoteThreshold` -> `votingRule.voteThreshold`,
	 * `defaultQuorumFraction` -> `quorumRule`, `context` fixed to
	 * `association`, `decisionType` fixed to `resolution`.
	 *
	 * @param array<string,mixed> $source The legacy vve-decision-template object.
	 * @param string $uuid The source object's UUID.
	 *
	 * @return array<string,mixed> The decision-template payload.
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/migration.md
	 */
	private function mapVveDecisionTemplate(array $source, string $uuid): array {
		$payload = [
			'name' => ($source['name'] ?? ''),
			'description' => ($source['description'] ?? ''),
			'context' => 'association',
			'decisionType' => 'resolution',
			'templateCategory' => ($source['decisionCategory'] ?? null),
			'builtIn' => ($source['builtIn'] ?? false),
			'proposedText' => ($source['proposedText'] ?? null),
			'regulationSource' => ($source['regulationSource'] ?? null),
			'checklist' => [],
			'migratedFrom' => [
				'sourceSchema' => self::SOURCE_VVE_DECISION_TEMPLATE,
				'sourceUuid' => $uuid,
			],
		];

		if (isset($source['defaultVoteThreshold']) === true) {
			$payload['votingRule'] = ['voteThreshold' => $source['defaultVoteThreshold']];
		}

		// `isset()` is already false for null — the `!== null` this replaces
		// could never be reached as false.
		if (isset($source['defaultQuorumFraction']) === true) {
			$payload['quorumRule'] = $source['defaultQuorumFraction'];
		}

		return $payload;
	}//end mapVveDecisionTemplate()
}//end class
