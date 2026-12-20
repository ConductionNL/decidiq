<?php

/**
 * Decidiq Decision Publication Service
 *
 * Owns the server-side publication of a Decision: loading the object through
 * OpenRegister, validating that it is adopted and not yet published, stamping
 * `isPublished` / `publishedAt`, persisting the change and emitting the
 * fail-soft activity-feed event. DecisionController keeps only the HTTP
 * envelope and the admin authorization gate.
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
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\DecidiqProviderInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Server-side Decision publication (OWASP A01 / ADR-005).
 *
 * Every method returns a plain `{status, data}` envelope so the caller can
 * render it as a JSONResponse without the service knowing about the HTTP
 * layer beyond the status constant.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
 */
class DecisionPublicationService {
	/**
	 * Constructor for DecisionPublicationService.
	 *
	 * @param ContainerInterface $container DI container (lazy-loads OpenRegister services)
	 * @param LoggerInterface $logger The logger
	 * @param LegalRemedyResolver $remedies Refuses a type that declares no legal
	 *        remedies, and stamps the clause onto what the reader receives.
	 *        Deliberately NOT nullable: a null collaborator would mean the guard
	 *        quietly does not run, which is the state this parameter ends. It has
	 *        a real default because the resolver is pure and has nothing to inject.
	 * @param ConfidentialityRestrictions|null $confidentiality Reads the restrictions
	 *        that keep a decision out of the public. Null resolves it from the
	 *        container at publish time; when that fails the publish is refused
	 *        with a 503, so the check is never skipped.
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-a-decision-under-a-confidentiality-restriction-is-never-published
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly LegalRemedyResolver $remedies = new LegalRemedyResolver(),
		private readonly ?ConfidentialityRestrictions $confidentiality = null,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * A refusal in the reader's language.
	 *
	 * @param string $text The English source.
	 *
	 * @return string The translated text, or the source without a translator.
	 */
	private function translate(string $text): string {
		return ($this->l10n?->t($text) ?? $text);
	}//end translate()

	/**
	 * Publish a Decision.
	 *
	 * Validates server-side that outcome='adopted' and that the decision is
	 * not already published before persisting, then stamps `isPublished`
	 * ('public', the p3-citizen-participation enum value) and `publishedAt`.
	 *
	 * @param string $decisionId UUID of the Decision object
	 * @param string $actorUid Nextcloud UID of the publishing administrator
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
	 *
	 * @return array{status: int, data: array<string, mixed>} Response status + payload
	 */
	public function publish(string $decisionId, string $actorUid): array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (Throwable $e) {
			return $this->envelope(status: Http::STATUS_SERVICE_UNAVAILABLE, message: $this->translate(text: 'OpenRegister is not available.'));
		}

		$objectService->setRegister('decidiq');
		$objectService->setSchema('decision');

		$decision = $this->loadDecision(objectService: $objectService, decisionId: $decisionId);
		if ($decision === null) {
			return $this->envelope(
				status: Http::STATUS_NOT_FOUND,
				message: sprintf('Decision "%s" not found.', $decisionId)
			);
		}

		$refusal = $this->publicationRefusal(decision: $decision, decisionId: $decisionId);
		if ($refusal !== null) {
			return $refusal;
		}

