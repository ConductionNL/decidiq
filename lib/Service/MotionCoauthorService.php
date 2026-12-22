<?php

/**
 * Decidiq Motion Coauthor Service
 *
 * Stateless service handling motion co-authoring: adding/removing co-authors,
 * updating motion text with version capture, and detecting overlapping edits.
 * Conflict resolution is paragraph-level (last writer wins per paragraph;
 * overlapping ranges on the same paragraph are flagged before save, not
 * merged automatically).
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
 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\Decidiq\Kernel\Contracts\MotionCoauthorServiceInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Service for motion co-authoring: members, text updates, version history,
 * and conflict detection on overlapping paragraph edits.
 *
 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
 *
 * @psalm-api Reached through its interface from MotionCoauthorController, a routes.php entry point psalm cannot see.
 */
class MotionCoauthorService implements MotionCoauthorServiceInterface {
	/**
	 * The refusal a caller gets for a motion they may not modify, or that does not exist.
	 */
	private const ACCESS_REFUSED = 'Only the motion proposer or an existing co-author may modify this motion';

	/**
	 * Construct the MotionCoauthorService.
	 *
	 * @param LoggerInterface $logger Logger interface
	 * @param ObjectServiceInterface $objectService OpenRegister object service
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Get the OpenRegister ObjectService from the container.
	 *
	 * @return object
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	private function getObjectService(): object {
		return $this->objectService;
	}//end getObjectService()

	/**
	 * Find a motion by UUID.
	 *
	 * Uses jsonSerialize() (not getObject()) so that @self metadata —
	 * including @self.owner (the NC UID of the creator) — is included in the
	 * returned array. The IDOR guard in checkMotionAccess() depends on @self.owner.
	 *
	 * @param string $motionId Motion UUID
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the motion cannot be found
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	private function findMotion(string $motionId): array {
		return ($this->motionOrNull(motionId: $motionId) ?? throw new RuntimeException('Motion not found.'));
	}//end findMotion()

	/**
	 * The motion with this UUID, or null when there is no motion by that id.
	 *
	 * @param string $motionId Motion UUID
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	private function motionOrNull(string $motionId): ?array {
		$objectService = $this->getObjectService();
		// M4: use named-arg find() instead of setRegister/setSchema pattern.
		// ADR-005: motions live in the unified `decision` schema, so the id
		// lookup no longer proves the type — `decisionType` does.
		$entity = $objectService->find(id: $motionId, options: new ObjectFindOptions(register: 'decidiq', schema: 'decision'));
		$motion = [];
		if ($entity !== null) {
			$motion = $entity->jsonSerialize();
		}

		if ($entity === null
			|| ($motion['decisionType'] ?? null) !== 'motion'
		) {
			return null;
		}

		return $motion;
	}//end motionOrNull()

	/**
	 * Resolve the OpenRegister participant UUID for a given Nextcloud user ID.
	 *
	 * Returns null when no participant record is linked to this user.
	 *
	 * @param string $nextcloudUid Nextcloud UID
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	private function resolveParticipantUuid(string $nextcloudUid): ?string {
		$objectService = $this->getObjectService();
		$objectService->setRegister('decidiq');
		$objectService->setSchema('participant');
		$entities = $objectService->findAll(['filters' => ['nextcloudUserId' => $nextcloudUid]]);

		foreach ($entities as $participantEntity) {
			$participant = $participantEntity->jsonSerialize();
			return ($participant['uuid'] ?? $participant['id'] ?? null);
		}

		return null;
	}//end resolveParticipantUuid()

	/**
	 * Assert the caller is allowed to mutate a motion's co-author list or text.
	 *
	 * A caller is allowed when:
	 *   (a) callerUid is null — caller has already been authorised (admin path), OR
	 *   (b) $callerIsAdmin === true, OR
	 *   (c) the motion's @self.owner field matches the callerUid (proposer = creator), OR
	 *   (d) the caller's participant UUID is in the motion's coAuthors list.
	 *
	 * Throws \InvalidArgumentException on access denied.
	 *
	 * @param array<string,mixed> $motion Serialised motion object (with @self)
	 * @param string|null $callerUid NC UID of the requester (null = skip check)
	 * @param bool $callerIsAdmin Whether the caller is an NC admin
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the caller is not authorised
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	private function checkMotionAccess(array $motion, ?string $callerUid, bool $callerIsAdmin): void {
		if ($callerUid === null || $callerIsAdmin === true) {
			return;
		}

		if ($this->mayAccess(motion: $motion, callerUid: $callerUid) === false) {
			throw new InvalidArgumentException(self::ACCESS_REFUSED);
		}

	}//end checkMotionAccess()

	/**
	 * The access rule: the owner or a listed co-author, nobody else.
	 *
	 * @param array<string, mixed> $motion    The motion object
	 * @param string               $callerUid NC UID of the requester
	 *
	 * @return bool Whether the caller may touch the co-author list
	 */
	private function mayAccess(array $motion, string $callerUid): bool {
		if (self::isOwner(motion: $motion, callerUid: $callerUid) === true) {
			return true;
		}

		return $this->isCoauthor(motion: $motion, callerUid: $callerUid);
	}//end mayAccess()

