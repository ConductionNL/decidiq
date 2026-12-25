<?php

/**
 * Decidiq Voting Round Preflight
 *
 * The fail-closed checks and preparations that precede persisting a voting
 * round: resolving and validating the configurable voting rules, the
 * revote-once guard, preset-participant validation, and the guarded subject
 * lifecycle transition.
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
 * @spec openspec/specs/voting-system/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Fail-closed preflight for opening a voting round.
 *
 * Process-configuration: the resolution order per rule is caller value
 * (non-null) -> body template default -> built-in default. Unknown values are
 * rejected, never silently defaulted.
 *
 * @spec openspec/specs/voting-system/spec.md
 * @spec openspec/specs/process-configuration/spec.md
 */
class VotingRoundPreflight {
	use TranslatesParameterisedText;

	/**
	 * Accepted subject types for a voting round.
	 *
	 * ADR-005 turned these from schema slugs into `decisionType` discriminator
	 * values on the unified `decision` schema. The refusal below must therefore
	 * stay ahead of any register access: a value that reaches a schema lookup
	 * on a retired slug raises DoesNotExistException, which the 400 mapper does
	 * not catch, so the endpoint answers 500 instead of 400.
	 *
	 * @var string[]
	 */
	private const SUBJECT_TYPES = ['motion', 'amendment'];

	/**
	 * Constructor for VotingRoundPreflight.
	 *
	 * @param LoggerInterface $logger The logger
	 * @param MotionService $motionService The motion service for lifecycle transitions
	 * @param ParticipantResolver $participantResolver Participant resolver for preset validation
	 * @param ProcessTemplateService $templateService Resolves a body's template voting-rule defaults
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly MotionService $motionService,
		private readonly ParticipantResolver $participantResolver,
		private readonly ProcessTemplateService $templateService,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Resolve the effective voting rules and validate them (fail closed).
	 *
	 * @param string|null $governanceBodyId Body opening the round; its process template supplies defaults
	 * @param array<string,string|null> $given Caller-supplied `voteThreshold`, `abstentionHandling` and `tieBreakRule`, each null when not given
	 * @param string $subjectType What is being voted: 'motion' or 'amendment'
	 *
	 * @return array<string,string> The effective voteThreshold, abstentionHandling and tieBreakRule
	 *
	 * @throws InvalidArgumentException When a rule or subjectType value is not in its enum
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 * @spec openspec/specs/process-configuration/spec.md
	 */
	public function resolveRules(?string $governanceBodyId, array $given, string $subjectType): array {
		$voteThreshold      = ($given['voteThreshold'] ?? null);
		$abstentionHandling = ($given['abstentionHandling'] ?? null);
		$tieBreakRule       = ($given['tieBreakRule'] ?? null);
		$template = $this->templateService->resolveVotingRuleForBody(governanceBodyId: $governanceBodyId);

		$rules = [
			'voteThreshold' => ($voteThreshold ?? ($template['voteThreshold'] ?? 'simple-majority')),
			'abstentionHandling' => ($abstentionHandling ?? ($template['abstentionHandling'] ?? 'exclude')),
			'tieBreakRule' => ($tieBreakRule ?? ($template['tieBreakRule'] ?? 'rejected')),
		];

		$this->assertInEnum(name: 'voteThreshold', value: $rules['voteThreshold'], allowed: VotingService::VOTE_THRESHOLDS);
		$this->assertInEnum(name: 'abstentionHandling', value: $rules['abstentionHandling'], allowed: VotingService::ABSTENTION_MODES);
		$this->assertInEnum(name: 'tieBreakRule', value: $rules['tieBreakRule'], allowed: VotingService::TIE_BREAK_RULES);
		$this->assertInEnum(name: 'subjectType', value: $subjectType, allowed: self::SUBJECT_TYPES);

		return $rules;
	}//end resolveRules()

