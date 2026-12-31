<?php

/**
 * Decidiq Conflict-of-Interest Service
 *
 * Manages `conflict-of-interest` declarations: detection, declaration, action
 * recording, and lookup. Material declarations append a `conflict-declaration`
 * row to the board audit log.
 *
 * RBAC note: `declare()`/`recordAction()` pass `_rbac: false` to
 * `saveObject()`. The `conflict-of-interest` schema's authorization block
 * declares only `read`/`list` (decidesk_register.json — conflict-of-interest
 * declarations are sensitive personal data, so they are not `public`), and a
 * schema block that names some actions closes every action it does not name
 * (ADR-022) — so OpenRegister's own RBAC would otherwise refuse `create` for
 * every caller (no object exists yet to bypass via ownership) and `update`
 * for every non-owner caller (a chair/secretary recording the action taken
 * on someone else's declaration). This service already re-derives and
 * enforces the finer-grained per-object rule itself before either write —
 * `isAuthorizedForMember()` (declare/forMember: the declaring member, or a
 * chair/secretary of the relevant GovernanceBody) and
 * `isAuthorizedToRecordAction()` (recordAction: chair/secretary only — a
 * presiding-officer act, not something the declarant authorizes for
 * themselves) — so passing `_rbac: false` there is this consumer declaring,
 * per the `ObjectServiceInterface` RBAC contract, that authorization already
 * ran (same convention as `ProxyVoteService`).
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
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-2.2
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\ConflictOfInterestServiceInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Service for managing conflict-of-interest declarations and their effect on
 * read/vote access to specific agenda items.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-2.2
 *
 * @psalm-api Reached through ConflictOfInterestServiceInterface, so psalm sees no caller of its public methods.
 */
class ConflictOfInterestService implements ConflictOfInterestServiceInterface {
	use TranslatesText;


	/**
	 * Allowed declaration-type enum values.
	 *
	 * @var string[]
	 */
	public const DECLARATION_TYPES = [
		'financial-interest',
		'personal-relationship',
		'competing-business',
		'prior-involvement',
		'none',
	];

	/**
	 * Allowed action-taken enum values.
	 *
	 * @var string[]
	 */
	public const ACTIONS = [
		'recused-from-discussion',
		'recused-from-vote',
		'disclosed-and-participated',
		'no-action-needed',
	];

	/**
	 * Allowed severity values.
	 *
	 * @var string[]
	 */
	public const SEVERITIES = ['material', 'non-material'];

	/**
	 * Constructor for ConflictOfInterestService.
	 *
	 * @param LoggerInterface $logger The logger
	 * @param AuditLogService $auditLogService Audit log dependency for material declarations
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param ConflictOfInterestAuthorizationGuard $authorizationGuard Per-object authorization guard
	 * @param IL10N|null $l10n Translates the messages; null keeps the English source
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly AuditLogService $auditLogService,
		private readonly ObjectServiceInterface $objectService,
		private readonly ConflictOfInterestAuthorizationGuard $authorizationGuard,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Record a new declaration. Material declarations are mirrored to the
	 * audit log and the resulting object is returned alongside success status.
	 *
	 * @param ConflictDeclaration $declaration The Membership (was Participant — REQ-SDM-023), agenda item,
	 *                                         type, rationale, severity and initial action
	 * @param string|null $callerUid Nextcloud UID of the caller; null bypasses the
	 *                               authorization check (admin path, mirroring
	 *                               `ProxyVoteService`'s convention)
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-2.2
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/proposal.md#in-scope
	 * @spec openspec/specs/conflict-of-interest-authorization/spec.md#requirement-req-coi-101-only-the-declaring-member-or-an-authorized-official-may-record-a-declaration
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-001-declare-a-conflict-of-interest-from-the-page
	 * @return array{success: bool, declaration: array|null, message: string}
	 */
	#[Override]
	public function declare(ConflictDeclaration $declaration, ?string $callerUid = null): array {
		$validationFailure = $this->validateDeclarationInput(type: $declaration->type, severity: $declaration->severity());
		if ($validationFailure !== null) {
			return $validationFailure;
		}

		if ($callerUid !== null
			&& $this->isAuthorizedForMember(
				membershipId: $declaration->membershipId,
				agendaItemId: $declaration->agendaItemId,
				callerUid: $callerUid
			) === false
		) {
			return [
				'success' => false,
				'declaration' => null,
				'message' => 'Forbidden: only the declaring member, a chair or secretary of the '
					. 'relevant governance body, or an admin may record this declaration.',
			];
		}

		return $this->persistDeclaration(declaration: $declaration);
	}//end declare()

