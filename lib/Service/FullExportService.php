<?php

/**
 * Decidiq FullExportService
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\FullExportServiceInterface;
use OCA\Decidiq\Service\Settings\RegisterFragmentMerger;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IAppData;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\ITempManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Builds one ZIP with every decidiq record, one JSON file per schema, the
 * files of every meeting, agenda item and decision, and a manifest.json that
 * names the schemas, their counts and their relations.
 *
 * Records are read in system context: the export is the organisation's, taken
 * by an administrator, and must not depend on what that account may read.
 * Only the newest export is kept.
 *
 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
 *
 * @psalm-api Reached through FullExportServiceInterface, so psalm sees no caller of its public methods.
 */
class FullExportService implements FullExportServiceInterface {
	/**
	 * The app data folder the exports live in.
	 */
	public const FOLDER = 'exports';

	/**
	 * The name every export file matches.
	 */
	public const NAME_PATTERN = '/^decidiq-export-\d{8}-\d{6}\.zip$/';

	/**
	 * The schemas whose objects carry files worth exporting.
	 */
	private const FILE_SCHEMAS = ['meeting', 'agenda-item', 'decision'];

	/**
	 * Objects read per page.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * JSON flags for the files in the archive.
	 */
	private const JSON_FLAGS = (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

	/**
	 * The app data folder holding the exports.
	 *
	 * @var FullExportStore
	 */
	private readonly FullExportStore $store;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 * @param ContainerInterface     $container     DI container (OpenRegister FileService, lazily).
	 * @param IAppData               $appData       The app's data folder.
	 * @param ITempManager           $tempManager   Temporary files.
	 * @param ITimeFactory           $timeFactory   Clock.
	 * @param LoggerInterface        $logger        Logger.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ContainerInterface $container,
		IAppData $appData,
		private readonly ITempManager $tempManager,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
	) {
		$this->store = new FullExportStore(appData: $appData);
	}//end __construct()

	/**
	 * Build the export and keep it as the only one in app data.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 *
	 * @throws RuntimeException When the archive cannot be written.
	 *
	 * @return string The export's file name.
	 */
	#[Override]
	public function build(): string {
		$now  = $this->timeFactory->getDateTime();
		$name = 'decidiq-export-' . $now->format('Ymd-His') . '.zip';
		$path = (string)$this->tempManager->getTemporaryFile('.zip');
		$run  = new FullExportRun(zip: $this->openArchive(path: $path), exportedAt: $now->format(DATE_ATOM));
		foreach ((new RegisterFragmentMerger())->shippedDescriptor()['components']['schemas'] as $schema) {
			$this->exportSchema(run: $run, schema: $schema);
		}

		$run->zip->addFromString('manifest.json', (string)json_encode($run->manifest, self::JSON_FLAGS));
		if ($run->zip->close() === false) {
			throw new RuntimeException('The export archive could not be written.');
		}

		$this->store->keepOnly(name: $name, path: $path);
		return $name;
	}//end build()

	/**
	 * Open a new archive at the temporary path.
	 *
	 * @param string $path The temporary file, '' when none could be made.
	 *
	 * @throws RuntimeException When the archive cannot be created.
	 *
	 * @return ZipArchive The open archive.
	 */
	private function openArchive(string $path): ZipArchive {
		$zip = new ZipArchive();
		if ($path === '' || $zip->open($path, (ZipArchive::CREATE | ZipArchive::OVERWRITE)) !== true) {
			throw new RuntimeException('The export archive could not be created.');
		}

		return $zip;
	}//end openArchive()

	/**
	 * Write one schema's records (and, for the file schemas, their files) and
	 * describe it in the manifest; a schema that cannot be read is skipped
	 * with its reason.
	 *
	 * @param FullExportRun        $run    The export being written.
	 * @param array<string, mixed> $schema The shipped schema.
	 *
	 * @return void
	 */
	private function exportSchema(FullExportRun $run, array $schema): void {
		$slug = (string)($schema['slug'] ?? '');
		if ($slug === '') {
			return;
		}

		try {
			$objects = $this->readAll(slug: $slug);
		} catch (Throwable $e) {
			$run->manifest['skipped'][] = ['schema' => $slug, 'reason' => $e->getMessage()];
			return;
		}

		$run->zip->addFromString($slug . '.json', (string)json_encode($objects, self::JSON_FLAGS));
		$run->manifest['schemas'][] = $this->schemaEntry(schema: $schema, count: count($objects));
		if (in_array($slug, self::FILE_SCHEMAS, true) === true) {
			$this->addFiles(zip: $run->zip, slug: $slug, objects: $objects, manifest: $run->manifest);
		}
	}//end exportSchema()

	/**
	 * The manifest entry of one exported schema.
	 *
	 * @param array<string, mixed> $schema The shipped schema.
	 * @param int                  $count  How many records were exported.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function schemaEntry(array $schema, int $count): array {
		$slug = (string)$schema['slug'];
		return [
			'slug' => $slug,
			'title' => (string)($schema['title'] ?? $slug),
			'version' => (string)($schema['version'] ?? ''),
			'file' => $slug . '.json',
			'count' => $count,
			'relations' => $this->relationsOf(schema: $schema),
		];
	}//end schemaEntry()

	/**
	 * The newest export, or null when there is none.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 *
	 * @return array{name:string,size:int,createdAt:string}|null
	 */
	#[Override]
	public function latest(): ?array {
		return $this->store->latest();
	}//end latest()