	/**
	 * Refuse a voting method the meeting's body does not allow.
	 *
	 * A body that declares no allowed methods, or no body at all, allows every
	 * method. A body that cannot be read refuses rather than lets any method through.
	 *
	 * @param string|null $governanceBodyId The body the meeting belongs to, or null.
	 * @param string      $votingMethod     The requested method.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the body does not allow the method; the message names the allowed ones.
	 * @throws RuntimeException When the body cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-20-capability-rows-get-requirements/specs/meeting-management/spec.md#requirement-a-body-limits-which-voting-methods-its-meetings-may-use
	 */
	public function assertMethodAllowed(?string $governanceBodyId, string $votingMethod): void {
		$allowed = $this->allowedMethodsOf(governanceBodyId: $governanceBodyId);
		if ($allowed === [] || in_array($votingMethod, $allowed, true) === true) {
			return;
		}

		throw new InvalidArgumentException(
			sprintf(
				"Voting method '%s' is not allowed in this body. Allowed: %s",
				$votingMethod,
				implode(', ', $allowed)
			)
		);
	}//end assertMethodAllowed()

	/**
	 * The voting methods a body allows; empty when it declares none.
	 *
	 * @param string|null $governanceBodyId The body, or null.
	 *
	 * @return list<string> The allowed methods.
	 *
	 * @throws RuntimeException When the body cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-20-capability-rows-get-requirements/specs/meeting-management/spec.md#requirement-a-body-limits-which-voting-methods-its-meetings-may-use
	 */
	public function allowedMethodsOf(?string $governanceBodyId): array {
		if ($governanceBodyId === null || $governanceBodyId === '') {
			return [];
		}

		try {
			$body = $this->objectService->find(id: $governanceBodyId, options: new ObjectFindOptions(register: 'decidiq', schema: 'governance-body'));
		} catch (Throwable $e) {
			throw new RuntimeException($this->translate(text: 'Cannot open voting round: the governance body could not be read'), 0, $e);
		}

		return self::declaredMethods(body: $body);
	}//end allowedMethodsOf()

	/**
	 * The voting methods a body declares, as non-empty strings.
	 *
	 * @param object|null $body The governance body, null when not found.
	 *
	 * @return list<string> The declared methods.
	 */
	private static function declaredMethods(?object $body): array {
		$declared = [];
		if ($body !== null) {
			$declared = (array)($body->jsonSerialize()['allowedVotingMethods'] ?? []);
		}

		return array_values(array_filter($declared, static fn (mixed $method): bool => is_string($method) === true && $method !== ''));
	}//end declaredMethods()

	/**
	 * Reject a value that is not in its enum (fail closed).
	 *
	 * @param string $name The rule name, used in the message
	 * @param mixed $value The effective value
	 * @param string[] $allowed The accepted values
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the value is not accepted
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function assertInEnum(string $name, mixed $value, array $allowed): void {
		if (in_array($value, $allowed, true) === true) {
			return;
		}

		throw new InvalidArgumentException("Unknown {$name} '{$value}'");
	}//end assertInEnum()

	/**
	 * Guard the single permitted revote of a tied round (fail closed).
	 *
	 * A revote is only allowed when the referenced round exists, was tallied
	 * 'tied', carries tieBreakRule 'revote', and has not already been revoted
	 * (no other round references it via revoteOfRound). Every mismatch throws.
	 *
	 * @param string $revoteOfRoundId The tied round UUID being revoted
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the revote guard fails
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function assertRevoteAllowed(string $revoteOfRoundId): void {
		$originalEntity = $this->objectService->find(
			id: $revoteOfRoundId,
			options: new ObjectFindOptions(register: 'decidiq', schema: 'voting-round')
		);
		if ($originalEntity === null) {
			throw new RuntimeException($this->translate(text: 'Revote refused: round %s not found', parameters: [$revoteOfRoundId]));
		}

		$this->assertTiedForRevote(original: $originalEntity->jsonSerialize());
		$this->assertNotRevotedYet(revoteOfRoundId: $revoteOfRoundId);
	}//end assertRevoteAllowed()

	/**
	 * Refuse a revote of a round that is not tied or whose tie-break rule is not 'revote'.
	 *
	 * @param array<string, mixed> $original The referenced round.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the round cannot be revoted.
	 */
	private function assertTiedForRevote(array $original): void {
		if (($original['result'] ?? null) !== 'tied') {
			throw new RuntimeException($this->translate(text: 'Revote refused: the referenced round is not tied'));
		}

		if (($original['tieBreakRule'] ?? 'rejected') !== 'revote') {
			throw new RuntimeException($this->translate(text: "Revote refused: the referenced round's tie-break rule is not 'revote'"));
		}
	}//end assertTiedForRevote()

