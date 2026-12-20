<?php

/**
 * Decidiq Proxy Vote Service
 *
 * Service governing the proxy register of a meeting: listing proxies and
 * suspending or revoking them. Proxies are granted per voting round through
 * `ProxyDelegationService`; this service does not create them.
 *
 * Proxy rows are persisted on the `proxy-authorization` schema (meeting /
 * grantor / holder / proxyStatus / signatureStatus), the schema `board-proxy`
 * folds its approval-workflow concept into as of model-debt-cleanup-schema
 * (REQ-SDM-024) — `board-proxy` is retired (kept, not deleted, as historical
 * record; `MigrateBoardProxyToProxyAuthorization` migrates its existing rows).
 * `grantor`/`holder` reference `Person`, not the deprecated `Participant`
 * shim, so the transition guard resolves the caller's Participant UUID
 * through `ParticipantToPersonMembershipResolver` first (Decision 3).
 * Every transition is mirrored to the audit log (ADR-006).
 *
 * RBAC note: `transition()` passes `_rbac: false` to `saveObject()`. The
 * `proxy-authorization` schema's authorization block declares only `read`
 * (fragment 63), and a schema block that names some actions closes every
 * action it does not name (ADR-022) — so OpenRegister's own RBAC would
 * otherwise refuse `update` for every non-owner caller (a holder or
 * chair/clerk transitioning a proxy they did not register). This service
 * enforces REQ-BPV-002 (`isAuthorizedForTransition()`) itself before the
 * write, so passing `_rbac: false` there is this consumer declaring, per the
 * `ObjectServiceInterface` RBAC contract, that authorization already ran.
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
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/design.md#decision-3-proxyvoteservicecontroller-rewrite--property-mapping
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\ProxyVoteServiceInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Proxy vote lifecycle service.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/design.md#decision-3-proxyvoteservicecontroller-rewrite--property-mapping
 */
class ProxyVoteService implements ProxyVoteServiceInterface {

	/**
	 * Allowed proxy status values.
	 *
	 * @var string[]
	 */
	public const STATUSES = ['pending-approval', 'active', 'suspended', 'revoked'];

	/**
	 * Slug of the OpenRegister schema storing proxy rows (was `board-proxy`
	 * — REQ-SDM-024, model-debt-cleanup-code Decision 3).
	 *
	 * @var string
	 */
	public const SCHEMA = 'proxy-authorization';

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger
	 * @param AuditLogService $auditLogService Audit log dependency
	 * @param ParticipantResolver $participantResolver Resolves chair/clerk role membership for the authorization guard
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param ParticipantToPersonMembershipResolver $participantCrosswalk Resolves a Participant UUID to its Person/Membership pair (Decision 3)
	 * @param IL10N|null $l10n Translates the messages; null keeps the English source
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly AuditLogService $auditLogService,
		private readonly ParticipantResolver $participantResolver,
		private readonly ObjectServiceInterface $objectService,
		private readonly ParticipantToPersonMembershipResolver $participantCrosswalk,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * A message in the reader's language.
	 *
	 * @param string   $text   The English source.
	 * @param string[] $params Values for the %s placeholders.
	 *
	 * @return string The translated text, or the source without a translator.
	 */
	private function translate(string $text, array $params=[]): string {
		if ($this->l10n === null) {
			return vsprintf($text, $params);
		}

		return $this->l10n->t($text, $params);
	}//end translate()

	/**
	 * Resolve the OpenRegister participant UUID linked to a Nextcloud user ID.
	 *
	 * Returns null when no participant record is linked to this user (mirrors
	 * `MotionCoauthorService::resolveParticipantUuid()`).
	 *
	 * @param string $nextcloudUid Nextcloud UID
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-1
	 */
	private function resolveParticipantUuid(string $nextcloudUid): ?string {
		return (new ParticipantUuidLookup(objectService: $this->objectService))->forNextcloudUser(nextcloudUid: $nextcloudUid);
	}//end resolveParticipantUuid()

