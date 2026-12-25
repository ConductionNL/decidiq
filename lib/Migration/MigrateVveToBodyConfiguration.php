<?php
/**
 * Decidiq MigrateVveToBodyConfiguration.
 *
 * One-shot, idempotent, resume-safe repair migration for the
 * generic-body-configuration change: copies every `vve-configuration` row into
 * the generic `body-governance-configuration` schema.
 *
 * 🔴 PURELY ADDITIVE. The source rows are never edited and never deleted, and
 * `VveConfiguration` keeps its definition (`active:false`, `hardDelete:false`),
 * so a rollback still finds its data. This mirrors the supersession
 * `unified-decision-templates` used for ProcessTemplate and VveDecisionTemplate.
 *
 * @category Migration
 * @package  OCA\Decidiq\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Migration;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Migration\IOutput;
use Override;
use Throwable;

/**
 * Copies VveConfiguration rows onto the generic BodyGovernanceConfiguration.
 *
 * @spec openspec/specs/generic-body-configuration/spec.md
 */
class MigrateVveToBodyConfiguration extends SystemRepairStep {
	use ReadsLegacyRows;

	/**
	 * The decidiq register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'decidiq';

	/**
	 * The legacy schema slug.
	 *
	 * @var string
	 */
	private const SOURCE_SCHEMA = 'vve-configuration';

	/**
	 * The generic target schema slug.
	 *
	 * @var string
	 */
	private const TARGET_SCHEMA = 'body-governance-configuration';

	/**
	 * Repair-step label.
	 *
	 * @return string The label.
	 *
	 * @spec exclude Trivial repair-step label accessor.
	 */
	#[Override]
	public function getName(): string {
		return 'Copy Decidiq VvE configurations onto the generic body configuration';

	}//end getName()

	/**
	 * Copy every legacy configuration, inside the caller's system scope.
	 *
	 * @param object  $objectService The OR ObjectService.
	 * @param IOutput $output        Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generic-body-configuration/spec.md#requirement-existing-configurations-are-carried-across
	 */
	#[Override]
	protected function migrateAll(object $objectService, IOutput $output): void {
		$migrated = 0;
		$skipped  = 0;

		try {
			$existingBodies = $this->existingBodyIndex(objectService: $objectService);
			$sources        = $this->readSources(objectService: $objectService);
		} catch (Throwable $e) {
			$output->warning('VveConfiguration migration could not read its inputs: ' . $e->getMessage());
			return;
		}

		foreach ($sources as $source) {
			// 🔴 RESOLVE BEFORE COMPARING, OR IDEMPOTENCY IS A LIE.
			//
			// A legacy row holds the body as a SLUG; the row this migration
			// writes holds the resolved UUID. Comparing the source's slug against
			// an index of UUIDs never matches, so a second run created a THIRD
			// configuration for a body that already had one — measured on a live
			// instance, and the exact defect this idempotency check exists to
			// prevent. Both sides must speak the same identifier.
			$bodyRef = $this->resolveBody(
				objectService: $objectService,
				reference: (string)($source['governanceBody'] ?? '')
			);
			if ($bodyRef === '') {
				$skipped++;
				continue;
			}

			// IDEMPOTENCY BY BODY, NOT BY SOURCE UUID. The schema declares exactly
			// one configuration per governance body, so the body IS the identity;
			// keying on the source row's uuid would let a second run create a
			// second configuration for the same body if the source were ever
			// re-seeded. Same defect class as the duplicated decision templates.
			if (($existingBodies[$bodyRef] ?? false) === true) {
				$skipped++;
				continue;
			}

			try {
				$this->saveConfiguration(
					objectService: $objectService,
					configuration: $this->mapConfiguration(body: $bodyRef, source: $source)
				);
				$existingBodies[$bodyRef] = true;
				$migrated++;
			} catch (Throwable $e) {
				$skipped++;
				$this->reportFailure(output: $output, failure: ['error' => $e->getMessage(), 'governanceBody' => $bodyRef]);
			}
		}//end foreach

		$output->info(
			'Decidiq body-configuration migration complete: ' . $migrated . ' migrated, ' . $skipped . ' skipped.'
		);

	}//end migrateAll()

