<?php
/**
 * Decidiq MigrateQuestionsToAgendaItems.
 *
 * One-shot, idempotent, resume-safe repair migration for the
 * questions-as-agenda-items change: copies every `mondelinge-vraag` and
 * `interpellatieverzoek` row onto the generic `agenda-item`, carrying its
 * distinctive fields in `typeFields` and its kind in a per-body
 * `agenda-item-type` row.
 *
 * 🔴 PURELY ADDITIVE. The source rows are never edited and never deleted, and
 * both schemas keep their definitions (`active:false`, `hardDelete:false`), so
 * a rollback still finds its data. This mirrors the supersession
 * generic-body-configuration used for VveConfiguration.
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

use OCA\Decidiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Migration\IOutput;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies oral questions and interpellation requests onto generic agenda items.
 *
 * @spec openspec/specs/questions-as-agenda-items/spec.md
 */
class MigrateQuestionsToAgendaItems extends SystemRepairStep {
	use ReadsLegacyRows;

	/**
	 * The decidiq register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'decidiq';

	/**
	 * The generic target schema slug.
	 *
	 * @var string
	 */
	private const TARGET_SCHEMA = 'agenda-item';

	/**
	 * The schema holding the configurable kinds.
	 *
	 * @var string
	 */
	private const TYPE_SCHEMA = 'agenda-item-type';

	/**
	 * The key under `typeFields` recording which source row an item came from.
	 *
	 * 🔑 THIS IS THE IDEMPOTENCY KEY, so it is written on every migrated item
	 * and never on anything else.
	 *
	 * @var string
	 */
	private const ORIGIN_KEY = 'migratedFromObject';

	/**
	 * How the two legacy schemas map onto the generic one.
	 *
	 * `meetingField` differs because the two schemas disagreed about what a
	 * meeting reference is called; `typeName` is the DEFAULT name of the kind
	 * created when a body has none, and is deliberately English because it is a
	 * fallback, not a translation. An organisation renames it, or seeds its own.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const SOURCES = [
		'mondelinge-vraag' => [
			'meetingField' => 'targetMeeting',
			'typeName' => 'Oral question',
			'orderField' => 'sortOrder',
			'carry' => [
				'questionNumber',
				'submitter',
				'politicalGroup',
				'portfolioHolder',
				'lifecycle',
				'rejectionReason',
				'answerSummary',
				'answeredBy',
				'followUpCommitment',
				'followUpWrittenQuestion',
				'sourceWrittenQuestion',
				'questionHourAgendaItem',
			],
		],
		'interpellatieverzoek' => [
			'meetingField' => 'behandeldIn',
			'typeName' => 'Interpellation request',
			'orderField' => null,
			'carry' => [
				'requestNumber',
				'requester',
				'politicalGroup',
				'questions',
				'portfolioHolder',
				'lifecycle',
				'steunbetuigingen',
				'councilResolutionDate',
				'rejectionReason',
				'agendaItem',
				'handlingMinutes',
			],
		],
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface        $settingsService Reports whether OpenRegister is usable.
	 * @param ContainerInterface     $container       Resolves OpenRegister's ObjectService.
	 * @param LoggerInterface        $logger          Records what was migrated.
	 * @param AgendaItemTypeResolver $types           Resolves the configurable kind each row becomes.
	 *
	 * @return void
	 */
	public function __construct(
		SettingsServiceInterface $settingsService,
		ContainerInterface $container,
		LoggerInterface $logger,
		private readonly AgendaItemTypeResolver $types,
	) {
		parent::__construct(settingsService: $settingsService, container: $container, logger: $logger);
	}//end __construct()

	/**
	 * Repair-step label.
	 *
	 * @return string The label.
	 *
	 * @spec exclude Trivial repair-step label accessor.
	 */
	#[Override]
	public function getName(): string {
		return 'Copy Decidiq oral questions and interpellations onto agenda items';

	}//end getName()

	/**
	 * Copy every legacy question, inside the caller's system scope.
	 *
	 * @param object  $objectService The OR ObjectService.
	 * @param IOutput $output        Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/questions-as-agenda-items/spec.md#requirement-existing-questions-are-carried-across
	 */
	#[Override]
	protected function migrateAll(object $objectService, IOutput $output): void {
		$migrated = 0;
		$skipped  = 0;

		try {
			$alreadyMigrated = $this->migratedOriginIndex(objectService: $objectService);
		} catch (Throwable $e) {
			$output->warning('Question migration could not read its inputs: ' . $e->getMessage());
			return;
		}

		foreach (self::SOURCES as $sourceSchema => $mapping) {
			$counts    = $this->migrateSchema(
				objectService: $objectService,
				legacy: ['schema' => $sourceSchema, 'mapping' => $mapping],
				alreadyMigrated: $alreadyMigrated,
				output: $output
			);
			$migrated += $counts['migrated'];
			$skipped  += $counts['skipped'];
		}

		$this->applyConfigurations(objectService: $objectService, output: $output);

		$output->info(
			'Decidiq question migration complete: ' . $migrated . ' migrated, ' . $skipped . ' skipped.'
		);

	}//end migrateAll()

