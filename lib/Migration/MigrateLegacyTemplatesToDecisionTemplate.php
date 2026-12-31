<?php

/**
 * Decidiq Migrate Legacy Templates To DecisionTemplate Repair Step
 *
 * One-shot, idempotent, resume-safe repair migration for the
 * unified-decision-templates schema-declaration change (ADR-032 chain link 1
 * of 3). Reads every live `process-template` and `vve-decision-template`
 * object and creates the equivalent `decision-template` object, tagged with
 * a `migratedFrom` provenance marker. Never deletes or edits a source
 * object — OpenRegister seed import is create-only, so an already-created
 * `process-template`/`vve-decision-template` object would otherwise be
 * stranded under a schema no consumer reads once the new fragment's built-in
 * `decision-template` seeds land (design.md Decision 4).
 *
 * Idempotent: re-running the step is a no-op for objects it already
 * migrated, matched by `migratedFrom.sourceSchema`/`migratedFrom.sourceUuid`
 * (migration.md step 2). Resume-safe: a partial run leaves some objects
 * migrated and some not; the next run picks up exactly where it left off.
 *
 * Graceful no-op: instances that never instantiated the legacy schemas (or
 * that have no OpenRegister available) have nothing to migrate; findAll()
 * throwing or returning empty exits cleanly with no error.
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
 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/tasks.md#task-1
 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/migration.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Migration;

use OCA\Decidiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Repair step migrating legacy ProcessTemplate/VveDecisionTemplate objects
 * onto the unified DecisionTemplate schema (non-destructive; sources are
 * never modified or deleted).
 *
 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/tasks.md#task-1
 *
 * @psalm-api Reached through IRepairStep, so psalm sees no caller of its public methods.
 */
class MigrateLegacyTemplatesToDecisionTemplate implements IRepairStep {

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
	 * The unified target schema slug.
	 *
	 * @var string
	 */
	private const TARGET_SCHEMA = 'decision-template';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Detects OpenRegister availability.
	 * @param ContainerInterface $container DI container (lazy-loads OR ObjectService).
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/tasks.md#task-1
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/tasks.md#task-1
	 */
	#[Override]
	public function getName(): string {
		return 'Migrate legacy Decidiq ProcessTemplate/VveDecisionTemplate objects to the unified DecisionTemplate schema';
	}//end getName()

	/**
	 * OpenRegister's ObjectService for the duration of one migration pass.
	 *
	 * A PROPERTY so the per-row units (readLegacy(), writeTemplate()) share it
	 * without passing it down every call.
	 *
	 * @var object|null
	 */
	private ?object $passObjectService = null;

	/**
	 * Maps legacy rows to decision-template payloads for the running pass.
	 *
	 * @var LegacyTemplatePayloadMapper|null
	 */
	private ?LegacyTemplatePayloadMapper $payloadMapper = null;

	/**
	 * Progress reporting for the running pass.
	 *
	 * @var IOutput|null
	 */
	private ?IOutput $migrationOutput = null;

	/**
	 * Idempotency index of the running pass, keyed '<sourceSchema>|<sourceUuid>'.
	 *
	 * @var array<string,bool>
	 */
	private array $alreadyMigrated = [];

	/**
	 * Lower-cased names of the decision-templates that exist; a row created in this pass joins it.
	 *
	 * @var array<string,bool>
	 */
	private array $existingNames = [];

	/**
	 * Objects migrated in the running pass.
	 *
	 * @var integer
	 */
	private int $migrated = 0;

	/**
	 * Objects skipped in the running pass.
	 *
	 * @var integer
	 */
	private int $skipped = 0;

