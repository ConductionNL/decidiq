<?php

/**
 * Decidiq Open Voting Round Guard
 *
 * Refuses a new voting round on a motion or amendment that already has one
 * taking votes.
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
 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vrm-001-chair-opens-a-votinground-for-a-motion-in-lifecycle-voting
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IL10N;
use RuntimeException;

/**
 * One open voting round per subject.
 *
 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vrm-001-chair-opens-a-votinground-for-a-motion-in-lifecycle-voting
 */
class OpenVotingRoundGuard {
	use TranslatesParameterisedText;

	/**
	 * Constructor for OpenVotingRoundGuard.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's published object contract
	 * @param IL10N|null             $l10n          Translates the refusal; null keeps the English source
	 *
	 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vrm-001-chair-opens-a-votinground-for-a-motion-in-lifecycle-voting
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ?IL10N $l10n = null,
	) {
	}//end __construct()

	/**
	 * Refuse a second open round on the same motion or amendment: a round is
	 * open from its openedAt until it has a result or its closedAt has passed.
	 *
	 * @param string $subjectId   The motion or amendment UUID
	 * @param string $subjectType 'motion' or 'amendment'
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the subject already has an open round.
	 *
	 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vrm-001-chair-opens-a-votinground-for-a-motion-in-lifecycle-voting
	 */
	public function assertNoOpenRound(string $subjectId, string $subjectType): void {
		// Register, schema and limit go in the query itself: the object service is
		// shared, and setting its context here would leak into the opener's later reads.
		$relations = new ObjectRelationFilter();
		$filters = (['register' => 'decidiq', 'schema' => 'voting-round'] + $relations->filterFor(targetId: $subjectId));
		$rounds = $relations->matching(
			entities: $this->objectService->findAll(['filters' => $filters, 'limit' => 1000]),
			schema: $subjectType,
			targetId: $subjectId
		);
		foreach ($rounds as $roundEntity) {
			if (self::isOpen(round: $roundEntity->jsonSerialize()) === true) {
				throw new RuntimeException($this->translate(text: 'There is already an open voting round for this item.'));
			}
		}
	}//end assertNoOpenRound()

	/**
	 * Whether a round takes votes now: opened, no result, and no closedAt in the past.
	 *
	 * @param array<string, mixed> $round The voting round
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vrm-001-chair-opens-a-votinground-for-a-motion-in-lifecycle-voting
	 */
	private static function isOpen(array $round): bool {
		if (($round['openedAt'] ?? null) === null || ($round['result'] ?? null) !== null) {
			return false;
		}

		$closedAt = ($round['closedAt'] ?? null);
		return $closedAt === null || strtotime((string)$closedAt) > time();
	}//end isOpen()
}//end class
