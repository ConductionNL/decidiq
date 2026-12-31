<?php

/**
 * Decidiq Sync Conflict Service
 *
 * Keeps the fields a sync with an external meeting system (NOTUBIZ, iBabs;
 * the connectors are integriq's) found changed on both sides since the last
 * sync, and lets the secretariat resolve them: keep the decidiq value, take
 * the external value or enter a merged value. Nothing is merged on its own.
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
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Exception\SyncConflictRefusedException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUserSession;
use Throwable;

/**
 * Records and resolves sync conflicts.
 *
 * Bindings and conflicts are read and written in system context, after the
 * secretariat check here (their schemas leave every write closed on the
 * object API). The resolved value is written into the decidiq object as the
 * caller, so that object's own update rules still apply.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 *
 * @psalm-api Built by Nextcloud's container for SyncConflictController, a routes.php controller psalm cannot see.
 */
class SyncConflictService {

	/**
	 * The groups that may report and resolve conflicts, besides admins.
	 */
	private const CLERK_GROUPS = ['decidiq-secretariat', 'decidiq-administrators', 'decidesk-administrators'];

	/**
	 * Resolution choice => the status it leaves.
	 */
	private const RESOLUTIONS = [
		'local'    => 'resolved-local',
		'external' => 'resolved-external',
		'merged'   => 'resolved-merged',
	];

	/**
	 * A field name a conflict may name: a plain top-level property.
	 */
	private const FIELD_PATTERN = '/^[A-Za-z][A-Za-z0-9_]{0,63}$/';

	/**
	 * Properties that are the object's identity, never a synced field.
	 */
	private const RESERVED_FIELDS = ['id', 'uuid', 'slug'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object facade
	 * @param IUserSession           $userSession   The session
	 * @param IGroupManager          $groupManager  Group membership
	 * @param ITimeFactory           $timeFactory   Clock
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly ITimeFactory $timeFactory,
	) {
	}//end __construct()

