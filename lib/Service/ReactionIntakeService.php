<?php

/**
 * Decidiq Reaction Intake Service
 *
 * Reaction submission + moderation for citizen-participation consultations.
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
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\ReactionIntakeServiceInterface;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IAppConfig;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Stateless service handling ConsultationReaction intake and moderation.
 *
 * Intake matrix (auth posture x policy):
 * - Authenticated + pre-moderation  -> pending
 * - Authenticated + post-moderation -> approved (auto)
 * - Anonymous (only when enabled)   -> ALWAYS pending (pre-moderation), pseudonymous submitterId
 *
 * @spec openspec/specs/citizen-participation/spec.md
 *
 * @psalm-api Reached through ReactionIntakeServiceInterface, so psalm sees no caller of its public methods.
 */
class ReactionIntakeService implements ReactionIntakeServiceInterface {
	use TranslatesParameterisedText;


	/**
	 * Maximum reaction body length in bytes (server-side payload cap).
	 */
	public const MAX_BODY_BYTES = 5000;

	/**
	 * Constructor for ReactionIntakeService.
	 *
	 * @param LoggerInterface $logger The logger
	 * @param IAppConfig $appConfig App config (pseudonym secret)
	 * @param ParticipationLifecycleService $lifecycleService Deadline/status guards
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IAppConfig $appConfig,
		private readonly ParticipationLifecycleService $lifecycleService,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Resolve the OpenRegister ObjectService lazily.
	 *
	 * @return object The ObjectService instance.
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
	 * Submit a reaction on a consultation.
	 *
	 * Enforces: consultation open + deadline (server-side, independent of
	 * stored status), payload cap, anonymous gate (per-consultation
	 * anonymousReactionsAllowed), and moderation defaulting. Anonymous
	 * submissions receive a pseudonymous submitterId and are ALWAYS pending;
	 * authenticated submissions auto-approve only under post-moderation.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string $body The reaction text.
	 * @param string|null $ncUid The authenticated Nextcloud UID, or null for anonymous.
	 * @param string|null $clientSeed A client fingerprint (e.g. remote addr) for the anon pseudonym; never stored raw.
	 *
	 * @return array<string, mixed> The created ConsultationReaction object.
	 *
	 * @throws RuntimeException When the consultation is not found, or closed or past its
	 *                          deadline (then the lifecycle service's window exception, a
	 *                          RuntimeException the responder answers with 400).
	 * @throws InvalidArgumentException When the body is empty/oversized or anonymous intake is not enabled.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 * @spec openspec/specs/p3-citizen-participation/spec.md
	 */
	#[Override]
	public function submitReaction(string $consultationId, string $body, ?string $ncUid, ?string $clientSeed = null): array {
		$body = $this->validBody(body: $body);

		$consultation = $this->loadConsultation(consultationId: $consultationId);

		// Server-side window guard (open + future deadline), independent of stored status.
		$this->lifecycleService->assertConsultationAcceptsSubmissions(consultation: $consultation);

		$isAnonymous = $this->anonymousAllowedOrRefused(consultation: $consultation, ncUid: $ncUid);

		return $this->storeReaction(
			reaction: $this->reactionRecord(
				consultationId: $consultationId,
				body: $body,
				consultation: $consultation,
				submitter: ['ncUid' => $ncUid, 'isAnonymous' => $isAnonymous, 'clientSeed' => $clientSeed]
			)
		);
	}//end submitReaction()

	/**
	 * The reaction record: its body, who sent it and the moderation status that follows from the policy.
	 *
	 * @param string               $consultationId The consultation UUID
	 * @param string               $body         The validated body
	 * @param array<string, mixed> $consultation The consultation reacted to
	 * @param array{ncUid: string|null, isAnonymous: bool, clientSeed: string|null} $submitter The sender
	 *
	 * @return array<string, mixed>
	 */
	private function reactionRecord(string $consultationId, string $body, array $consultation, array $submitter): array {
		$policy         = (string)($consultation['moderationPolicy'] ?? 'pre-moderation');

		return [
			'body' => $body,
			'moderationStatus' => $this->resolveModerationStatus(isAnonymous: $submitter['isAnonymous'], policy: $policy),
			'submitterId' => $this->submitterIdOf(consultationId: $consultationId, submitter: $submitter),
			'submittedAt' => date(DATE_ATOM),
			'relations' => [
				['register' => 'decidiq', 'schema' => 'public-consultation', 'id' => $consultationId],
			],
		];
	}//end reactionRecord()