	/**
	 * Whether a Nextcloud UID holds a chair or clerk (secretary) role on the
	 * given meeting's GovernanceBody. Reuses `ParticipantResolver::hasRole()`
	 * rather than duplicating role-resolution logic (same convention used by
	 * `LiveMeetingController::requireChairOrAdmin()`).
	 *
	 * @param string $meetingId Meeting UUID
	 * @param string $uid Nextcloud UID to check
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-1
	 */
	private function isChairOrClerk(string $meetingId, string $uid): bool {
		return $this->participantResolver->hasRole(
			meetingId: $meetingId,
			nextcloudUid: $uid,
			roles: ['chair', 'secretary']
		);

	}//end isChairOrClerk()

	/**
	 * Authorize reading a meeting's proxy register: the caller must be a
	 * participant of that meeting's GovernanceBody (any role), or an admin
	 * (admin bypass is signalled at the call site by `$callerUid = null`,
	 * the same convention the write guards use).
	 *
	 * REQ-MPA-008 defines the audience in exactly those terms — "a participant
	 * with access opens the meeting's proxy register view" — and the register
	 * is personal data about board members (who handed their vote to whom, and
	 * whether the machtiging is signed), so it is not an instance-wide read.
	 * `ParticipantResolver::isParticipant()` is the app's single primitive for
	 * "has access to this meeting" (`MinutesAccessGuard::requireParticipant()`
	 * uses the same one), so the rule is not restated here.
	 *
	 * Fails CLOSED: a meeting whose GovernanceBody cannot be resolved yields
	 * an empty participant set and therefore a refusal for every non-admin.
	 *
	 * @param string $meetingId UUID of the meeting whose proxies are listed
	 * @param string $callerUid Nextcloud UID of the caller
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-12-member-proxy-authorization/specs/member-proxy-authorization/spec.md#requirement-req-mpa-008-per-meeting-proxy-register-attachable-to-the-minutes
	 */
	public function isAuthorizedToList(string $meetingId, string $callerUid): bool {
		if ($meetingId === '' || $callerUid === '') {
			return false;
		}

		return $this->participantResolver->isParticipant(
			meetingId: $meetingId,
			nextcloudUid: $callerUid
		);
	}//end isAuthorizedToList()

	/**
	 * Authorize a proxy transition (suspend/revoke): the caller must be the
	 * proxy's grantor, the proxy's holder, a chair/clerk of the meeting's
	 * GovernanceBody, or an admin (`$callerUid = null`).
	 *
	 * `grantor`/`holder` on the stored row are `Person` UUIDs
	 * (model-debt-cleanup-code Decision 3); the caller's own identity is
	 * still resolved from their Nextcloud UID via the `Participant` shim
	 * (`resolveParticipantUuid()`, unchanged), so it is run back through the
	 * same crosswalk before the comparison.
	 *
	 * @param array<string, mixed> $proxy Serialised proxy row (grantor/holder/meeting)
	 * @param string $callerUid Nextcloud UID of the caller
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/design.md#decision-3-proxyvoteservicecontroller-rewrite--property-mapping
	 */
	private function isAuthorizedForTransition(array $proxy, string $callerUid): bool {
		$callerParticipant = $this->resolveParticipantUuid(nextcloudUid: $callerUid);
		$callerPersonId = null;
		if ($callerParticipant !== null) {
			$callerPersonId = ($this->participantCrosswalk->resolve(participantId: $callerParticipant)['person'] ?? null);
		}

		$grantorId = ($proxy['grantor'] ?? null);
		$holderId = ($proxy['holder'] ?? null);
		if ($callerPersonId !== null
			&& ($callerPersonId === $grantorId || $callerPersonId === $holderId)
		) {
			return true;
		}

		$meetingId = (string)($proxy['meeting'] ?? '');
		return $this->isChairOrClerk(meetingId: $meetingId, uid: $callerUid);
	}//end isAuthorizedForTransition()

