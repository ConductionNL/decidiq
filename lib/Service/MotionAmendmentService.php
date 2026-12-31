<?php

/**
 * Decidiq Motion Amendment Service
 *
 * The amendment side of a motion: resolving a motion's amendments, stamping the
 * parliamentary voting order, detecting overlapping amendments, and merging an
 * adopted amendment into the motion text.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/motion-amendment/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Amendment operations, extracted from MotionService.
 *
 * MotionService carried an overall complexity of 72, of which the five
 * amendment methods were 30. They form a coherent unit — every one of them
 * starts by resolving the amendments of a motion — so they move out together
 * rather than being split into private helpers that would leave the class
 * WMC unchanged.
 *
 * @spec openspec/specs/motion-amendment/spec.md
 */
class MotionAmendmentService {
	/**
	 * The refusal for a missing decision, per expected type.
	 *
	 * @var array<string, string>
	 */
	private const NOT_FOUND = [
		'amendment' => 'Amendment not found.',
		'motion'    => 'Motion not found.',
	];

	/**
	 * Constructor for the MotionAmendmentService.
	 *
	 * @param ContainerInterface $container The DI container (for ObjectService / MotionLinkResolver)
	 * @param LoggerInterface $logger The logger
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Get the ObjectService from the container.
	 *
	 * @return object The OpenRegister ObjectService.
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	private function getObjectService(): object {
		return $this->objectService;
	}//end getObjectService()

	/**
	 * Get the MotionLinkResolver from the container.
	 *
	 * @return MotionLinkResolver The motion link resolver.
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	private function getLinkResolver(): MotionLinkResolver {
		return $this->container->get(MotionLinkResolver::class);
	}//end getLinkResolver()

	/**
	 * Fetch all amendments linked to a motion, honouring BOTH link shapes.
	 *
	 * Amendments reference their motion either through the flat `amends`
	 * property (what the UI's relation tabs write — ADR-005's replacement for the
	 * retired Amendment schema's `parentMotion`) or through a structured
	 * `relations` entry (what some backend paths write).
	 * This resolver queries both shapes and dedups by id so callers (voting-order
	 * enforcement, conflict detection, the chair ordering endpoint) see every
	 * amendment regardless of how it was created.
	 *
	 * @param string $motionId UUID of the parent Motion
	 *
	 * @return array<int, array<string, mixed>> Serialized amendment objects
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	public function getAmendmentsForMotion(string $motionId): array {
		// Shape 1: flat parent-decision property (canonical UI shape).
		// ADR-005: amendments are `decision` objects discriminated by
		// decisionType=amendment, and the retired Amendment schema's flat
		// `parentMotion` property is now the `amends` relation declared on
		// Decision.
		// Shape 2: structured relations entry. OpenRegister's dotted
		// `_relations.<field>` filter keys on the RELATION PROPERTY name (see
		// MagicSearchHandler::applyRelationFieldFilter), which ADR-005 moved from
		// the retired `parentMotion` to `amends`. Each hit is still re-checked
		// for an exact motion-id reference before it counts, and an amendment
		// already found through shape 1 keeps that copy.
		$found = [];
		foreach (['amends', '_relations.amends'] as $filter) {
			foreach ($this->amendmentsMatching(filter: [$filter => $motionId], motionId: $motionId) as $key => $amendment) {
				$found[$key] = ($found[$key] ?? $amendment);
			}
		}

		return array_values($found);
	}//end getAmendmentsForMotion()

	/**
	 * The amendments one filter finds that really reference the motion, by id.
	 *
	 * @param array<string, string> $filter   The motion filter (flat or relation)
	 * @param string                $motionId UUID of the parent Motion
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function amendmentsMatching(array $filter, string $motionId): array {
		$objectService = $this->getObjectService();
		$objectService->setRegister('decidiq');
		$objectService->setSchema('decision');
		$entities = $objectService->findAll(['filters' => ($filter + ['decisionType' => 'amendment'])]);

		$matching = [];
		foreach ($entities as $entity) {
			$amendment = $this->getLinkResolver()->serializeAmendment(entity: $entity);
			if ($amendment !== null && $this->amendmentReferencesMotion(amendment: $amendment, motionId: $motionId) === true) {
				$matching[(string)($amendment['id'] ?? $amendment['uuid'] ?? '')] = $amendment;
			}
		}

		return $matching;
	}//end amendmentsMatching()

	/**
	 * Determine whether a serialized amendment references the given motion.
	 *
	 * @param array<string, mixed> $amendment Serialized amendment object
	 * @param string $motionId UUID of the motion
	 *
	 * @return bool True when the amendment belongs to the motion
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	private function amendmentReferencesMotion(array $amendment, string $motionId): bool {
		return $this->getLinkResolver()->amendmentReferencesMotion(amendment: $amendment, motionId: $motionId);
	}//end amendmentReferencesMotion()

	/**
	 * Persist the chair-chosen amendment voting order on a motion.
	 *
	 * Validates that every supplied amendment id belongs to the motion, then
	 * stamps `votingOrder` 1..N in the supplied order. Caller-side chair
	 * authorization is enforced by MotionController::amendmentOrder() (fail
	 * closed); the actorId is still required here so bare DI-path callers
	 * cannot reorder without an authenticated actor (the #317 pattern).
	 *
	 * @param string $motionId UUID of the parent Motion
	 * @param array<string> $orderedAmendmentIds Amendment UUIDs in the desired voting order (index 0 = voted first)
	 * @param string $actorId Nextcloud user UID performing the reorder
	 *
	 * @return array<int, array<string, mixed>> The amendments with their new votingOrder values
	 *
	 * @throws InvalidArgumentException When an id does not belong to the motion, ids repeat, or actorId is empty
	 * @throws RuntimeException When the motion has no amendments to order
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	public function setAmendmentVotingOrder(string $motionId, array $orderedAmendmentIds, string $actorId): array {
		$this->assertOrderRequest(orderedAmendmentIds: $orderedAmendmentIds, actorId: $actorId);
		$byId = $this->amendmentsById(motionId: $motionId, orderedAmendmentIds: $orderedAmendmentIds);

		$updated = [];
		foreach (array_values($orderedAmendmentIds) as $position => $amendmentId) {
			$amendment = $byId[$amendmentId];
			$amendment['votingOrder'] = ($position + 1);
			$updated[] = $this->saveOrderedAmendment(amendment: $amendment, amendmentId: $amendmentId);
		}

		$this->logger->info(
			"Decidiq: amendment voting order set on motion $motionId by $actorId",
			['order' => array_values($orderedAmendmentIds)]
		);

		return $updated;
	}//end setAmendmentVotingOrder()

	/**
	 * Refuse an ordering request without an actor, without ids or with repeated ids.
	 *
	 * @param array<int, string> $orderedAmendmentIds The amendment ids in voting order
	 * @param string             $actorId             The acting user's UID
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When actorId is empty or the ids are empty or repeat
	 */
	private function assertOrderRequest(array $orderedAmendmentIds, string $actorId): void {
		if ($actorId === '') {
			throw new InvalidArgumentException('actorId must be a non-empty Nextcloud user UID');
		}

		if ($orderedAmendmentIds === []) {
			throw new InvalidArgumentException('orderedAmendmentIds must not be empty');
		}

		if (count($orderedAmendmentIds) !== count(array_unique($orderedAmendmentIds))) {
			throw new InvalidArgumentException('orderedAmendmentIds must not contain duplicates');
		}
	}//end assertOrderRequest()