	/**
	 * The consultation as an array, refused when it does not exist.
	 *
	 * @param string $consultationId UUID of the consultation
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the consultation was not found
	 */
	private function loadConsultation(string $consultationId): array {
		$entity = $this->objectService()->find(id: $consultationId, options: (new RegisterOptions())->find(schema: 'public-consultation'));
		if ($entity === null) {
			throw new RuntimeException($this->translate(text: 'The consultation was not found.'));
		}

		return $entity->jsonSerialize();
	}//end loadConsultation()

	/**
	 * Store the reaction past OpenRegister's per-user create rule.
	 *
	 * The intake's checks (open window, anonymous gate, pending moderation) are
	 * the guard: ConsultationReaction grants citizens no create on the object API
	 * (a direct POST there would skip moderation), and without this every citizen
	 * and anonymous reaction failed with 409.
	 *
	 * @param array<string, mixed> $reaction The reaction record
	 *
	 * @return array<string, mixed> The saved reaction
	 */
	private function storeReaction(array $reaction): array {
		$saved = $this->objectService()->saveObject(
			object: $reaction,
			options: (new RegisterOptions())->save(schema: 'consultation-reaction'),
			_rbac: false,
			_multitenancy: false
		);
		return $this->normaliseSaved(saved: $saved, fallback: $reaction);
	}//end storeReaction()

	/**
	 * Import one response of the consultation's intake form as a reaction.
	 *
	 * An imported response always starts as `pending`, whatever the
	 * consultation's moderation policy: it enters the moderation queue like an
	 * anonymous reaction and is never public before a moderator approves it.
	 * The reaction's id is derived from the source key, so importing the same
	 * response again finds it and creates nothing.
	 *
	 * @param string               $consultationId The consultation UUID.
	 * @param string               $body           The response text.
	 * @param array<string, mixed> $origin         Where it came from: `sourceKey` (unique to the response, e.g. `forms:<formId>:<submissionId>`),
	 *                                             `submitter` (the Nextcloud UID of a named respondent; null, empty or an `anon-` id for an
	 *                                             anonymous one, then stored pseudonymously) and `submittedAt` (epoch seconds, 0: now).
	 *
	 * @return array<string, mixed>|null The created reaction, or null when it was imported before.
	 *
	 * @throws RuntimeException When the consultation is not found.
	 * @throws InvalidArgumentException When the body is empty or too long.
	 *
	 * @spec openspec/specs/leaf-integrations/spec.md#requirement-req-leaf-004-consultation-intake-shall-be-offered-via-the-forms-leaf-into-the-existing-reaction-path
	 */
	public function importReaction(string $consultationId, string $body, array $origin): ?array {
		['sourceKey' => $sourceKey, 'submitter' => $submitter, 'submittedAt' => $submittedAt] = $origin;
		$body = $this->validBody(body: $body);

		$objectService = $this->objectService();
		if ($objectService->find(id: $consultationId, options: (new RegisterOptions())->find(schema: 'public-consultation')) === null) {
			throw new RuntimeException($this->translate(text: 'The consultation was not found.'));
		}

		$uuid = self::importedReactionId(consultationId: $consultationId, sourceKey: $sourceKey);
		if ($objectService->find(id: $uuid, options: (new RegisterOptions())->find(schema: 'consultation-reaction')) !== null) {
			return null;
		}

		$reaction = [
			'body' => $body,
			'moderationStatus' => 'pending',
			'submitterId' => $this->importedSubmitterId(consultationId: $consultationId, submitter: $submitter, sourceKey: $sourceKey),
			'submittedAt' => self::atomOf(epoch: $submittedAt),
			'consultation' => $consultationId,
			'relations' => [
				['register' => 'decidiq', 'schema' => 'public-consultation', 'id' => $consultationId],
			],
		];

		$saved = $objectService->saveObject(
			object: $reaction,
			options: (new RegisterOptions())->save(schema: 'consultation-reaction', uuid: $uuid)
		);

		return $this->normaliseSaved(saved: $saved, fallback: $reaction);
	}//end importReaction()