		[$decision, $refusal] = $this->withRemedyClause(objectService: $objectService, decision: $decision);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->persistPublication(
			objectService: $objectService,
			decision: $decision,
			decisionId: $decisionId,
			actorUid: $actorUid
		);

	}//end publish()

	/**
	 * The refusal when the decision is not adopted-and-unpublished or is under a
	 * confidentiality restriction (or its restrictions cannot be read), else null.
	 *
	 * @param array<string, mixed> $decision   The decision.
	 * @param string               $decisionId Its id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
	 */
	private function publicationRefusal(array $decision, string $decisionId): ?array {
		// Server-side guard: only adopted, unpublished decisions may be published.
		$rejection = $this->resolvePublicationRejection(decision: $decision);
		if ($rejection !== null) {
			return $this->envelope(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: $rejection);
		}

		// A decision under an imposed or ratified confidentiality restriction
		// never reaches the public. Restrictions that cannot be read refuse the
		// publish rather than let it through.
		return $this->restrictionRejection(decisionId: $decisionId);
	}//end publicationRefusal()

	/**
	 * The decision stamped with its type's remedy clause, or the refusal when the
	 * type declares none.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $decision      The decision.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>|null}
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
	 */
	private function withRemedyClause(object $objectService, array $decision): array {
		// REQ-DWP-007. A published besluit that does not carry its remedy clause
		// tells nobody how to contest it, and the clause is the part a person
		// needs in order to disagree. Refused BEFORE the write, so a decision
		// whose type declares nothing is never published half-informed.
		$type = $this->typeOf(objectService: $objectService, decision: $decision);
		if ($type !== null) {
			try {
				$this->remedies->assertPublishable(type: $type);
			} catch (Throwable $e) {
				return [
					$decision,
					$this->envelope(
						status: Http::STATUS_UNPROCESSABLE_ENTITY,
						message: $e->getMessage()
					),
				];
			}

			// Stamped onto what is persisted, so the reader receives it rather
			// than the clause living only in the type. stamp() leaves an
			// already-stamped decision alone.
			$decision = $this->remedies->stamp(decision: $decision, type: $type);
		}

		return [$decision, null];
	}//end withRemedyClause()

	/**
	 * The decision type this decision is an instance of, or null.
	 *
	 * `Decision.type` is a uuid reference to a `decision-template`. It is
	 * NULLABLE, and a decision that names no type is left alone rather than
	 * refused: we cannot read remedies off a type that was never chosen, and
	 * refusing would stop every untyped decision from publishing, which is a
	 * break rather than a guard. Those decisions still publish with no clause,
	 * and that gap is named in the change's reachability scope.
	 *
	 * @param object $objectService OpenRegister ObjectService instance
	 * @param array<string, mixed> $decision The Decision object array
	 *
	 * @return array<string, mixed>|null The type, or null when there is none to read.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-007)
	 */
	private function typeOf(object $objectService, array $decision): ?array {
		$typeId = trim((string)($decision['type'] ?? ''));
		if ($typeId === '') {
			return null;
		}

		try {
			$objectService->setSchema('decision-template');
			$found = $objectService->find(id: $typeId);
		} catch (Throwable $e) {
			// An unreadable type must not take publication down; it means we
			// cannot answer the remedy question, not that the answer is no.
			$this->logger->warning(
				'Decidiq: could not read a decision type for the remedy clause',
				['type' => $typeId, 'reason' => $e->getMessage()]
			);
			$found = null;
		} finally {
			// The caller set this to `decision` and the persist below depends
			// on it; leaving it pointed at the template schema would save the
			// decision into the wrong one.
			$objectService->setSchema('decision');
		}

		if ($found === null) {
			return null;
		}

		return (array)$found->getObject();
	}//end typeOf()

	/**
	 * The refusal for a decision under a confidentiality restriction, or null.
	 *
	 * @param string $decisionId UUID of the Decision object
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-a-decision-under-a-confidentiality-restriction-is-never-published
	 *
	 * @return array{status: int, data: array<string, mixed>}|null 422 when restricted, 503 when unreadable.
	 */
	private function restrictionRejection(string $decisionId): ?array {
		$unreadable = $this->translate(text: 'The decision was not published: its confidentiality could not be checked. Try again in a moment.');

		try {
			$reader = ($this->confidentiality ?? $this->container->get(ConfidentialityRestrictions::class));
			if (($reader instanceof ConfidentialityRestrictions) === false) {
				return $this->envelope(status: Http::STATUS_SERVICE_UNAVAILABLE, message: $unreadable);
			}

			$restricted = $reader->isDecisionRestricted(decisionId: $decisionId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: confidentiality restrictions unreadable, decision not published',
				['decision' => $decisionId, 'reason' => $e->getMessage()]
			);
			return $this->envelope(status: Http::STATUS_SERVICE_UNAVAILABLE, message: $unreadable);
		}

		if ($restricted === true) {
			return $this->envelope(
				status: Http::STATUS_UNPROCESSABLE_ENTITY,
				message: $this->translate(text: 'This decision is under a confidentiality restriction and is not publishable.')
			);
		}

		return null;
	}//end restrictionRejection()

	/**
	 * Load the Decision object as a plain array, or null when it does not exist.
	 *
	 * OpenRegister's find() raises DoesNotExistException for an unknown id
	 * (instead of returning null), so treat that — and a null return — as
	 * not-found.
	 *
	 * @param object $objectService OpenRegister ObjectService instance
	 * @param string $decisionId UUID of the Decision object
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadDecision(object $objectService, string $decisionId): ?array {
		try {
			$entity = $objectService->find(id: $decisionId);
		} catch (DoesNotExistException) {
			$entity = null;
		}

		if ($entity === null) {
			return null;
		}

		return (array)$entity->getObject();
	}//end loadDecision()

	/**
	 * Resolve why a Decision may not be published, or null when it may.
	 *
	 * P3-citizen-participation: isPublished is an enum
	 * ('internal' | 'public' | 'confidential'). Only 'internal' decisions are
	 * eligible; the legacy boolean form is backward-compatible by treating
	 * `true` as already published.
	 *
	 * @param array<string, mixed> $decision The Decision object array
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
	 *
	 * @return string|null Rejection message, or null when publication may proceed
	 */
	private function resolvePublicationRejection(array $decision): ?string {
		if (($decision['outcome'] ?? '') !== 'adopted') {
			return $this->translate(text: 'Only an adopted decision can be published.');
		}

		$published = ($decision['isPublished'] ?? 'internal');
		if (in_array(needle: $published, haystack: ['public', 'confidential', true], strict: true) === true) {
			return $this->translate(text: 'This decision is already published.');
		}

		return null;
	}//end resolvePublicationRejection()

	/**
	 * Stamp and persist the publication, then emit the activity-feed event.
	 *
	 * @param object $objectService OpenRegister ObjectService instance
	 * @param array<string, mixed> $decision The Decision object array
	 * @param string $decisionId UUID of the Decision object
	 * @param string $actorUid Nextcloud UID of the publishing administrator
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
	 *
	 * @return array{status: int, data: array<string, mixed>} Response status + payload
	 */
	private function persistPublication(object $objectService, array $decision, string $decisionId, string $actorUid): array {
		$updated = $decision;

		$updated['isPublished'] = 'public';
		$updated['publishedAt'] = date(DATE_ATOM);

		try {
			$result = $this->storePublished(objectService: $objectService, updated: $updated, decisionId: $decisionId);

			$this->announcePublished(
				decisionId: $decisionId,
				actorUid: $actorUid,
				title: (string)($updated['title'] ?? $decisionId)
			);

			return ['status' => Http::STATUS_OK, 'data' => $result];
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: Failed to publish Decision',
				['id' => $decisionId, 'exception' => $e->getMessage()]
			);
			return $this->envelope(
				status: Http::STATUS_SERVICE_UNAVAILABLE,
				message: $this->translate(text: 'The decision could not be published. Try again.')
			);
		}//end try

	}//end persistPublication()

	/**
	 * Save the stamped decision and answer what OpenRegister stored.
	 *
	 * ObjectServiceInterface::saveObject() answers the stored entity, so
	 * anything OpenRegister adds or normalises on write (a version, an @self
	 * block, a defaulted property) reaches the caller.
	 *
	 * @param object $objectService OpenRegister ObjectService instance
	 * @param array<string, mixed> $updated The stamped Decision object array
	 * @param string $decisionId UUID of the Decision object
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
	 *
	 * @return array<string, mixed> The stored decision
	 */
	private function storePublished(object $objectService, array $updated, string $decisionId): array {
		$saved = $objectService->saveObject(
			object: $updated,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: 'decision'),
				uuid: $decisionId
			)
		);

		return (array)$saved->getObject();
	}//end storePublished()

	/**
	 * Log the publication and emit the activity-feed event.
	 *
	 * @param string $decisionId UUID of the Decision object
	 * @param string $actorUid Nextcloud UID of the publishing administrator
	 * @param string $title Human-readable decision title
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
	 *
	 * @return void
	 */
	private function announcePublished(string $decisionId, string $actorUid, string $title): void {
		$this->logger->info(
			'Decidiq: Decision published',
			['id' => $decisionId, 'publishedBy' => $actorUid]
		);

		$this->publishActivity(title: $title, decisionId: $decisionId);
	}//end announcePublished()

	/**
	 * Publish the governance activity-feed event for a published decision.
	 *
	 * Fail-soft: the decision is already persisted, so an activity failure is
	 * logged at debug level and swallowed.
	 *
	 * @param string $title Human-readable decision title
	 * @param string $decisionId UUID of the Decision object
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return void
	 */
	private function publishActivity(string $title, string $decisionId): void {
		try {
			$this->container->get(ActivityPublisherService::class)->publishGovernanceEvent(
				activity: [
					'subject' => DecidiqProviderInterface::SUBJECT_DECISION_PUBLISHED,
					'title' => $title,
					'status' => 'public',
					'objectType' => 'decision',
					'objectUuid' => $decisionId,
					'segment' => 'decisions',
				]
			);
		} catch (Throwable $activityError) {
			$this->logger->debug(
				'Decidiq: activity publish skipped',
				['error' => $activityError->getMessage()]
			);
		}//end try

	}//end publishActivity()

	/**
	 * Build a message-only response envelope.
	 *
	 * @param int $status HTTP status code
	 * @param string $message Human-readable message
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-6.2
	 *
	 * @return array{status: int, data: array<string, mixed>}
	 */
	private function envelope(int $status, string $message): array {
		return [
			'status' => $status,
			'data' => ['message' => $message],
		];

	}//end envelope()
}//end class
