<?php

/**
 * Decidiq Voting Round Guard
 *
 * Per-meeting authorisation for the voting endpoints: the chair/secretary and
 * chair-only role checks, plus the motion-chain resolution that tells those
 * checks which meeting a voting round belongs to. Extracted from
 * VotingController so the controller stays a thin HTTP shell.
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

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\VotingRoundGuardInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Authorisation guard for the voting-round endpoints.
 *
 * Every check fails CLOSED: an unresolvable meeting falls back to the global
 * chair_group / system-admin check, and any failure yields a 401/403 response
 * instead of an exception.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.2
 *
 * Declarative expression tried (object-access-contract): the chair/secretary `$memberOf` rule of
 * MinutesAccessGuard on the voting round.
 * Why it fails:
 * - a voting round reaches its meeting through its motion (round -> motion decision -> meeting -> body), a
 *   chain `$memberOf` cannot walk.
 * - a participant without `nextcloudUserId` is matched on its owner, a fallback one `match` field cannot
 *   express.
 *
 * @psalm-api Reached through VotingRoundGuardInterface, so psalm sees no caller of its public methods.
 */
class VotingRoundGuard implements VotingRoundGuardInterface {
	use TranslatesText;

	/**
	 * Resolves a round's subject and meeting.
	 *
	 * @var VotingRoundSubjectResolver
	 */
	private readonly VotingRoundSubjectResolver $subjects;

	/**
	 * Constructor for VotingRoundGuard.
	 *
	 * @param IUserSession $userSession The user session
	 * @param IGroupManager $groupManager The group manager
	 * @param IAppConfig $appConfig The app config
	 * @param ParticipantResolver $participantResolver Per-meeting participant/role resolver
	 * @param ContainerInterface $container DI container (lazy-loads ObjectService)
	 * @param IL10N|null $l10n Translates the messages; null keeps the English source
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.2
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly IAppConfig $appConfig,
		private readonly ParticipantResolver $participantResolver,
		private readonly ContainerInterface $container,
		private readonly ?IL10N $l10n=null,
	) {
		$this->subjects = new VotingRoundSubjectResolver();
	}//end __construct()

	/**
	 * Require the current user to hold the chair/secretary role for a specific meeting.
	 *
	 * When $meetingId is provided, checks via ParticipantResolver::hasRole() that
	 * the caller holds a 'chair' or 'secretary' Participant role in that meeting's
	 * governance body — preventing cross-body privilege escalation in multi-council
	 * deployments.
	 *
	 * Falls back to the global chair_group / admin check when $meetingId is null.
	 *
	 * @param string|null $meetingId UUID of the meeting to scope the role check (optional)
	 *
	 * @return JSONResponse|null A 401/403 response on failure, null when authorised
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.2
	 */
	#[Override]
	public function requireChairOrSecretary(?string $meetingId = null): ?JSONResponse {
		return $this->requireRoles(
			meetingId: $meetingId,
			roles: ['chair', 'secretary'],
			meetingDenial: 'Chair or secretary role required for this meeting',
			globalDenial: 'Chair or secretary role required'
		);

	}//end requireChairOrSecretary()

	/**
	 * Require the current user to take part in a meeting: chair, secretary or member.
	 *
	 * Without a meeting id the global chair_group / admin check applies, as for the other checks.
	 *
	 * @param string|null $meetingId UUID of the meeting to scope the check (optional)
	 *
	 * @return JSONResponse|null A 401/403 response on failure, null when authorised
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function requireParticipant(?string $meetingId = null): ?JSONResponse {
		return $this->requireRoles(
			meetingId: $meetingId,
			roles: ['chair', 'secretary', 'member'],
			meetingDenial: 'Meeting participant role required for this meeting',
			globalDenial: 'Meeting participant role required'
		);

	}//end requireParticipant()

	/**
	 * Require the current user to hold the CHAIR role (not secretary) for a meeting.
	 *
	 * Used for the chair's casting vote on a tied round (voting-system spec):
	 * a casting vote is the chair's personal prerogative, so the secretary does
	 * not suffice. Per-meeting check via ParticipantResolver::hasRole(); when the
	 * meeting cannot be resolved, falls back to the existing global
	 * chair_group/admin check. Fail closed: any failure yields a 403.
	 *
	 * @param string|null $meetingId UUID of the meeting to scope the role check (optional)
	 *
	 * @return JSONResponse|null A 401/403 response on failure, null when authorised
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	#[Override]
	public function requireChair(?string $meetingId = null): ?JSONResponse {
		return $this->requireRoles(
			meetingId: $meetingId,
			roles: ['chair'],
			meetingDenial: 'Chair role required for a casting vote',
			globalDenial: 'Chair role required for a casting vote'
		);

	}//end requireChair()

	/**
	 * Shared role check: per-meeting when a meeting is known, global otherwise.
	 *
	 * @param string|null $meetingId UUID of the meeting to scope the role check
	 * @param string[] $roles Participant roles that satisfy the check
	 * @param string $meetingDenial Message for a failed per-meeting check
	 * @param string $globalDenial Message for a failed global check
	 *
	 * @return JSONResponse|null A 401/403 response on failure, null when authorised
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.2
	 */
	private function requireRoles(
		?string $meetingId,
		array $roles,
		string $meetingDenial,
		string $globalDenial,
	): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$denial = $globalDenial;
		if ($meetingId !== null) {
			$denial = $meetingDenial;
		}

