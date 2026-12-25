<?php

/**
 * Accepts a parent toedeling only when it exists and permits ondermandaat, and
 * only when walking the parents never revisits a toedeling. Fails closed: a
 * parent that cannot be read refuses the save.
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
 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-003-ondermandaat-chains-are-permitted-displayed-and-cycle-free
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Exception\OndermandaatRefusedException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * The save-path guard on a bevoegdheidstoedeling's parentAllocation.
 *
 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-003-ondermandaat-chains-are-permitted-displayed-and-cycle-free
 */
class OndermandaatGuardService {

	/**
	 * The toedeling schema. It was renamed from `bevoegdheidstoedeling`
	 * (MigrateTheLastTwoDutchNames moves the rows), so parents are read here.
	 *
	 * @var string
	 */
	public const SCHEMA = 'authority-delegation';

	/**
	 * The schemas a toedeling is saved on: the current one, and the old Dutch
	 * slug, which stays guarded while an install still writes to it.
	 *
	 * @var list<string>
	 */
	public const SCHEMAS = [self::SCHEMA, 'bevoegdheidstoedeling'];

	/**
	 * The parties a toedeling must name (REQ-DMR-001): at least one field of
	 * each group, on the current field names and on the old Dutch ones.
	 *
	 * @var array<string, list<string>>
	 */
	public const PARTY_GROUPS = [
		'the delegans (a governing body or a description)' => ['delegatingBody', 'delegatingDescription', 'delegans', 'delegansDescription'],
		'the delegataris (a governing body, a role or a person)' => [
			'delegateBody',
			'delegateRole',
			'delegatePerson',
			'delegateUser',
			'delegateGroup',
			'delegatarisBody',
		],
	];

	/**
	 * The deepest chain walked; a longer one is refused as if it looped.
	 *
	 * @var int
	 */
	public const MAX_DEPTH = 32;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads the parent toedelingen.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Refuse a toedeling whose parent forbids ondermandaat, or whose chain loops.
	 *
	 * @param array<string, mixed> $toedeling The toedeling about to be saved.
	 *
	 * @return void
	 *
	 * @throws OndermandaatRefusedException When the parent is missing, unreadable or forbids ondermandaat, or the chain loops.
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-003-ondermandaat-chains-are-permitted-displayed-and-cycle-free
	 */
	public function assertAllowed(array $toedeling): void {
		$parentId = self::reference(value: ($toedeling['parentAllocation'] ?? null));
		if ($parentId === '') {
			return;
		}

		$visited = self::ownVisit(toedeling: $toedeling);
		$current = $parentId;
		for ($depth = 0; $current !== ''; $depth++) {
			self::assertNoLoop(visited: $visited, step: ['id' => $current, 'depth' => $depth]);
			$visited[$current] = true;
			$parent = $this->parent(parentId: $current);
			self::assertPermitsSubMandate(parent: $parent, depth: $depth);
			$current = self::reference(value: ($parent['parentAllocation'] ?? null));
		}
	}//end assertAllowed()

	/**
	 * The chain's visited set, starting with the toedeling itself when it has an id.
	 *
	 * @param array<string, mixed> $toedeling The toedeling about to be saved.
	 *
	 * @return array<string, bool>
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-003-ondermandaat-chains-are-permitted-displayed-and-cycle-free
	 */
	private static function ownVisit(array $toedeling): array {
		$ownId = self::reference(value: ($toedeling['id'] ?? ($toedeling['uuid'] ?? ($toedeling['@self']['id'] ?? null))));
		if ($ownId === '') {
			return [];
		}

		return [$ownId => true];
	}//end ownVisit()

	/**
	 * Refuse a step that returns to a toedeling already in the chain, or goes too deep.
	 *
	 * @param array<string, bool>              $visited The chain so far.
	 * @param array{id: string, depth: int} $step    The parent about to be visited and its depth.
	 *
	 * @return void
	 *
	 * @throws OndermandaatRefusedException When the chain loops.
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-003-ondermandaat-chains-are-permitted-displayed-and-cycle-free
	 */
	private static function assertNoLoop(array $visited, array $step): void {
		if (isset($visited[$step['id']]) === true || $step['depth'] >= self::MAX_DEPTH) {
			throw new OndermandaatRefusedException(
				message: 'The toedeling was not saved: its parent chain leads back to itself. An ondermandaat chain may not loop.'
			);
		}
	}//end assertNoLoop()

	/**
	 * Refuse a direct parent that does not permit ondermandaat.
	 *
	 * @param array<string, mixed> $parent The parent toedeling.
	 * @param int                  $depth  Its depth in the chain; 0 is the direct parent.
	 *
	 * @return void
	 *
	 * @throws OndermandaatRefusedException When the direct parent forbids it.
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-003-ondermandaat-chains-are-permitted-displayed-and-cycle-free
	 */
	private static function assertPermitsSubMandate(array $parent, int $depth): void {
		if ($depth === 0 && ($parent['subMandatePermitted'] ?? false) !== true) {
			throw new OndermandaatRefusedException(
				message: 'The toedeling was not saved: its parent does not permit ondermandaat.'
			);
		}
	}//end assertPermitsSubMandate()

	/**
	 * A parent toedeling, read on the current schema and then on the old Dutch slug.
	 *
	 * The migration moves rows to `authority-delegation`, but an install that
	 * still holds a toedeling on `bevoegdheidstoedeling` keeps its chains
	 * checkable: a parent missing on the first schema is looked up on the next.
	 *
	 * @param string $parentId The parent's uuid.
	 *
	 * @return array<string, mixed> The parent.
	 *
	 * @throws OndermandaatRefusedException When it exists on neither schema or cannot be read.
	 */
	private function parent(string $parentId): array {
		foreach (self::SCHEMAS as $schema) {
			try {
				$entity = $this->objectService->find(
					id: $parentId,
					options: new ObjectFindOptions(register: 'decidiq', schema: $schema),
					_rbac: false
				);
			} catch (DoesNotExistException) {
				$entity = null;
			} catch (Throwable $e) {
				throw new OndermandaatRefusedException(
					message: 'The toedeling was not saved: its parent could not be read to check the ondermandaat chain.',
					code: 0,
					previous: $e
				);
			}

			if ($entity !== null) {
				return (array)$entity->jsonSerialize();
			}
		}

		throw new OndermandaatRefusedException(message: 'The toedeling was not saved: its parent toedeling does not exist.');
	}//end parent()

	/**
	 * A reference as a uuid string: a plain id, or an object carrying one.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string The id, or '' when there is none.
	 */
	private static function reference(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? null));
		}

		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end reference()
}//end class