	/**
	 * Refuse a second revote of the same round: no other round may already reference it.
	 *
	 * @param string $revoteOfRoundId The tied round.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the round was revoted already.
	 */
	private function assertNotRevotedYet(string $revoteOfRoundId): void {
		// The "once" guarantee: no other round may already reference this round.
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('voting-round');
		$existingRevotes = $this->objectService->findAll(['filters' => ['revoteOfRound' => $revoteOfRoundId]]);
		foreach ($existingRevotes as $revoteEntity) {
			$revote = $revoteEntity->jsonSerialize();
			if (($revote['revoteOfRound'] ?? null) === $revoteOfRoundId) {
				throw new RuntimeException($this->translate(text: 'Revote refused: this round has already been revoted once'));
			}
		}
	}//end assertNotRevotedYet()

	/**
	 * The options a revote of a tied ranked round offers: the tied ones only
	 * (REQ-RPB-001). Null when the tied round is not a ranked round, so the
	 * caller keeps the options it was given.
	 *
	 * @param string $revoteOfRoundId The tied round's UUID.
	 *
	 * @return array<int, array<string, mixed>>|null The tied options, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-rpb-001-a-tie-in-a-ranked-round-follows-the-rounds-tie-break-rule
	 */
	public function tiedOptionsOf(string $revoteOfRoundId): ?array {
		$entity = $this->objectService->find(id: $revoteOfRoundId, options: new ObjectFindOptions(register: 'decidiq', schema: 'voting-round'));
		$original = [];
		if ($entity !== null) {
			$original = $entity->jsonSerialize();
		}

		if (($original['votingMethod'] ?? '') !== RankedBallotRules::METHOD) {
			return null;
		}

		$tiedKeys = self::firstRankKeys(rankingResult: (array)($original['rankingResult'] ?? []));

		return array_values(
			array_filter(
				(array)($original['options'] ?? []),
				static fn (mixed $option): bool => is_array($option) === true && in_array((string)($option['key'] ?? ''), $tiedKeys, true) === true
			)
		);
	}//end tiedOptionsOf()

	/**
	 * The option keys that share first place in a ranking result.
	 *
	 * @param array<int|string, mixed> $rankingResult The round's ranking rows.
	 *
	 * @return list<string>
	 */
	private static function firstRankKeys(array $rankingResult): array {
		$keys = [];
		foreach ($rankingResult as $row) {
			if (is_array($row) === true && (int)($row['rank'] ?? 0) === 1) {
				$keys[] = (string)($row['key'] ?? '');
			}
		}

		return $keys;
	}//end firstRankKeys()

	/**
	 * Split preset participant UUIDs into the eligible ones (active members of
	 * the meeting) and the excluded ones.
	 *
	 * @param string $meetingId The meeting UUID
	 * @param array<string> $presetIds The requested preset participant UUIDs
	 *
	 * @return array<string, array<int, string>> Keys: `eligible` and `excluded`.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function splitPresetParticipants(string $meetingId, array $presetIds): array {
		if (count($presetIds) === 0) {
			return ['eligible' => [], 'excluded' => []];
		}

		$participantArrays = $this->participantResolver->resolveMeetingParticipants(meetingId: $meetingId);
		$activeMembers = array_column($participantArrays, 'id', 'id');

		$excluded = [];
		foreach ($presetIds as $uuid) {
			if (isset($activeMembers[$uuid]) === false) {
				$excluded[] = $uuid;
			}
		}

		return [
			'eligible' => array_diff($presetIds, $excluded),
			'excluded' => $excluded,
		];

	}//end splitPresetParticipants()

	/**
	 * Transition the subject lifecycle to 'voting' via the guarded state machine.
	 *
	 * @param string $subjectId The motion or amendment UUID
	 * @param string $subjectType 'motion' or 'amendment'
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the transition is not legal
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function transitionSubjectToVoting(string $subjectId, string $subjectType): void {
		try {
			$this->motionService->transitionLifecycle(
				objectId: $subjectId,
				objectType: $subjectType,
				newState: 'voting',
				actorId: 'system',
			);
		} catch (InvalidArgumentException $e) {
			throw new RuntimeException('Cannot open voting round: ' . $e->getMessage(), 0, $e);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: failed to transition motion lifecycle', ['error' => $e->getMessage()]);
		}//end try

	}//end transitionSubjectToVoting()
}//end class