		return $this->denialFor(uid: $user->getUID(), meetingId: $meetingId, roles: $roles, denial: $denial);
	}//end requireRoles()

	/**
	 * The 403 for a user who lacks the per-meeting role or, without a meeting, the global authority.
	 *
	 * @param string       $uid       The Nextcloud user id
	 * @param string|null  $meetingId The meeting scope, or null for the global check
	 * @param array<mixed> $roles     Roles accepted for the per-meeting check
	 * @param string       $denial    The message for a failed check
	 *
	 * @return JSONResponse|null A 403 response on failure, null when authorised
	 */
	private function denialFor(string $uid, ?string $meetingId, array $roles, string $denial): ?JSONResponse {
		if ($meetingId !== null) {
			$authorized = $this->participantResolver->hasRole(
				meetingId: $meetingId,
				nextcloudUid: $uid,
				roles: $roles
			);
			return $this->forbiddenUnless(allowed: $authorized, denial: $denial);
		}

		return $this->forbiddenUnless(allowed: $this->isGloballyAuthorized(uid: $uid), denial: $denial);
	}//end denialFor()

	/**
	 * A 403 carrying the message unless the check passed.
	 *
	 * @param bool   $allowed Whether the check passed
	 * @param string $denial  The message for a failed check
	 *
	 * @return JSONResponse|null A 403 response on failure, null when authorised
	 */
	private function forbiddenUnless(bool $allowed, string $denial): ?JSONResponse {
		if ($allowed === false) {
			return new JSONResponse(['message' => $denial], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end forbiddenUnless()

	/**
	 * Fallback authority check: the configured chair_group, or system admin.
	 *
	 * @param string $uid The Nextcloud user id
	 *
	 * @return bool True when the user holds global chair authority
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.2
	 */
	private function isGloballyAuthorized(string $uid): bool {
		$chairGroup = $this->appConfig->getValueString(AppIdentity::APP_ID, 'chair_group', '');

		if ($chairGroup !== '') {
			return $this->groupManager->isInGroup($uid, $chairGroup);
		}

		return $this->groupManager->isAdmin($uid);
	}//end isGloballyAuthorized()

	/**
	 * Resolve the meeting UUID linked to a voting round via motion relations.
	 *
	 * Handles motion rounds (round → motion → meeting) and amendment rounds
	 * (round → amendment → parent motion → meeting), honouring both the flat
	 * `meeting` property and structured relation entries on the motion.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return string|null The meeting UUID or null if not found
	 */
	#[Override]
	public function resolveMeetingIdFromVotingRound(string $votingRoundId): ?string {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');

			$round = $this->subjects->findData(objectService: $objectService, id: $votingRoundId, schema: 'voting-round');
			if ($round === null) {
				return null;
			}

			$meetingId = $this->subjects->meetingIdOfRound(objectService: $objectService, round: $round);
			if ($meetingId !== null) {
				return $meetingId;
			}

			// A stored round keeps the meeting it was opened in (the opener
			// checked the subject lies in that meeting), but OpenRegister does
			// not keep its `relations` list, so the subject chain above finds
			// nothing and the chair fell to the global check (403).
			return self::ownMeetingOf(round: $round);
		} catch (Throwable) {
			// Silently fall through to global check.
			return null;
		}

	}//end resolveMeetingIdFromVotingRound()

	/**
	 * The meeting a stored round names itself, as an id or an expanded object.
	 *
	 * @param array<string, mixed> $round The round.
	 *
	 * @return string|null The meeting UUID, or null when it names none.
	 */
	private static function ownMeetingOf(array $round): ?string {
		$ownMeeting = ($round['meeting'] ?? null);
		if (is_array($ownMeeting) === true) {
			$ownMeeting = ($ownMeeting['id'] ?? ($ownMeeting['uuid'] ?? null));
		}

		if (is_string($ownMeeting) === true && $ownMeeting !== '') {
			return $ownMeeting;
		}

		return null;
	}//end ownMeetingOf()

	/**
	 * Refuse opening a round on a subject outside the request's meeting.
	 *
	 * The chair/secretary check runs on the body's meetingId, so the motion (or
	 * the amendment's parent motion) must belong to that meeting, and a revote
	 * must reference a round on the same subject. Requests the open-round parser
	 * rejects (missing ids, unknown subjectType) and an unknown revote round are
	 * left to their 400. Fail closed: a subject without that meeting, or any
	 * lookup failure, is a 403.
	 *
	 * @param array<string,mixed> $params The open-round request parameters
	 *
	 * @return JSONResponse|null A 403 response when the subject lies outside the meeting, null otherwise
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	#[Override]
	public function requireSubjectInMeeting(array $params): ?JSONResponse {
		if ($this->subjectCheckApplies(params: $params) === false) {
			return null;
		}

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			return $this->subjectRefusal(objectService: $objectService, params: $params);
		} catch (Throwable) {
			return new JSONResponse(['message' => $this->translate(text: 'The motion does not belong to this meeting')], Http::STATUS_FORBIDDEN);
		}

	}//end requireSubjectInMeeting()

	/**
	 * Whether the open-round request names a meeting and a motion or amendment subject to check.
	 *
	 * @param array<string,mixed> $params The open-round request parameters
	 *
	 * @return bool True when the subject-in-meeting check applies
	 */
	private function subjectCheckApplies(array $params): bool {
		if (($params['meetingId'] ?? '') === '' || ($params['motionId'] ?? '') === '') {
			return false;
		}

		return in_array(($params['subjectType'] ?? 'motion'), ['motion', 'amendment'], true);

	}//end subjectCheckApplies()

	/**
	 * The 403 for a subject outside the request's meeting, or a revote of a round on another subject.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param array<string,mixed> $params The open-round request parameters (ids and subjectType present)
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 *
	 * @return JSONResponse|null The 403 response, or null when the subject is in the meeting
	 */
	private function subjectRefusal(object $objectService, array $params): ?JSONResponse {
		return $this->meetingRefusal(objectService: $objectService, params: $params)
			?? $this->revoteRefusal(objectService: $objectService, params: $params);
	}//end subjectRefusal()

	/**
	 * The round's subject relation: `{schema, id}` from subjectType (default motion) and motionId.
	 *
	 * @param array<string, mixed> $params The open-round parameters.
	 *
	 * @return array{schema: mixed, id: mixed} The subject.
	 */
	private static function subjectFrom(array $params): array {
		return ['schema' => ($params['subjectType'] ?? 'motion'), 'id' => $params['motionId']];
	}//end subjectFrom()

	/**
	 * A 403 when the subject does not belong to the meeting, or null.
	 *
	 * @param object               $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $params        The open-round parameters.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 */
	private function meetingRefusal(object $objectService, array $params): ?JSONResponse {
		$round = ['relations' => [self::subjectFrom(params: $params)]];
		if ($this->subjects->meetingIdOfRound(objectService: $objectService, round: $round) !== $params['meetingId']) {
			return new JSONResponse(['message' => $this->translate(text: 'The motion does not belong to this meeting')], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end meetingRefusal()

	/**
	 * A 403 when the round to revote is a round on another subject, or null.
	 *
	 * @param object               $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $params        The open-round parameters.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 */
	private function revoteRefusal(object $objectService, array $params): ?JSONResponse {
		$revoteOf = self::revoteId(params: $params);
		if ($revoteOf === '') {
			return null;
		}

		$subject = self::subjectFrom(params: $params);
		$tied    = $this->subjects->findData(objectService: $objectService, id: $revoteOf, schema: 'voting-round');
		if ($tied !== null && $this->subjects->subjectOf(round: $tied) !== $subject['schema'] . ':' . (string)$subject['id']) {
			return new JSONResponse(['message' => $this->translate(text: 'The revoted round is not a round on this motion')], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end revoteRefusal()

	/**
	 * The id of the round this one revotes, or ''.
	 *
	 * @param array<string, mixed> $params The open-round parameters.
	 *
	 * @return string The round id, or ''.
	 */
	private static function revoteId(array $params): string {
		$revoteOf = ($params['revoteOfRound'] ?? null);
		if (is_string($revoteOf) === false) {
			return '';
		}

		return $revoteOf;
	}//end revoteId()

}//end class
