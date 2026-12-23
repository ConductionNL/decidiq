<?php

/**
 * Decidiq Motion Link Resolver
 *
 * Reads and compares the object links a motion carries: the meeting it belongs
 * to, and whether a given amendment is a child of it. Both questions are asked
 * against data that exists in TWO shapes — a flat property (`meeting`,
 * `amends`) written by the UI and the Newman fixtures, and a structured
 * `relations` entry written by OpenRegister — so the shape-tolerant matching
 * lives here once instead of being repeated per caller.
 *
 * Pure link reading: no lifecycle rules, no persistence, no authorization.
 * Extracted from MotionService (which had grown past the class-length budget)
 * and from MotionController (which was reaching into the DI container for
 * ObjectService just to answer "which meeting is this motion on?").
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
 * @spec openspec/specs/motion-amendment/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Shape-tolerant reader for the meeting and parent-motion links on motions and
 * amendments.
 *
 * @spec openspec/specs/motion-amendment/spec.md
 *
 * @psalm-api Built by MotionService and MotionAmendmentService for routes.php controllers, which psalm cannot see.
 */
class MotionLinkResolver {
	/**
	 * Construct the MotionLinkResolver.
	 *
	 * @param ContainerInterface $container The DI container for lazy-loading OR services
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * Resolve the meeting UUID linked to a motion.
	 *
	 * Returns null when the motion, or any meeting link on it, cannot be
	 * resolved — callers treat that as "no meeting context".
	 *
	 * @param string $motionId The motion UUID
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return string|null The meeting UUID or null if not found
	 */
	public function resolveMeetingId(string $motionId): ?string {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$motionEntity = $objectService->find(id: $motionId, options: new ObjectFindOptions(register: 'decidiq', schema: 'decision'));
			if ($motionEntity === null) {
				return null;
			}

			return $this->readMeetingLink(motion: $motionEntity->jsonSerialize());
		} catch (Throwable) {
			// Silently fall through — callers treat null as "no meeting context".
			return null;
		}//end try

	}//end resolveMeetingId()

	/**
	 * Read the meeting reference out of a serialised motion, either shape.
	 *
	 * @param array<string, mixed> $motion The serialised motion object
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return string|null The meeting UUID or null if not linked
	 */
	private function readMeetingLink(array $motion): ?string {
		// Flat meeting property (canonical UI shape), else the relations list.
		return (self::referenceId(reference: ($motion['meeting'] ?? null))
			?? self::meetingRelationId(relations: (array)($motion['relations'] ?? [])));
	}//end readMeetingLink()

	/**
	 * The id a flat reference holds: the string itself, or an `{id}`/`{uuid}` object's id.
	 *
	 * @param mixed $reference The reference as stored.
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return string|null The id, or null when the reference names none.
	 */
	private static function referenceId(mixed $reference): ?string {
		if (is_array($reference) === true) {
			$reference = ($reference['id'] ?? $reference['uuid'] ?? '');
		}

		if (is_string($reference) === true && $reference !== '') {
			return $reference;
		}

		return null;
	}//end referenceId()

	/**
	 * The id of the first meeting relation, or null when there is none.
	 *
	 * @param array<int, mixed> $relations The motion's relations.
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return string|null The meeting id.
	 */
	private static function meetingRelationId(array $relations): ?string {
		foreach ($relations as $relation) {
			if (($relation['schema'] ?? '') === 'meeting') {
				return ($relation['id'] ?? null);
			}
		}

		return null;
	}//end meetingRelationId()

	/**
	 * Serialize an ObjectService result item (entity or array) to an array.
	 *
	 * @param mixed $entity ObjectEntity or already-serialized array
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return array<string, mixed>|null Serialized object, or null when unusable
	 */
	public function serializeAmendment(mixed $entity): ?array {
		if (is_array($entity) === true) {
			return $entity;
		}

		return $this->serializedForm(entity: $entity);
	}//end serializeAmendment()

	/**
	 * What an entity's jsonSerialize returns, when it has one and that is an array.
	 *
	 * @param mixed $entity The entity
	 *
	 * @return array<string, mixed>|null The serialized form, or null when unusable
	 */
	private function serializedForm(mixed $entity): ?array {
		if (is_object($entity) === false || method_exists($entity, 'jsonSerialize') === false) {
			return null;
		}

		$serialized = $entity->jsonSerialize();
		if (is_array($serialized) === true) {
			return $serialized;
		}

		return null;
	}//end serializedForm()

	/**
	 * Determine whether a serialized amendment references the given motion.
	 *
	 * Checks the flat `amends` property (string or {id} object) — the ADR-005
	 * replacement for the retired Amendment schema's `parentMotion` — and the
	 * structured `relations` list.
	 *
	 * @param array<string, mixed> $amendment Serialized amendment object
	 * @param string $motionId UUID of the motion
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return bool True when the amendment belongs to the motion
	 */
	public function amendmentReferencesMotion(array $amendment, string $motionId): bool {
		if ($this->parentMotionMatches(amendment: $amendment, motionId: $motionId) === true) {
			return true;
		}

		foreach (($amendment['relations'] ?? []) as $relation) {
			if ($this->relationNamesMotion(relation: $relation, motionId: $motionId) === true) {
				return true;
			}
		}

		return false;
	}//end amendmentReferencesMotion()

	/**
	 * Whether one relation of an amendment names the motion: a structured
	 * entry that matches it, or the motion's UUID as a plain string.
	 *
	 * @param mixed  $relation One relation of the amendment
	 * @param string $motionId UUID of the motion
	 *
	 * @return bool True when the relation names the motion
	 */
	private function relationNamesMotion(mixed $relation, string $motionId): bool {
		if (is_array($relation) === true) {
			return $this->relationEntryMatches(relation: $relation, motionId: $motionId);
		}

		return is_string($relation) === true && $relation === $motionId;
	}//end relationNamesMotion()

	/**
	 * Determine whether the flat parent-decision property points at the motion.
	 *
	 * Honours both the string form and the {id}/{uuid} object form.
	 *
	 * ADR-005 retired the Amendment schema together with its flat `parentMotion`
	 * property; the parent link is now the `amends` relation declared on
	 * `Decision` ("replaces the retired Amendment → Motion relation"). Reading
	 * `parentMotion` here would read a property the register no longer declares.
	 *
	 * @param array<string, mixed> $amendment Serialized amendment object
	 * @param string $motionId UUID of the motion
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return bool True when the amends property matches
	 */
	private function parentMotionMatches(array $amendment, string $motionId): bool {
		$parentRef = ($amendment['amends'] ?? null);

		if (is_string($parentRef) === true) {
			return ($parentRef === $motionId);
		}

		if (is_array($parentRef) === true) {
			return ((($parentRef['id'] ?? $parentRef['uuid'] ?? '')) === $motionId);
		}

		return false;
	}//end parentMotionMatches()

	/**
	 * Determine whether one structured relation entry points at the motion.
	 *
	 * A relation with no `schema` key is accepted (legacy shape); a relation
	 * carrying a different schema is not.
	 *
	 * ADR-005 folded the `motion` schema into `decision`, so a relation written
	 * against the unified schema records `decision`. The `motion` token is still
	 * accepted: VotingRoundResolution::roundPayload() writes the subject
	 * relation under the decisionType token, and pre-migration rows carry it too.
	 *
	 * @param array<string, mixed> $relation One entry from the amendment's relations list
	 * @param string $motionId UUID of the motion
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return bool True when the relation references the motion
	 */
	private function relationEntryMatches(array $relation, string $motionId): bool {
		$relId = ($relation['id'] ?? $relation['uuid'] ?? '');
		$relSchema = ($relation['schema'] ?? null);

		$schemaAccepted = ($relSchema === null
			|| $relSchema === 'decision'
			|| $relSchema === 'motion');

		return ($relId === $motionId && $schemaAccepted);
	}//end relationEntryMatches()
}//end class
