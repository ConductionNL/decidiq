<?php

/**
 * Decidiq Participation Lifecycle Service
 *
 * Guarded lifecycle transitions and server-side deadline enforcement for
 * citizen-participation rounds (PublicConsultation + ParticipatoryBudget).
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
 * @spec openspec/specs/citizen-participation/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Exception\ParticipationWindowClosedException;
use OCA\Decidiq\Kernel\Contracts\ParticipationLifecycleServiceInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IL10N;
use Override;
use RuntimeException;

/**
 * Stateless service implementing citizen-participation lifecycle rules.
 *
 * Transition legality is enforced here; CALLER-side staff authorization
 * (governance-body authority) is enforced by ParticipationController via the
 * chair/secretary RBAC guard. Phase deadlines are enforced server-side on
 * every intake/vote operation INDEPENDENT of the stored status, so a stale
 * status can never re-open a closed window.
 *
 * @spec openspec/specs/citizen-participation/spec.md
 *
 * @psalm-api Reached through ParticipationLifecycleServiceInterface, so psalm sees no caller of its public methods.
 */
class ParticipationLifecycleService implements ParticipationLifecycleServiceInterface {
	use TranslatesText;


	/**
	 * Legal consultation status transitions (source => allowed targets).
	 *
	 * @var array<string, string[]>
	 */
	private const CONSULTATION_TRANSITIONS = [
		'draft' => ['open'],
		'open' => ['closed'],
		'closed' => ['results-published'],
		'results-published' => [],
	];

	/**
	 * Legal budget-round status transitions (source => allowed targets).
	 *
	 * @var array<string, string[]>
	 */
	private const BUDGET_TRANSITIONS = [
		'draft' => ['submission'],
		'submission' => ['voting'],
		'voting' => ['tallying'],
		'tallying' => ['closed'],
		'closed' => [],
	];

	/**
	 * Constructor for ParticipationLifecycleService.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Resolve the OpenRegister ObjectService lazily.
	 *
	 * @return object The ObjectService instance
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function objectService(): object {
		return $this->objectService;
	}//end objectService()

	/**
	 * Normalise a saved ObjectEntity (or array) to an array.
	 *
	 * @param mixed $saved The saveObject() return value.
	 * @param array<string, mixed> $fallback The original payload.
	 *
	 * @return array<string, mixed> The persisted object as an array.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function normaliseSaved(mixed $saved, array $fallback): array {
		return (new SavedObjectNormaliser())->toArray(saved: $saved, fallback: $fallback);
	}//end normaliseSaved()

	/**
	 * Normalise a legacy consultation status value to the v0.2.0 enum.
	 *
	 * The schema v0.1.0 -> v0.2.0 bump renamed 'summarised' to
	 * 'results-published'. Existing objects keep the old value until they are
	 * next written, so every read path normalises defensively (the declarative
	 * value migration, applied in PHP because OpenRegister has no per-value
	 * migration block in this register).
	 *
	 * @param string $status The stored status value.
	 *
	 * @return string The normalised status value.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function normaliseConsultationStatus(string $status): string {
		if ($status === 'summarised') {
			return 'results-published';
		}

		return $status;
	}//end normaliseConsultationStatus()

	/**
	 * Transition a PublicConsultation to a new lifecycle status.
	 *
	 * Validates the transition against the legal state machine (fail closed)
	 * and persists the new status. The legacy 'summarised' value is normalised
	 * to 'results-published' before the transition is evaluated.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string $newStatus The target status.
	 *
	 * @return array<string, mixed> The updated consultation object.
	 *
	 * @throws RuntimeException When the consultation is not found.
	 * @throws InvalidArgumentException When the transition is illegal (fail closed).
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	#[Override]
	public function transitionConsultation(string $consultationId, string $newStatus): array {
		$objectService = $this->objectService();
		$entity = $objectService->find(id: $consultationId, options: new ObjectFindOptions(register: 'decidiq', schema: 'public-consultation'));
		if ($entity === null) {
			throw new RuntimeException($this->translate(text: 'The consultation was not found.'));
		}

		$consultation = $entity->jsonSerialize();
		$current = $this->normaliseConsultationStatus(status: (string)($consultation['status'] ?? 'draft'));

		$this->assertTransitionAllowed(
			current: $current,
			target: $newStatus,
			transitions: self::CONSULTATION_TRANSITIONS,
			label: 'consultation'
		);

		$this->assertWindowIsReal(consultation: $consultation, newStatus: $newStatus);

		$consultation['status'] = $newStatus;
		$saved = $objectService->saveObject(
			object: $consultation,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'public-consultation')),
			_rbac: false,
			_multitenancy: false
		);

		return $this->normaliseSaved(saved: $saved, fallback: $consultation);
	}//end transitionConsultation()

	/**
	 * Opening a consultation requires a future submissionDeadline so the window is real.
	 *
	 * @param array<string, mixed> $consultation The consultation payload
	 * @param string               $newStatus    The target status
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the deadline has already passed.
	 */
	private function assertWindowIsReal(array $consultation, string $newStatus): void {
		$deadline = ($consultation['submissionDeadline'] ?? null);
		if ($newStatus !== 'open' || $deadline === null || $deadline === '') {
			return;
		}

		if (strtotime((string)$deadline) <= time()) {
			throw new InvalidArgumentException('Cannot open a consultation whose submissionDeadline has already passed');
		}
	}//end assertWindowIsReal()

