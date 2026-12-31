<?php

/**
 * Decidiq Governance Scope Guard
 *
 * Thin consumer of the OpenRegister-projected governance RBAC scopes
 * (per-body Nextcloud groups `decidesk:body:{bodyId}:chair` and
 * `decidesk:body:{bodyId}:signatory`, maintained by
 * GovernanceRoleScopeProjector). It answers "may this actor sign / advance
 * this body's objects?" by evaluating membership of the OR-owned scope group —
 * the identical determination OpenRegister's PropertyRbacHandler makes
 * internally (`in_array($group, $userGroups)`), sourced from the projected
 * scope rather than re-derived by walking OR objects and matching a role enum.
 *
 * Replaces the retired app-local MinutesAuthorizationService and the NC-UID
 * chair comparison in MeetingService (consume-or-rbac-authorization). Body
 * resolution (Minutes -> Meeting -> GovernanceBody) is pure data lookup used
 * only to pick WHICH scope to consult; the authorization decision itself is the
 * scope-group membership check. Fails CLOSED on any ambiguity (unresolved body,
 * missing scope, OR error) — never a silent skip (avoids gate-8
 * unsafe-auth-resolver).
 *
 * Deviation (documented): OpenRegister property-RBAC cannot template a group
 * name with a per-object id, so the final scope-membership evaluation is
 * performed at the app boundary consuming the OR-projected scope group instead
 * of by OR's ObjectService write path returning 403. The authorization *fact*
 * (role -> scope) is OR/NC-owned and projected; this guard is a consumer, not a
 * parallel role-resolution service.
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
 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-002-signatory-authorization-is-an-openregister-rbac-rule-not-an-app-local-service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\GovernanceScopeGuardInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IGroupManager;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Consumes the OR-projected per-body governance scopes to authorize signatory
 * and chair actions. Fail-closed.
 *
 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-002-signatory-authorization-is-an-openregister-rbac-rule-not-an-app-local-service
 *
 * Declarative expression tried (object-access-contract): `{"group": "decidesk:body:{bodyId}:signatory"}` on
 * minutes and decisions.
 * Why it fails:
 * - a principal names a fixed group, and OpenRegister cannot template a group name with the object's own
 *   body id (see the deviation note above).
 *
 * @psalm-api Reached through GovernanceScopeGuardInterface, so psalm sees no caller of its public methods.
 */
class GovernanceScopeGuard implements GovernanceScopeGuardInterface {

	/**
	 * Scope suffix for the chair scope (chair/chairman only).
	 *
	 * @var string
	 */
	public const SCOPE_CHAIR = 'chair';

	/**
	 * Scope suffix for the signatory scope (chair/chairman/vice-chairman/
	 * secretary superset).
	 *
	 * @var string
	 */
	public const SCOPE_SIGNATORY = 'signatory';

	/**
	 * Constructor.
	 *
	 * @param IGroupManager $groupManager NC group manager (scope membership)
	 * @param LoggerInterface $logger Diagnostic logger
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Build the canonical per-body scope group id.
	 *
	 * @param string $bodyId GovernanceBody UUID
	 * @param string $scope self::SCOPE_CHAIR | self::SCOPE_SIGNATORY
	 *
	 * @return string
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-001-governance-body-roles-project-into-openregister-rbac-scopes
	 */
	public function scopeGroupId(string $bodyId, string $scope): string {
		return 'decidesk:body:' . $bodyId . ':' . $scope;
	}//end scopeGroupId()

	/**
	 * True when the user is a member of the body's scope group.
	 *
	 * Fails closed: an empty user, empty body, or a non-existent/empty scope
	 * group denies. This is the exact determination OpenRegister's
	 * PropertyRbacHandler makes internally, sourced from the projected scope.
	 *
	 * @param string $userId Nextcloud UID of the actor
	 * @param string $bodyId GovernanceBody UUID
	 * @param string $scope self::SCOPE_CHAIR | self::SCOPE_SIGNATORY
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-005-fail-closed-authorization-is-preserved-end-to-end
	 */
	#[Override]
	public function isInBodyScope(string $userId, string $bodyId, string $scope): bool {
		if ($userId === '' || $bodyId === '') {
			return false;
		}

		return $this->groupManager->isInGroup($userId, $this->scopeGroupId(bodyId: $bodyId, scope: $scope));
	}//end isInBodyScope()