	/**
	 * Whether the caller is the motion's owner (proposer, stored in @self.owner).
	 *
	 * @param array<string, mixed> $motion    The motion object
	 * @param string               $callerUid NC UID of the requester
	 *
	 * @return bool
	 */
	private static function isOwner(array $motion, string $callerUid): bool {
		$owner = (string)($motion['@self']['owner'] ?? $motion['owner'] ?? '');

		return $owner !== '' && $owner === $callerUid;
	}//end isOwner()

	/**
	 * Whether the caller's participant UUID is listed as a coAuthor of the motion.
	 *
	 * @param array<string, mixed> $motion    The motion object
	 * @param string               $callerUid NC UID of the requester
	 *
	 * @return bool
	 */
	private function isCoauthor(array $motion, string $callerUid): bool {
		$participantUuid = $this->resolveParticipantUuid(nextcloudUid: $callerUid);
		$coauthors = ($motion['coAuthors'] ?? []);

		return $participantUuid !== null && in_array($participantUuid, $coauthors, true) === true;
	}//end isCoauthor()

	/**
	 * Find a motion and assert the caller may act on it.
	 *
	 * @param string $motionId Motion UUID
	 * @param string|null $callerUid NC UID of the requester (null = skip access check)
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the motion cannot be found
	 * @throws InvalidArgumentException When the caller is not authorised
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	private function accessibleMotion(string $motionId, ?string $callerUid): array {
		// A checked caller gets the same refusal for a missing motion as for
		// one they may not touch, so the answer does not reveal which exist.
		$motion = null;
		if ($callerUid !== null) {
			$motion = ($this->motionOrNull(motionId: $motionId) ?? throw new InvalidArgumentException(self::ACCESS_REFUSED));
		}

		if ($callerUid === null) {
			$motion = $this->findMotion(motionId: $motionId);
		}

		$this->checkMotionAccess(motion: $motion, callerUid: $callerUid, callerIsAdmin: false);

		return $motion;
	}//end accessibleMotion()

	/**
	 * Store a motion in the decision schema.
	 *
	 * @param array<string, mixed> $motion The motion data
	 * @param string $motionId Motion UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	private function saveMotion(array $motion, string $motionId): void {
		$this->getObjectService()->saveObject(
			object: $motion,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: 'decision'),
				uuid: $motionId
			)
		);
	}//end saveMotion()

	/**
	 * Add a co-author to a motion.
	 *
	 * Only the motion proposer (owner), an existing co-author, or an admin may
	 * add co-authors (OWASP A01:2021 — Broken Access Control).
	 * Pass `$callerUid = null` to bypass the ownership check (admin/background-job paths).
	 *
	 * @param string $motionId Motion UUID
	 * @param string $personId Person UUID to add as co-author
	 * @param string|null $callerUid NC UID of the requester (null = skip access check)
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When caller is not authorised
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	#[Override]
	public function addCoauthor(
		string $motionId,
		string $personId,
		?string $callerUid = null,
	): array {
		$motion = $this->accessibleMotion(motionId: $motionId, callerUid: $callerUid);

		$coauthors = ($motion['coAuthors'] ?? []);

		if (in_array($personId, $coauthors, true) === false) {
			$coauthors[] = $personId;
			$motion['coAuthors'] = $coauthors;

			$this->saveMotion(motion: $motion, motionId: $motionId);

			$this->logger->info(
				'Decidiq: Motion coauthor added',
				['motionId' => $motionId, 'personId' => $personId]
			);
		}

		return $motion;
	}//end addCoauthor()

	/**
	 * Remove a co-author from a motion.
	 *
	 * Only the motion proposer (owner), an existing co-author, or an admin may
	 * remove co-authors (OWASP A01:2021 — Broken Access Control).
	 * Pass `$callerUid = null` to bypass the ownership check (admin/background-job paths).
	 *
	 * @param string $motionId Motion UUID
	 * @param string $personId Person UUID to remove
	 * @param string|null $callerUid NC UID of the requester (null = skip access check)
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When caller is not authorised
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	#[Override]
	public function removeCoauthor(
		string $motionId,
		string $personId,
		?string $callerUid = null,
	): array {
		$motion = $this->accessibleMotion(motionId: $motionId, callerUid: $callerUid);
		$coauthors = ($motion['coAuthors'] ?? []);
		$motion['coAuthors'] = array_values(
			array_filter(
				$coauthors,
				static fn ($id) => $id !== $personId
			)
		);

		$this->saveMotion(motion: $motion, motionId: $motionId);

		return $motion;
	}//end removeCoauthor()

	/**
	 * Update the motion text and capture a new version snapshot.
	 *
	 * Detects overlapping edits with the previous version: if any paragraph
	 * (split by double newline) is changed twice within 5 minutes by different
	 * authors, the operation throws a RuntimeException with the conflict
	 * marker so the caller can prompt for manual resolution.
	 *
	 * Only the motion proposer (owner), an existing co-author, or an admin may
	 * update the text (OWASP A01:2021 — Broken Access Control).
	 *
	 * @param string $motionId Motion UUID
	 * @param string $newText New motion text
	 * @param string $author NC UID of the author making the change (recorded in history)
	 * @param string $changeSummary Human-readable change summary
	 * @param string|null $callerUid NC UID to check for access (null = skip check for admin paths)
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the caller is not authorised
	 * @throws RuntimeException When an overlapping edit conflict is detected
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	#[Override]
	public function updateMotionText(
		string $motionId,
		string $newText,
		string $author,
		string $changeSummary,
		?string $callerUid = null,
	): array {
		$motion = $this->accessibleMotion(motionId: $motionId, callerUid: $callerUid);
		$previousText = (string)($motion['text'] ?? '');
		$previousHistory = ($motion['versionHistory'] ?? []);
		$this->assertNoConflict(motion: $motion, edit: ['motionId' => $motionId, 'newText' => $newText, 'author' => $author]);

		$previousHistory[] = [
			'author' => $author,
			'timestamp' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'text' => $previousText,
			'summary' => $changeSummary,
		];

		$motion['text'] = $newText;
		$motion['versionHistory'] = $previousHistory;

		$this->saveMotion(motion: $motion, motionId: $motionId);

		$this->logger->info(
			'Decidiq: Motion text updated',
			['motionId' => $motionId, 'author' => $author]
		);

		return $motion;
	}//end updateMotionText()

	/**
	 * Refuse an edit that overlaps a paragraph another author changed.
	 *
	 * @param array<string, mixed>                                   $motion The motion as stored
	 * @param array{motionId: string, newText: string, author: string} $edit   The edit
	 *
	 * @return void
	 *
	 * @throws RuntimeException On an overlapping edit
	 */
	private function assertNoConflict(array $motion, array $edit): void {
		$conflict = $this->detectParagraphConflict(
			previousText: (string)($motion['text'] ?? ''),
			newText: $edit['newText'],
			history: ($motion['versionHistory'] ?? []),
			currentAuthor: $edit['author'],
		);
		if ($conflict === null) {
			return;
		}

		$this->logger->warning('Decidiq: Motion edit conflict detected', ['motionId' => $edit['motionId'], 'paragraph' => $conflict]);
		throw new RuntimeException("Overlapping edit conflict on paragraph: $conflict");
	}//end assertNoConflict()

