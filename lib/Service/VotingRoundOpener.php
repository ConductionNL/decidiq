<?php

/**
 * Decidiq Voting Round Opener
 *
 * Opening a voting round: the quorum check, the fail-closed preflight (rule
 * resolution, revote-once guard, parliamentary ordering, preset validation), the
 * round payload, the subject lifecycle transition, and the fail-soft
 * announcements that follow.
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
 * @spec openspec/specs/motion-amendment/spec.md
 * @spec openspec/specs/process-configuration/spec.md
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
 * The open-a-voting-round path, extracted from VotingService.
 *
 * @spec openspec/specs/voting-system/spec.md
 */
class VotingRoundOpener {
	use TranslatesParameterisedText;


	/**
	 * Parliamentary amendment ordering + subject/meeting resolution.
	 *
	 * @var AmendmentOrderService
	 */
	private readonly AmendmentOrderService $amendmentOrder;

	/**
	 * The meeting's type and body rules (quorum, vote threshold).
	 *
	 * @var MeetingRuleSource
	 */
	private readonly MeetingRuleSource $ruleSource;

	/**
	 * Builds, checks and saves the round: options, voting group and payload.
	 *
	 * @var VotingRoundWriter
	 */
	private readonly VotingRoundWriter $writer;

	/**
	 * Refuses a second open round on the same subject.
	 *
	 * @var OpenVotingRoundGuard
	 */
	private readonly OpenVotingRoundGuard $openRounds;

	/**
	 * Constructor for VotingRoundOpener.
	 *
	 * @param MotionService $motionService The motion service for lifecycle transitions
	 * @param ParticipantResolver $participantResolver Participant resolver for the quorum count
	 * @param VotingRoundPreflight $preflight Fail-closed preflight (rules, revote guard, presets)
	 * @param VotingOpenedNotifier $notifier Fail-soft announcements for a freshly opened round
	 * @param ObjectServiceInterface $objectService OpenRegister's published object contract (ADR-084)
	 * @param VotingGroupResolver|null $votingGroups Turns a voting group into the meeting's participants; null builds the default
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 * @param RecusalGuard|null $recusals Names the members recused on the round's matter; null skips the check
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function __construct(
		MotionService $motionService,
		ParticipantResolver $participantResolver,
		private readonly VotingRoundPreflight $preflight,
		private readonly VotingOpenedNotifier $notifier,
		ObjectServiceInterface $objectService,
		?VotingGroupResolver $votingGroups = null,
		private readonly ?IL10N $l10n = null,
		private readonly ?RecusalGuard $recusals = null,
	) {
		// ADR-084 replaced this class's `ContainerInterface $container`
		// parameter with `ObjectServiceInterface $objectService`, and replaced
		// AmendmentOrderService's `$container` with the same contract — but
		// this call site kept passing `container: $container`, a variable that
		// no longer exists. Constructing VotingRoundOpener therefore raised
		// "Undefined variable: $container" at REQUEST time, which is why
		// opening a round answered 500.
		$this->amendmentOrder = new AmendmentOrderService(motionService: $motionService, objectService: $objectService);

		$this->openRounds = new OpenVotingRoundGuard(objectService: $objectService, l10n: $l10n);
		$this->ruleSource = new MeetingRuleSource(objectService: $objectService, participantResolver: $participantResolver);
		$this->writer = new VotingRoundWriter(
			objectService: $objectService,
			preflight: $this->preflight,
			votingGroups: ($votingGroups ?? new VotingGroupResolver(participants: $participantResolver, objectService: $objectService, l10n: $l10n))
		);

	}//end __construct()

	/**
	 * Check whether quorum is met for a given meeting.
	 *
	 * The threshold is Meeting.quorumRequired, else the body's quorum, else
	 * the body's quorumRule over its current members (BodyQuorum). Members
	 * marked present or proxy count; with no attendance taken, every member
	 * who has not left counts.
	 *
	 * @param string $meetingId The meeting UUID
	 *
	 * @return bool True if quorum is met or no quorum is set
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-002-votes-follow-the-body-rules
	 */
	public function checkQuorum(string $meetingId): bool {
		return $this->ruleSource->quorumMet(meetingId: $meetingId);
	}//end checkQuorum()

