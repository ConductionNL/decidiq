<?php
/**
 * Decidiq CopiesRenamedRows.
 *
 * The copy loop every plain-words rename migration ran for itself: for each
 * legacy schema in RENAMES, read its rows, skip the ones already copied, map
 * each row onto the new schema (retargeting references to rows copied earlier
 * in the same run) and save it, failing soft per row.
 *
 * 🔴 EXTRACTED, NOT INVENTED. These bodies were identical, apart from the
 * words in three log lines, in MigrateCommitments, MigrateConfidentialityRecords
 * and MigratePlanningCycles. The words now come from the using class.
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
use Throwable;

/**
 * Copies a superseded schema's rows onto the schema that replaces it.
 *
 * The using class declares, besides what ReadsLegacyRows needs:
 * - `RENAMES`: legacy schema slug to new schema slug, in dependency order;
 * - `REFERENCES`: property to `['schema' => legacy slug, 'target' => new property]`;
 * - `ORIGIN_KEY`: the property recording which source row a copy came from;
 * - `COPY_SUBJECT`: the words for the log lines (e.g. `commitment`);
 * - `COPY_ROW`: the words for one failed row (e.g. `a commitment`).
 *
 * @spec openspec/specs/commitment-in-plain-words/spec.md
 * @spec openspec/specs/planning-cycle-in-plain-words/spec.md
 */
trait CopiesRenamedRows {
	use ReadsLegacyRows;

	/**
	 * Source identifier to NEW identifier, across every schema copied so far
	 * in this run, so a row can find the record its parent became.
	 *
	 * @var array<string,string>
	 */
	private array $copiedIds = [];

	/**
	 * Copy each schema in dependency order.
	 *
	 * @param object  $objectService The OR ObjectService.
	 * @param IOutput $output        Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/commitment-in-plain-words/spec.md#requirement-existing-commitments-are-carried-across
	 * @spec openspec/specs/planning-cycle-in-plain-words/spec.md#requirement-existing-cycles-are-carried-across
	 */
	protected function migrateAll(object $objectService, IOutput $output): void {
		$this->copiedIds = [];
		$copied          = 0;

		foreach (self::RENAMES as $source => $target) {
			$copied += $this->copySchema(
				objectService: $objectService,
				rename: ['source' => $source, 'target' => $target, 'output' => $output]
			);
		}

		$output->info('Decidiq ' . self::COPY_SUBJECT . ' migration complete: ' . $copied . ' record(s).');

	}//end migrateAll()

	/**
	 * Copy the rows of one legacy schema that were not copied before.
	 *
	 * @param object                                          $objectService The OR ObjectService.
	 * @param array{source: string, target: string, output: IOutput} $rename The schema pair and progress reporting.
	 *
	 * @return int How many rows were copied.
	 *
	 * @spec openspec/specs/commitment-in-plain-words/spec.md#requirement-existing-commitments-are-carried-across
	 */
	private function copySchema(object $objectService, array $rename): int {
		$existing = $this->originIndex(objectService: $objectService, schema: $rename['target']);
		$copied   = 0;

		foreach ($this->readRows(objectService: $objectService, schema: $rename['source'], limit: 10000) as $row) {
			$origin = $this->identifierOf(object: $row);
			if ($origin === '' || isset($existing[$origin]) === true) {
				continue;
			}

			if ($this->copyRow(objectService: $objectService, copy: $rename + ['row' => $row, 'origin' => $origin]) === true) {
				$existing[$origin] = true;
				$copied++;
			}
		}

		return $copied;

	}//end copySchema()

