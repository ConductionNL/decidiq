<?php

/**
 * Decidiq Decision Context Resolver
 *
 * Resolves the OpenRegister objects and identities that surround a decision:
 * the decision itself, its linked meeting, its governance domain, its
 * governance body and the Nextcloud UID of the meeting chair. Owning this
 * lookup chain here keeps DecisionLifecycleService focused on the state
 * machine itself.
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
 * @spec openspec/specs/decision-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Read-only context lookups for the guarded decision lifecycle.
 *
 * Every lookup goes through OpenRegister's ObjectService, so per-object RBAC
 * applies unchanged: find() returns null (or throws DoesNotExistException) for
 * objects the session user may not read, which every method here maps to null.
 * Callers MUST treat null as "unavailable" and fail closed.
 *
 * @spec openspec/specs/decision-management/spec.md
 */
class DecisionContextResolver {
	/**
	 * Domain reported when a decision's governance domain cannot be resolved
	 * from its governance body. Deliberately NOT a key of
	 * DecisionTransitionGuard::DOMAIN_POLICIES, so the guard applies its
	 * restricted default-deny policy (#1291).
	 *
	 * @var string
	 */
	public const UNRESOLVED_DOMAIN = 'restricted';

	/**
	 * The lifecycle domains a decision template may name: the keys of
	 * DecisionTransitionGuard's policy table (REQ-DCDH-011).
	 */
	public const TEMPLATE_DOMAINS = ['legislative', 'association', 'corporate', 'operations', 'citizen'];

	/**
	 * Constructor for DecisionContextResolver.
	 *
	 * @param LoggerInterface $logger The logger
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Load a decision object as a plain array, or null when missing /
	 * unreadable for the session user (ObjectService RBAC).
	 *
	 * @param object $objectService OpenRegister ObjectService instance
	 * @param string $decisionId UUID of the decision
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return array<string, mixed>|null
	 */
	public function loadDecision(object $objectService, string $decisionId): ?array {
		try {
			$entity = $objectService->find(id: $decisionId, options: new ObjectFindOptions(register: 'decidiq', schema: 'decision'));
		} catch (DoesNotExistException) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return (array)$entity->jsonSerialize();
	}//end loadDecision()

	/**
	 * Resolve the meeting linked to a decision, if any.
	 *
	 * Decisions reference their meeting either through the `meeting` relation
	 * property or the legacy `relations.Meeting` array written by
	 * LiveDecisionService — both shapes are accepted.
	 *
	 * @param object $objectService OpenRegister ObjectService instance
	 * @param array<string, mixed> $decision Decision object array
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return array<string, mixed>|null Meeting object array or null when not linked / not found
	 */
	public function resolveLinkedMeeting(object $objectService, array $decision): ?array {
		$meetingId = $this->resolveRelationId(value: $this->readMeetingReference(decision: $decision));
		if ($meetingId === null) {
			return null;
		}

		try {
			$entity = $objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		} catch (DoesNotExistException) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return (array)$entity->jsonSerialize();
	}//end resolveLinkedMeeting()

	/**
	 * Read the raw meeting reference off a decision (relation property or the
	 * legacy `relations.Meeting` array), without resolving it to an id.
	 *
	 * @param array<string, mixed> $decision Decision object array
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return mixed The raw reference: a UUID string, a relation array, or null
	 */
	public function readMeetingReference(array $decision): mixed {
		return ($decision['meeting'] ?? ($decision['relations']['Meeting'][0] ?? null));
	}//end readMeetingReference()