	/**
	 * Detect paragraph-level conflicts between previous and new text.
	 *
	 * Compares paragraphs (split by double newline) — if the same paragraph
	 * was changed by another author in the last 5 minutes, returns a short
	 * conflict marker for the calling layer to surface to the user.
	 *
	 * @param string $previousText Previous full text
	 * @param string $newText New full text
	 * @param array<int, array<string, mixed>> $history Existing version history
	 * @param string $currentAuthor Author of the new change
	 *
	 * @return string|null Paragraph conflict marker, or null when none
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.6
	 */
	private function detectParagraphConflict(
		string $previousText,
		string $newText,
		array $history,
		string $currentAuthor,
	): ?string {
		if ($this->isConcurrentForeignEdit(history: $history, currentAuthor: $currentAuthor) === false) {
			return null;
		}

		// Within 5 min, different author — diff paragraphs.
		return $this->firstChangedParagraph(previousText: $previousText, newText: $newText);
	}//end detectParagraphConflict()

	/**
	 * Whether the latest history entry is another author's edit within 5 minutes.
	 *
	 * `$history` is declared as `array<int, mixed>` rather than
	 * `array<int, array<string, mixed>>` on purpose: it arrives as
	 * `$motion['versionHistory']`, straight off an OpenRegister object, so an
	 * entry that is not an array is a shape the store can actually hand us.
	 * The narrower docblock made the `is_array()` guard below provably dead —
	 * phpstan reported it as a comparison that can never be true — which is a
	 * docblock that over-promises, not a guard that is redundant.
	 *
	 * @param array<int, mixed> $history Existing version history
	 * @param string $currentAuthor Author of the new change
	 *
	 * @return bool True when the new change collides with a recent foreign edit.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.6
	 */
	private function isConcurrentForeignEdit(array $history, string $currentAuthor): bool {
		if (count($history) === 0) {
			return false;
		}

		$latest = end($history);
		if (is_array($latest) === false || ($latest['author'] ?? '') === $currentAuthor) {
			return false;
		}

		$latestTime = $this->timeOf(value: ($latest['timestamp'] ?? null));
		if ($latestTime === null) {
			return false;
		}

		return ((new DateTimeImmutable())->getTimestamp() - $latestTime->getTimestamp()) <= 300;
	}//end isConcurrentForeignEdit()