	/**
	 * Save one legacy row on the new schema, failing soft.
	 *
	 * 🔴 FAIL SOFT. One bad row is a warning, not a failed `occ upgrade`.
	 *
	 * @param object              $objectService The OR ObjectService.
	 * @param array<string,mixed> $copy          source, target, output, row and origin.
	 *
	 * @return bool Whether the row was saved.
	 *
	 * @spec openspec/specs/commitment-in-plain-words/spec.md#requirement-existing-commitments-are-carried-across
	 */
	private function copyRow(object $objectService, array $copy): bool {
		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema($copy['target']);
			$saved = $objectService->saveObject(
				object: $this->payloadFor(objectService: $objectService, copy: $copy),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: $copy['target']))
			);
			$this->copiedIds[$copy['origin']] = $this->identifierOf(object: $this->toArray(entity: $saved));
			return true;
		} catch (Throwable $e) {
			$copy['output']->warning('Failed to migrate ' . self::COPY_ROW . ': ' . $e->getMessage());
			$this->migrationLogger()->warning(
				'Decidiq: ' . self::COPY_SUBJECT . ' migration failed for one row',
				['error' => $e->getMessage(), 'schema' => $copy['source'], 'origin' => $copy['origin']]
			);
			return false;
		}

	}//end copyRow()

	/**
	 * The payload one legacy row becomes on the new schema.
	 *
	 * @param object              $objectService The OR ObjectService.
	 * @param array<string,mixed> $copy          target, row and origin.
	 *
	 * @return array<string,mixed> The coerced payload.
	 *
	 * @spec openspec/specs/commitment-in-plain-words/spec.md#requirement-existing-commitments-are-carried-across
	 */
	private function payloadFor(object $objectService, array $copy): array {
		return $this->coerceToTarget(
			objectService: $objectService,
			properties: $this->declaredProperties(slug: $copy['target']),
			alreadyResolved: array_column(self::REFERENCES, 'target'),
			payload: $this->mapRow(
				objectService: $objectService,
				row: $copy['row'],
				origin: $copy['origin'],
				copiedIds: $this->copiedIds
			),
		);

	}//end payloadFor()

	/**
	 * Records already copied, keyed by the source they came from.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $schema        The target schema.
	 *
	 * @return array<string,bool> Keyed by source identifier.
	 *
	 * @spec openspec/specs/commitment-in-plain-words/spec.md#requirement-existing-commitments-are-carried-across
	 */
	private function originIndex(object $objectService, string $schema): array {
		$index = [];

		foreach ($this->readRows(objectService: $objectService, schema: $schema, limit: 10000) as $row) {
			$origin = trim((string)($row[self::ORIGIN_KEY] ?? ''));
			if ($origin !== '') {
				$index[$origin] = true;
			}
		}

		return $index;

	}//end originIndex()

	/**
	 * Copy one row across, resolving and retargeting its references.
	 *
	 * @param object               $objectService The OR ObjectService.
	 * @param array<string,mixed>  $row           The legacy row.
	 * @param string               $origin        The source identifier.
	 * @param array<string,string> $copiedIds     Source identifier to new identifier.
	 *
	 * @return array<string,mixed> The payload.
	 *
	 * @spec openspec/specs/commitment-in-plain-words/spec.md#requirement-existing-commitments-are-carried-across
	 */
	private function mapRow(object $objectService, array $row, string $origin, array $copiedIds): array {
		$payload = [];

		foreach ($row as $key => $value) {
			if ($this->isSkipped(key: $key, value: $value) === true) {
				continue;
			}

			if (isset(self::REFERENCES[$key]) === true && is_string($value) === true) {
				$reference = self::REFERENCES[$key];
				$payload[$reference['target']] = $this->retarget(
					objectService: $objectService,
					schema: $reference['schema'],
					value: $value,
					copiedIds: $copiedIds
				);
				continue;
			}

			$payload[$key] = $value;
		}

		$payload[self::ORIGIN_KEY] = $origin;

		return $payload;

	}//end mapRow()

	/**
	 * Whether one source property is left out of the copy: system keys and empty values.
	 *
	 * @param string $key   The source property name.
	 * @param mixed  $value The value as the source holds it.
	 *
	 * @return bool True when the property is not copied.
	 */
	private function isSkipped(string $key, mixed $value): bool {
		return in_array($key, ['id', 'uuid', '@self'], true) === true
			|| $value === null
			|| $value === '';

	}//end isSkipped()

	/**
	 * The identifier a copied row should point at.
	 *
	 * 🔴 A REFERENCE TO A RETIRED ROW MUST FOLLOW IT. A step copied across still
	 * held its old cycle's identifier, so it would have pointed at the RETIRED
	 * record while living on the new schema: readable, plausible, and joined to
	 * the wrong side of the migration. Where the target was copied in this run,
	 * the reference follows it; otherwise it is resolved as an ordinary slug.
	 *
	 * @param object               $objectService The OR ObjectService.
	 * @param string               $schema        The legacy schema the value points at.
	 * @param string               $value         The reference as the source holds it.
	 * @param array<string,string> $copiedIds     Source identifier to new identifier.
	 *
	 * @return string The identifier to write.
	 *
	 * @spec openspec/specs/planning-cycle-in-plain-words/spec.md#requirement-existing-cycles-are-carried-across
	 */
	private function retarget(object $objectService, string $schema, string $value, array $copiedIds): string {
		$resolved = $this->resolveReference(
			objectService: $objectService,
			schema: $schema,
			reference: $value
		);

		return (string)($copiedIds[$resolved] ?? ($copiedIds[$value] ?? $resolved));

	}//end retarget()
}//end trait
