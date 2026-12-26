<?php

/**
 * Moves the legacy fields of meetings made before the configurable types.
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
 * @spec openspec/changes/meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Walks every meeting, page by page, and writes what MeetingLegacyFields says
 * is missing. It reports counts, as REQ-CTM-012 asks, so a run that moved
 * nothing does not read as success.
 *
 * @spec openspec/changes/meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
 */
class MeetingLegacyFieldsBackfill {

	private const REGISTER = 'decidiq';

	private const PAGE = 500;

	/**
	 * The MeetingTypes per governance body id, read once per run.
	 *
	 * @var array<string, array<int, array{id: string, name: string}>>
	 */
	private array $types = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param LoggerInterface        $logger        Logger.
	 * @param MeetingLegacyFields    $rules         What a meeting needs written.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
		private readonly MeetingLegacyFields $rules=new MeetingLegacyFields(),
	) {
	}//end __construct()

	/**
	 * Move every meeting's legacy fields.
	 *
	 * @return array{typed: int, filled: int, unmatched: array<int, string>} Meetings that got a type, meetings
	 *                                                                    whose attendance was filled, and
	 *                                                                    `<meeting>: <value>` for each left unmatched.
	 *
	 * @spec openspec/changes/meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
	 */
	public function fill(): array {
		$this->types = $this->typesPerBody();
		$result      = ['typed' => 0, 'filled' => 0, 'unmatched' => []];
		$offset      = 0;
		do {
			$page = $this->rows(schema: 'meeting', offset: $offset);
			$size = count($page);
			foreach ($page as $meeting) {
				$one = $this->apply(meeting: $meeting);
				$result['typed']  += $one['typed'];
				$result['filled'] += $one['filled'];
				array_push($result['unmatched'], ...$one['unmatched']);
			}

			$offset += self::PAGE;
		} while ($size === self::PAGE);

		return $result;
	}//end fill()

	/**
	 * Write one meeting's patch, and what it counts for.
	 *
	 * @param array<string, mixed> $meeting The meeting, with its `id`.
	 *
	 * @return array{typed: int, filled: int, unmatched: array<int, string>}
	 */
	private function apply(array $meeting): array {
		$outcome   = $this->rules->patchFor(meeting: $meeting, types: $this->types);
		$unmatched = [];
		if ($outcome['unmatched'] !== null) {
			$unmatched[] = $meeting['id'].': '.$outcome['unmatched'];
		}

		$patch = $outcome['patch'];
		if ($this->written(meeting: $meeting, patch: $patch) === false) {
			$patch = [];
		}

		return [
			'typed'     => (int)isset($patch['type']),
			'filled'    => (int)(isset($patch['meetingMode']) === true || isset($patch['location']) === true),
			'unmatched' => $unmatched,
		];
	}//end apply()

	/**
	 * Save a meeting with its patch; false when there was nothing to save or the save failed.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 * @param array<string, mixed> $patch   The fields to write.
	 *
	 * @return bool
	 */
	private function written(array $meeting, array $patch): bool {
		if ($patch === [] || $meeting['id'] === '') {
			return false;
		}

		return $this->save(meeting: $meeting, patch: $patch);
	}//end written()

	/**
	 * Save a meeting with its patch.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 * @param array<string, mixed> $patch   The fields to write.
	 *
	 * @return bool Whether it was saved.
	 */
	private function save(array $meeting, array $patch): bool {
		$object  = array_diff_key(array_merge($meeting, $patch), ['@self' => true]);
		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'meeting'), uuid: $meeting['id']);
		try {
			$this->objectService->saveObject(object: $object, options: $options, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: meeting legacy fields not saved', ['meeting' => $meeting['id'], 'exception' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end save()

	/**
	 * Every MeetingType, as `{id, name}`, grouped by its governance body id.
	 *
	 * @return array<string, array<int, array{id: string, name: string}>>
	 */
	private function typesPerBody(): array {
		$types  = [];
		$offset = 0;
		do {
			$page = $this->rows(schema: 'meeting-type', offset: $offset);
			$size = count($page);
			foreach ($page as $type) {
				$body = (string)($type['governanceBody'] ?? '');
				$types[$body][] = ['id' => $type['id'], 'name' => (string)($type['name'] ?? '')];
			}

			$offset += self::PAGE;
		} while ($size === self::PAGE);

		return $types;
	}//end typesPerBody()

	/**
	 * One page of objects of a schema, each as an array with its `id`.
	 *
	 * @param string $schema The schema slug.
	 * @param int    $offset Where the page starts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema, int $offset): array {
		$config = ['filters' => ['register' => self::REGISTER, 'schema' => $schema], 'limit' => self::PAGE, 'offset' => $offset];
		try {
			$found = $this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->info('Decidiq: MeetingLegacyFieldsBackfill read no '.$schema, ['exception' => $e->getMessage()]);
			return [];
		}

		$rows = [];
		foreach (($found['results'] ?? $found) as $row) {
			$rows[] = self::asArray(row: $row);
		}

		return $rows;
	}//end rows()

	/**
	 * A found object as an array with its `id`.
	 *
	 * @param mixed $row The found object.
	 *
	 * @return array<string, mixed>
	 */
	private static function asArray(mixed $row): array {
		$data = self::dataOf(row: $row);
		if ($data === null) {
			return ['id' => ''];
		}

		$uuid       = self::uuidOf(row: $row);
		if ($uuid === '') {
			$uuid = (string)($data['id'] ?? ($data['@self']['id'] ?? ''));
		}

		$data['id'] = $uuid;
		return $data;
	}//end asArray()

	/**
	 * A found object's data as an array, null when it has none.
	 *
	 * @param mixed $row The found object.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function dataOf(mixed $row): ?array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return null;
		}

		return $row;
	}//end dataOf()

	/**
	 * A found entity's uuid, '' for anything else.
	 *
	 * @param mixed $row The found object.
	 *
	 * @return string
	 */
	private static function uuidOf(mixed $row): string {
		if (is_object($row) === true && method_exists($row, 'getUuid') === true) {
			return (string)$row->getUuid();
		}

		return '';
	}//end uuidOf()
}//end class
