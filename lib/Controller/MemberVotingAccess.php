<?php

/**
 * Decidiq Member Voting Access
 *
 * Who may read a member's voting statistics and history: the member, an admin or the body's chair.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The access rule the voting statistics and the voting history endpoints share.
 *
 * The using controller holds `$groupManager`, `$objectService` and `$slugResolver`, uses
 * `TranslatesText` and `HttpStatuses`, and extends Controller.
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */
trait MemberVotingAccess {

	/**
	 * The canonical slug of the register participants live in.
	 *
	 * Canonical, and deliberately not what the read uses. This app's own
	 * `Repair\MigrateRegisterSlug` renames the register from `decidesk` to
	 * `decidiq` per instance, so both names are live across the estate and
	 * neither is safe written as a literal. Resolve it and read with the answer.
	 *
	 * @var string
	 */
	private const PARTICIPANT_REGISTER = 'decidiq';

	/**
	 * The body scope that holds its chair, vice-chair and secretary.
	 *
	 * @var string
	 */
	private const PRESIDING_SCOPE = 'signatory';

	/**
	 * Prefix of the per-body scope groups, as GovernanceScopeGuard::scopeGroupId() builds them.
	 *
	 * @var string
	 */
	private const SCOPE_GROUP_PREFIX = 'decidesk:body:';

	/**
	 * The refusal when the participant register is unavailable or the caller may not
	 * see this participant's statistics (not theirs and not an admin), else null.
	 *
	 * @param string $participantId The participant.
	 * @param string $uid           The caller.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	private function accessRefusal(string $participantId, string $uid): ?JSONResponse {
		// Which slug the participant register carries HERE, resolved once for
		// the request. An absence is NOT "not your stats": answering 403 for a
		// register that is not on the instance is exactly the silent recolouring
		// `ownsParticipant()` narrows its catch to avoid, and it would deny every
		// non-admin their own statistics with no way to tell why.
		$registerSlug = $this->slugResolver->resolve(canonical: self::PARTICIPANT_REGISTER);

		// Both halves are deliberate. `isResolved()` is the contract's own way of
		// asking, and is what a reader should see. The explicit null check is for
		// the analyser: `isResolved()` is DEFINED as `slug !== null`, but psalm
		// cannot see through the method call, so without it `->slug` stays
		// `?string` where a `string` is required below.
		//
		// Same caveat as `VotingBehaviourService::registerSlug()`, which carries
		// the measurements: openregister#3582 would make the narrowing real, but
		// not for a copy taken before the branch, which is what the next line is.
		// Reorder before deleting the second condition.
		$slug = $registerSlug->slug;
		if ($registerSlug->isResolved() === false || $slug === null) {
			return $this->registerUnavailable();
		}

		$canViewOther = $this->ownsParticipant(
			participantId: $participantId,
			uid: $uid,
			registerSlug: $slug
		) || $this->isAdminOrPresiding(uid: $uid);

		if ($canViewOther === false) {
			return new JSONResponse(['message' => $this->translate(text: 'Forbidden.')], self::STATUS_FORBIDDEN);
		}

		return null;
	}//end accessRefusal()

	/**
	 * Whether the caller is an admin, or the chair or secretary of the governance body in the request.
	 *
	 * The signatory scope holds the chair, vice-chair and secretary of the body.
	 * A request that names no body never matches, so a caller who is not the
	 * participant is refused until they name the body they preside over.
	 *
	 * @param string $uid The caller.
	 *
	 * @return bool
	 */
	private function isAdminOrPresiding(string $uid): bool {
		if ($this->groupManager->isAdmin($uid) === true) {
			return true;
		}

		$bodyId = (string) $this->request->getParam('governanceBodyId', '');
		if ($bodyId === '') {
			return false;
		}

		return $this->groupManager->isInGroup($uid, self::SCOPE_GROUP_PREFIX . $bodyId . ':' . self::PRESIDING_SCOPE) === true;
	}//end isAdminOrPresiding()

	/**
	 * The refusal for a participant register that is not on this instance.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	private function registerUnavailable(): JSONResponse {
		return new JSONResponse(
			[
				'message' => 'The participant register is not available on this instance. '
					. 'Run decidiq\'s register-slug repair step.',
			],
			self::STATUS_SERVICE_UNAVAILABLE
		);
	}//end registerUnavailable()

	/**
	 * The 404 answer for an unknown governance body or participant.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
	 */
	private function notFoundRefusal(): JSONResponse {
		return new JSONResponse(
			['message' => $this->translate(text: 'Governance body or participant not found.')],
			self::STATUS_NOT_FOUND
		);
	}//end notFoundRefusal()

	/**
	 * Whether a Nextcloud user owns the given participant record.
	 *
	 * `participantId` is an OpenRegister UUID and `$uid` is a Nextcloud user id
	 * — different namespaces that must never be compared directly. Ownership is
	 * resolved by loading the participant and reading its `nextcloudUserId`.
	 *
	 * OpenRegister's `find()` THROWS `DoesNotExistException` for an unknown id;
	 * it does not return null. The caller's old `!== null` branch was therefore
	 * unreachable for the case it was written to handle, and an unknown
	 * participantId escaped as an uncaught exception — a 500 on what is an
	 * ordinary "no such participant" request. (Same defect class as
	 * ParticipantResolver::resolveGovernanceBodyId, fixed in #425.)
	 *
	 * The catch is narrowed to `DoesNotExistException` so every other failure —
	 * a broken register, an OpenRegister outage — still propagates rather than
	 * being silently recoloured as "not your stats".
	 *
	 * An absent participant answers false, so the caller returns 403 rather
	 * than 404. That is deliberate and fail-CLOSED: a distinct 404 would let
	 * any authenticated user enumerate which participant UUIDs exist, and an id
	 * that does not exist cannot be "own" under any reading.
	 *
	 * ## Why the register slug is a parameter
	 *
	 * This read used to name `'decidesk'` as its fourth POSITIONAL argument,
	 * which is the register. The narrowed catch above did not protect against
	 * that: on an instance that had run this app's own register-slug repair step
	 * there is no register called `decidesk`, so the lookup raised
	 * `DoesNotExistException` like any unknown id, this method answered false,
	 * and every non-admin was refused their own statistics. The exact silent
	 * recolouring the paragraph above says it prevents, arriving through the one
	 * door it left open.
	 *
	 * It stayed invisible because `getStats()` falls back to
	 * `IGroupManager::isAdmin()`, so the endpoint kept working for the people
	 * most likely to test it.
	 *
	 * The slug is resolved once by the caller and passed in, so this method
	 * cannot be reached with an unresolved register.
	 *
	 * @param string $participantId The participant UUID
	 * @param string $uid The authenticated Nextcloud user id
	 * @param string $registerSlug The slug the participant register answers to here,
	 *                             already resolved by the caller
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 *
	 * @return bool True when the participant belongs to this user
	 */
	private function ownsParticipant(string $participantId, string $uid, string $registerSlug): bool {
		try {
			$participantEntity = $this->objectService->find($participantId, new ObjectFindOptions(register: $registerSlug, schema: 'participant'));
		} catch (DoesNotExistException) {
			return false;
		}

		if ($participantEntity === null) {
			return false;
		}

		$participant = $participantEntity->jsonSerialize();
		$nextcloudUserId = ($participant['nextcloudUserId'] ?? ($participant['owner'] ?? null));

		return ($nextcloudUserId !== null && $nextcloudUserId === $uid);
	}//end ownsParticipant()
}//end trait