	/**
	 * Run the migration.
	 *
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/migration.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		if ($this->settingsService->isOpenRegisterAvailable() === false) {
			$output->warning('OpenRegister not available — skipping DecisionTemplate migration.');
			return;
		}

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (Throwable $e) {
			$output->warning('Could not resolve OpenRegister ObjectService — skipping DecisionTemplate migration.');
			$this->logger->warning(
				'Decidiq: DecisionTemplate migration could not resolve ObjectService',
				['error' => $e->getMessage()]
			);
			return;
		}

		// RUN AS SYSTEM. A migration executes during `occ upgrade`, where there
		// is no session — so OpenRegister sees the actor as 'Anonymous' and
		// refuses `create` on DecisionTemplate. Measured on a live upgrade before
		// this line existed: all 14 legacy templates failed with "User
		// 'Anonymous' does not have permission to 'create' objects in schema
		// 'DecisionTemplate'", and the step reported them one by one as
		// `$output->warning()` — which does not fail the upgrade. So the upgrade
		// said "Update successful", the summary said "0 migrated, 14 skipped",
		// and nothing anyone reads said the migration had not happened.
		$objectService->runAsSystem(
			function () use ($objectService, $output): void {
				$this->migrateAll(objectService: $objectService, output: $output);
			}
		);

	}//end run()

	/**
	 * Migrate both legacy template schemas.
	 *
	 * Split out of run() so the whole traversal sits inside ONE runAsSystem()
	 * scope: a per-save wrapper would re-enter for every object and leave the
	 * index build outside it.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/tasks.md
	 */
	private function migrateAll(object $objectService, IOutput $output): void {
		$this->passObjectService = $objectService;
		$this->payloadMapper = new LegacyTemplatePayloadMapper(objectService: $objectService, logger: $this->logger);
		$this->migrationOutput = $output;
		$this->migrated = 0;
		$this->skipped = 0;
		$this->alreadyMigrated = $this->buildMigratedIndex(objectService: $objectService);
		$this->existingNames = $this->buildExistingNameIndex(objectService: $objectService);

		$this->migrateSchema(sourceSchema: self::SOURCE_PROCESS_TEMPLATE);
		$this->migrateSchema(sourceSchema: self::SOURCE_VVE_DECISION_TEMPLATE);

		$output->info(
			'Decidiq DecisionTemplate migration complete: ' . $this->migrated . ' migrated, ' . $this->skipped . ' skipped.'
		);

	}//end migrateAll()

	/**
	 * Read every existing `decision-template` object and build a lookup of
	 * already-migrated source objects (migration.md step 2, idempotency).
	 *
	 * @param object $objectService The OR ObjectService.
	 *
	 * @return array<string,bool> Keys of the form '<sourceSchema>|<sourceUuid>'.
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/tasks.md#task-1
	 */
	private function buildMigratedIndex(object $objectService): array {
		$index = [];

		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema(self::TARGET_SCHEMA);
			$existing = $objectService->findAll(['limit' => 1000]);
		} catch (Throwable $e) {
			// The decision-template schema/seeds have not been imported yet —
			// nothing has been migrated. InitializeSettings runs before this
			// step (info.xml ordering), so this is an unexpected but
			// non-fatal state; the loop below simply migrates everything.
			$this->logger->info(
				'Decidiq: DecisionTemplate migration found no existing decision-template objects yet',
				['error' => $e->getMessage()]
			);
			return $index;
		}

		foreach ($existing as $entity) {
			$key = $this->migratedKey(entity: $entity);
			if ($key !== null) {
				$index[$key] = true;
			}
		}//end foreach

