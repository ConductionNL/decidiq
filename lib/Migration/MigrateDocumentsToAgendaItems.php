<?php
/**
 * Decidiq MigrateDocumentsToAgendaItems.
 *
 * One-shot, idempotent, resume-safe repair migration for the
 * documents-as-agenda-items change: copies `ingekomen-stuk`,
 * `raadsinformatiebrief` and `technische-vraag` rows onto the generic
 * `agenda-item`, each carrying its distinctive fields in `typeFields`.
 *
 * 🔴 LETTERS BEFORE QUESTIONS. A technical question's parent is a letter, so the
 * letters have to exist and be indexable before the questions that hang off them
 * are written.
 *
 * 🔴 PURELY ADDITIVE. Source rows are never edited or deleted, and every source
 * schema keeps its definition (`active:false`, `hardDelete:false`).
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
 * Copies routed documents onto generic agenda items.
 *
 * @spec openspec/specs/documents-as-agenda-items/spec.md
 */
class MigrateDocumentsToAgendaItems extends SystemRepairStep {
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
	private const TARGET = 'agenda-item';

	/**
	 * The key under `typeFields` recording which source row an item came from.
	 *
	 * @var string
	 */
	private const ORIGIN_KEY = 'migratedFromObject';

	/**
	 * The three sources, IN DEPENDENCY ORDER.
	 *
	 * 🔴 A TECHNICAL QUESTION'S PARENT IS A LETTER, so letters come before
	 * questions and the question's `rib` is retargeted at the letter's COPY.
	 * `parentField` names the property holding the parent, and `parentSchema` the
	 * schema it points at, so a seeded slug can be resolved before it is matched.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const SOURCES = [
		'ingekomen-stuk' => [
			'title' => 'title',
			'itemType' => 'informational',
			'typeName' => 'Incoming document',
			'bodyField' => 'directedTo',
			'parentField' => 'listAgendaItem',
			'parentSchema' => 'agenda-item',
			'carry' => [
				'sender',
				'senderType',
				'receivedAt',
				'category',
				'summary',
				'routingAdvice',
				'lifecycle',
				'targetAgendaItem',
			],
		],
		'raadsinformatiebrief' => [
			'title' => 'subject',
			'itemType' => 'informational',
			'typeName' => 'Information letter',
			'bodyField' => 'directedTo',
			'parentField' => 'agendaItem',
			'parentSchema' => 'agenda-item',
			'carry' => [
				'number',
				'portfolioHolder',
				'category',
				'sentAt',
				'letterDocument',
				'attachments',
				'settledCommitment',
				'relatedFile',
				'relatedDecision',
				'relatedMotion',
				'lifecycle',
				'publicationDate',
				'depublicationDate',
			],
		],
		'technische-vraag' => [
			'title' => 'question',
			'itemType' => 'discussion',
			'typeName' => 'Technical question',
			'bodyField' => null,
			'parentField' => 'rib',
			'parentSchema' => 'raadsinformatiebrief',
			'carry' => [
				'question',
				'setBy',
				'politicalGroup',
				'setOn',
				'answer',
				'answeredBy',
				'answeredOn',
				'lifecycle',
				'publicationDate',
				'depublicationDate',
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
		return 'Copy Decidiq routed documents onto agenda items';

	}//end getName()

	/**
	 * Copy each source in dependency order.
	 *
	 * @param object  $objectService The OR ObjectService.
	 * @param IOutput $output        Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/documents-as-agenda-items/spec.md#requirement-existing-documents-are-carried-across
	 */
	#[Override]
	protected function migrateAll(object $objectService, IOutput $output): void {
		$existing  = $this->originIndex(objectService: $objectService);
		$copiedIds = [];
		$copied    = 0;
		$position  = 0;

		foreach (self::SOURCES as $schema => $mapping) {
			foreach ($this->readRows(objectService: $objectService, schema: $schema, limit: 10000) as $row) {
				$position++;
				$copy = $this->pendingCopy(
					objectService: $objectService,
					source: ['schema' => $schema, 'mapping' => $mapping, 'row' => $row],
					position: $position,
					existing: $existing
				);
				if ($copy === null) {
					continue;
				}

				$newId = $this->copyRow(objectService: $objectService, copy: $copy, copiedIds: $copiedIds, output: $output);
				if ($newId === null) {
					continue;
				}

				$existing[$copy['origin']]  = true;
				$copiedIds[$copy['origin']] = $newId;
				$copied++;
			}//end foreach
		}//end foreach

		$output->info('Decidiq routed-document migration complete: ' . $copied . ' agenda item(s).');

	}//end migrateAll()