	/**
	 * Authorize a QES signing initiation on a Minutes record: the actor must be
	 * in the owning body's signatory scope. Delegates to
	 * {@see self::isSignatoryForMinutes()}, which is the single implementation
	 * shared with the `verify` and `finalize` endpoints of the same flow.
	 *
	 * @param string $userId Nextcloud UID of the requester
	 * @param string $minutesId UUID of the Minutes record
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-002-signatory-authorization-is-an-openregister-rbac-rule-not-an-app-local-service
	 */
	#[Override]
	public function canInitiateSigning(string $userId, string $minutesId): bool {
		return $this->isSignatoryForMinutes(userId: $userId, minutesId: $minutesId);
	}//end canInitiateSigning()

	/**
	 * The single "is this actor a signatory on these minutes" determination:
	 * resolve Minutes -> Meeting -> GovernanceBody (data lookup, selects WHICH
	 * scope to consult), then consult the OR-projected signatory scope
	 * (`decidesk:body:{bodyId}:signatory` — the chair/chairman/vice-chairman/
	 * secretary superset). Fails CLOSED on an empty argument, an unresolvable
	 * hop, an unpopulated scope, or any OpenRegister error.
	 *
	 * Every endpoint of the QES signing flow consults this one method, so
	 * starting the flow (`initiate`), checking a signature against the trusted
	 * list for a specific Minutes record (`verify`), and completing it
	 * (`finalize`) can never drift to different authority levels.
	 *
	 * @param string $userId Nextcloud UID of the actor
	 * @param string $minutesId UUID of the Minutes record
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-002-signatory-authorization-is-an-openregister-rbac-rule-not-an-app-local-service
	 * @spec openspec/specs/signature-and-outcome-authorization/spec.md#requirement-req-sig-101-only-a-body-signatory-may-finalize-signed-minutes
	 */
	#[Override]
	public function isSignatoryForMinutes(string $userId, string $minutesId): bool {
		if ($userId === '' || $minutesId === '') {
			return false;
		}

		try {
			$bodyId = $this->resolveBodyIdForMinutes(minutesId: $minutesId);
			if ($bodyId === null) {
				return false;
			}

			return $this->isInBodyScope(userId: $userId, bodyId: $bodyId, scope: self::SCOPE_SIGNATORY);
		} catch (Throwable $e) {
			$this->logger->warning(
				'GovernanceScopeGuard::isSignatoryForMinutes failed; denying',
				['exception' => $e->getMessage(), 'minutesId' => $minutesId, 'userId' => $userId]
			);
			return false;
		}//end try
	}//end isSignatoryForMinutes()

	/**
	 * The "is this actor a signatory" determination for any record that can be
	 * sent for signature: minutes (Minutes -> Meeting -> body), a meeting's
	 * decision list (Meeting -> body) and a motion (Decision -> Meeting ->
	 * body). Same scope as the minutes flow, so the same people sign; fails
	 * CLOSED on an unknown schema, an unresolvable hop or any error.
	 *
	 * @param string $userId Nextcloud UID of the actor
	 * @param string $schema minutes, meeting or decision
	 * @param string $subjectId UUID of the record
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 */
	#[Override]
	public function isSignatoryForSubject(string $userId, string $schema, string $subjectId): bool {
		if ($schema === 'minutes') {
			return $this->isSignatoryForMinutes(userId: $userId, minutesId: $subjectId);
		}

		if ($userId === '') {
			return false;
		}

		try {
			$bodyId = $this->bodyOfSubject(schema: $schema, subjectId: $subjectId);
			if ($bodyId === null) {
				return false;
			}

			return $this->isInBodyScope(userId: $userId, bodyId: $bodyId, scope: self::SCOPE_SIGNATORY);
		} catch (Throwable $e) {
			$this->logger->warning(
				'GovernanceScopeGuard::isSignatoryForSubject failed; denying',
				['exception' => $e->getMessage(), 'schema' => $schema, 'subjectId' => $subjectId, 'userId' => $userId]
			);
			return false;
		}//end try
	}//end isSignatoryForSubject()

	/**
	 * The governing body a meeting or decision belongs to, through its meeting; null when a hop does not resolve.
	 *
	 * @param string $schema    meeting or decision
	 * @param string $subjectId UUID of the record
	 *
	 * @return string|null The body id.
	 */
	private function bodyOfSubject(string $schema, string $subjectId): ?string {
		if ($subjectId === '' || in_array($schema, ['meeting', 'decision'], true) === false) {
			return null;
		}

		$meeting = $this->meetingRecordOf(schema: $schema, subjectId: $subjectId);
		if ($meeting === null) {
			return null;
		}

		return $this->extractRelation(record: $meeting, key: 'GovernanceBody');
	}//end bodyOfSubject()