	/**
	 * Record that a field changed on both sides. One open conflict is kept
	 * per binding and field: a repeated report updates its external side and
	 * the current decidiq value instead of adding a second conflict.
	 *
	 * @param array<string, mixed> $report externalIdentifier, field, externalValue,
	 *                                     and optionally externalChangedBy/At, localChangedBy/At
	 *
	 * @return array{conflict: array<string, mixed>, created: bool}
	 *
	 * @throws SyncConflictRefusedException 400, 401, 403 or 404
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	public function record(array $report): array {
		$this->assertClerk();

		$bindingId = $this->text(value: ($report['externalIdentifier'] ?? null));
		if ($bindingId === '') {
			throw new SyncConflictRefusedException(message: 'Name the external identifier the conflict is about.');
		}

		$field   = $this->field(value: ($report['field'] ?? null));
		$binding = $this->existingBinding(bindingId: $bindingId);
		$object  = $this->boundObject(binding: $binding);
		$side    = [
			'localValue'        => ($object[$field] ?? null),
			'externalValue'     => ($report['externalValue'] ?? null),
			'externalChangedBy' => $this->nullableText(value: ($report['externalChangedBy'] ?? null)),
			'externalChangedAt' => $this->nullableText(value: ($report['externalChangedAt'] ?? null)),
		];

		$open = $this->findOpenConflict(bindingId: (string)($binding['id'] ?? $bindingId), field: $field);
		if ($open !== null) {
			$uuid = (string)$open['id'];
			unset($open['id'], $open['@self']);
			$saved = $this->write(schema: 'sync-conflict', object: array_merge($open, $side), uuid: $uuid);
			return ['conflict' => $saved, 'created' => false];
		}

		$conflict = array_merge(
			$this->openConflict(
				binding: ['id' => (string)($binding['id'] ?? $bindingId)] + $binding,
				report: ['field' => $field] + $report
			),
			$side
		);

		return ['conflict' => $this->write(schema: 'sync-conflict', object: $conflict, uuid: null), 'created' => true];
	}//end record()

	/**
	 * The binding an external identifier names.
	 *
	 * @param string $bindingId The external identifier's id.
	 *
	 * @return array<string, mixed> The binding.
	 *
	 * @throws SyncConflictRefusedException 404 when it does not exist
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function existingBinding(string $bindingId): array {
		$binding = $this->read(schema: 'external-identifier', id: $bindingId);
		if ($binding === null) {
			throw new SyncConflictRefusedException(message: 'This external identifier does not exist.', status: 404);
		}

		return $binding;
	}//end existingBinding()

	/**
	 * A new open conflict on one field of a bound object, without the values of either side.
	 *
	 * @param array<string, mixed> $binding The binding, its `id` resolved.
	 * @param array<string, mixed> $report  The report, its `field` validated.
	 *
	 * @return array<string, mixed> The conflict.
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function openConflict(array $binding, array $report): array {
		return [
			'externalIdentifier' => $binding['id'],
			'localObjectType'    => (string)$binding['localObjectType'],
			'localObjectId'      => (string)$binding['localObjectId'],
			'provider'           => ($binding['provider'] ?? null),
			'field'              => $report['field'],
			'localChangedBy'     => $this->nullableText(value: ($report['localChangedBy'] ?? null)),
			'localChangedAt'     => $this->nullableText(value: ($report['localChangedAt'] ?? null)),
			'detectedAt'         => $this->now(),
			'status'             => 'open',
		];
	}//end openConflict()

	/**
	 * Resolve an open conflict. `external` and `merged` write the chosen value
	 * into the decidiq object's field; `local` keeps it. The conflict records
	 * who resolved it, when and how, and the binding's lastSyncedAt moves to now.
	 * Sending the value back to the external system is integriq's.
	 *
	 * @param string      $id          The conflict
	 * @param string      $resolution  local, external or merged
	 * @param mixed       $mergedValue The value for a merged resolution
	 * @param string|null $note        Why, in the secretariat's words
	 *
	 * @return array<string, mixed> The resolved conflict.
	 *
	 * @throws SyncConflictRefusedException 400, 401, 403, 404 or 409
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	public function resolve(string $id, string $resolution, mixed $mergedValue=null, ?string $note=null): array {
		$uid = $this->assertClerk();
		$conflict = $this->openConflictToResolve(id: $id, resolution: $resolution, mergedValue: $mergedValue);
		if ($resolution === 'external') {
			$this->applyToObject(conflict: $conflict, value: ($conflict['externalValue'] ?? null));
		}

		if ($resolution === 'merged') {
			$this->applyToObject(conflict: $conflict, value: $mergedValue);
		}

		$now = $this->now();
		$uuid = (string)($conflict['id'] ?? $id);
		unset($conflict['id'], $conflict['@self']);
		$conflict['status'] = self::RESOLUTIONS[$resolution];
		$conflict['resolvedBy'] = $uid;
		$conflict['resolvedAt'] = $now;
		$conflict['resolution'] = $this->nullableText(value: $note);
		$saved = $this->write(schema: 'sync-conflict', object: $conflict, uuid: $uuid);

		$bindingId = (string)($conflict['externalIdentifier'] ?? '');
		$binding = $this->read(schema: 'external-identifier', id: $bindingId);
		if ($binding !== null) {
			$bindingUuid = (string)($binding['id'] ?? $bindingId);
			unset($binding['id'], $binding['@self']);
			$binding['lastSyncedAt'] = $now;
			$this->write(schema: 'external-identifier', object: $binding, uuid: $bindingUuid);
		}

		return $saved;
	}//end resolve()

	/**
	 * The open conflict a resolution is for, after checking the choice.
	 *
	 * @param string $id          The conflict
	 * @param string $resolution  local, external or merged
	 * @param mixed  $mergedValue The value for a merged resolution
	 *
	 * @return array<string, mixed> The open conflict.
	 *
	 * @throws SyncConflictRefusedException 400 for another choice or a merge without a value, 404, 409 when resolved
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function openConflictToResolve(string $id, string $resolution, mixed $mergedValue): array {
		$this->assertResolution(resolution: $resolution, mergedValue: $mergedValue);

		$conflict = $this->read(schema: 'sync-conflict', id: $id);
		if ($conflict === null) {
			throw new SyncConflictRefusedException(message: 'This sync conflict does not exist.', status: 404);
		}

		if (($conflict['status'] ?? 'open') !== 'open') {
			throw new SyncConflictRefusedException(message: 'This sync conflict is already resolved.', status: 409);
		}

		return $conflict;
	}//end openConflictToResolve()

	/**
	 * Refuse a resolution that is unknown, or a merge without a merged value.
	 *
	 * @param string $resolution  The chosen resolution.
	 * @param mixed  $mergedValue The merged value, when the resolution is a merge.
	 *
	 * @return void
	 *
	 * @throws SyncConflictRefusedException When the resolution cannot be applied.
	 */
	private function assertResolution(string $resolution, mixed $mergedValue): void {
		if (array_key_exists($resolution, self::RESOLUTIONS) === false) {
			throw new SyncConflictRefusedException(message: 'Choose local, external or merged.');
		}

		if ($resolution === 'merged' && in_array($mergedValue, [null, ''], true) === true) {
			throw new SyncConflictRefusedException(message: 'Enter the merged value.');
		}
	}//end assertResolution()