	/**
	 * Transition a ParticipatoryBudget round to a new lifecycle status.
	 *
	 * @param string $budgetId The budget round UUID.
	 * @param string $newStatus The target status.
	 *
	 * @return array<string, mixed> The updated budget round object.
	 *
	 * @throws RuntimeException When the round is not found.
	 * @throws InvalidArgumentException When the transition is illegal (fail closed).
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	#[Override]
	public function transitionBudgetRound(string $budgetId, string $newStatus): array {
		$objectService = $this->objectService();
		$entity = $objectService->find(id: $budgetId, options: new ObjectFindOptions(register: 'decidiq', schema: 'participatory-budget'));
		if ($entity === null) {
			throw new RuntimeException($this->translate(text: 'The participatory budget was not found.'));
		}

		$round = $entity->jsonSerialize();
		$current = (string)($round['status'] ?? 'draft');

		$this->assertTransitionAllowed(
			current: $current,
			target: $newStatus,
			transitions: self::BUDGET_TRANSITIONS,
			label: 'budget round'
		);

		$round['status'] = $newStatus;
		$saved = $objectService->saveObject(
			object: $round,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'participatory-budget')),
			_rbac: false,
			_multitenancy: false
		);

		return $this->normaliseSaved(saved: $saved, fallback: $round);
	}//end transitionBudgetRound()

	/**
	 * Assert that a state-machine transition is legal (fail closed).
	 *
	 * @param string $current The current status.
	 * @param string $target The requested target status.
	 * @param array<string, string[]> $transitions The legal transition map.
	 * @param string $label Human label for error messages.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the transition is not permitted.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function assertTransitionAllowed(string $current, string $target, array $transitions, string $label): void {
		if (isset($transitions[$current]) === false) {
			throw new InvalidArgumentException("Unknown {$label} status '{$current}'");
		}

		if (in_array($target, $transitions[$current], true) === false) {
			throw new InvalidArgumentException(
				sprintf("Illegal %s transition '%s' -> '%s'", $label, $current, $target)
			);
		}

	}//end assertTransitionAllowed()

	/**
	 * Determine whether a consultation currently accepts reaction submissions.
	 *
	 * Accepts ONLY when status is 'open' AND submissionDeadline (if set) is in
	 * the future. The deadline is enforced independently of the stored status,
	 * so a consultation that was never auto-closed still rejects late
	 * submissions.
	 *
	 * @param array<string, mixed> $consultation The consultation object.
	 *
	 * @return bool True when submissions are accepted.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function consultationAcceptsSubmissions(array $consultation): bool {
		$status = $this->normaliseConsultationStatus(status: (string)($consultation['status'] ?? 'draft'));
		if ($status !== 'open') {
			return false;
		}

		return $this->deadlineInFuture(value: ($consultation['submissionDeadline'] ?? null));
	}//end consultationAcceptsSubmissions()

	/**
	 * Refuse a submission on a consultation that does not accept one.
	 *
	 * The throwing form of consultationAcceptsSubmissions(), so the refusal
	 * carries the window exception ParticipationResponder answers with 400.
	 *
	 * @param array<string, mixed> $consultation The consultation object.
	 *
	 * @return void
	 *
	 * @throws ParticipationWindowClosedException When the consultation is closed or past its deadline.
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md
	 */
	public function assertConsultationAcceptsSubmissions(array $consultation): void {
		if ($this->consultationAcceptsSubmissions(consultation: $consultation) === false) {
			throw new ParticipationWindowClosedException(message: $this->translate(text: 'This consultation is not open for submissions'));
		}
	}//end assertConsultationAcceptsSubmissions()

	/**
	 * Determine whether a budget round currently accepts proposal submissions.
	 *
	 * @param array<string, mixed> $round The budget round object.
	 *
	 * @return bool True when proposal submission is open.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function budgetAcceptsProposals(array $round): bool {
		if ((string)($round['status'] ?? 'draft') !== 'submission') {
			return false;
		}

		return $this->deadlineInFuture(value: ($round['submissionDeadline'] ?? null));
	}//end budgetAcceptsProposals()

	/**
	 * Determine whether a budget round currently accepts advisory votes.
	 *
	 * @param array<string, mixed> $round The budget round object.
	 *
	 * @return bool True when the voting window is open.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function budgetAcceptsVotes(array $round): bool {
		if ((string)($round['status'] ?? 'draft') !== 'voting') {
			return false;
		}

		return $this->deadlineInFuture(value: ($round['votingDeadline'] ?? null));
	}//end budgetAcceptsVotes()

	/**
	 * Whether an (optional) deadline value is unset or strictly in the future.
	 *
	 * A null/empty deadline means "no deadline configured" and is treated as
	 * still open. A past deadline closes the window regardless of stored status.
	 *
	 * @param mixed $value The deadline value (ISO-8601 string or null).
	 *
	 * @return bool True when the deadline has not passed.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function deadlineInFuture(mixed $value): bool {
		if ($value === null || $value === '') {
			return true;
		}

		$timestamp = strtotime((string)$value);
		if ($timestamp === false) {
			// Unparseable deadline: fail closed (treat as passed).
			return false;
		}

		return $timestamp > time();
	}//end deadlineInFuture()
}//end class