	/**
	 * The stable reaction id of an imported response: a UUID derived from the consultation and the source key.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string $sourceKey      The response's source key.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/leaf-integrations/spec.md#requirement-req-leaf-004-consultation-intake-shall-be-offered-via-the-forms-leaf-into-the-existing-reaction-path
	 */
	public static function importedReactionId(string $consultationId, string $sourceKey): string {
		$hex = sha1('decidiq:consultation-reaction:' . $consultationId . ':' . $sourceKey);
		$hex = substr($hex, 0, 12) . '5' . substr($hex, 13, 3) . dechex((hexdec($hex[16]) & 0x3) | 0x8) . substr($hex, 17, 15);

		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
	}//end importedReactionId()

	/**
	 * The submitter id of an imported response: the UID of a named respondent, else a pseudonym.
	 *
	 * @param string      $consultationId The consultation UUID.
	 * @param string|null $submitter      The respondent as the source names them.
	 * @param string      $sourceKey      The response's source key, the pseudonym seed of an unnamed respondent.
	 *
	 * @return string
	 */
	private function importedSubmitterId(string $consultationId, ?string $submitter, string $sourceKey): string {
		$submitter = (string)$submitter;
		if ($submitter !== '' && str_starts_with($submitter, 'anon-') === false) {
			return $submitter;
		}

		$seed = $submitter;
		if ($seed === '') {
			$seed = $sourceKey;
		}

		return $this->pseudonymousId(consultationId: $consultationId, seed: 'import:' . $seed);
	}//end importedSubmitterId()

	/**
	 * An epoch as an ATOM date, now for 0 or less.
	 *
	 * @param int $epoch Epoch seconds.
	 *
	 * @return string
	 */
	private static function atomOf(int $epoch): string {
		if ($epoch <= 0) {
			return date(DATE_ATOM);
		}

		return gmdate(DATE_ATOM, $epoch);
	}//end atomOf()

	/**
	 * The trimmed reaction body; refused when empty or longer than MAX_BODY_BYTES.
	 *
	 * @param string $body The submitted body.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the body is empty or too long.
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md
	 */
	private function validBody(string $body): string {
		$body = trim($body);
		if ($body === '') {
			throw new InvalidArgumentException($this->translate(text: 'Write your reaction before sending it.'));
		}

		if (strlen($body) > self::MAX_BODY_BYTES) {
			throw new InvalidArgumentException(
				$this->translate(text: 'Your reaction is too long: the maximum is %d bytes.', parameters: [self::MAX_BODY_BYTES])
			);
		}

		return $body;
	}//end validBody()

	/**
	 * Whether the reaction is anonymous. Anonymous intake is allowed only when staff
	 * enabled it on this consultation.
	 *
	 * @param array<string, mixed> $consultation The consultation.
	 * @param string|null          $ncUid        The submitting user, or null/'' when anonymous.
	 *
	 * @return bool
	 *
	 * @throws InvalidArgumentException When an anonymous reaction is not allowed.
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md
	 */
	private function anonymousAllowedOrRefused(array $consultation, ?string $ncUid): bool {
		$isAnonymous = ($ncUid === null || $ncUid === '');
		if ($isAnonymous === true && ($consultation['anonymousReactionsAllowed'] ?? false) !== true) {
			throw new InvalidArgumentException($this->translate(text: 'This consultation does not accept anonymous reactions.'));
		}

		return $isAnonymous;
	}//end anonymousAllowedOrRefused()