	/**
	 * Open a VotingRound, optionally with preset participant UUIDs.
	 *
	 * Parliamentary ordering (motion-amendment spec, fail closed):
	 * - subjectType 'motion': rejected while any amendment of the motion is still
	 *   in an in-flight lifecycle (draft/proposed/deliberating/voting) — amendments
	 *   are voted before the main motion.
	 * - subjectType 'amendment': $motionId is the AMENDMENT UUID; rejected when a
	 *   sibling amendment earlier in the configured order (votingOrder ascending,
	 *   unordered last by submittedAt) is still undecided.
	 *
	 * @param VotingRoundRequest $request The subject, meeting, method, secrecy and optional parts
	 *
	 * @return array<string,mixed> The created voting round object with excludedPresetUuids key if any UUIDs were excluded
	 *
	 * @throws RuntimeException When quorum is not met, the revote guard fails, the amendment ordering rule is
	 *                          violated, or the lifecycle transition fails. A rule or subjectType value
	 *                          outside its enum is refused with an InvalidArgumentException from the
	 *                          preflight (fail closed).
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 * @spec openspec/specs/motion-amendment/spec.md
	 * @spec openspec/specs/process-configuration/spec.md
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice
	 * @spec openspec/changes/bodies-substitute-mandate-swap/specs/meeting-attendees/spec.md#requirement-req-msw-002-while-a-substitution-is-active-the-substitute-votes-for-the-seat
	 * @spec openspec/changes/archive/2026-11-20-capability-rows-get-requirements/specs/meeting-management/spec.md#requirement-a-body-limits-which-voting-methods-its-meetings-may-use
	 */
	public function openVotingRound(VotingRoundRequest $request): array {
		$resolution = $this->preflightRound(request: $request);
		$result = $this->saveRound(request: $request, resolution: $resolution);

		if ($request->isFreshRound() === true) {
			$this->preflight->transitionSubjectToVoting(subjectId: $request->motionId, subjectType: $request->rules()->subjectType);
		}

		// Fail-soft announcements: the activity-feed entry and the
		// preference-aware "pending vote" notifications (user-settings spec),
		// fanned out to each participant's active absence delegate.
		$this->notifier->announce(
			round: $result,
			subject: [
				'motionId'    => $request->motionId,
				'meetingId'   => $request->meetingId,
				'closedAt'    => $request->closedAt(),
				'subjectType' => $request->rules()->subjectType,
			]
		);

		return $result;
	}//end openVotingRound()

	/**
	 * Every check that runs before a round is written, in order, and what
	 * they resolve: the rules, the quorum and the round's options.
	 *
	 * @param VotingRoundRequest $request The round request
	 *
	 * @return array{rules: array<string, mixed>, quorumWith: mixed, options: mixed}
	 */
	private function preflightRound(VotingRoundRequest $request): array {
		// Resolution order per rule: the chair's pick (non-null), then the meeting
		// type's threshold, then the template of the body (named, else the
		// meeting's), then the built-in default. Unknown values are rejected.
		$bodyId = ($request->rules()->governanceBodyId ?? $this->ruleSource->bodyIdOf(meetingId: $request->meetingId));
		$rules = $this->resolveRoundRules(request: $request, bodyId: $bodyId);

		// The body may limit the methods its meetings use; checked before anything is written.
		$this->preflight->assertMethodAllowed(governanceBodyId: $bodyId, votingMethod: $request->votingMethod);
		$quorumWith = $this->quorumOrRefuse(meetingId: $request->meetingId);
		$this->openRounds->assertNoOpenRound(subjectId: $request->motionId, subjectType: $request->rules()->subjectType);
		$this->assertRevoteOnce(request: $request);

		// Checked before anything is written, so a refusal leaves no round.
		$options = $this->writer->roundOptions(request: $request, tieBreakRule: (string)$rules['tieBreakRule']);
		$this->assertParliamentaryOrder(request: $request);

		return ['rules' => $rules, 'quorumWith' => $quorumWith, 'options' => $options];
	}//end preflightRound()

	/**
	 * The round's rules, resolved against the body and meeting type.
	 *
	 * @param VotingRoundRequest $request The round request
	 * @param string|null        $bodyId  The governance body the round falls under
	 *
	 * @return array<string, mixed>
	 */
	private function resolveRoundRules(VotingRoundRequest $request, ?string $bodyId): array {
		$roundRules = $request->rules();

		return $this->preflight->resolveRules(
			governanceBodyId: $bodyId,
			given: [
				'voteThreshold'      => ($roundRules->voteThreshold ?? $this->ruleSource->meetingTypeThreshold(meetingId: $request->meetingId)),
				'abstentionHandling' => $roundRules->abstentionHandling,
				'tieBreakRule'       => $roundRules->tieBreakRule,
			],
			subjectType: $roundRules->subjectType
		);
	}//end resolveRoundRules()