	/**
	 * The copy a source row still needs, or null when it is copied already or has no agenda item type.
	 *
	 * @param object                $objectService The OpenRegister object service.
	 * @param array<string, mixed>  $source        The source `schema`, its `mapping` and the `row`.
	 * @param int                   $position      The row's position across all sources.
	 * @param array<string, bool>   $existing      The origins that are copied already.
	 *
	 * @return array<string, mixed>|null The copy descriptor `copyRow()` takes.
	 */
	private function pendingCopy(object $objectService, array $source, int $position, array $existing): ?array {
		$row     = $source['row'];
		$mapping = $source['mapping'];
		$origin  = $this->identifierOf(object: $row);
		if ($origin === '' || isset($existing[$origin]) === true) {
			return null;
		}

		$typeId = $this->types->resolve(
			objectService: $objectService,
			name: $mapping['typeName'],
			bodyReference: $this->bodyReferenceFor(row: $row, mapping: $mapping)
		);
		if ($typeId === '') {
			return null;
		}

		return ['row' => $row, 'mapping' => $mapping, 'typeId' => $typeId, 'origin' => $origin, 'order' => $position, 'schema' => $source['schema']];
	}//end pendingCopy()

	/**
	 * Copy one routed document into an agenda item; a failure is reported.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string,mixed>  $copy          The row and what was resolved for it: row, mapping, typeId, origin, order, schema.
	 * @param array<string,string> $copiedIds     Origin => new id of what this run already copied.
	 * @param IOutput              $output        Repair-step output.
	 *
	 * @return string|null The new item's id, or null when the copy failed.
	 *
	 * @spec openspec/specs/documents-as-agenda-items/spec.md#requirement-existing-documents-are-carried-across
	 */
	private function copyRow(object $objectService, array $copy, array $copiedIds, IOutput $output): ?string {
		try {
			$objectService->setRegister(self::REGISTER);
			$objectService->setSchema(self::TARGET);
			$saved = $objectService->saveObject(
				object: $this->coerceToTarget(
					objectService: $objectService,
					properties: $this->declaredProperties(slug: self::TARGET),
					// `type` comes from the resolved type id and
					// `parentItem` from what this run already copied.
					alreadyResolved: ['type', 'parentItem'],
					payload: $this->mapItem(
						objectService: $objectService,
						copy: $copy,
						copiedIds: $copiedIds
					),
				),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::TARGET))
			);