	/**
	 * Whether the user may report and resolve conflicts.
	 *
	 * @param string $uid The user id
	 *
	 * @return bool True for admins and the secretariat.
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-011-a-decidiq-object-records-the-external-record-it-is-bound-to
	 */
	public function isClerk(string $uid): bool {
		$groups = array_filter(
			self::CLERK_GROUPS,
			fn (string $group): bool => $this->groupManager->isInGroup($uid, $group)
		);

		return $groups !== [] || $this->groupManager->isAdmin($uid) === true;
	}//end isClerk()

	/**
	 * Write the chosen value into the conflict's field of the decidiq object,
	 * as the caller.
	 *
	 * @param array<string, mixed> $conflict The open conflict
	 * @param mixed                $value    The value to write
	 *
	 * @return void
	 *
	 * @throws SyncConflictRefusedException 404 when the object is gone, 403 when the caller may not change it
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function applyToObject(array $conflict, mixed $value): void {
		$schema = (string)($conflict['localObjectType'] ?? '');
		$object = $this->boundObject(binding: $conflict);
		$uuid = (string)($object['id'] ?? $conflict['localObjectId']);
		$field = $this->field(value: ($conflict['field'] ?? null));
		unset($object['id'], $object['@self']);
		$object[$field] = $value;
		$asCaller = new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: $schema), uuid: $uuid);

		try {
			$this->objectService->saveObject(object: $object, options: $asCaller, _rbac: true, _multitenancy: true);
		} catch (Throwable $e) {
			throw new SyncConflictRefusedException(
				message: 'The value could not be saved on the object.',
				status: 403
			);
		}
	}//end applyToObject()

	/**
	 * The decidiq object a binding (or a conflict copied from it) points at.
	 *
	 * @param array<string, mixed> $binding localObjectType and localObjectId
	 *
	 * @return array<string, mixed> The object as OpenRegister serialises it.
	 *
	 * @throws SyncConflictRefusedException 404 when it does not resolve
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-011-a-decidiq-object-records-the-external-record-it-is-bound-to
	 */
	private function boundObject(array $binding): array {
		$schema = (string)($binding['localObjectType'] ?? '');
		$object = null;
		if (preg_match('/^[a-z][a-z0-9-]{0,63}$/', $schema) === 1) {
			$object = $this->read(schema: $schema, id: (string)($binding['localObjectId'] ?? ''));
		}

		if ($object === null) {
			throw new SyncConflictRefusedException(message: 'The linked decidiq object does not exist.', status: 404);
		}

		return $object;
	}//end boundObject()