	/**
	 * Approve a pending reaction (staff action).
	 *
	 * Sets moderationStatus to 'approved' so the reaction surfaces in the
	 * consultation's reactions relation and becomes eligible for publication.
	 *
	 * @param string $reactionId The reaction UUID.
	 * @param string|null $reason Optional moderation note.
	 *
	 * @return array<string, mixed> The updated reaction object.
	 *
	 * @throws RuntimeException When the reaction is not found.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	#[Override]
	public function approveReaction(string $reactionId, ?string $reason = null): array {
		$objectService = $this->objectService();
		$entity = $objectService->find(id: $reactionId, options: (new RegisterOptions())->find(schema: 'consultation-reaction'));
		if ($entity === null) {
			throw new RuntimeException($this->translate(text: 'The reaction was not found.'));
		}

		$reaction = $entity->jsonSerialize();

		$reaction['moderationStatus'] = 'approved';
		if ($reason !== null && $reason !== '') {
			$reaction['moderationReason'] = $reason;
		}

		$saved = $objectService->saveObject(
			object: $reaction,
			options: (new RegisterOptions())->save(schema: 'consultation-reaction'),
			_rbac: false,
			_multitenancy: false
		);

		// Increment the parent consultation's submissionCount when a reaction is
		// approved (pre-moderation: reactions start as pending and only count
		// toward the public total once a moderator approves them).
		$this->incrementConsultationSubmissionCount(reaction: $reaction, objectService: $objectService);

		return $this->normaliseSaved(saved: $saved, fallback: $reaction);
	}//end approveReaction()

	/**
	 * Increment the parent consultation's submissionCount by 1.
	 *
	 * Resolves the consultation id from the reaction's relations array,
	 * fetches the consultation, bumps its submissionCount, and saves it.
	 * Failures are swallowed (log-only) so a missing relation never breaks
	 * the moderation flow.
	 *
	 * @param array<string,mixed> $reaction The approved reaction.
	 * @param \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService The OR object service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function incrementConsultationSubmissionCount(array $reaction, mixed $objectService): void {
		$consultationId = $this->consultationIdOf(reaction: $reaction);
		if ($consultationId === null) {
			return;
		}

		try {
			$this->bumpSubmissionCount(consultationId: $consultationId, objectService: $objectService);
		} catch (Throwable $e) {
			$this->logger->warning(
				'ReactionIntakeService: could not increment consultation submissionCount: ' . $e->getMessage()
			);
		}

	}//end incrementConsultationSubmissionCount()

	/**
	 * Resolve the public-consultation id from a reaction's relations.
	 *
	 * @param array<string,mixed> $reaction The reaction.
	 *
	 * @return string|null The consultation id, or null when none is related.
	 */
	private function consultationIdOf(array $reaction): ?string {
		foreach ((array)($reaction['relations'] ?? []) as $rel) {
			if (self::isConsultationRelation(rel: $rel) === true) {
				return (string)$rel['id'];
			}
		}

		return null;

	}//end consultationIdOf()

	/**
	 * Whether a relation entry points at a public consultation.
	 *
	 * @param mixed $rel One relation entry.
	 *
	 * @return bool
	 */
	private static function isConsultationRelation(mixed $rel): bool {
		return is_array($rel) === true && (($rel['schema'] ?? '') === 'public-consultation') && isset($rel['id']) === true;
	}//end isConsultationRelation()

	/**
	 * Add one to a consultation's submissionCount and save it.
	 *
	 * @param string $consultationId The consultation id.
	 * @param mixed  $objectService  The OR object service.
	 *
	 * @return void
	 */
	private function bumpSubmissionCount(string $consultationId, mixed $objectService): void {
		$consultationEntity = $objectService->find(
			id: $consultationId,
			options: (new RegisterOptions())->find(schema: 'public-consultation')
		);
		if ($consultationEntity === null) {
			return;
		}

		$consultation = $consultationEntity->jsonSerialize();
		$consultation['submissionCount'] = ((int)($consultation['submissionCount'] ?? 0)) + 1;
		$objectService->saveObject(
			object: $consultation,
			options: (new RegisterOptions())->save(schema: 'public-consultation'),
			_rbac: false,
			_multitenancy: false
		);

	}//end bumpSubmissionCount()

