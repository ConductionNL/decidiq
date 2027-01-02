<?php

/**
 * Decidiq Voting Recount Service
 *
 * Recounts a closed voting round once, marks a result that differs from the
 * stored counts as disputed, and lets the chair or secretary settle it.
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
 * @spec openspec/specs/vote-review-and-recount/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Decidiq\Activity\DecidiqProvider;
use OCA\Decidiq\Kernel\Contracts\VotingRecountServiceInterface;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Http;
use Override;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * Recounts a closed voting round and settles a disputed result.
 *
 * @spec openspec/specs/vote-review-and-recount/spec.md
 *
 * @psalm-api Reached through VotingRecountServiceInterface, so psalm sees no caller of its public methods.
 */
class VotingRecountService implements VotingRecountServiceInterface {

	/**
	 * The results a chair can settle a disputed round on.
	 *
	 * @var array<int, string>
	 */
	public const FINAL_RESULTS = ['adopted', 'rejected', 'tied', 'invalid'];

	/**
	 * The title of the note a recount writes.
	 *
	 * @var string
	 */
	public const NOTE_TITLE = 'Hertelverzoek';

	/**
	 * Constructor.
	 *
	 * @param VotingRoundResults     $results       Counts a round's ballots without saving
	 * @param ObjectServiceInterface $objectService OpenRegister object service
	 * @param ContainerInterface     $container     Resolves the activity publisher when needed
	 */
	public function __construct(
		private readonly VotingRoundResults $results,
		private readonly ObjectServiceInterface $objectService,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Recount a closed round once and compare it with the stored counts.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array{disputed: bool, result: string, note: array<string, mixed>} The outcome of the recount
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-001-chair-or-secretary-can-request-a-recount-after-votinground-closes
	 */
	#[Override]
	public function recount(string $votingRoundId): array {
		$round = $this->loadRound(votingRoundId: $votingRoundId);
		if (empty($round['closedAt']) === true) {
			throw new InvalidArgumentException('Recount can only be requested after the voting round is closed');
		}

		if (($round['votingMethod'] ?? '') === 'ranked-choice') {
			throw new InvalidArgumentException('A ranked-choice round cannot be recounted');
		}

		if (empty($round['recountRequestedAt']) === false) {
			throw new RuntimeException('This voting round was already recounted', Http::STATUS_CONFLICT);
		}

		$counted = $this->results->liveCounts(votingRoundId: $votingRoundId);
		if ($counted === null) {
			throw new RuntimeException('Voting round not found');
		}

		$note = self::comparison(round: $round, counted: $counted);
		$disputed = ($note['disputed'] === true);
		unset($note['disputed']);

		$round['recountRequestedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);
		$round['recountNote'] = json_encode($note, (JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		if ($disputed === true) {
			$round['result'] = 'disputed';
		}

		$this->save(round: $round);

		return ['disputed' => $disputed, 'result' => (string)($round['result'] ?? ''), 'note' => $note];
	}//end recount()

	/**
	 * Settle a disputed result with the chair's final result and counts.
	 *
	 * @param string              $votingRoundId The voting round UUID
	 * @param array<string,mixed> $final         finalResult and the corrected counts
	 * @param string              $actorName     Who settled it, for the activity entry
	 *
	 * @return array{result: string, votesFor: int, votesAgainst: int, votesAbstain: int} The settled round
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-003-chair-or-secretary-can-resolve-a-disputed-result
	 */
	#[Override]
	public function resolve(string $votingRoundId, array $final, string $actorName): array {
		$round = $this->loadRound(votingRoundId: $votingRoundId);
		if (($round['result'] ?? '') !== 'disputed') {
			throw new InvalidArgumentException('Only a disputed voting round can be resolved');
		}

		$finalResult = (string)($final['finalResult'] ?? '');
		if (in_array($finalResult, self::FINAL_RESULTS, true) === false) {
			throw new InvalidArgumentException('finalResult must be one of: '.implode(', ', self::FINAL_RESULTS));
		}

		foreach (['votesFor', 'votesAgainst', 'votesAbstain'] as $key) {
			if (isset($final[$key]) === true) {
				if (is_numeric($final[$key]) === false || (int)$final[$key] < 0) {
					throw new InvalidArgumentException($key.' must be a number of zero or more');
				}

				$round[$key] = (int)$final[$key];
			}
		}

		$round['result'] = $finalResult;
		$round['recountResolvedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);
		$this->save(round: $round);
		$this->publishResolved(round: $round, votingRoundId: $votingRoundId, actorName: $actorName);

		return [
			'result' => $finalResult,
			'votesFor' => (int)($round['votesFor'] ?? 0),
			'votesAgainst' => (int)($round['votesAgainst'] ?? 0),
			'votesAbstain' => (int)($round['votesAbstain'] ?? 0),
		];
	}//end resolve()

	/**
	 * Lay the stored counts beside the recounted ones.
	 *
	 * @param array<string,mixed> $round   The stored round
	 * @param array<string,int>   $counted The recounted ballots
	 *
	 * @return array<string,mixed> The note body, with a `disputed` flag the caller strips
	 */
	private static function comparison(array $round, array $counted): array {
		$original = [
			'For' => (int)($round['votesFor'] ?? 0),
			'Against' => (int)($round['votesAgainst'] ?? 0),
			'Abstain' => (int)($round['votesAbstain'] ?? 0),
		];
		$recount = [
			'For' => $counted['votesFor'],
			'Against' => $counted['votesAgainst'],
			'Abstain' => $counted['votesAbstain'],
		];

		if ($original === $recount) {
			return ['title' => self::NOTE_TITLE, 'message' => 'Hertelverzoek: geen afwijking gevonden', 'disputed' => false];
		}

		$note = ['title' => self::NOTE_TITLE];
		foreach ($original as $label => $value) {
			$note['original'.$label] = $value;
			$note['recount'.$label] = $recount[$label];
		}

		$note['disputed'] = true;

		return $note;
	}//end comparison()

	/**
	 * Load one round as an array.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array<string,mixed> The stored round
	 */
	private function loadRound(string $votingRoundId): array {
		$entity = $this->objectService->find(id: $votingRoundId, options: (new RegisterOptions())->find(schema: 'voting-round'));
		if ($entity === null) {
			throw new RuntimeException('Voting round not found');
		}

		return $entity->jsonSerialize();
	}//end loadRound()

	/**
	 * Save the round back.
	 *
	 * @param array<string,mixed> $round The round with its new values
	 *
	 * @return void
	 */
	private function save(array $round): void {
		$this->objectService->saveObject(
			object: $round,
			options: (new RegisterOptions())->save(schema: 'voting-round'),
			_rbac: false
		);
	}//end save()

	/**
	 * Log the settled result to the activity stream. The feed records the
	 * settlement and is no part of it, so a failure here is swallowed.
	 *
	 * @param array<string,mixed> $round         The settled round
	 * @param string              $votingRoundId The voting round UUID
	 * @param string              $actorName     Who settled it
	 *
	 * @return void
	 */
	private function publishResolved(array $round, string $votingRoundId, string $actorName): void {
		try {
			$this->container->get(ActivityPublisherService::class)->publishGovernanceEvent(
				activity: [
					'subject' => DecidiqProvider::SUBJECT_RECOUNT_RESOLVED,
					'title' => (string)($round['title'] ?? $votingRoundId),
					'status' => (string)($round['result'] ?? ''),
					'objectType' => 'voting-round',
					'objectUuid' => $votingRoundId,
					'segment' => '',
					'actor' => $actorName,
				]
			);
		} catch (Throwable) {
			return;
		}
	}//end publishResolved()
}//end class
