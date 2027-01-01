<?php

/**
 * Decidiq Voting Round Writer
 *
 * Builds and saves a voting round for VotingRoundOpener: the round's options,
 * the participants a voting group stands for, and the saved payload with the
 * presets and group members it left out.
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
 * @spec openspec/specs/voting-system/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * The options, voting group and saved payload of a new voting round.
 *
 * @spec openspec/specs/voting-system/spec.md
 */
class VotingRoundWriter {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Saves the round
	 * @param VotingRoundPreflight   $preflight     Reads a tied round's options for a ranked revote
	 * @param VotingGroupResolver    $votingGroups  Turns a voting group into the meeting's participants
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly VotingRoundPreflight $preflight,
		private readonly VotingGroupResolver $votingGroups,
	) {
	}//end __construct()

	/**
	 * Save the round and answer it as an array, with the presets and group members it left out.
	 *
	 * @param array<string, mixed>             $resolution           rules, quorumWith, presets (eligible, excluded), eligibleVoters and options.
	 * @param VotingRoundRequest               $request              The request.
	 * @param array<int, array<string, mixed>> $excludedGroupMembers The group members left out (REQ-VGP-005).
	 *
	 * @return array<string, mixed> The saved round.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function save(array $resolution, VotingRoundRequest $request, array $excludedGroupMembers): array {
		$payload = (new VotingRoundResolution(
			rules: $resolution['rules'],
			quorumWith: $resolution['quorumWith'],
			participantIds: $resolution['presets']['eligible'],
			eligibleVoters: (int)($resolution['eligibleVoters'] ?? 0)
		))->roundPayload(request: $request);
		$votingRound = $this->withOptions(votingRound: $payload, options: $resolution['options']);

		$created = $this->objectService->saveObject(
			object: $votingRound,
			options: (new RegisterOptions())->save(schema: 'voting-round')
		);

		// ObjectService::saveObject() returns an ObjectEntity; normalise to an array so the
		// declared `: array` return type holds and callers can subscript the result.
		$result = $this->withExcludedPresets(
			result: (new SavedObjectNormaliser())->toArray(saved: $created, fallback: $votingRound),
			excluded: $resolution['presets']['excluded']
		);

		return $this->withExcludedGroupMembers(result: $result, excluded: $excludedGroupMembers);
	}//end save()

	/**
	 * The round payload with its options, when it has any.
	 *
	 * @param array<string, mixed> $votingRound The round payload.
	 * @param array<mixed>         $options     The round's options.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-10-10-bodies-substitute-mandate-swap/specs/meeting-attendees/spec.md#requirement-req-msw-002-while-a-substitution-is-active-the-substitute-votes-for-the-seat
	 */
	private function withOptions(array $votingRound, array $options): array {
		if ($options !== []) {
			$votingRound['options'] = $options;
		}

		return $votingRound;
	}//end withOptions()

	/**
	 * The created round with the preset participants that were not eligible, when there are any.
	 *
	 * @param array<string, mixed> $result   The created round.
	 * @param array<mixed>         $excluded The preset ids left out.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-10-10-bodies-substitute-mandate-swap/specs/meeting-attendees/spec.md#requirement-req-msw-002-while-a-substitution-is-active-the-substitute-votes-for-the-seat
	 */
	private function withExcludedPresets(array $result, array $excluded): array {
		if (count($excluded) > 0) {
			$result['excludedPresetUuids'] = $excluded;
		}

		return $result;
	}//end withExcludedPresets()

	/**
	 * The preset split without the members recused on the round's matter (REQ-COIR-002).
	 *
	 * @param array{type: string, id: string}   $subject The voted motion or amendment
	 * @param array<string, array<int, string>> $split   The preset participants split into `eligible` and `excluded`
	 *
	 * @return array<string, array<int, string>>
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
	 */
	public function withoutRecused(array $subject, array $split): array {
		return $this->votingGroups->withoutRecused(subject: $subject, split: $split);
	}//end withoutRecused()

	/**
	 * The participants among `$participantIds` that are recused on the round's matter (REQ-COIR-002).
	 *
	 * @param array{type: string, id: string} $subject        The voted motion or amendment
	 * @param array<int, string>              $participantIds The Participant ids to check
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
	 */
	public function recusedOf(array $subject, array $participantIds): array {
		return $this->votingGroups->recusedOf(subject: $subject, participantIds: $participantIds);
	}//end recusedOf()

	/**
	 * The participants and left-out members of the round's voting group, or null when it names none.
	 *
	 * @param VotingRoundRequest $request          The request.
	 * @param string|null        $governanceBodyId The body the request names, or null for the meeting's.
	 *
	 * @return array{participantIds: list<string>, excluded: list<array{id: string, name: string}>}|null
	 *
	 * @throws InvalidArgumentException When the group cannot be used for this round.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-groups-chosen-when-a-round-opens/specs/voting-group-presets/spec.md#requirement-req-vgp-002-chair-can-select-a-voting-group-preset-when-opening-a-votinground
	 */
	public function groupParticipants(VotingRoundRequest $request, ?string $governanceBodyId): ?array {
		$groupId = $request->votingGroupId();
		if ($groupId === null) {
			return null;
		}

		return $this->votingGroups->resolve(groupId: $groupId, meetingId: $request->meetingId, bodyId: $governanceBodyId);
	}//end groupParticipants()

	/**
	 * The created round with the voting group's left-out members, when there are any.
	 *
	 * Their ids join `excludedPresetUuids`, and `excludedGroupMembers` carries
	 * their names, so the panel can say who was left out (REQ-VGP-005).
	 *
	 * @param array<string, mixed>                  $result   The created round.
	 * @param list<array{id: string, name: string}> $excluded The left-out members.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-groups-chosen-when-a-round-opens/specs/voting-group-presets/spec.md#requirement-req-vgp-005-the-chair-sees-who-a-voting-group-left-out
	 */
	private function withExcludedGroupMembers(array $result, array $excluded): array {
		if ($excluded === []) {
			return $result;
		}

		$result['excludedPresetUuids'] = array_values(
			array_merge(($result['excludedPresetUuids'] ?? []), array_column($excluded, 'id'))
		);
		$result['excludedGroupMembers'] = $excluded;

		return $result;
	}//end withExcludedGroupMembers()

	/**
	 * The options a round opens with: the requested ones for a ranked-choice
	 * round (REQ-PRF-001), or the tied options of the round a ranked revote
	 * repeats (REQ-RPB-001); none for any other method. Options that do not
	 * fit the method are refused with an InvalidArgumentException from
	 * RankedBallotRules.
	 *
	 * @param VotingRoundRequest $request      The request: method, requested options and revote reference.
	 * @param string             $tieBreakRule The round's resolved tie-break rule.
	 *
	 * @return array<int, array<string, string>> The checked options.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice
	 */
	public function roundOptions(VotingRoundRequest $request, string $tieBreakRule): array {
		$requested = $request->rules()->options;
		if ($request->isFreshRound() === false && $request->votingMethod === RankedBallotRules::METHOD) {
			$requested = ($this->preflight->tiedOptionsOf(revoteOfRoundId: (string)$request->revoteOfRoundId()) ?? $requested);
		}

		return (new RankedBallotRules())->openingOptions(
			votingMethod: $request->votingMethod,
			options: $requested,
			tieBreakRule: $tieBreakRule
		);
	}//end roundOptions()
}//end class