	/**
	 * The open conflict for this binding and field, if there is one.
	 *
	 * @param string $bindingId The binding
	 * @param string $field     The field
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	public function findOpenConflict(string $bindingId, string $field): ?array {
		$found = $this->objectService->findAll(
			config: [
				'filters' => [
					'register'           => 'decidiq',
					'schema'             => 'sync-conflict',
					'externalIdentifier' => $bindingId,
					'field'              => $field,
					'status'             => 'open',
				],
			],
			_rbac: false,
			_multitenancy: false
		);
		foreach (($found['results'] ?? $found) as $entity) {
			$row = json_decode((string)json_encode($entity), true);
			if (is_array($row) === true && self::isOpenFor(row: $row, bindingId: $bindingId, field: $field) === true) {
				return $row;
			}
		}

		return null;
	}//end findOpenConflict()

	/**
	 * Whether a conflict row is the open one for a binding and field.
	 *
	 * @param array<string,mixed> $row       The conflict row
	 * @param string              $bindingId The binding id
	 * @param string              $field     The field name
	 *
	 * @return bool
	 */
	private static function isOpenFor(array $row, string $bindingId, string $field): bool {
		return ($row['externalIdentifier'] ?? null) === $bindingId
			&& ($row['field'] ?? null) === $field
			&& ($row['status'] ?? null) === 'open';
	}//end isOpenFor()

	/**
	 * The signed-in user, when they are in the secretariat or an admin.
	 *
	 * @return string The user id.
	 *
	 * @throws SyncConflictRefusedException 401 without a user, 403 outside the secretariat
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-011-a-decidiq-object-records-the-external-record-it-is-bound-to
	 */
	private function assertClerk(): string {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			throw new SyncConflictRefusedException(message: 'Log in to handle sync conflicts.', status: 401);
		}

		if ($this->isClerk(uid: $uid) === false) {
			throw new SyncConflictRefusedException(message: 'Only the secretariat handles sync conflicts.', status: 403);
		}

		return $uid;
	}//end assertClerk()

	/**
	 * A field name a conflict may name.
	 *
	 * @param mixed $value The input
	 *
	 * @return string The field.
	 *
	 * @throws SyncConflictRefusedException 400 for anything but a plain property name
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function field(mixed $value): string {
		$field = $this->text(value: $value);
		if (preg_match(self::FIELD_PATTERN, $field) !== 1 || in_array($field, self::RESERVED_FIELDS, true) === true) {
			throw new SyncConflictRefusedException(message: 'Name the field as a plain property of the object.');
		}

		return $field;
	}//end field()

	/**
	 * One object of the decidiq register in system context, or null.
	 *
	 * @param string $schema The schema slug
	 * @param string $id     The id or slug
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-011-a-decidiq-object-records-the-external-record-it-is-bound-to
	 */
	private function read(string $schema, string $id): ?array {
		try {
			return (new SystemObjectStore())->read(objectService: $this->objectService, schema: $schema, id: $id);
		} catch (Throwable) {
			return null;
		}
	}//end read()

	/**
	 * Save one object of the decidiq register in system context.
	 *
	 * @param string               $schema The schema slug
	 * @param array<string, mixed> $object The object
	 * @param string|null          $uuid   The uuid when replacing
	 *
	 * @return array<string, mixed> The saved object with its id.
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function write(string $schema, array $object, ?string $uuid): array {
		return (new SystemObjectStore())->write(objectService: $this->objectService, schema: $schema, object: $object, uuid: $uuid);
	}//end write()

	/**
	 * A trimmed string, or '' for anything else.
	 *
	 * @param mixed $value The input
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()

	/**
	 * A trimmed string, or null when empty.
	 *
	 * @param mixed $value The input
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function nullableText(mixed $value): ?string {
		$text = $this->text(value: $value);
		if ($text === '') {
			return null;
		}

		return $text;
	}//end nullableText()

	/**
	 * Now, as an ISO 8601 string.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function now(): string {
		return $this->timeFactory->getDateTime()->format(DATE_ATOM);
	}//end now()
}//end class