	/**
	 * The moment a history entry was written, or null when it has no readable timestamp.
	 *
	 * @param mixed $value The raw timestamp.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function timeOf(mixed $value): ?DateTimeImmutable {
		if ($value === null) {
			return null;
		}

		try {
			return new DateTimeImmutable((string)$value);
		} catch (Throwable $e) {
			return null;
		}
	}//end timeOf()

	/**
	 * The index and opening snippet of the first paragraph that differs.
	 *
	 * @param string $previousText Previous full text
	 * @param string $newText New full text
	 *
	 * @return string|null The "<index>:<snippet>" marker, or null when identical.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.6
	 */
	private function firstChangedParagraph(string $previousText, string $newText): ?string {
		$prevPars = $this->paragraphs(text: $previousText);
		$newPars = $this->paragraphs(text: $newText);
		$count = max(count($prevPars), count($newPars));

		for ($i = 0; $i < $count; $i++) {
			$current = ($newPars[$i] ?? '');
			if (($prevPars[$i] ?? '') !== $current) {
				return $i . ':' . substr(trim($current), 0, 60);
			}
		}

		return null;
	}//end firstChangedParagraph()

	/**
	 * Split a text into paragraphs on blank lines.
	 *
	 * @param string $text The full text
	 *
	 * @return array<int, string> The paragraphs.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.6
	 */
	private function paragraphs(string $text): array {
		$paragraphs = preg_split('/\n\s*\n/', $text);
		if ($paragraphs === false) {
			return [];
		}

		return $paragraphs;
	}//end paragraphs()

	/**
	 * Capture a manual version snapshot without changing the text.
	 *
	 * @param string $motionId Motion UUID
	 * @param string $author Author UUID
	 * @param string $changeSummary Human-readable summary
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	public function captureVersion(string $motionId, string $author, string $changeSummary): array {
		$motion = $this->findMotion(motionId: $motionId);
		$history = ($motion['versionHistory'] ?? []);

		$history[] = [
			'author' => $author,
			'timestamp' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'text' => (string)($motion['text'] ?? ''),
			'summary' => $changeSummary,
		];

		$motion['versionHistory'] = $history;

		$this->saveMotion(motion: $motion, motionId: $motionId);

		return $motion;
	}//end captureVersion()

	/**
	 * Get the version history of a motion.
	 *
	 * Only the motion proposer (owner), an existing co-author, or an admin may
	 * read the history (OWASP A01:2021 — Broken Access Control). The history
	 * carries every prior revision of the motion text plus the NC uid of each
	 * editor, so it discloses strictly more than the motion's current body —
	 * reading it is a privileged operation, exactly as changing it is.
	 * Pass `$callerUid = null` to bypass the ownership check (admin/background-job paths),
	 * which is the same contract `addCoauthor`/`removeCoauthor`/`updateMotionText` use.
	 *
	 * @param string $motionId Motion UUID
	 * @param string|null $callerUid NC UID of the requester (null = skip access check)
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When caller is not authorised
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	#[Override]
	public function getHistory(string $motionId, ?string $callerUid = null): array {
		$motion = $this->accessibleMotion(motionId: $motionId, callerUid: $callerUid);
		return ($motion['versionHistory'] ?? []);
	}//end getHistory()
}//end class