			return $this->identifierOf(object: $this->toArray(entity: $saved));
		} catch (Throwable $e) {
			$output->warning('Failed to migrate a routed document: ' . $e->getMessage());
			$this->logger->warning(
				'Decidiq: routed-document migration failed for one row',
				['error' => $e->getMessage(), 'schema' => $copy['schema'], 'origin' => $copy['origin']]
			);
			return null;
		}//end try
	}//end copyRow()

	/**
	 * The body reference a row's kind should be scoped to.
	 *
	 * A technical question names no body of its own: it belongs to whichever body
	 * the letter was sent to, and scoping its kind to nothing is better than
	 * inventing one.
	 *
	 * @param array<string,mixed> $row     The legacy row.
	 * @param array<string,mixed> $mapping The source's mapping entry.
	 *
	 * @return string The reference, or ''.
	 */
	private function bodyReferenceFor(array $row, array $mapping): string {
		$field = ($mapping['bodyField'] ?? null);
		if (is_string($field) === false) {
			return '';
		}

		return (string)($row[$field] ?? '');

	}//end bodyReferenceFor()

	/**
	 * Agenda items already migrated, keyed by the source they came from.
	 *
	 * @param object $objectService The OR ObjectService.
	 *
	 * @return array<string,bool> Keyed by source identifier.
	 */
	private function originIndex(object $objectService): array {
		$index = [];

		foreach ($this->readRows(objectService: $objectService, schema: self::TARGET, limit: 10000) as $item) {
			$fields = ($item['typeFields'] ?? null);
			if (is_array($fields) === false) {
				continue;
			}

			$origin = trim((string)($fields[self::ORIGIN_KEY] ?? ''));
			if ($origin !== '') {
				$index[$origin] = true;
			}
		}

		return $index;

	}//end originIndex()

	/**
	 * Map one document onto a generic agenda item.
	 *
	 * @param object               $objectService The OR ObjectService.
	 * @param array<string,mixed>  $copy          The row to copy: `row` (the legacy row), `mapping`, `typeId`, `origin` and `order`.
	 * @param array<string,string> $copiedIds     Source identifier to new identifier.
	 *
	 * @return array<string,mixed> The generic payload.
	 */
	private function mapItem(object $objectService, array $copy, array $copiedIds): array {
		$row     = $copy['row'];
		$mapping = $copy['mapping'];
		$typeId  = $copy['typeId'];
		$origin  = $copy['origin'];
		$order   = $copy['order'];

		$title = trim((string)($row[(string)$mapping['title']] ?? ''));
		if ($title === '') {
			$title = 'Untitled';
		}

		$payload = [
			// `title` is required, and a question can be a paragraph, so it is
			// TRUNCATED for the title while the full text stays in typeFields.
			'title' => mb_substr($title, 0, 250),
			'itemType' => (string)$mapping['itemType'],
			'orderNumber' => $order,
			'type' => $typeId,
		];

		$parent = $this->parentFor(
			objectService: $objectService,
			row: $row,
			mapping: $mapping,
			copiedIds: $copiedIds
		);
		if ($parent !== '') {
			$payload['parentItem'] = $parent;
		}

		$payload['typeFields'] = $this->carriedFields(row: $row, carry: (array)$mapping['carry'], origin: $origin);

		return $payload;

	}//end mapItem()

	/**
	 * The type fields an agenda item takes over from its source row.
	 *
	 * @param array<string, mixed> $row    The source row.
	 * @param array<int, mixed>    $carry  The source keys to carry over.
	 * @param string               $origin The origin marker that records where the item came from.
	 *
	 * @return array<string, mixed> The origin marker and every carried key that holds a value.
	 */
	private function carriedFields(array $row, array $carry, string $origin): array {
		$fields = [self::ORIGIN_KEY => $origin];
		foreach ($carry as $key) {
			$value = ($row[$key] ?? null);
			// A NULL IS NOT AN ABSENT VALUE TO THE VALIDATOR, and an empty string
			// records nothing worth keeping.
			if ($value === null || $value === '' || $value === []) {
				continue;
			}

			$fields[$key] = $value;
		}

		return $fields;
	}//end carriedFields()

	/**
	 * The agenda item a copied document hangs under.
	 *
	 * 🔴 A QUESTION MUST FOLLOW ITS LETTER. Copied verbatim, `rib` would name the
	 * RETIRED letter while the question lived on the new schema, so the sub-item
	 * relationship this change exists to express would point at the wrong side of
	 * the migration.
	 *
	 * @param object               $objectService The OR ObjectService.
	 * @param array<string,mixed>  $row           The legacy row.
	 * @param array<string,mixed>  $mapping       The source's mapping entry.
	 * @param array<string,string> $copiedIds     Source identifier to new identifier.
	 *
	 * @return string The parent identifier, or ''.
	 */
	private function parentFor(object $objectService, array $row, array $mapping, array $copiedIds): string {
		$reference = trim((string)($row[(string)$mapping['parentField']] ?? ''));
		if ($reference === '') {
			return '';
		}

		if (isset($copiedIds[$reference]) === true) {
			return (string)$copiedIds[$reference];
		}

		$resolved = $this->resolveReference(
			objectService: $objectService,
			schema: (string)$mapping['parentSchema'],
			reference: $reference
		);

		return (string)($copiedIds[$resolved] ?? $resolved);

	}//end parentFor()
}//end class