	/**
	 * Revote-once guard: the referenced round must be a tied revote-rule round
	 * that has not been revoted before (fail closed on every mismatch).
	 *
	 * @param VotingRoundRequest $request The round request
	 *
	 * @return void
	 */
	private function assertRevoteOnce(VotingRoundRequest $request): void {
		$revoteOfRoundId = $request->revoteOfRoundId();
		if ($revoteOfRoundId !== null) {
			$this->preflight->assertRevoteAllowed(revoteOfRoundId: $revoteOfRoundId);
		}
	}//end assertRevoteOnce()

	/**
	 * Parliamentary ordering (motion-amendment spec) applies to fresh rounds
	 * only: a revote re-opens a question that was already in order and never
	 * left 'voting'.
	 *
	 * @param VotingRoundRequest $request The round request
	 *
	 * @return void
	 */
	private function assertParliamentaryOrder(VotingRoundRequest $request): void {
		if ($request->isFreshRound() === true) {
			$this->amendmentOrder->assertOrdering(subjectId: $request->motionId, subjectType: $request->rules()->subjectType);
		}
	}//end assertParliamentaryOrder()

	/**
	 * Write the round with its participants.
	 *
	 * A voting group stands for its members who are participants of this
	 * meeting (REQ-VGP-002); refused before anything is written when it cannot
	 * be used. Its left-out members are reported (REQ-VGP-005). Preset UUIDs
	 * are validated against active memberships; the eligible ones become
	 * participant relations, a substituted seat as its substitute (REQ-MSW-002).
	 *
	 * @param VotingRoundRequest                                                  $request    The round request
	 * @param array{rules: array<string, mixed>, quorumWith: mixed, options: mixed} $resolution What the preflight resolved
	 *
	 * @return array<string, mixed>
	 */
	private function saveRound(VotingRoundRequest $request, array $resolution): array {
		$meetingId = $request->meetingId;
		$group = $this->writer->groupParticipants(request: $request, governanceBodyId: $request->rules()->governanceBodyId);
		$presetIds = $this->presetIdsFor(request: $request, group: $group);
		$split = $this->preflight->splitPresetParticipants(meetingId: $meetingId, presetIds: $presetIds);
		$resolution['presets'] = $this->withoutRecused(request: $request, split: $split);
		$resolution['eligibleVoters'] = $this->ruleSource->eligibleVoters(meetingId: $meetingId, resolution: $resolution);

		return $this->writer->save(resolution: $resolution, request: $request, excludedGroupMembers: ($group['excluded'] ?? []));
	}//end saveRound()

	/**
	 * Leave the members recused on the round's matter out of its eligible participants (REQ-COIR-002).
	 *
	 * They move to the excluded ones, so quorum and an absolute majority are worked out against the
	 * people who may vote.
	 *
	 * @param VotingRoundRequest                    $request The round request
	 * @param array<string, array<int, string>>     $split   The preset participants split into `eligible` and `excluded`
	 *
	 * @return array<string, array<int, string>>
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
	 */
	private function withoutRecused(VotingRoundRequest $request, array $split): array {
		$eligible = array_values($split['eligible']);
		if ($this->recusals === null || $eligible === []) {
			return $split;
		}

		$round   = ['relations' => [['schema' => $request->rules()->subjectType, 'id' => $request->motionId]]];
		$recused = $this->recusals->recusedAmong(round: $round, participantIds: $eligible);

		return [
			'eligible' => array_values(array_diff($eligible, $recused)),
			'excluded' => array_merge($split['excluded'], $recused),
		];
	}//end withoutRecused()

	/**
	 * The seat holders the round is preset with: the voting group's members,
	 * else the request's own presets.
	 *
	 * @param VotingRoundRequest        $request The round request
	 * @param array<string, mixed>|null $group   The voting group's participants, or null
	 *
	 * @return array<int, string>
	 */
	private function presetIdsFor(VotingRoundRequest $request, ?array $group): array {
		$chosen = ($group['participantIds'] ?? $request->presetParticipantIds());

		return $this->ruleSource->seatHoldersFor(meetingId: $request->meetingId, participantIds: $chosen);
	}//end presetIdsFor()

	/**
	 * The quorum outcome; refused when the meeting has no quorum.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return mixed What checkQuorum() reported.
	 *
	 * @throws RuntimeException When quorum is not reached.
	 *
	 * @spec openspec/changes/bodies-substitute-mandate-swap/specs/meeting-attendees/spec.md#requirement-req-msw-002-while-a-substitution-is-active-the-substitute-votes-for-the-seat
	 */
	private function quorumOrRefuse(string $meetingId): mixed {
		$quorumWith = $this->checkQuorum(meetingId: $meetingId);
		if ($quorumWith === false) {
			throw new RuntimeException($this->translate(text: 'Quorum not reached'));
		}

		return $quorumWith;
	}//end quorumOrRefuse()
}//end class
