<?php

/**
 * Voting Round Subject Resolver
 *
 * Follows a voting round to its motion (or an amendment to its parent motion)
 * and on to the meeting it belongs to.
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
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.2
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Resolves the subject and meeting of a voting round for VotingRoundGuard.
 */
class VotingRoundSubjectResolver {

	/**
	 * Resolve the meeting of a round's motion or amendment subject.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param array<string,mixed> $round The voting-round data (only its relations are read)
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return string|null The meeting UUID, or null when it cannot be resolved
	 */
	public function meetingIdOfRound(object $objectService, array $round): ?string {
		$motionId = $this->resolveMotionId(objectService: $objectService, round: $round);
		if ($motionId === null) {
			return null;
		}

		// ADR-005: the motion is a `decision` discriminated by decisionType.
		$motion = $this->findData(objectService: $objectService, id: $motionId, schema: 'decision');
		if ($motion === null || ($motion['decisionType'] ?? null) !== 'motion') {
			return null;
		}

		return $this->meetingIdFromMotion(motion: $motion);
	}//end meetingIdOfRound()

	/**
	 * The subject a round votes on, as "schema:id" of its first motion or amendment relation.
	 *
	 * @param array<string,mixed> $round The voting-round data
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 *
	 * @return string|null The subject key, or null when the round has no subject relation
	 */
	public function subjectOf(array $round): ?string {
		foreach (($round['relations'] ?? []) as $relation) {
			$relSchema = ($relation['schema'] ?? '');
			if ($relSchema === 'motion' || $relSchema === 'amendment') {
				return $relSchema . ':' . (string)($relation['id'] ?? '');
			}
		}

		return null;
	}//end subjectOf()

	/**
	 * Fetch one object and return its serialised data, or null when absent.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param mixed $id The object identifier
	 * @param string $schema The Decidiq schema slug
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return array<string,mixed>|null The object data, or null when not found
	 */
	public function findData(object $objectService, mixed $id, string $schema): ?array {
		// OpenRegister reports a missing object by returning null or by throwing; both are a miss.
		try {
			$entity = $objectService->find(id: $id, options: new ObjectFindOptions(register: 'decidiq', schema: $schema));
		} catch (DoesNotExistException) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $entity->jsonSerialize();
	}//end findData()

	/**
	 * Resolve the motion a voting round votes on, following an amendment round
	 * up to its parent motion.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param array<string,mixed> $round The voting-round data
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return mixed The motion identifier, or null when it cannot be resolved
	 */
	private function resolveMotionId(object $objectService, array $round): mixed {
		foreach (($round['relations'] ?? []) as $relation) {
			$relSchema = ($relation['schema'] ?? '');
			if ($relSchema === 'motion') {
				return ($relation['id'] ?? null);
			}

			// Amendment rounds (motion-amendment spec): resolve the parent
			// motion so the per-meeting chair guard still applies.
			if ($relSchema === 'amendment') {
				return $this->motionIdFromAmendment(
					objectService: $objectService,
					amendmentId: ($relation['id'] ?? null)
				);
			}
		}

		return null;
	}//end resolveMotionId()

	/**
	 * Resolve an amendment's parent motion, from either the `amends`
	 * property or a structured motion relation.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param mixed $amendmentId The amendment identifier
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return mixed The parent motion identifier, or null when absent
	 */
	private function motionIdFromAmendment(object $objectService, mixed $amendmentId): mixed {
		if ($amendmentId === null) {
			return null;
		}

		// ADR-005: the amendment is a `decision` discriminated by decisionType,
		// and its parent link is the `amends` relation that replaced the retired
		// Amendment schema's `parentMotion` property.
		$amendment = $this->findData(objectService: $objectService, id: $amendmentId, schema: 'decision');
		if ($amendment === null
			|| ($amendment['decisionType'] ?? null) !== 'amendment'
		) {
			return null;
		}

		return (self::amendsId(parentRef: ($amendment['amends'] ?? null))
			?? $this->relationId(relations: ($amendment['relations'] ?? []), schema: 'motion'));
	}//end motionIdFromAmendment()

	/**
	 * The motion an `amends` value names, as an id or an expanded object.
	 *
	 * @param mixed $parentRef The `amends` value.
	 *
	 * @return mixed The motion identifier, or null when it names none.
	 */
	private static function amendsId(mixed $parentRef): mixed {
		if (is_string($parentRef) === true && $parentRef !== '') {
			return $parentRef;
		}

		if (is_array($parentRef) === true) {
			return ($parentRef['id'] ?? $parentRef['uuid'] ?? null);
		}

		return null;
	}//end amendsId()

	/**
	 * Resolve the meeting a motion belongs to, from the flat `meeting` property
	 * (canonical UI shape) or a structured meeting relation.
	 *
	 * @param array<string,mixed> $motion The motion data
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return string|null The meeting UUID, or null when absent
	 */
	private function meetingIdFromMotion(array $motion): ?string {
		$meetingRef = ($motion['meeting'] ?? null);
		$direct     = $this->referenceId(reference: $meetingRef);
		if ($direct !== null) {
			return $direct;
		}

		return $this->relationId(relations: ($motion['relations'] ?? []), schema: 'meeting');
	}//end meetingIdFromMotion()

	/**
	 * The id a meeting reference carries: the string itself, or an object's id or uuid.
	 *
	 * @param mixed $reference The meeting reference of a motion
	 *
	 * @return string|null The id, or null when the reference holds none
	 */
	private function referenceId(mixed $reference): ?string {
		if (is_array($reference) === true) {
			return $this->idOfObject(object: $reference);
		}

		if (is_string($reference) === true && $reference !== '') {
			return $reference;
		}

		return null;
	}//end referenceId()

	/**
	 * The id or uuid of an object reference, when it is not empty.
	 *
	 * @param array<string,mixed> $object The reference
	 *
	 * @return string|null The id, or null
	 */
	private function idOfObject(array $object): ?string {
		$id = ($object['id'] ?? $object['uuid'] ?? '');
		if ($id !== '') {
			return $id;
		}

		return null;
	}//end idOfObject()

	/**
	 * First relation entry of the given schema, as its identifier.
	 *
	 * @param mixed $relations The relations collection
	 * @param string $schema The schema slug to look for
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return mixed The related identifier, or null when there is no such relation
	 */
	private function relationId(mixed $relations, string $schema): mixed {
		foreach ($relations as $relation) {
			if (($relation['schema'] ?? '') === $schema) {
				return ($relation['id'] ?? null);
			}
		}

		return null;
	}//end relationId()
}//end class