	/**
	 * Return the proxies attached to a meeting. Optionally filtered by status.
	 *
	 * @param string $meetingId UUID of the meeting
	 * @param string|null $status Filter by proxyStatus
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/design.md#decision-3-proxyvoteservicecontroller-rewrite--property-mapping
	 *
	 * @return array{success: bool, proxies: array, count: int}
	 */
	public function forMeeting(string $meetingId, ?string $status = null): array {
		$rows = $this->meetingProxyRows(meetingId: $meetingId);
		if ($rows === null) {
			return [
				'success' => false,
				'proxies' => [],
				'count' => 0,
			];
		}

		$out = [];
		foreach ($rows as $row) {
			$row = $this->asRow(row: $row);
			if ($this->matchesMeeting(row: $row, match: ['meeting' => $meetingId, 'status' => $status]) === true) {
				$out[] = $row;
			}
		}

		return [
			'success' => true,
			'proxies' => $out,
			'count' => count($out),
		];

	}//end forMeeting()

	/**
	 * Read the proxy rows filed for one meeting.
	 *
	 * @param string $meetingId The meeting UUID.
	 *
	 * @return array|null The findAll() rows, or null (logged) when the read failed.
	 */
	private function meetingProxyRows(string $meetingId): ?array {
		try {
			// ObjectService::prepareFindAllConfig() only reads the register/schema
			// context from filters.register / filters.schema — a TOP-LEVEL
			// 'register'/'schema' key is silently ignored, findAll() then runs with
			// no register/schema context and returns an empty array. It does not
			// throw, so the caller cannot tell "no proxies" from "never looked".
			return $this->objectService->findAll(
				[
					'filters' => [
						'register' => 'decidiq',
						'schema' => self::SCHEMA,
						'meeting' => $meetingId,
					],
					'limit' => 1000,
				]
			);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Decidiq: ProxyVoteService::forMeeting failed',
				['exception' => $e->getMessage(), 'meeting' => $meetingId]
			);
			return null;
		}//end try

	}//end meetingProxyRows()

	/**
	 * An entity as its array; anything else unchanged.
	 *
	 * @param mixed $row A findAll() row.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/design.md#decision-3-proxyvoteservicecontroller-rewrite--property-mapping
	 */
	private function asRow(mixed $row): mixed {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array)$row->jsonSerialize();
		}

		return $row;
	}//end asRow()

	/**
	 * Whether a row is a proxy of the meeting, in the status asked for (any when null).
	 *
	 * @param mixed                $row   The row.
	 * @param array<string, mixed> $match meeting and status (or null).
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/design.md#decision-3-proxyvoteservicecontroller-rewrite--property-mapping
	 */
	private function matchesMeeting(mixed $row, array $match): bool {
		if (is_array($row) === false || ($row['meeting'] ?? null) !== $match['meeting']) {
			return false;
		}

		return $match['status'] === null || ($row['proxyStatus'] ?? '') === $match['status'];
	}//end matchesMeeting()

	/**
	 * Transition a proxy to a new status. Mirrors the change to the audit
	 * log (proxy-created on `active`, proxy-revoked on `revoked`).
	 *
	 * @param string $proxyId UUID of the proxy row
	 * @param string $newStatus New status
	 * @param string $actor UUID of the user driving the transition (audit-log label)
	 * @param string|null $callerUid Nextcloud UID of the caller; null bypasses the authorization
	 *                               check (admin path). NOT equivalent to `$actor` — deriving
	 *                               `$actor` for the audit log does not by itself authorize the
	 *                               mutation.
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/design.md#decision-3-proxyvoteservicecontroller-rewrite--property-mapping
	 *
	 * @return array{success: bool, proxy: array|null, message: string}
	 */
	public function transition(string $proxyId, string $newStatus, string $actor, ?string $callerUid = null): array {
		if (in_array($newStatus, self::STATUSES, true) === false) {
			return $this->transitionFailure(message: $this->translate(text: 'Unknown proxy status: %s', params: [$newStatus]));
		}

		$change = ['status' => $newStatus, 'actor' => $actor, 'callerUid' => $callerUid];
		try {
			$applied = $this->applyTransition(proxyId: $proxyId, change: $change);
		} catch (\Throwable $e) {
			return $this->failedTransition(proxyId: $proxyId, error: $e);
		}

		if (isset($applied['saved']) === false) {
			return $applied;
		}

		return $this->transitionSucceeded(applied: $applied + ['proxyId' => $proxyId], change: $change);

	}//end transition()

	/**
	 * Load the proxy, check the caller and save it with its new status.
	 *
	 * @param string                                                  $proxyId UUID of the proxy row.
	 * @param array{status: string, actor: string, callerUid: ?string} $change  The new status, the actor and the caller.
	 *
	 * @return array<string, mixed> `current` and `saved`, or the failure envelope.
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-3
	 */
	private function applyTransition(string $proxyId, array $change): array {
		$entity = $this->objectService->find(id: $proxyId, options: new ObjectFindOptions(register: 'decidiq', schema: self::SCHEMA));
		if ($entity === null) {
			return $this->transitionFailure(message: $this->translate(text: 'Proxy not found.'));
		}

		$current = $entity->getObject();
		if ($this->deniesCaller(proxy: $current, callerUid: $change['callerUid']) === true) {
			return $this->transitionForbidden(
				message: $this->translate(text: 'Only the person who gave the proxy, its holder, the chair or clerk of the meeting, or an admin may change its status.')
			);
		}

		$row = self::transitioned(current: $current, change: ['status' => $change['status'], 'actor' => $change['actor']]);
		return ['current' => $current, 'saved' => $this->saveProxy(proxyId: $proxyId, row: $row)];
	}//end applyTransition()

	/**
	 * The failure answer for a transition that threw, logged.
	 *
	 * @param string     $proxyId UUID of the proxy row.
	 * @param \Throwable $error   What went wrong.
	 *
	 * @return array{success: bool, proxy: array|null, message: string}
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-3
	 */
	private function failedTransition(string $proxyId, \Throwable $error): array {
		$this->logger->error(
			'Decidiq: ProxyVoteService::transition failed',
			['exception' => $error->getMessage(), 'proxyId' => $proxyId]
		);
		return $this->transitionFailure(message: $this->translate(text: 'The proxy status could not be changed.'));
	}//end failedTransition()

	/**
	 * Audit a revocation and answer the saved proxy.
	 *
	 * @param array<string, mixed>                                      $applied The stored row (`current`), the `saved` entity and the `proxyId`.
	 * @param array{status: string, actor: string, callerUid: ?string} $change  The new status and the actor.
	 *
	 * @return array{success: bool, proxy: array|null, message: string}
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-3
	 */
	private function transitionSucceeded(array $applied, array $change): array {
		$current = (array) $applied['current'];
		$this->auditIfRevoked(
			newStatus: $change['status'],
			audit: [
				'actor' => $change['actor'],
				'proxyId' => (string) $applied['proxyId'],
				'meeting' => (string)($current['meeting'] ?? ''),
				'previousStatus' => (string)($current['proxyStatus'] ?? ''),
			]
		);

		return ['success' => true, 'proxy' => (array)$applied['saved']->jsonSerialize(), 'message' => $this->translate(text: 'Proxy status changed.')];
	}//end transitionSucceeded()

	/**
	 * The proxy row with its new status and who moved it, when.
	 *
	 * @param array<string, mixed>                 $current The proxy as stored.
	 * @param array{status: string, actor: string} $change  The new status and the actor.
	 *
	 * @return array<string, mixed>
	 */
	private static function transitioned(array $current, array $change): array {
		return array_merge(
			$current,
			[
				'proxyStatus'      => $change['status'],
				'lastTransitionAt' => gmdate('Y-m-d\TH:i:s\Z'),
				'lastTransitionBy' => $change['actor'],
			]
		);
	}//end transitioned()

	/**
	 * Write the proxy row back.
	 *
	 * _rbac: false — the caller's deniesCaller() check already enforced
	 * REQ-BPV-002; see the class docblock's RBAC note.
	 *
	 * @param string               $proxyId UUID of the proxy row.
	 * @param array<string, mixed> $row     The row.
	 *
	 * @return object The saved entity
	 */
	private function saveProxy(string $proxyId, array $row): object {
		return $this->objectService->saveObject(
			object: $row,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: self::SCHEMA),
				uuid: $proxyId
			),
			_rbac: false
		);
	}//end saveProxy()

	/**
	 * Whether a named caller may not change the proxy's status. A null caller
	 * (a system call) is never denied here.
	 *
	 * @param array<string, mixed> $proxy     The proxy.
	 * @param string|null          $callerUid The caller, or null.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/design.md#decision-3-proxyvoteservicecontroller-rewrite--property-mapping
	 */
	private function deniesCaller(array $proxy, ?string $callerUid): bool {
		return $callerUid !== null && $this->isAuthorizedForTransition(proxy: $proxy, callerUid: $callerUid) === false;
	}//end deniesCaller()

	/**
	 * Audit a revocation; other statuses leave no audit entry.
	 *
	 * @param string               $newStatus The status the proxy moved to.
	 * @param array<string, mixed> $audit     actor, proxyId, meeting and previousStatus.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/design.md#decision-3-proxyvoteservicecontroller-rewrite--property-mapping
	 */
	private function auditIfRevoked(string $newStatus, array $audit): void {
		if ($newStatus === 'revoked') {
			$this->auditLogService->append(
				actor: $audit['actor'],
				action: 'proxy-revoked',
				objectUids: [$audit['proxyId'], $audit['meeting']],
				payload: ['previousStatus' => $audit['previousStatus']]
			);
		}
	}//end auditIfRevoked()

	/**
	 * Build the failure result of transition().
	 *
	 * @param string $message Failure message
	 *
	 * @return array{success: false, proxy: null, message: string}
	 */
	private function transitionFailure(string $message): array {
		return [
			'success' => false,
			'proxy' => null,
			'message' => $message,
		];

	}//end transitionFailure()

	/**
	 * Build the refusal of a caller who may not change the proxy (403, not 422).
	 *
	 * @param string $message Refusal message
	 *
	 * @return array{success: false, proxy: null, message: string, forbidden: true}
	 */
	private function transitionForbidden(string $message): array {
		return [...$this->transitionFailure(message: $message), 'forbidden' => true];
	}//end transitionForbidden()

	/**
	 * Convenience: suspend a proxy (e.g. grantor joins remotely).
	 *
	 * @param string $proxyId UUID of the proxy
	 * @param string $actor UUID of the user driving the transition (audit-log label)
	 * @param string|null $callerUid Nextcloud UID of the caller; null bypasses the authorization check
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-3
	 *
	 * @return array{success: bool, proxy: array|null, message: string}
	 */
	public function suspend(string $proxyId, string $actor, ?string $callerUid = null): array {
		return $this->transition(proxyId: $proxyId, newStatus: 'suspended', actor: $actor, callerUid: $callerUid);
	}//end suspend()

	/**
	 * Convenience: revoke a proxy.
	 *
	 * @param string $proxyId UUID of the proxy
	 * @param string $actor UUID of the user driving the transition (audit-log label)
	 * @param string|null $callerUid Nextcloud UID of the caller; null bypasses the authorization check
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-3
	 *
	 * @return array{success: bool, proxy: array|null, message: string}
	 */
	public function revoke(string $proxyId, string $actor, ?string $callerUid = null): array {
		return $this->transition(proxyId: $proxyId, newStatus: 'revoked', actor: $actor, callerUid: $callerUid);
	}//end revoke()
}//end class