	/**
	 * Open an export by name.
	 *
	 * @param string $name The export's file name.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 *
	 * @return ISimpleFile
	 */
	#[Override]
	public function open(string $name): ISimpleFile {
		return $this->store->open($name);
	}//end open()

	/**
	 * Every object of one schema, page by page, in system context.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 *
	 * @return list<array<string,mixed>>
	 */
	private function readAll(string $slug): array {
		$objects = [];
		$offset  = 0;
		do {
			$rows    = $this->readPage(slug: $slug, offset: $offset);
			$objects = array_merge($objects, $this->pageData(rows: $rows));
			$offset += self::PAGE_SIZE;
			$full    = count($rows) === self::PAGE_SIZE;
		} while ($full === true);

		return $objects;
	}//end readAll()

	/**
	 * The rows of one page as arrays, leaving out what is neither an array nor serialisable.
	 *
	 * @param array<mixed> $rows The page's rows.
	 *
	 * @return list<array<string,mixed>> The data.
	 */
	private function pageData(array $rows): array {
		$data = [];
		foreach ($rows as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$data[] = $row;
			}
		}

		return $data;
	}//end pageData()

	/**
	 * One page of a schema's objects, in system context.
	 *
	 * @param string $slug   The schema slug.
	 * @param int    $offset The page's first row.
	 *
	 * @return array<mixed> The rows OpenRegister returned.
	 */
	private function readPage(string $slug, int $offset): array {
		$page = $this->objectService->findAll(
			config: [
				'filters' => ['register' => 'decidiq', 'schema' => $slug],
				'limit' => self::PAGE_SIZE,
				'offset' => $offset,
			],
			_rbac: false,
			_multitenancy: false
		);

		return (array)($page['results'] ?? $page);
	}//end readPage()

	/**
	 * The properties of a schema that point at another object.
	 *
	 * @param array<string,mixed> $schema The schema definition.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 *
	 * @return array<string,string> Property name => target schema ("object" when not named).
	 */
	private function relationsOf(array $schema): array {
		$relations = [];
		foreach ((array)($schema['properties'] ?? []) as $property => $definition) {
			if (is_array($definition) === false) {
				continue;
			}

			$target = $this->relationTarget(definition: $definition);
			if ($target !== null) {
				$relations[(string)$property] = $target;
			}
		}

		return $relations;
	}//end relationsOf()

	/**
	 * The schema a property definition points at: its basename, 'object' for a bare uuid, null for neither.
	 *
	 * @param array<string,mixed> $definition The property definition.
	 *
	 * @return string|null
	 */
	private function relationTarget(array $definition): ?string {
		$target = ($definition['$ref'] ?? ($definition['items']['$ref'] ?? null));
		$format = ($definition['format'] ?? ($definition['items']['format'] ?? null));
		if (is_string($target) === true && $target !== '') {
			return basename($target);
		}

		if ($format === 'uuid') {
			return 'object';
		}

		return null;
	}//end relationTarget()

	/**
	 * Add the files of each object to the archive under files/<schema>/<id>/.
	 *
	 * @param ZipArchive                $zip      The archive.
	 * @param string                    $slug     The schema slug.
	 * @param list<array<string,mixed>> $objects  The schema's objects.
	 * @param array<string,mixed>       $manifest The manifest, counts updated in place.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 *
	 * @return void
	 */
	private function addFiles(ZipArchive $zip, string $slug, array $objects, array &$manifest): void {
		try {
			$fileService = $this->container->get('OCA\OpenRegister\Service\FileService');
		} catch (Throwable $e) {
			$manifest['missingFiles'][] = ['schema' => $slug, 'reason' => 'OpenRegister FileService unavailable'];
			return;
		}

		foreach ($objects as $object) {
			$objectId = (string)($object['id'] ?? ($object['@self']['id'] ?? ''));
			if ($objectId === '') {
				continue;
			}

			$this->addObjectFiles(
				bundle: ['zip' => $zip, 'fileService' => $fileService, 'slug' => $slug, 'objectId' => $objectId],
				manifest: $manifest
			);
		}
	}//end addFiles()

	/**
	 * Add the files of one object to the archive; a failure is logged and listed as missing.
	 *
	 * @param array<string,mixed> $bundle   The `zip` (ZipArchive), OpenRegister's `fileService`, the schema `slug` and the `objectId`.
	 * @param array<string,mixed> $manifest The manifest, counts updated in place.
	 *
	 * @return void
	 */
	private function addObjectFiles(array $bundle, array &$manifest): void {
		['zip' => $zip, 'fileService' => $fileService, 'slug' => $slug, 'objectId' => $objectId] = $bundle;
		try {
			foreach ((array)$fileService->getFiles($objectId) as $node) {
				$entry = 'files/' . $slug . '/' . $objectId . '/' . basename((string)$node->getName());
				$zip->addFromString($entry, (string)$node->getContent());
				$manifest['files']++;
			}
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq export: files of an object could not be read', ['object' => $objectId, 'exception' => $e->getMessage()]);
			$manifest['missingFiles'][] = ['schema' => $slug, 'object' => $objectId, 'reason' => $e->getMessage()];
		}
	}//end addObjectFiles()
}//end class