		return $index;
	}//end buildMigratedIndex()

	/**
	 * The index key of the legacy record a decision template was migrated from.
	 *
	 * @param mixed $entity A stored decision template.
	 *
	 * @return string|null The `sourceSchema|sourceUuid` key, or null when the template is no migration.
	 */
	private function migratedKey(mixed $entity): ?string {
		$object = $this->toArray(entity: $entity);
		if ($object === null || is_array(($object['migratedFrom'] ?? null)) === false) {
			return null;
		}

		$sourceSchema = (string)($object['migratedFrom']['sourceSchema'] ?? '');
		$sourceUuid   = (string)($object['migratedFrom']['sourceUuid'] ?? '');
		if ($sourceSchema === '' || $sourceUuid === '') {
			return null;
		}

		return $sourceSchema . '|' . $sourceUuid;
	}//end migratedKey()

	/**
	 * Whether this legacy row is already represented in `decision-template`.
	 *
	 * TWO WAYS IT CAN BE, and both matter:
	 *
	 *  - it was migrated on an earlier run, matched on `migratedFrom.sourceUuid`;
	 *  - a SEED already carries it, matched on name — see
	 *    buildExistingNameIndex() for why that is the honest key.
	 *
	 * Reads the two indexes migrateAll() built for this pass.
	 *
	 * @param string              $sourceSchema The legacy schema slug.
	 * @param array<string,mixed> $source       The legacy row.
	 *
	 * @return boolean True when it must be skipped.
	 */
	private function alreadyPresent(string $sourceSchema, array $source): bool {
		$uuid = $this->uuidOf(source: $source);
		if (($this->alreadyMigrated[$sourceSchema . '|' . $uuid] ?? false) === true) {
			return true;
		}

		$sourceName = $this->nameOf(source: $source);
		if ($sourceName !== '' && ($this->existingNames[$sourceName] ?? false) === true) {
			$this->logger->info(
				'Decidiq: skipping legacy template already present by name',
				['sourceSchema' => $sourceSchema, 'sourceUuid' => $uuid, 'name' => $sourceName]
			);

			return true;
		}

		return false;

	}//end alreadyPresent()

	/**
	 * The names of the decision-templates that already exist.
	 *
	 * 🔴 WITHOUT THIS, EVERY BUILT-IN TEMPLATE EXISTS TWICE.
	 *
	 * Two things produce the same logical template and neither knew about the
	 * other. `68-unified-decision-templates.json` SEEDS the thirteen built-ins,
	 * describing them in its own words as "5 ported 1:1 from ProcessTemplate, 2
	 * ported 1:1 from the urgency-enabled custom templates, and 6 ported from
	 * VveDecisionTemplate". This migration then reads those same legacy rows,
	 * which supersession deliberately KEPT, and creates a decision-template for
	 * each one.
	 *
	 * The existing idempotency index keys on `migratedFrom.sourceUuid`, so
	 * re-running the migration is safe — but a seeded row carries no
	 * `migratedFrom` at all, so it never matched, and the migration duplicated
	 * every one of them on first run.
	 *
	 * Measured on a live instance 2026-08-31, once the unified schema finally got
	 * a settings page to be seen through: 28 objects, of which 13 were
	 * duplicates — each built-in present once WITH its seeded slug and once with
	 * no slug at all. Nobody had noticed, because until that page existed the
	 * schema had no surface.
	 *
	 * Matching on NAME is the honest key here: the seeds are ports of these very
	 * rows, and a seeded object's `slug` is an import-time identifier that
	 * OpenRegister does not expose as a queryable property (the same trap
	 * `bodyUuidForSlug()` below documents), so the slug cannot be matched on.
	 *
	 * @param object $objectService The OR ObjectService.
	 *
	 * @return array<string,bool> Lower-cased template names that already exist.
	 */
	private function buildExistingNameIndex(object $objectService): array {
		$names = [];

		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema(self::TARGET_SCHEMA);
			$existing = $objectService->findAll(['limit' => 1000]);
		} catch (Throwable $e) {
			$this->logger->info(
				'Decidiq: DecisionTemplate migration could not read existing templates for name matching',
				['error' => $e->getMessage()]
			);
			return $names;
		}

		foreach ($existing as $entity) {
			$object = $this->toArray(entity: $entity);
			if ($object === null) {
				continue;
			}

			$name = trim((string)($object['name'] ?? ''));
			if ($name !== '') {
				$names[mb_strtolower($name)] = true;
			}
		}

		return $names;
	}//end buildExistingNameIndex()

	/**
	 * Migrate every live object of one legacy schema into `decision-template`.
	 *
	 * @param string $sourceSchema The legacy schema slug being read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/migration.md
	 */
	private function migrateSchema(string $sourceSchema): void {
		foreach ($this->readLegacy(sourceSchema: $sourceSchema) as $entity) {
			$this->migrateOne(entity: $entity, sourceSchema: $sourceSchema);
		}

	}//end migrateSchema()

	/**
	 * Every live object of one legacy schema; none when the schema cannot be read.
	 *
	 * @param string $sourceSchema The legacy schema slug.
	 *
	 * @return iterable<mixed> The legacy objects.
	 */
	private function readLegacy(string $sourceSchema): iterable {
		$objectService = $this->passObjectService;
		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema($sourceSchema);
			return $objectService->findAll(['limit' => 1000]);
		} catch (Throwable $e) {
			$this->migrationOutput->info('No legacy ' . $sourceSchema . ' objects found — nothing to migrate.');
			$this->logger->info(
				'Decidiq: DecisionTemplate migration found no legacy ' . $sourceSchema . ' schema/objects',
				['error' => $e->getMessage()]
			);
			return [];
		}

	}//end readLegacy()

	/**
	 * Migrate one legacy object, or count it skipped when it is unusable or already present.
	 *
	 * @param mixed  $entity       The legacy object as OpenRegister returned it.
	 * @param string $sourceSchema The legacy schema slug.
	 *
	 * @return void
	 */
	private function migrateOne(mixed $entity, string $sourceSchema): void {
		$source = $this->toArray(entity: $entity);
		if ($source === null
			|| $this->uuidOf(source: $source) === ''
			|| $this->alreadyPresent(sourceSchema: $sourceSchema, source: $source) === true
		) {
			$this->skipped++;
			return;
		}

		$this->saveMigrated(sourceSchema: $sourceSchema, source: $source);

	}//end migrateOne()

	/**
	 * Create the decision-template for one legacy row; a failed save is counted and reported.
	 *
	 * @param string              $sourceSchema The legacy schema slug.
	 * @param array<string,mixed> $source       The legacy row.
	 *
	 * @return void
	 */
	private function saveMigrated(string $sourceSchema, array $source): void {
		try {
			$this->writeTemplate(payload: $this->payloadMapper->map(sourceSchema: $sourceSchema, source: $source));
		} catch (Throwable $e) {
			$this->recordFailure(
				failed: ['sourceSchema' => $sourceSchema, 'sourceUuid' => $this->uuidOf(source: $source)],
				error: $e
			);
			return;
		}

		$this->recordMigrated(sourceSchema: $sourceSchema, source: $source);

	}//end saveMigrated()

	/**
	 * Save one decision-template payload.
	 *
	 * @param array<string,mixed> $payload The decision-template payload.
	 *
	 * @return void
	 */
	private function writeTemplate(array $payload): void {
		$objectService = $this->passObjectService;
		$objectService->setRegister(self::REGISTER);
		$objectService->setSchema(self::TARGET_SCHEMA);
		$objectService->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::TARGET_SCHEMA))
		);

	}//end writeTemplate()

	/**
	 * Count a migrated row and remember its name.
	 *
	 * The name is recorded so a SECOND legacy row of the same name (a
	 * process-template and a vve-decision-template can share one) does not
	 * create a third copy in this same pass.
	 *
	 * @param string              $sourceSchema The legacy schema slug.
	 * @param array<string,mixed> $source       The legacy row.
	 *
	 * @return void
	 */
	private function recordMigrated(string $sourceSchema, array $source): void {
		$this->migrated++;
		$sourceName = $this->nameOf(source: $source);
		if ($sourceName !== '') {
			$this->existingNames[$sourceName] = true;
		}

		$this->logger->info(
			'Decidiq: migrated ' . $sourceSchema . ' to decision-template',
			['sourceUuid' => $this->uuidOf(source: $source)]
		);

	}//end recordMigrated()

	/**
	 * Count a row whose save failed and report it.
	 *
	 * @param array{sourceSchema: string, sourceUuid: string} $failed The legacy schema and row uuid.
	 * @param Throwable                                       $error  Why the save failed.
	 *
	 * @return void
	 */
	private function recordFailure(array $failed, Throwable $error): void {
		$this->skipped++;
		$this->migrationOutput->warning(
			'Failed to migrate ' . $failed['sourceSchema'] . ' ' . $failed['sourceUuid'] . ': ' . $error->getMessage()
		);
		$this->logger->warning(
			'Decidiq: DecisionTemplate migration failed for one object',
			array_merge($failed, ['error' => $error->getMessage()])
		);

	}//end recordFailure()

	/**
	 * A legacy row's uuid, or '' when it carries none.
	 *
	 * @param array<string,mixed> $source The legacy row.
	 *
	 * @return string The uuid.
	 */
	private function uuidOf(array $source): string {
		return (string)($source['id'] ?? $source['uuid'] ?? '');

	}//end uuidOf()

	/**
	 * A legacy row's name, trimmed and lower-cased for matching.
	 *
	 * @param array<string,mixed> $source The legacy row.
	 *
	 * @return string The match key, '' when it has no name.
	 */
	private function nameOf(array $source): string {
		return mb_strtolower(trim((string)($source['name'] ?? '')));

	}//end nameOf()

	/**
	 * Normalise an OR find/findAll result into a plain array.
	 *
	 * @param mixed $entity An ObjectEntity, array, or null.
	 *
	 * @return array<string,mixed>|null The object array, or null when unusable.
	 *
	 * @spec openspec/changes/archive/2026-08-19-unified-decision-templates/tasks.md#task-1
	 */
	private function toArray(mixed $entity): ?array {
		return (new MigratedObjectNormaliser())->toArray(entity: $entity);
	}//end toArray()
}//end class