	/**
	 * Save one generic body configuration.
	 *
	 * @param object               $objectService The OR ObjectService.
	 * @param array<string, mixed> $configuration The configuration to save.
	 *
	 * @return void
	 *
	 * @throws Throwable When OpenRegister refuses the save.
	 */
	private function saveConfiguration(object $objectService, array $configuration): void {
		$objectService->setRegister(self::REGISTER);
		$objectService->setSchema(self::TARGET_SCHEMA);
		$objectService->saveObject(
			object: $configuration,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::TARGET_SCHEMA))
		);

	}//end saveConfiguration()

	/**
	 * Report a row that could not be migrated, to the repair output and the log.
	 *
	 * @param IOutput                                       $output  Progress reporting.
	 * @param array{error: string, governanceBody: string} $failure The error and the body it was for.
	 *
	 * @return void
	 */
	private function reportFailure(IOutput $output, array $failure): void {
		$output->warning('Failed to migrate a VveConfiguration: ' . $failure['error']);
		$this->logger->warning('Decidiq: BodyGovernanceConfiguration migration failed for one row', $failure);

	}//end reportFailure()

	/**
	 * Governance bodies that already have a generic configuration.
	 *
	 * @param object $objectService The OR ObjectService.
	 *
	 * @return array<string,bool> Keyed by governance-body reference.
	 */
	private function existingBodyIndex(object $objectService): array {
		$index = [];

		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema(self::TARGET_SCHEMA);
			$existing = $objectService->findAll(['limit' => 1000]);
		} catch (Throwable $e) {
			// The target schema has not been imported yet: nothing exists, so
			// everything below is a first migration.
			$this->logger->info(
				'Decidiq: no body-governance-configuration objects yet',
				['error' => $e->getMessage()]
			);
			return $index;
		}

		foreach ($existing as $entity) {
			$object = $this->toArray(entity: $entity);
			if ($object === null) {
				continue;
			}

			$body = trim((string)($object['governanceBody'] ?? ''));
			if ($body !== '') {
				$index[$body] = true;
			}
		}

		return $index;

	}//end existingBodyIndex()

	/**
	 * Every legacy `vve-configuration` row, as arrays.
	 *
	 * @param object $objectService The OR ObjectService.
	 *
	 * @return array<int, array<string,mixed>> The source rows.
	 */
	private function readSources(object $objectService): array {
		return $this->readRows(objectService: $objectService, schema: self::SOURCE_SCHEMA, limit: 10000);

	}//end readSources()

	/**
	 * Map one legacy row onto the generic shape.
	 *
	 * The four facts survive the rename; only the vocabulary changes.
	 * `modelRegulation` is deliberately NOT carried: it referenced
	 * ModelreglementPreset, which unified-decision-templates retired, and the
	 * majorities it used to resolve now live on each DecisionTemplate's own
	 * votingRule. `modelReglementVersion` — the plain string that change added
	 * alongside it for exactly this reason — is what carries across.
	 *
	 * @param string              $body   The already-resolved governance-body identifier.
	 * @param array<string,mixed> $source The legacy row.
	 *
	 * @return array<string,mixed> The generic payload.
	 */
	private function mapConfiguration(string $body, array $source): array {
		$payload = ['governanceBody' => $body];

		$payload += $this->textFields(source: $source);

		$denominator = ($source['fractionDenominator'] ?? null);
		if (is_numeric($denominator) === true) {
			$payload['voteWeightDenominator'] = (int)$denominator;
		}

		$overrides = ($source['majorityOverrides'] ?? null);
		if (is_array($overrides) === true && $overrides !== []) {
			$payload['majorityOverrides'] = array_map($this->mapOverride(...), $overrides);
		}

		return $payload;

	}//end mapConfiguration()

	/**
	 * Map one majority override onto the generic vocabulary.
	 *
	 * `decisionCategory` was the VvE enum; `templateCategory` is the generic key.
	 * unified-decision-templates already added the latter alongside, so a row may
	 * carry either.
	 *
	 * A NULL IS NOT AN ABSENT VALUE TO THE VALIDATOR. The legacy rows carry
	 * `quorumFraction: null`, and saveObject() rejects it with "should be type
	 * 'string' but is 'null'" rather than treating it as unset. Measured on a live
	 * instance.
	 *
	 * @param mixed $entry One override as the legacy row holds it.
	 *
	 * @return mixed The override, on the generic vocabulary and without nulls.
	 */
	private function mapOverride(mixed $entry): mixed {
		if (is_array($entry) === false) {
			return $entry;
		}

		if (isset($entry['templateCategory']) === false && isset($entry['decisionCategory']) === true) {
			$entry['templateCategory'] = $entry['decisionCategory'];
		}

		unset($entry['decisionCategory']);

		return array_filter($entry, static fn (mixed $v): bool => $v !== null);

	}//end mapOverride()

	/**
	 * The two text facts that survive the rename, left out when blank.
	 *
	 * @param array<string,mixed> $source The legacy row.
	 *
	 * @return array<string,string> The non-blank text properties, on the generic keys.
	 */
	private function textFields(array $source): array {
		$fields = [
			'constitutiveDocument' => trim((string)($source['deedOfDivisionDocument'] ?? '')),
			'regulationVersion'    => trim((string)($source['modelReglementVersion'] ?? '')),
		];

		return array_filter($fields, static fn (string $text): bool => $text !== '');

	}//end textFields()
}//end class