	/**
	 * Copy every row of one legacy schema that is not copied yet.
	 *
	 * @param object               $objectService   The OR ObjectService.
	 * @param array<string, mixed> $legacy          The legacy source `schema` slug and its `mapping` onto agenda items.
	 * @param array<string, bool>  $alreadyMigrated Origin identifiers already copied; extended as rows are copied.
	 * @param IOutput              $output          Progress reporting.
	 *
	 * @return array{migrated: int, skipped: int} What was copied and what was left.
	 *
	 * @spec openspec/specs/questions-as-agenda-items/spec.md#requirement-existing-questions-are-carried-across
	 */
	private function migrateSchema(object $objectService, array $legacy, array &$alreadyMigrated, IOutput $output): array {
		['schema' => $schema, 'mapping' => $mapping] = $legacy;
		$counts = ['migrated' => 0, 'skipped' => 0];

		foreach ($this->readSources(objectService: $objectService, schema: $schema) as $index => $source) {
			$origin = trim((string)($source['id'] ?? $source['uuid'] ?? ''));

			// 🔴 AN UNIDENTIFIABLE SOURCE IS SKIPPED, NOT MIGRATED. Without a
			// stable origin there is no idempotency key, so a second run would
			// copy the row again.
			$skip   = ($origin === '' || isset($alreadyMigrated[$origin]) === true);
			$typeId = $this->typeIdFor(objectService: $objectService, source: $source, mapping: $mapping, skip: $skip);

			$row = ['source' => $source, 'mapping' => $mapping, 'typeId' => $typeId, 'origin' => $origin, 'index' => $index, 'schema' => $schema];
			if ($typeId === '' || $this->migrateRow(objectService: $objectService, row: $row, output: $output) === false) {
				$counts['skipped']++;
				continue;
			}

			$alreadyMigrated[$origin] = true;
			$counts['migrated']++;
		}//end foreach

		return $counts;
	}//end migrateSchema()

	/**
	 * The agenda-item kind a source row becomes, or '' when the row is to be skipped.
	 *
	 * @param object               $objectService The OR ObjectService.
	 * @param array<string, mixed> $source        The legacy row.
	 * @param array<string, mixed> $mapping       How the legacy schema maps onto agenda items.
	 * @param bool                 $skip          True when the row has no origin or is already copied.
	 *
	 * @return string The kind identifier, or '' to skip.
	 */
	private function typeIdFor(object $objectService, array $source, array $mapping, bool $skip): string {
		if ($skip === true) {
			return '';
		}

		return $this->types->resolve(
			objectService: $objectService,
			name: $mapping['typeName'],
			bodyReference: (string)($source['governanceBody'] ?? '')
		);
	}//end typeIdFor()