	/**
	 * A motion's amendments by id, refusing an id that is not one of them.
	 *
	 * @param string             $motionId            The motion
	 * @param array<int, string> $orderedAmendmentIds The amendment ids in voting order
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When an id does not belong to the motion
	 * @throws RuntimeException When the motion has no amendments to order
	 */
	private function amendmentsById(string $motionId, array $orderedAmendmentIds): array {
		$amendments = $this->getAmendmentsForMotion(motionId: $motionId);
		if ($amendments === []) {
			throw new RuntimeException("Motion $motionId has no amendments to order");
		}

		$byId    = $this->indexById(amendments: $amendments);
		$unknown = array_diff($orderedAmendmentIds, array_keys($byId));
		if ($unknown !== []) {
			$amendmentId = reset($unknown);
			throw new InvalidArgumentException(
				"Amendment $amendmentId does not belong to motion $motionId"
			);
		}

		return $byId;
	}//end amendmentsById()

	/**
	 * Amendments keyed by their id (or uuid).
	 *
	 * @param array<int, array<string, mixed>> $amendments The amendments
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function indexById(array $amendments): array {
		$byId = [];
		foreach ($amendments as $amendment) {
			$byId[(string)($amendment['id'] ?? $amendment['uuid'] ?? '')] = $amendment;
		}

		return $byId;
	}//end indexById()

	/**
	 * Save one amendment with its voting order, keeping it an amendment.
	 *
	 * @param array<string, mixed> $amendment   The amendment with its votingOrder set
	 * @param string               $amendmentId Its id
	 *
	 * @return array<string, mixed> The amendment as written
	 */
	private function saveOrderedAmendment(array $amendment, string $amendmentId): array {
		// `decisionType` is required on the Decision schema and defaults to
		// `meeting-outcome`, so a write that dropped it would retype the
		// amendment. These came from a decisionType=amendment query, so this
		// restates what is already true rather than deciding anything.
		$amendment['decisionType'] = 'amendment';

		$objectService = $this->getObjectService();
		$objectService->setRegister('decidiq');
		$objectService->setSchema('decision');
		$objectService->saveObject(
			object: $amendment,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: 'decision'),
				uuid: $amendmentId
			)
		);

		return $amendment;
	}//end saveOrderedAmendment()

	/**
	 * Detect text overlap between a new amendment and existing amendments on a motion.
	 *
	 * Fetches all not-yet-voted amendments for the motion — lifecycle
	 * draft/proposed/deliberating in the ADR-005 Decision vocabulary — (via the
	 * canonical getAmendmentsForMotion() resolver, so amendments linked through
	 * the flat `parentMotion` property are no longer invisible to conflict
	 * detection) and performs a naive word-overlap check. If overlap is
	 * detected, notifies secretary-role users via NotificationService.
	 *
	 * @param string $motionId UUID of the parent Motion
	 * @param string $newAmendmentId UUID of the newly submitted Amendment
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return void
	 */
	public function detectConflicts(string $motionId, string $newAmendmentId): void {
		$newData = $this->findDecisionData(id: $newAmendmentId);

		// A missing object and a decision of the wrong type are the same answer:
		// this id is not an amendment, so there is nothing to conflict with.
		if (($newData['decisionType'] ?? null) !== 'amendment') {
			return;
		}

		if ($this->overlapsAnother(newData: $newData, newAmendmentId: $newAmendmentId, motionId: $motionId) === false) {
			return;
		}

		$this->storeConflictNote(newData: $newData, newAmendmentId: $newAmendmentId);

		$this->logger->info("Decidiq: Amendment conflict detected for amendment $newAmendmentId on motion $motionId");

	}//end detectConflicts()

	/**
	 * Whether the new amendment's text overlaps another live amendment of the motion.
	 *
	 * @param array<string, mixed> $newData The new amendment's stored data
	 * @param string $newAmendmentId UUID of the new amendment
	 * @param string $motionId UUID of the parent Motion
	 *
	 * @return bool
	 */
	private function overlapsAnother(array $newData, string $newAmendmentId, string $motionId): bool {
		return $this->hasTextOverlap(
			newText: strtolower($newData['text'] ?? ''),
			newAmendmentId: $newAmendmentId,
			existing: $this->getAmendmentsForMotion(motionId: $motionId)
		);
	}//end overlapsAnother()

	/**
	 * The stored data of a decision, or an empty array when there is none.
	 *
	 * ADR-005: a `decision` lookup by id no longer proves the object is an
	 * amendment, so callers re-check the discriminator.
	 *
	 * @param string $id UUID of the decision
	 *
	 * @return array<string, mixed>
	 */
	private function findDecisionData(string $id): array {
		$objectService = $this->getObjectService();
		$objectService->setRegister('decidiq');
		$objectService->setSchema('decision');
		return ($objectService->find($id)?->getObject() ?? []);
	}//end findDecisionData()

	/**
	 * Write the conflict note onto the new amendment.
	 *
	 * Extracted from detectConflicts() so the detection reads as detect, note, log.
	 *
	 * @param array<string, mixed> $newData The new amendment's stored data
	 * @param string $newAmendmentId UUID of the new amendment
	 *
	 * @return void
	 */
	private function storeConflictNote(array $newData, string $newAmendmentId): void {
		$objectService = $this->getObjectService();
		$objectService->setRegister('decidiq');
		$objectService->setSchema('decision');
		$objectService->saveObject(
			object: $this->withConflictNote(newData: $newData),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: 'decision'),
				uuid: $newAmendmentId
			)
		);
	}//end storeConflictNote()

	/**
	 * The amendment's data with the conflict note appended.
	 *
	 * @param array<string, mixed> $newData The new amendment's stored data
	 *
	 * @return array<string, mixed>
	 */
	private function withConflictNote(array $newData): array {
		$notes   = ($newData['notes'] ?? []);
		$notes[] = [
			'title' => 'Conflict:',
			'body' => 'Mogelijk tekstconflict gedetecteerd met een ander amendement. Raadpleeg de griffier.',
		];

		// `decisionType` is required on the Decision schema; a write that dropped
		// it would fall back to the `meeting-outcome` default.
		return array_merge($newData, ['notes' => $notes, 'decisionType' => 'amendment']);
	}//end withConflictNote()

	/**
	 * Naive text-overlap check against a motion's other live amendments.
	 *
	 * Two amendments conflict when they share more than three significant words
	 * (longer than four characters). Only amendments still in play — submitted or
	 * debating — are compared, and the new amendment never conflicts with itself.
	 *
	 * Extracted from detectConflicts(), which was carrying both the OpenRegister
	 * round trips and the comparison itself.
	 *
	 * @param string $newText Lower-cased text of the new amendment
	 * @param string $newAmendmentId UUID of the new amendment
	 * @param array<int, array<string, mixed>> $existing The motion's serialized amendments
	 *
	 * @return bool True when an overlapping amendment was found
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	private function hasTextOverlap(string $newText, string $newAmendmentId, array $existing): bool {
		$newWords = $this->significantWords(text: $newText);

		foreach ($existing as $amendmentData) {
			$amendmentId = ($amendmentData['id'] ?? $amendmentData['uuid'] ?? '');
			if ($amendmentId === $newAmendmentId) {
				continue;
			}

			// ADR-005 vocabulary: `submitted | debating` are the retired Motion
			// words, neither of which `Decision.lifecycle` can hold — so this
			// conflict check matched NOTHING and every overlapping amendment
			// came back clean. `proposed | deliberating` are the same two
			// states under the schema that survived the fold; `draft` joins
			// them because an unsubmitted amendment can still collide with a
			// sibling once it is put forward.
			$lifecycle = ($amendmentData['lifecycle'] ?? '');
			if (in_array($lifecycle, ['draft', 'proposed', 'deliberating'], true) === false) {
				continue;
			}

			$existingWords = $this->significantWords(text: strtolower($amendmentData['text'] ?? ''));
			if (count(array_intersect($newWords, $existingWords)) > 3) {
				return true;
			}
		}//end foreach

		return false;
	}//end hasTextOverlap()

	/**
	 * The words in a text long enough to count as significant.
	 *
	 * Uses a Unicode-aware split so Dutch diacritics (é, ó, ë, …) are treated as
	 * word characters rather than separators.
	 *
	 * @param string $text The lower-cased text to split
	 *
	 * @return array<int, string> Words longer than four characters
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	private function significantWords(string $text): array {
		$split = preg_split('/[^\pL\pN]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
		if ($split === false) {
			return [];
		}

		return array_values(array_filter($split, static fn ($word): bool => mb_strlen($word) > 4));
	}//end significantWords()

	/**
	 * Apply an adopted amendment to its parent motion's wording.
	 *
	 * Replaces the amendment's `targetPassage` with its `proposedText`, or,
	 * without a passage, replaces the whole text (AmendmentTextMerger). The
	 * motion keeps its first wording in `originalText` and a before/after
	 * entry per amendment in `amendmentHistory`. Saves via ObjectService.
	 *
	 * @param string $motionId UUID of the parent Motion
	 * @param string $amendmentId UUID of the Amendment to apply
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 *
	 * @return void
	 */
	public function applyAmendment(string $motionId, string $amendmentId): void {
		// ADR-005: both sides are `decision` objects; the discriminator carries
		// the identity the retired schemas used to carry.
		$amendmentData = $this->decisionOfType(id: $amendmentId, type: 'amendment');
		$motionData    = $this->decisionOfType(id: $motionId, type: 'motion');

		// #1394: work the amendment's structured change into the wording and
		// keep the original plus a before/after history, instead of pasting the
		// amendment under a `---` line. Null means it was already applied.
		$merged = (new AmendmentTextMerger())->merge(
			motionData: $motionData,
			amendmentData: $amendmentData,
			amendmentId: $amendmentId
		);
		if ($merged === null) {
			return;
		}

		$this->getObjectService()->saveObject(
			object: array_merge($motionData, $merged),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: 'decision'),
				uuid: $motionId
			)
		);

	}//end applyAmendment()

	/**
	 * A `decision` object's data, refused unless its discriminator is the expected type.
	 *
	 * @param string $id   The decision's UUID.
	 * @param string $type The decisionType it must carry (`amendment` or `motion`).
	 *
	 * @return array<string, mixed> The object's data.
	 *
	 * @throws RuntimeException When the object is missing or of another type.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 */
	private function decisionOfType(string $id, string $type): array {
		$objectService = $this->getObjectService();
		$objectService->setRegister('decidiq');
		$objectService->setSchema('decision');
		$found = $objectService->find($id);
		$data  = [];
		if ($found !== null) {
			$data = $found->getObject();
		}

		if (($data['decisionType'] ?? null) !== $type) {
			throw new RuntimeException(self::NOT_FOUND[$type]);
		}

		return $data;
	}//end decisionOfType()
}//end class
