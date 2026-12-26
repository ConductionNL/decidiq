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
		$types  = $this->typesPerBody();
		$result = ['typed' => 0, 'filled' => 0, 'unmatched' => []];
		$offset = 0;
		do {
			$page = $this->rows(schema: 'meeting', offset: $offset);
			$size = count($page);
			foreach ($page as $meeting) {
				$this->apply(meeting: $meeting, types: $types, result: $result);
			}

			$offset += self::PAGE;
		} while ($size === self::PAGE);

		return $result;
	}//end fill()

	/**
	 * Write one meeting's patch and count it.
	 *
	 * @param array<string, mixed>                                      $meeting The meeting, with its `id`.
	 * @param array<string, array<int, array{id: string, name: string}>> $types   The MeetingTypes per body.
	 * @param array{typed: int, filled: int, unmatched: array<int, string>} $result  The counts so far.
	 *
	 * @return void
	 */
	private function apply(array $meeting, array $types, array &$result): void {
		$outcome = $this->rules->patchFor(meeting: $meeting, types: $types);
		if ($outcome['unmatched'] !== null) {
			$result['unmatched'][] = $meeting['id'].': '.$outcome['unmatched'];
		}

		if ($outcome['patch'] === [] || $meeting['id'] === '' || $this->save(meeting: $meeting, patch: $outcome['patch']) === false) {
			return;
		}

		$result['typed']  += (int)isset($outcome['patch']['type']);
		$result['filled'] += (int)(isset($outcome['patch']['meetingMode']) === true || isset($outcome['patch']['location']) === true);
	}//end apply()

	/**
	 * Save a meeting with its patch.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 * @param array<string, mixed> $patch   The fields to write.
	 *
	 * @return bool Whether it was saved.
	 */
	private function save(array $meeting, array $patch): bool {
		$object = array_merge($meeting, $patch);
		unset($object['@self']);
		try {
			$this->objectService->saveObject(
				object: $object,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'meeting'), uuid: $meeting['id']),
				_rbac: false,
				_multitenancy: false
			);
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
		$uuid = '';
		if (is_object($row) === true && method_exists($row, 'getUuid') === true) {
			$uuid = (string)$row->getUuid();
		}

		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return ['id' => ''];
		}

		if ($uuid === '') {
			$uuid = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
		}

		$row['id'] = $uuid;
		return $row;
	}//end asArray()
}//end class