	/**
	 * Save one question as an agenda item; a failure is reported and counted
	 * as skipped by the caller.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $row           The source row and what was resolved for it: source, mapping, typeId, origin, index, schema.
	 * @param IOutput              $output        Repair-step output.
	 *
	 * @return bool True when the item was saved.
	 *
	 * @spec openspec/specs/questions-as-agenda-items/spec.md#requirement-existing-questions-are-carried-across
	 */
	private function migrateRow(object $objectService, array $row, IOutput $output): bool {
		$source  = $row['source'];
		$mapping = $row['mapping'];
		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema(self::TARGET_SCHEMA);
			$objectService->saveObject(
				object: $this->mapItem(
					row: $row,
					// Resolved HERE, where the service is in scope: the
					// target property validates as a uuid and a seeded
					// row holds a slug.
					meeting: $this->resolveReference(
						objectService: $objectService,
						schema: 'meeting',
						reference: (string)($source[$mapping['meetingField']] ?? '')
					)
				),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::TARGET_SCHEMA))
			);
		} catch (Throwable $e) {
			$output->warning('Failed to migrate a question: ' . $e->getMessage());
			$this->logger->warning(
				'Decidiq: agenda-item migration failed for one row',
				['error' => $e->getMessage(), 'source' => $row['schema'], 'origin' => $row['origin']]
			);
			return false;
		}//end try

		return true;
	}//end migrateRow()

	/**
	 * Source rows already copied, keyed by their origin identifier.
	 *
	 * @param object $objectService The OR ObjectService.
	 *
	 * @return array<string,bool> Keyed by source object identifier.
	 */
	private function migratedOriginIndex(object $objectService): array {
		$index = [];

		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema(self::TARGET_SCHEMA);
			$existing = $objectService->findAll(['limit' => 10000]);
		} catch (Throwable $e) {
			$this->logger->info('Decidiq: no agenda items yet', ['error' => $e->getMessage()]);
			return $index;
		}

		foreach ($existing as $entity) {
			$object = $this->toArray(entity: $entity);
			if ($object === null) {
				continue;
			}

			$fields = ($object['typeFields'] ?? null);
			if (is_array($fields) === false) {
				continue;
			}

			$origin = trim((string)($fields[self::ORIGIN_KEY] ?? ''));
			if ($origin !== '') {
				$index[$origin] = true;
			}
		}

		return $index;

	}//end migratedOriginIndex()

	/**
	 * Every row of one legacy schema, as arrays.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $schema        The legacy schema slug.
	 *
	 * @return array<int, array<string,mixed>> The source rows.
	 */
	private function readSources(object $objectService, string $schema): array {
		return $this->readRows(objectService: $objectService, schema: $schema, limit: 10000);

	}//end readSources()

	/**
	 * Map one legacy row onto a generic agenda item.
	 *
	 * `title` and `orderNumber` are required by the schema, so both always get a
	 * value: an untitled question keeps its number, and a row with no order takes
	 * its position in the traversal rather than failing the save.
	 *
	 * @param array<string,mixed> $row     The migration row: `source` (the legacy row), `mapping`, `typeId`, `origin` and `index`.
	 * @param string              $meeting The already-resolved meeting identifier, or ''.
	 *
	 * @return array<string,mixed> The generic payload.
	 */
	private function mapItem(array $row, string $meeting): array {
		$source        = $row['source'];
		$mapping       = $row['mapping'];
		$typeId        = $row['typeId'];
		$origin        = $row['origin'];
		$fallbackOrder = ($row['index'] + 1);

		$subject = trim((string)($source['subject'] ?? ''));
		if ($subject === '') {
			$subject = trim((string)($source['questionNumber'] ?? $source['requestNumber'] ?? ''));
		}

		// `title` is required by the schema, so a row that named neither a
		// subject nor a number still has to save rather than be dropped.
		if ($subject === '') {
			$subject = 'Untitled';
		}

		$payload = [
			'title' => $subject,
			// Every question is put to the body and discussed; the coarse enum
			// carries no more meaning than that, and the configurable type
			// carries the rest.
			'itemType' => 'discussion',
			'orderNumber' => $fallbackOrder,
			'type' => $typeId,
		];

		$orderField = ($mapping['orderField'] ?? null);
		if (is_string($orderField) === true && is_numeric($source[$orderField] ?? null) === true) {
			$payload['orderNumber'] = (int)$source[$orderField];
		}

		$rationale = trim((string)($source['rationale'] ?? ''));
		if ($rationale !== '') {
			$payload['description'] = $rationale;
		}

		if ($meeting !== '') {
			$payload['meeting'] = $meeting;
		}

		$payload['typeFields'] = $this->typeFieldsFor(
			source: $source,
			carry: (array)$mapping['carry'],
			origin: $origin
		);

		return $payload;

	}//end mapItem()

	/**
	 * The values a migrated item carries under `typeFields`.
	 *
	 * The origin marker goes in first and unconditionally: it is the migration's
	 * idempotency key, so an item that carried none would be copied again on the
	 * next run.
	 *
	 * @param array<string,mixed> $source The legacy row.
	 * @param array<int,string>   $carry  The keys this kind carries across.
	 * @param string              $origin The source object identifier.
	 *
	 * @return array<string,mixed> The type-specific values.
	 *
	 * @spec openspec/specs/questions-as-agenda-items/spec.md#requirement-existing-questions-are-carried-across
	 */
	private function typeFieldsFor(array $source, array $carry, string $origin): array {
		$fields = [self::ORIGIN_KEY => $origin];

		foreach ($carry as $key) {
			$value = ($source[$key] ?? null);
			// A NULL IS NOT AN ABSENT VALUE TO THE VALIDATOR, and an empty string
			// records nothing worth keeping.
			if ($value === null || $value === '' || $value === []) {
				continue;
			}

			$fields[$key] = $value;
		}

		return $fields;

	}//end typeFieldsFor()

	/**
	 * Fold every legacy question-hour configuration onto its body's types.
	 *
	 * The three facts the schema held were already declared on AgendaItemType,
	 * whose own property notes name this schema as their source. The submission
	 * window applies to both kinds; the support threshold only to the kind that
	 * needs support before it is admitted.
	 *
	 * @param object  $objectService The OR ObjectService.
	 * @param IOutput $output        Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/questions-as-agenda-items/spec.md#requirement-the-question-hour-configuration-moves-onto-the-type
	 */
	private function applyConfigurations(object $objectService, IOutput $output): void {
		$applied = 0;

		foreach ($this->readSources(objectService: $objectService, schema: 'vragenuur-configuratie') as $config) {
			$body = $this->resolveBody(
				objectService: $objectService,
				reference: (string)($config['governanceBody'] ?? '')
			);

			foreach (self::SOURCES as $mapping) {
				$isApplied = $this->applyToType(
					objectService: $objectService,
					output: $output,
					config: $config,
					target: ['body' => $body, 'typeName' => $mapping['typeName']]
				);
				if ($isApplied === true) {
					$applied++;
				}
			}
		}

		if ($applied > 0) {
			$output->info('Decidiq question-hour configuration applied to ' . $applied . ' agenda-item types.');
		}

	}//end applyConfigurations()

	/**
	 * Apply one configuration to the agenda-item type of one source, when that type exists and the patch is not empty.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param IOutput              $output        Migration output, for the warning on a failed save.
	 * @param array<string, mixed> $config        The question-hour configuration.
	 * @param array{body: string, typeName: string} $target The governance body and the name of the agenda-item type.
	 *
	 * @return bool Whether the type was patched.
	 */
	private function applyToType(object $objectService, IOutput $output, array $config, array $target): bool {
		$typeId = $this->types->find(
			objectService: $objectService,
			name: $target['typeName'],
			body: $target['body']
		);
		if ($typeId === '') {
			return false;
		}

		$patch = $this->configurationPatch(
			config: $config,
			withThreshold: ($target['typeName'] === self::SOURCES['interpellatieverzoek']['typeName'])
		);
		if ($patch === []) {
			return false;
		}

		return $this->saveTypePatch(
			objectService: $objectService,
			output: $output,
			typeId: $typeId,
			object: $patch + ['name' => $target['typeName']]
		);

	}//end applyToType()

	/**
	 * Save the configuration patch onto one agenda-item type; a failed save is a warning, not an error.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param IOutput              $output        Migration output, for the warning on a failed save.
	 * @param string               $typeId        The UUID of the agenda-item type.
	 * @param array<string, mixed> $object        The patch, with the type's name.
	 *
	 * @return bool Whether the save succeeded.
	 */
	private function saveTypePatch(object $objectService, IOutput $output, string $typeId, array $object): bool {
		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema(self::TYPE_SCHEMA);
			// 🔴 A PATCH IS STILL VALIDATED AS A WHOLE OBJECT.
			// `agenda-item-type` declares `name` required, and sending
			// the patch alone made OpenRegister refuse the update with
			// "The required property (name) is missing" — reported
			// through $output->warning(), which does not fail an
			// upgrade. The caller carries the name it looked the type
			// up by, so the payload changes only in completeness.
			$objectService->saveObject(
				object: $object,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: self::TYPE_SCHEMA),
					uuid: $typeId
				)
			);
		} catch (Throwable $e) {
			$output->warning('Failed to apply a question-hour configuration: ' . $e->getMessage());
			return false;
		}

		return true;

	}//end saveTypePatch()

	/**
	 * The type fields one legacy configuration contributes.
	 *
	 * @param array<string,mixed> $config        The legacy configuration row.
	 * @param bool                $withThreshold Whether this kind takes a support threshold.
	 *
	 * @return array<string,mixed> The patch, empty when the row said nothing.
	 */
	private function configurationPatch(array $config, bool $withThreshold): array {
		$patch = [];

		$window = ($config['submissionPeriodHours'] ?? null);
		if (is_numeric($window) === true) {
			$patch['submissionWindowHours'] = (int)$window;
		}

		if ($withThreshold === false) {
			return $patch;
		}

		$thresholdType = trim((string)($config['interpellationSupportThresholdType'] ?? ''));
		if ($thresholdType !== '') {
			$patch['supportThresholdType'] = $thresholdType;
		}

		$thresholdValue = ($config['interpellationSupportThresholdValue'] ?? null);
		if (is_numeric($thresholdValue) === true) {
			$patch['supportThresholdValue'] = (float)$thresholdValue;
		}

		return $patch;

	}//end configurationPatch()
}//end class