	/**
	 * Reject a pending reaction (staff action).
	 *
	 * Sets moderationStatus to 'rejected' with a reason. The object is retained
	 * (soft-delete conventions) for audit and never counts toward
	 * submissionCount.
	 *
	 * @param string $reactionId The reaction UUID.
	 * @param string $reason The rejection reason.
	 *
	 * @return array<string, mixed> The updated reaction object.
	 *
	 * @throws RuntimeException When the reaction is not found.
	 * @throws InvalidArgumentException When no reason is given.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	#[Override]
	public function rejectReaction(string $reactionId, string $reason): array {
		$reason = trim($reason);
		if ($reason === '') {
			throw new InvalidArgumentException($this->translate(text: 'A rejection reason is required.'));
		}

		$objectService = $this->objectService();
		$entity = $objectService->find(id: $reactionId, options: (new RegisterOptions())->find(schema: 'consultation-reaction'));
		if ($entity === null) {
			throw new RuntimeException($this->translate(text: 'The reaction was not found.'));
		}

		$reaction = $entity->jsonSerialize();
		$reaction['moderationStatus'] = 'rejected';
		$reaction['moderationReason'] = $reason;

		$saved = $objectService->saveObject(
			object: $reaction,
			options: (new RegisterOptions())->save(schema: 'consultation-reaction'),
			_rbac: false,
			_multitenancy: false
		);

		return $this->normaliseSaved(saved: $saved, fallback: $reaction);
	}//end rejectReaction()

	/**
	 * The submitter id recorded on a reaction, from the sender as reactionRecord() receives it.
	 *
	 * @param string                                                                 $consultationId The consultation UUID.
	 * @param array{ncUid: string|null, isAnonymous: bool, clientSeed: string|null} $submitter      The sender.
	 *
	 * @return string|null The submitter id to persist.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function submitterIdOf(string $consultationId, array $submitter): ?string {
		return $this->resolveSubmitterId(
			consultationId: $consultationId,
			ncUid: $submitter['ncUid'],
			isAnonymous: $submitter['isAnonymous'],
			clientSeed: $submitter['clientSeed']
		);
	}//end submitterIdOf()

	/**
	 * Resolve the submitter id recorded on a reaction.
	 *
	 * A named submitter is stored by Nextcloud UID; an anonymous one is
	 * reduced to a stable pseudonymous token that reveals no PII.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string|null $ncUid The Nextcloud UID of a named submitter.
	 * @param bool $isAnonymous Whether the reaction is anonymous.
	 * @param string|null $clientSeed Client fingerprint for the anonymous token.
	 *
	 * @return string|null The submitter id to persist.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function resolveSubmitterId(
		string $consultationId,
		?string $ncUid,
		bool $isAnonymous,
		?string $clientSeed,
	): ?string {
		if ($isAnonymous === false) {
			return $ncUid;
		}

		return $this->pseudonymousId(consultationId: $consultationId, seed: ($clientSeed ?? ''));
	}//end resolveSubmitterId()

	/**
	 * Decide the moderation status a new reaction starts in.
	 *
	 * Anonymous reactions are ALWAYS pre-moderated regardless of the
	 * consultation's policy; only a named submitter under post-moderation is
	 * auto-approved.
	 *
	 * @param bool $isAnonymous Whether the reaction is anonymous.
	 * @param string $policy The consultation's moderation policy.
	 *
	 * @return string Either 'approved' or 'pending'.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function resolveModerationStatus(bool $isAnonymous, string $policy): string {
		if ($isAnonymous === false && $policy === 'post-moderation') {
			return 'approved';
		}

		return 'pending';
	}//end resolveModerationStatus()

	/**
	 * Build a stable, opaque pseudonymous submitter id for an anonymous reaction.
	 *
	 * HMAC(secret, consultationId:clientSeed) so the same anonymous client on
	 * the same consultation maps to one stable token (enabling per-client
	 * dedup/rate context) while the token reveals no PII and cannot be reversed
	 * without the server-side secret.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string $seed A client fingerprint (never stored raw).
	 *
	 * @return string A 'anon-' prefixed hex token.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function pseudonymousId(string $consultationId, string $seed): string {
		$secret = $this->appConfig->getValueString(AppIdentity::APP_ID, 'participation_pseudonym_secret', '');
		if ($secret === '') {
			$secret = bin2hex(random_bytes(32));
			$this->appConfig->setValueString(AppIdentity::APP_ID, 'participation_pseudonym_secret', $secret);
		}

		return 'anon-' . hash_hmac('sha256', $consultationId . ':' . $seed, $secret);
	}//end pseudonymousId()
}//end class
