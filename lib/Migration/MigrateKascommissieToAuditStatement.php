<?php
/**
 * Decidiq MigrateKascommissieToAuditStatement.
 *
 * One-shot, idempotent, resume-safe repair migration for the
 * generic-audit-statement change: copies every `vve-configuration` row into
 * the generic `body-governance-configuration` schema.
 *
 * 🔴 PURELY ADDITIVE. The source rows are never edited and never deleted, and
 * `KascommissieVerklaring` keeps its definition (`active:false`, `hardDelete:false`),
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
 * Copies KascommissieVerklaring rows onto the generic AuditStatement.
 *
 * @spec openspec/changes/generic-audit-statement/specs/generic-audit-statement/spec.md
 */
class MigrateKascommissieToAuditStatement extends SystemRepairStep {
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
	private const SOURCE_SCHEMA = 'kascommissie-verklaring';

	/**
	 * The generic target schema slug.
	 *
	 * @var string
	 */
	private const TARGET_SCHEMA = 'audit-statement';

	/**
	 * Repair-step label.
	 *
	 * @return string The label.
	 *
	 * @spec exclude Trivial repair-step label accessor.
	 */
	#[Override]
	public function getName(): string {
		return 'Copy Decidiq kascommissie verklaringen onto the generic audit statement';

	}//end getName()

	/**
	 * Copy every legacy configuration, inside the caller's system scope.
	 *
	 * @param object  $objectService The OR ObjectService.
	 * @param IOutput $output        Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generic-audit-statement/specs/generic-audit-statement/spec.md#requirement-existing-statements-are-carried-across
	 */
	#[Override]
	protected function migrateAll(object $objectService, IOutput $output): void {
		$migrated = 0;
		$skipped  = 0;

		try {
			$existingBodies = $this->existingBodyIndex(objectService: $objectService);
			$sources        = $this->readSources(objectService: $objectService);
		} catch (Throwable $e) {
			$output->warning('KascommissieVerklaring migration could not read its inputs: ' . $e->getMessage());
			return;
		}

		foreach ($sources as $source) {
			$identity = $this->identityOf(objectService: $objectService, source: $source);
			if ($identity === null) {
				$skipped++;
				continue;
			}

			[$bodyRef, $year] = $identity;
			if (($existingBodies[$bodyRef . '|' . $year] ?? false) === true) {
				$skipped++;
				continue;
			}

			$isSaved = $this->saveStatement(objectService: $objectService, output: $output, body: $bodyRef, source: $source);
			if ($isSaved === false) {
				$skipped++;
				continue;
			}

			$existingBodies[$bodyRef . '|' . $year] = true;
			$migrated++;
		}//end foreach

		$output->info(
			'Decidiq audit-statement migration complete: ' . $migrated . ' migrated, ' . $skipped . ' skipped.'
		);

	}//end migrateAll()

	/**
	 * Save one audit statement for a kascommissie verklaring; a failed save is a warning, not an error.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param IOutput              $output        Migration output, for the warning on a failed save.
	 * @param string               $body          The governance body reference.
	 * @param array<string, mixed> $source        The legacy verklaring.
	 *
	 * @return bool Whether the statement was saved.
	 */
	private function saveStatement(object $objectService, IOutput $output, string $body, array $source): bool {
		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema(self::TARGET_SCHEMA);
			$objectService->saveObject(
				object: $this->mapStatement(body: $body, source: $source),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::TARGET_SCHEMA))
			);
		} catch (Throwable $e) {
			$output->warning('Failed to migrate a kascommissie verklaring: ' . $e->getMessage());
			$this->logger->warning(
				'Decidiq: AuditStatement migration failed for one row',
				['error' => $e->getMessage(), 'governanceBody' => $body]
			);
			return false;
		}

		return true;

	}//end saveStatement()

	/**
	 * A source row's identity: its resolved body and financial year, or null
	 * when either is missing.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $source        The legacy row.
	 *
	 * @return array{0: string, 1: string}|null
	 *
	 * @spec openspec/changes/generic-audit-statement/specs/generic-audit-statement/spec.md#requirement-existing-statements-are-carried-across
	 */
	private function identityOf(object $objectService, array $source): ?array {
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
			return null;
		}

		// IDENTITY IS (BODY, FINANCIAL YEAR), NOT THE SOURCE UUID. A body
		// files one statement per year, so that pair is what makes two rows
		// the same record; keying on the source uuid would let a re-seeded
		// source produce a second statement for a year that already has one.
		// Same defect class as the duplicated decision templates, and the
		// same resolve-before-compare rule as the sibling body-configuration
		// migration: the body is resolved to a uuid FIRST, because the legacy
		// rows hold a slug while the rows this writes hold a uuid.
		$year = trim((string)($source['financialYear'] ?? ''));
		if ($year === '') {
			return null;
		}

		return [$bodyRef, $year];
	}//end identityOf()

	/**
	 * Governance bodies that already have a generic configuration.
	 *
	 * @param object $objectService The OR ObjectService.
	 *
	 * @return array<string,bool> Keyed '<governanceBody>|<financialYear>'.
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
			$year = trim((string)($object['financialYear'] ?? ''));
			if ($body !== '' && $year !== '') {
				$index[$body . '|' . $year] = true;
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
	 * The record was already generic: a financial year, a verdict, a body and
	 * two optional annotations. Only the schema it lives on changes.
	 *
	 * @param string              $body   The already-resolved governance-body identifier.
	 * @param array<string,mixed> $source The legacy row.
	 *
	 * @return array<string,mixed> The generic payload.
	 */
	private function mapStatement(string $body, array $source): array {
		$payload = [
			'governanceBody' => $body,
			'financialYear'  => (int)($source['financialYear'] ?? 0),
			'verdict'        => (string)($source['verdict'] ?? ''),
		];

		foreach (['notes', 'agendaItem'] as $optional) {
			$value = trim((string)($source[$optional] ?? ''));
			if ($value !== '') {
				$payload[$optional] = $value;
			}
		}

		return $payload;

	}//end mapStatement()
}//end class