	/**
	 * The meeting record of a meeting or decision, or null.
	 *
	 * @param string $schema    meeting or decision
	 * @param string $subjectId UUID of the record
	 *
	 * @return array<string, mixed>|null The meeting.
	 */
	private function meetingRecordOf(string $schema, string $subjectId): ?array {
		$meetingId = $this->meetingOf(schema: $schema, subjectId: $subjectId);
		if ($meetingId === null) {
			return null;
		}

		$meeting = $this->objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		if ($meeting === null) {
			return null;
		}

		return $meeting->jsonSerialize();
	}//end meetingRecordOf()

	/**
	 * The meeting a meeting or decision record belongs to: a meeting is its
	 * own, a decision names its meeting.
	 *
	 * @param string $schema meeting or decision
	 * @param string $subjectId UUID of the record
	 *
	 * @return string|null
	 */
	private function meetingOf(string $schema, string $subjectId): ?string {
		if ($schema === 'meeting') {
			return $subjectId;
		}

		$decision = $this->objectService->find(id: $subjectId, options: new ObjectFindOptions(register: 'decidiq', schema: 'decision'));
		if ($decision === null) {
			return null;
		}

		return $this->extractRelation(record: $decision->jsonSerialize(), key: 'Meeting');
	}//end meetingOf()

	/**
	 * Resolve the owning GovernanceBody UUID for a Minutes record by walking
	 * Minutes -> Meeting -> GovernanceBody. Pure data resolution (selects the
	 * scope to consult); returns null when any hop is missing.
	 *
	 * @param string $minutesId UUID of the Minutes record
	 *
	 * @return string|null
	 */
	private function resolveBodyIdForMinutes(string $minutesId): ?string {
		$minutesEntity = $this->objectService->find(id: $minutesId, options: new ObjectFindOptions(register: 'decidiq', schema: 'minutes'));
		if ($minutesEntity === null) {
			return null;
		}

		$meetingId = $this->extractRelation(record: $minutesEntity->jsonSerialize(), key: 'Meeting');
		if ($meetingId === null) {
			return null;
		}

		$meetingEntity = $this->objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		if ($meetingEntity === null) {
			return null;
		}

		return $this->extractRelation(record: $meetingEntity->jsonSerialize(), key: 'GovernanceBody');
	}//end resolveBodyIdForMinutes()

	/**
	 * Extract the first related entity UUID from a serialised object, checking
	 * both the `relations` map and a direct camelCase property.
	 *
	 * @param array<string, mixed> $record The serialised object
	 * @param string $key Relation key (e.g. 'Meeting')
	 *
	 * @return string|null
	 */
	private function extractRelation(array $record, string $key): ?string {
		foreach (self::relationCandidates(record: $record, key: $key) as $value) {
			$reference = $this->referenceOf(value: $value);
			if ($reference !== '') {
				return $reference;
			}
		}

		return null;
	}//end extractRelation()

	/**
	 * The values that may name a relation: the `relations` map entry first,
	 * then a direct lcfirst property (e.g. 'governanceBody').
	 *
	 * @param array<string, mixed> $record The serialised object
	 * @param string               $key    Relation key (e.g. 'Meeting')
	 *
	 * @return list<mixed> The candidate values, in the order to try them.
	 */
	private static function relationCandidates(array $record, string $key): array {
		$candidates = [];

		$relations = ($record['relations'] ?? []);
		if (is_array($relations) === true && isset($relations[$key]) === true) {
			$candidates[] = $relations[$key];
		}

		$direct = lcfirst($key);
		if (isset($record[$direct]) === true) {
			$candidates[] = $record[$direct];
		}

		return $candidates;
	}//end relationCandidates()

	/**
	 * A relation value as a reference: a string as is, a list or object by
	 * its id or first entry, anything else as ''.
	 *
	 * @param mixed $value The relation value
	 *
	 * @return string
	 */
	private function referenceOf(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value[0] ?? null));
		}

		if (is_string($value) === false) {
			return '';
		}

		return $value;
	}//end referenceOf()
}//end class