	/**
	 * Normalise a relation value (a UUID string or a `{id: ...}` array) to a
	 * non-empty UUID string, or null when it carries no usable id.
	 *
	 * @param mixed $value Raw relation value read off an object property
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return string|null
	 */
	public function resolveRelationId(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? null);
		}

		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end resolveRelationId()

	/**
	 * Resolve the governance domain for policy lookup.
	 *
	 * The domain is declared on exactly one schema: GovernanceBody.domain.
	 * Neither Decision nor Meeting declares a `domain` property, so the body
	 * is the only source read here (#1291). The body is found through
	 * resolveGovernanceBodyId(), the same body whose process template
	 * supplies the policy override, so domain and override always describe
	 * the same body. It is loaded through ObjectService (RBAC applies) and
	 * its `domain` is returned verbatim.
	 *
	 * FAILS CLOSED: when no body is linked or the body cannot be read,
	 * UNRESOLVED_DOMAIN is returned. A readable body that carries no domain
	 * takes its decision template's `context` when that is a policy key
	 * (REQ-DCDH-011), and UNRESOLVED_DOMAIN otherwise. That value is not a
	 * key of DecisionTransitionGuard's domain-policy table, so the guard
	 * applies its restricted default-deny policy (quorum enforced, sensitive
	 * transitions chair-only, no decide-without-vote). The permissive
	 * `operations` policy only applies to a body that declares it. Body
	 * domain presets outside the policy table (e.g. `municipal`) likewise
	 * map to the restricted policy inside the guard.
	 *
	 * @param object $objectService OpenRegister ObjectService instance
	 * @param array<string, mixed> $decision Decision object array
	 * @param array<string, mixed>|null $meeting Linked meeting object array, when any
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return string The governance body's domain, or UNRESOLVED_DOMAIN
	 */
	public function resolveDomain(object $objectService, array $decision, ?array $meeting): string {
		$bodyId = $this->resolveGovernanceBodyId(decision: $decision, meeting: $meeting);
		if ($bodyId === null) {
			return self::UNRESOLVED_DOMAIN;
		}

		$body = $this->governanceBody(objectService: $objectService, bodyId: $bodyId);
		if ($body === null) {
			return self::UNRESOLVED_DOMAIN;
		}

		$domain = $this->firstNonEmptyString(candidates: [($body['domain'] ?? null)]);
		if ($domain !== null) {
			return $domain;
		}

		// The body was read and names no domain: the decision's template may (REQ-DCDH-011).
		return ($this->templateDomain(objectService: $objectService, decision: $decision) ?? self::UNRESOLVED_DOMAIN);

	}//end resolveDomain()

	/**
	 * The governance body's data, or null (with a warning) when it cannot be read.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param string $bodyId        UUID of the governance body
	 *
	 * @return array<string, mixed>|null
	 */
	private function governanceBody(object $objectService, string $bodyId): ?array {
		try {
			$entity = $objectService->find(id: $bodyId, options: new ObjectFindOptions(register: 'decidiq', schema: 'governance-body'));
		} catch (DoesNotExistException) {
			return null;
		}

		if ($entity === null) {
			$this->logger->warning(
				'Decidiq DecisionLifecycleService: governance body not readable, applying restricted policy',
				['governanceBodyId' => $bodyId]
			);
			return null;
		}

		return (array)$entity->jsonSerialize();
	}//end governanceBody()

	/**
	 * The lifecycle domain the decision's template names in its `context`
	 * ("maps to the guard fallback domain when unset"), when it is one the
	 * transition guard knows; null when there is no template, it cannot be
	 * read as the caller, or it names none or another value.
	 *
	 * @param object               $objectService OpenRegister ObjectService instance
	 * @param array<string, mixed> $decision      Decision object array
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md#requirement-req-dcdh-011-a-decision-template-carries-its-decisions-kind-and-default-lifecycle-domain
	 *
	 * @return string|null
	 */
	private function templateDomain(object $objectService, array $decision): ?string {
		$templateId = $this->resolveRelationId(value: ($decision['type'] ?? null));
		if ($templateId === null) {
			return null;
		}

		$template = self::readTemplate(objectService: $objectService, templateId: $templateId);
		if ($template === null) {
			return null;
		}

		return self::knownDomain(domain: ($template['context'] ?? null));
	}//end templateDomain()

	/**
	 * The decision template as the caller may read it, or null when it is
	 * missing or unreadable.
	 *
	 * @param object $objectService OpenRegister ObjectService instance
	 * @param string $templateId    The template's id
	 *
	 * @return array<string, mixed>|null The serialised template.
	 */
	private static function readTemplate(object $objectService, string $templateId): ?array {
		try {
			$template = $objectService->find(id: $templateId, options: new ObjectFindOptions(register: 'decidiq', schema: 'decision-template'));
		} catch (Throwable) {
			return null;
		}

		if ($template === null) {
			return null;
		}

		return (array)$template->jsonSerialize();
	}//end readTemplate()

	/**
	 * The template's context when it is a lifecycle domain the guard knows.
	 *
	 * @param mixed $domain The template's `context` value
	 *
	 * @return string|null The domain, or null for any other value.
	 */
	private static function knownDomain(mixed $domain): ?string {
		if (is_string($domain) === false || in_array($domain, self::TEMPLATE_DOMAINS, true) === false) {
			return null;
		}

		return $domain;
	}//end knownDomain()

	/**
	 * The sentence for a transition the domain policy refuses on this decision.
	 *
	 * When the decision (or its meeting) names no governance body, the
	 * sentence says so and who has to name it (REQ-DDE-009).
	 *
	 * @param string                    $action   The refused transition action
	 * @param string                    $domain   The domain the decision resolved to
	 * @param array<string, mixed>      $decision Decision object array
	 * @param array<string, mixed>|null $meeting  Linked meeting object array, if any
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return string The refusal sentence
	 */
	public function domainRefusal(string $action, string $domain, array $decision, ?array $meeting): string {
		return (new DomainRefusalSentence())->sentence(
			action: $action,
			domain: $domain,
			bodyId: $this->resolveGovernanceBodyId(decision: $decision, meeting: $meeting)
		);
	}//end domainRefusal()

	/**
	 * Resolve the governance body a decision belongs to (process-configuration).
	 *
	 * Falls back from the decision's own `governanceBody` to the linked
	 * meeting's; returns null when neither carries a usable id, which callers
	 * translate into "no process-template override" (fail-safe).
	 *
	 * @param array<string, mixed> $decision Decision object array
	 * @param array<string, mixed>|null $meeting Linked meeting object array, when any
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return string|null
	 */
	public function resolveGovernanceBodyId(array $decision, ?array $meeting): ?string {
		return $this->firstNonEmptyString(
			candidates: [
				$this->resolveRelationId(value: ($decision['governanceBody'] ?? null)),
				$this->resolveRelationId(value: ($meeting['governanceBody'] ?? null)),
			]
		);

	}//end resolveGovernanceBodyId()

	/**
	 * Resolve the Nextcloud UID of the chair of the linked meeting.
	 *
	 * `meeting.chair` holds a Participant UUID (not an NC UID); the
	 * Participant object carries the `nextcloudUserId` link. Returns null
	 * when no meeting is linked, the meeting has no chair, or the chair
	 * participant cannot be resolved — callers MUST treat null as
	 * "authorization unavailable" and reject (fail closed), never skip.
	 *
	 * @param object $objectService OpenRegister ObjectService instance
	 * @param array<string, mixed>|null $meeting Linked meeting object array, when any
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return string|null Nextcloud UID of the chair, or null when unresolvable
	 */
	public function resolveChairUserId(object $objectService, ?array $meeting): ?string {
		$chairId = $this->resolveRelationId(value: ($meeting['chair'] ?? null));
		if ($chairId === null) {
			return null;
		}

		$chairData = $this->chairParticipant(objectService: $objectService, chairId: $chairId);
		if ($chairData === null) {
			return null;
		}

		return $this->firstNonEmptyString(
			candidates: [($chairData['nextcloudUserId'] ?? ($chairData['owner'] ?? null))]
		);

	}//end resolveChairUserId()

	/**
	 * The chair participant's data, or null (with a warning) when it cannot be read.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param string $chairId       UUID of the chair participant
	 *
	 * @return array<string, mixed>|null
	 */
	private function chairParticipant(object $objectService, string $chairId): ?array {
		try {
			$chairParticipant = $objectService->find(
				id: $chairId,
				options: new ObjectFindOptions(register: 'decidiq', schema: 'participant')
			);
		} catch (DoesNotExistException) {
			return null;
		}

		if ($chairParticipant === null) {
			$this->logger->warning(
				'Decidiq DecisionLifecycleService: chair participant not found',
				['chairParticipantId' => $chairId]
			);
			return null;
		}

		return (array)$chairParticipant->jsonSerialize();
	}//end chairParticipant()

	/**
	 * Return the first candidate that is a non-empty string, or null.
	 *
	 * @param array<int, mixed> $candidates Ordered candidate values
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return string|null
	 */
	private function firstNonEmptyString(array $candidates): ?string {
		foreach ($candidates as $candidate) {
			if (is_string($candidate) === true && $candidate !== '') {
				return $candidate;
			}
		}

		return null;
	}//end firstNonEmptyString()
}//end class
