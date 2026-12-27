<?php

/**
 * Motion Forwarding Lineage
 *
 * Reads where a motion was forwarded to and where it came from, and which
 * governance bodies it can be forwarded to, for the motion page.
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
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * The forwarding lineage of a motion, read from the notes a forward writes.
 *
 * MotionForwardingService writes a "Doorgestuurd naar" note on the source
 * motion and a "Doorgestuurd van" note on the forwarded copy, each with a
 * JSON body. This class reads them back and names the bodies.
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
 */
class MotionForwardingLineage {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface     $container     Resolves the meeting and body of the source motion.
	 * @param ObjectServiceInterface $objectService Reads motions and governance bodies.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The lineage of a motion and the bodies it can go to.
	 *
	 * @param string $motionId The motion's id.
	 *
	 * @return array<string, mixed> forwardedTo (list), forwardedFrom (or null), bodyId (or null) and targets (list of id and name).
	 *
	 * @throws RuntimeException When the motion cannot be read by the caller.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
	 */
	public function overview(string $motionId): array {
		$motion = $this->readMotion(motionId: $motionId);
		if ($motion === null) {
			throw new RuntimeException('Motion not found.');
		}

		$bodyId = $this->bodyOfMotion(motionId: $motionId);

		return [
			'forwardedTo'   => $this->forwardedTo(motion: $motion),
			'forwardedFrom' => $this->forwardedFrom(motion: $motion),
			'bodyId'        => $bodyId,
			'targets'       => $this->targets(ownBodyId: $bodyId),
		];

	}//end overview()

	/**
	 * The "Doorgestuurd naar" entries of a motion, oldest first.
	 *
	 * @param array<string, mixed> $motion The motion.
	 *
	 * @return list<array<string, string>> One entry per forward: body, its name, the copy and when.
	 */
	private function forwardedTo(array $motion): array {
		$entries = [];
		foreach (self::notes(motion: $motion, title: 'Doorgestuurd naar') as $note) {
			$bodyId = (string)($note['targetBodyId'] ?? '');
			$entries[] = [
				'bodyId'      => $bodyId,
				'bodyName'    => $this->names()->nameOf(bodyId: $bodyId),
				'motionId'    => (string)($note['forwardedMotionId'] ?? ''),
				'forwardedAt' => (string)($note['forwardedAt'] ?? ''),
			];
		}

		return $entries;

	}//end forwardedTo()

	/**
	 * The source of a forwarded motion, or null when it was not forwarded.
	 *
	 * @param array<string, mixed> $motion The motion.
	 *
	 * @return array<string, string>|null The source motion and its body.
	 */
	private function forwardedFrom(array $motion): ?array {
		$notes = self::notes(motion: $motion, title: 'Doorgestuurd van');
		if ($notes === []) {
			return null;
		}

		$sourceId = (string)($notes[0]['sourceMotionId'] ?? '');
		$bodyId   = ($this->bodyOfMotion(motionId: $sourceId) ?? '');

		return [
			'motionId'    => $sourceId,
			'bodyId'      => $bodyId,
			'bodyName'    => $this->names()->nameOf(bodyId: $bodyId),
			'forwardedAt' => (string)($notes[0]['forwardedAt'] ?? ''),
		];

	}//end forwardedFrom()

	/**
	 * The decoded bodies of a motion's notes with one title.
	 *
	 * @param array<string, mixed> $motion The motion.
	 * @param string               $title  The note title.
	 *
	 * @return list<array<string, mixed>> The decoded note bodies; unreadable notes are skipped.
	 */
	private static function notes(array $motion, string $title): array {
		$found = [];
		foreach ((array)($motion['notes'] ?? []) as $note) {
			if (is_array($note) === false || ($note['title'] ?? null) !== $title) {
				continue;
			}

			$body = json_decode((string)($note['body'] ?? ''), true);
			if (is_array($body) === true) {
				$found[] = $body;
			}
		}

		return $found;

	}//end notes()

	/**
	 * The active governance bodies a motion can be forwarded to: all but its own.
	 *
	 * @param string|null $ownBodyId The motion's own body.
	 *
	 * @return list<array{id: string, name: string}> The bodies, by name.
	 */
	private function targets(?string $ownBodyId): array {
		$targets = [];
		foreach ($this->allBodies() as $body) {
			$target = self::asTarget(body: $body, ownBodyId: $ownBodyId);
			if ($target !== null) {
				$targets[] = $target;
			}
		}

		usort($targets, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

		return $targets;

	}//end targets()

	/**
	 * Every governance body the caller can read, serialised; none when they cannot be read.
	 *
	 * @return list<array<string, mixed>> The bodies.
	 */
	private function allBodies(): array {
		try {
			$this->objectService->setRegister('decidiq');
			$this->objectService->setSchema('governance-body');
			$entities = $this->objectService->findAll([]);
		} catch (Throwable) {
			return [];
		}

		return array_values(array_map(static fn ($entity): array => $entity->jsonSerialize(), $entities));

	}//end allBodies()

	/**
	 * A body as a forwarding target, or null for the motion's own body and an inactive one.
	 *
	 * @param array<string, mixed> $body      The serialised body.
	 * @param string|null          $ownBodyId The motion's own body.
	 *
	 * @return array{id: string, name: string}|null The target.
	 */
	private static function asTarget(array $body, ?string $ownBodyId): ?array {
		$id = (string)($body['id'] ?? ($body['@self']['id'] ?? ''));
		if ($id === '' || $id === $ownBodyId || ($body['active'] ?? true) === false) {
			return null;
		}

		$name = trim((string)($body['name'] ?? ''));
		if ($name === '') {
			$name = $id;
		}

		return ['id' => $id, 'name' => $name];

	}//end asTarget()

	/**
	 * The motion, read with the caller's rights, or null.
	 *
	 * @param string $motionId The motion's id.
	 *
	 * @return array<string, mixed>|null The motion.
	 */
	private function readMotion(string $motionId): ?array {
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('decision');
		$entity = $this->objectService->find($motionId);
		if ($entity === null) {
			return null;
		}

		$motion = $entity->getObject();
		if (($motion['decisionType'] ?? null) !== 'motion') {
			return null;
		}

		return $motion;

	}//end readMotion()

	/**
	 * The governance body of a motion's meeting, or null.
	 *
	 * @param string $motionId The motion's id.
	 *
	 * @return string|null The body's id.
	 */
	private function bodyOfMotion(string $motionId): ?string {
		if ($motionId === '') {
			return null;
		}

		try {
			$meetingId = $this->container->get(MotionLinkResolver::class)->resolveMeetingId(motionId: $motionId);
			if ($meetingId === null) {
				return null;
			}

			return $this->container->get(ParticipantResolver::class)->resolveGovernanceBodyId(meetingId: $meetingId);
		} catch (Throwable) {
			return null;
		}

	}//end bodyOfMotion()

	/**
	 * The body name reader.
	 *
	 * @return GovernanceBodyNames
	 */
	private function names(): GovernanceBodyNames {
		return new GovernanceBodyNames(objectService: $this->objectService);

	}//end names()
}//end class