	/**
	 * The Membership UUID of a Nextcloud user, or null when she has none.
	 *
	 * @param string $uid Nextcloud UID
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-001-declare-a-conflict-of-interest-from-the-page
	 */
	#[Override]
	public function membershipForUser(string $uid): ?string {
		return $this->authorizationGuard->membershipForUser(uid: $uid);
	}//end membershipForUser()

	/**
	 * Validate `declare()`'s enum-typed inputs before any authorization check
	 * or persistence is attempted.
	 *
	 * @param string $type One of self::DECLARATION_TYPES
	 * @param string $severity One of self::SEVERITIES
	 *
	 * @return array{success: bool, declaration: array|null, message: string}|null Failure envelope, or null when valid
	 */
	private function validateDeclarationInput(string $type, string $severity): ?array {
		if (in_array($type, self::DECLARATION_TYPES, true) === false) {
			return [
				'success' => false,
				'declaration' => null,
				'message' => 'Unknown declaration type: ' . $type,
			];
		}

		if (in_array($severity, self::SEVERITIES, true) === false) {
			return [
				'success' => false,
				'declaration' => null,
				'message' => 'Unknown severity: ' . $severity,
			];
		}

		return null;
	}//end validateDeclarationInput()

	/**
	 * Persist a validated, authorized declaration: writes the row, mirrors
	 * material declarations to the audit log, and logs the outcome.
	 *
	 * @param ConflictDeclaration $declaration The validated declaration
	 *
	 * @return array{success: bool, declaration: array|null, message: string}
	 */
	private function persistDeclaration(ConflictDeclaration $declaration): array {
		try {
			$serialized = $this->saveDeclarationRow(row: $this->declarationRow(declaration: $declaration));
			$this->auditMaterialDeclaration(declaration: $declaration, serialized: $serialized);
			$this->logDeclared(declaration: $declaration);

			return [
				'success' => true,
				'declaration' => $serialized,
				'message' => $this->translate(text: 'Declaration recorded.'),
			];
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: failed to record conflict-of-interest declaration',
				['exception' => $e->getMessage()]
			);
			return [
				'success' => false,
				'declaration' => null,
				'message' => $this->translate(text: 'Failed to record declaration.'),
			];
		}//end try

	}//end persistDeclaration()

	/**
	 * The ConflictOfInterest row for a declaration.
	 *
	 * The schema declares 'boardMember'/'agendaItem' (decidesk_register.json);
	 * an earlier version wrote 'boardMemberKoppeling'/'agendaItemKoppeling', an
	 * undeclared pair no filter or reader ever matched.
	 *
	 * @param ConflictDeclaration $declaration The validated declaration
	 *
	 * @return array<string, mixed>
	 */
	private function declarationRow(ConflictDeclaration $declaration): array {
		return [
			'boardMember' => $declaration->membershipId,
			'agendaItem' => $declaration->agendaItemId,
			'declarationType' => $declaration->type,
			'description' => $declaration->description,
			'severity' => $declaration->severity(),
			'actionTaken' => $declaration->actionTaken(),
			'declarationTimestamp' => gmdate('Y-m-d\TH:i:s\Z'),
		];
	}//end declarationRow()

	/**
	 * Save a declaration row and return the stored object.
	 *
	 * _rbac: false: isAuthorizedForMember() already enforced the per-object
	 * rule (declaring member, chair/secretary, or admin); the schema's own
	 * authorization block declares only read/list, so this consumer declares,
	 * per the ObjectServiceInterface RBAC contract, that authorization already
	 * ran (same convention as ProxyVoteService::transition()).
	 *
	 * @param array<string, mixed> $row The row to save
	 *
	 * @return array<string, mixed>
	 */
	private function saveDeclarationRow(array $row): array {
		$saved = $this->objectService->saveObject(
			object: $row,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'conflict-of-interest')),
			_rbac: false
		);

		return $saved->jsonSerialize();
	}//end saveDeclarationRow()

	/**
	 * Mirror a material declaration to the audit log.
	 *
	 * @param ConflictDeclaration  $declaration The declaration
	 * @param array<string, mixed> $serialized  The stored object
	 *
	 * @return void
	 */
	private function auditMaterialDeclaration(ConflictDeclaration $declaration, array $serialized): void {
		$severity = $declaration->severity();
		if ($severity !== 'material') {
			return;
		}

		$this->auditLogService->append(
			actor: $declaration->membershipId,
			action: 'conflict-declaration',
			objectUids: [(string)($serialized['id'] ?? $serialized['uuid'] ?? ''), $declaration->agendaItemId],
			payload: ['type' => $declaration->type, 'severity' => $severity]
		);
	}//end auditMaterialDeclaration()

	/**
	 * Log a recorded declaration.
	 *
	 * @param ConflictDeclaration $declaration The declaration
	 *
	 * @return void
	 */
	private function logDeclared(ConflictDeclaration $declaration): void {
		$this->logger->info(
			'Decidiq: conflict-of-interest declared',
			[
				'membershipId' => $declaration->membershipId,
				'agendaItemId' => $declaration->agendaItemId,
				'type' => $declaration->type,
				'severity' => $declaration->severity(),
			]
		);
	}//end logDeclared()

	/**
	 * Update the action-taken on an existing declaration.
	 *
	 * @param string $declarationId UUID of the conflict-of-interest record
	 * @param string $actionTaken One of self::ACTIONS
	 * @param string|null $callerUid Nextcloud UID of the caller; null bypasses the
	 *                               authorization check (admin path, mirroring
	 *                               `ProxyVoteService`'s convention). NOT equivalent
	 *                               to trusting the caller for the action itself —
	 *                               recording the action taken is a presiding-officer
	 *                               act, so a non-null caller must be chair/secretary.
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-2.2
	 * @spec openspec/specs/conflict-of-interest-authorization/spec.md#requirement-req-coi-103-only-a-chair-or-secretary-may-record-the-action-taken
	 *
	 * @return array{success: bool, declaration: array|null, message: string}
	 */
	#[Override]
	public function recordAction(string $declarationId, string $actionTaken, ?string $callerUid = null): array {
		if (in_array($actionTaken, self::ACTIONS, true) === false) {
			return [
				'success' => false,
				'declaration' => null,
				'message' => 'Unknown action-taken: ' . $actionTaken,
			];
		}

		try {
			return $this->applyAction(declarationId: $declarationId, actionTaken: $actionTaken, callerUid: $callerUid);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: failed to update conflict action',
				['declarationId' => $declarationId, 'exception' => $e->getMessage()]
			);
			return [
				'success' => false,
				'declaration' => null,
				'message' => $this->translate(text: 'Failed to record action.'),
			];
		}//end try

	}//end recordAction()

	/**
	 * Record the action taken on a declaration once the caller is allowed to.
	 *
	 * @param string      $declarationId UUID of the conflict-of-interest record
	 * @param string      $actionTaken   One of self::ACTIONS
	 * @param string|null $callerUid     Nextcloud UID of the caller; null bypasses the authorization check
	 *
	 * @return array{success: bool, declaration: array|null, message: string}
	 */
	private function applyAction(string $declarationId, string $actionTaken, ?string $callerUid): array {
		$entity = $this->objectService->find(
			id: $declarationId,
			options: new ObjectFindOptions(register: 'decidiq', schema: 'conflict-of-interest')
		);

		if ($entity === null) {
			return $this->actionFailure(message: $this->translate(text: 'Declaration not found.'));
		}

		// `getObject(): array` is on ObjectEntityInterface — the
		// method_exists() probe could never be false.
		$current = $entity->getObject();

		if ($this->deniesCaller(declaration: $current, callerUid: $callerUid) === true) {
			return $this->actionFailure(
				message: 'Forbidden: only a chair or secretary of the relevant governance '
					. 'body, or an admin, may record the action taken on a conflict-of-interest declaration.'
			);
		}

		$payload = $this->saveAction(declarationId: $declarationId, current: $current, actionTaken: $actionTaken);

		return [
			'success' => true,
			'declaration' => $payload,
			'message' => $this->translate(text: 'Action recorded.'),
		];
	}//end applyAction()

	/**
	 * The answer of an action that was not recorded.
	 *
	 * @param string $message Why it was not recorded.
	 *
	 * @return array{success: bool, declaration: array|null, message: string}
	 */
	private function actionFailure(string $message): array {
		return [
			'success' => false,
			'declaration' => null,
			'message' => $message,
		];
	}//end actionFailure()

	/**
	 * Save the declaration with its action taken and answer the stored data.
	 *
	 * @param string               $declarationId UUID of the conflict-of-interest record.
	 * @param array<string, mixed> $current       The declaration as stored.
	 * @param string               $actionTaken   One of self::ACTIONS.
	 *
	 * @return mixed The saved declaration's data.
	 */
	private function saveAction(string $declarationId, array $current, string $actionTaken): mixed {
		// _rbac: false: deniesCaller() in recordAction() already enforced the
		// chair/secretary-only rule; see the class docblock note on declare().
		$saved = $this->objectService->saveObject(
			object: array_merge($current, ['actionTaken' => $actionTaken]),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: 'conflict-of-interest'),
				uuid: $declarationId
			),
			_rbac: false
		);

		return $saved->jsonSerialize();

	}//end saveAction()

	/**
	 * Whether a named caller may not record the action taken on the declaration.
	 * A null caller (a system call) is never denied here.
	 *
	 * @param array<string, mixed> $declaration The declaration.
	 * @param string|null          $callerUid   The caller, or null.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/conflict-of-interest-authorization/spec.md#requirement-req-coi-103-only-a-chair-or-secretary-may-record-the-action-taken
	 */
	private function deniesCaller(array $declaration, ?string $callerUid): bool {
		return $callerUid !== null
			&& $this->authorizationGuard->isAuthorizedToRecordAction(declaration: $declaration, callerUid: $callerUid) === false;
	}//end deniesCaller()

	/**
	 * Return the most-restrictive active conflict for a given member + agenda
	 * item pair, or null when none is on file. Restrictiveness ordering is
	 * "recused-from-vote" > "recused-from-discussion" > "disclosed-and-participated"
	 * > "no-action-needed".
	 *
	 * @param string $membershipId UUID of the member's Membership (was Participant)
	 * @param string $agendaItemId UUID of the agenda item
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-2.2
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/proposal.md#in-scope
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws RuntimeException When the declarations cannot be read (fail closed).
	 */
	#[Override]
	public function getActiveConflicts(string $membershipId, string $agendaItemId): ?array {
		$matches = $this->findDeclarations(membershipId: $membershipId, agendaItemId: $agendaItemId);
		if ($matches === []) {
			return null;
		}

		$weight = [
			'recused-from-vote' => 4,
			'recused-from-discussion' => 3,
			'disclosed-and-participated' => 2,
			'no-action-needed' => 1,
		];

		usort(
			$matches,
			static function (array $a, array $b) use ($weight): int {
				return (($weight[$b['actionTaken'] ?? 'no-action-needed'] ?? 0) - ($weight[$a['actionTaken'] ?? 'no-action-needed'] ?? 0));
			}
		);

		return $matches[0];
	}//end getActiveConflicts()

	/**
	 * Internal: list all declarations matching the given member + agenda item.
	 *
	 * @param string $membershipId UUID of the member's Membership (was Participant)
	 * @param string $agendaItemId UUID of the agenda item
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws RuntimeException When the declarations cannot be read (fail closed).
	 */
	private function findDeclarations(string $membershipId, string $agendaItemId): array {
		$out = [];
		foreach ($this->declarationRows(membershipId: $membershipId, agendaItemId: $agendaItemId) as $row) {
			$row = $this->storedDeclaration(row: $row);
			if (($row['boardMember'] ?? null) === $membershipId && ($row['agendaItem'] ?? null) === $agendaItemId) {
				$out[] = $row;
			}
		}

		return $out;
	}//end findDeclarations()

	/**
	 * The stored declarations of a member on an agenda item, as OpenRegister
	 * returns them (the caller re-checks both fields).
	 *
	 * @param string $membershipId UUID of the member's Membership
	 * @param string $agendaItemId UUID of the agenda item
	 *
	 * @return iterable<mixed>
	 *
	 * @throws RuntimeException When the declarations cannot be read (fail closed).
	 */
	private function declarationRows(string $membershipId, string $agendaItemId): iterable {
		try {
			// ObjectService::prepareFindAllConfig() only reads the register/schema
			// context from filters.register / filters.schema — a TOP-LEVEL
			// 'register'/'schema' key (as this call previously used) is silently
			// ignored, so findAll() ran with no register/schema context and
			// returned nothing (same landmine documented on
			// ProxyVoteService::forMeeting(), decidiq#443).
			$filters = ['register' => 'decidiq', 'schema' => 'conflict-of-interest', 'boardMember' => $membershipId, 'agendaItem' => $agendaItemId];
			$rows    = $this->objectService->findAll(['filters' => $filters, 'limit' => 100]);
		} catch (Throwable $e) {
			// Fail closed: an empty answer here would read as "no declaration"
			// and let a recused member vote (RecusalGuard), so the failure
			// travels to the caller instead.
			$this->logger->error('Decidiq: failed to query conflict declarations', ['exception' => $e->getMessage()]);
			throw new RuntimeException('Conflict-of-interest declarations could not be read.', 0, $e);
		}//end try

		return $rows;
	}//end declarationRows()

	/**
	 * A declaration row as an array; [] for anything that is not one.
	 *
	 * @param mixed $row An entity or array row
	 *
	 * @return array<string, mixed>
	 */
	private function storedDeclaration(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = (array)$row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return [];
		}

		return $row;
	}//end storedDeclaration()

	/**
	 * Authorize access to one member's conflict-of-interest declarations:
	 * the caller must be the declaring Membership themselves, or a chair/
	 * secretary of the relevant meeting's GovernanceBody. Used by both
	 * `declare()` (recording a new declaration about oneself) and the
	 * `forMember()` read endpoint — the two share the same rule. Thin
	 * delegate to `ConflictOfInterestAuthorizationGuard`, kept as a public
	 * method here so `ConflictOfInterestController::forMember()` can call it
	 * without taking a direct dependency on the guard.
	 *
	 * @param string $membershipId UUID of the Membership the declaration is about
	 * @param string $agendaItemId UUID of the agenda item the declaration concerns
	 * @param string $callerUid Nextcloud UID of the caller
	 *
	 * @spec openspec/specs/conflict-of-interest-authorization/spec.md#requirement-req-coi-101-only-the-declaring-member-or-an-authorized-official-may-record-a-declaration
	 *
	 * @return bool
	 */
	#[Override]
	public function isAuthorizedForMember(string $membershipId, string $agendaItemId, string $callerUid): bool {
		return $this->authorizationGuard->isAuthorizedForMember(
			membershipId: $membershipId,
			agendaItemId: $agendaItemId,
			callerUid: $callerUid
		);
	}//end isAuthorizedForMember()
}//end class
