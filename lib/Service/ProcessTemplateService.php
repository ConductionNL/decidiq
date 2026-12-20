<?php

/**
 * Decidiq Process Template Service
 *
 * Manages process templates (the state machine, default voting rule, and quorum
 * policy a governance body follows) as OpenRegister objects, validates their
 * transition graph server-side through OpenRegister's LifecycleTransitionsValidator
 * (fail closed), and resolves a body's assigned
 * template into the policy/voting-rule shapes the lifecycle guards and voting
 * round-open path consume.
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
 * @spec openspec/specs/process-configuration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Exception\NotFoundException;
use OCA\Decidiq\Kernel\Contracts\ProcessTemplatePolicyResolverInterface;
use OCA\Decidiq\Kernel\Contracts\ProcessTemplateServiceInterface;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IL10N;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Service for process-template management and template-driven policy resolution.
 *
 * @spec openspec/specs/process-configuration/spec.md
 */
class ProcessTemplateService implements ProcessTemplateServiceInterface {

	/**
	 * Recognised guard tokens a transition may declare. An unknown token is a
	 * validation error (fail closed) — typos never silently disable a guard.
	 *
	 * @var string[]
	 */
	public const KNOWN_GUARDS = [
		'quorum_met',
		'chair_only',
		'all_amendments_resolved',
		'legal_review_complete',
	];

	/**
	 * Reads and writes templates and a body's template.
	 *
	 * @var ProcessTemplateStore
	 */
	private readonly ProcessTemplateStore $store;

	/**
	 * Deletes a template once the service has checked it may go.
	 *
	 * @var ObjectServiceInterface
	 */
	private readonly ObjectServiceInterface $objects;

	/**
	 * Validates a template's state machine and urgency policy.
	 *
	 * @var ProcessTemplateChecks
	 */
	private readonly ProcessTemplateChecks $checks;

	/**
	 * Constructor for ProcessTemplateService.
	 *
	 * @param LoggerInterface $logger The logger
	 * @param ProcessTemplatePolicyResolverInterface $resolver Pure template -> guard policy translator
	 * @param ContainerInterface $container DI container (OpenRegister's LifecycleTransitionsValidator)
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 */
	public function __construct(
		LoggerInterface $logger,
		private readonly ProcessTemplatePolicyResolverInterface $resolver,
		ContainerInterface $container,
		ObjectServiceInterface $objectService,
		private readonly ?IL10N $l10n=null,
	) {
		$this->objects = $objectService;
		$this->store   = new ProcessTemplateStore(objectService: $objectService, logger: $logger);
		$this->checks = new ProcessTemplateChecks(container: $container, objectService: $objectService, logger: $logger);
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
	 * List all process templates.
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<int, array<string, mixed>> The template objects
	 */
	#[Override]
	public function list(): array {
		return $this->store->all();
	}//end list()

	/**
	 * Get a single process template by UUID.
	 *
	 * @param string $templateId The template UUID
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed>|null The template object, or null when not found
	 */
	#[Override]
	public function get(string $templateId): ?array {
		return $this->store->find(id: $templateId, schema: 'process-template');
	}//end get()

	/**
	 * Create a process template after validating its state machine.
	 *
	 * @param array<string, mixed> $template The template payload
	 *
	 * @throws InvalidArgumentException When the state-machine graph is invalid (fail closed)
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed> The created template object
	 */
	#[Override]
	public function create(array $template): array {
		$this->checks->assertValid(template: $template);

		// Created templates are never built-in; only seeds may be built-in.
		$template['builtIn'] = false;

		return $this->store->save(object: $template);
	}//end create()

	/**
	 * Update an existing process template after validating its state machine.
	 *
	 * Built-in templates are read-only — an attempt to update one is refused.
	 *
	 * @param string $templateId The template UUID
	 * @param array<string, mixed> $template The full template payload to persist
	 *
	 * @throws InvalidArgumentException When the state-machine graph is invalid (fail closed)
	 * @throws RuntimeException When the template is built-in (read-only) or missing
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed> The updated template object
	 */
	#[Override]
	public function update(string $templateId, array $template): array {
		$existing = $this->get(templateId: $templateId);
		if ($existing === null) {
			throw new NotFoundException(message: $this->translate(text: 'Process template not found.'));
		}

		if (($existing['builtIn'] ?? false) === true) {
			throw new RuntimeException($this->translate(text: 'A built-in template is read-only. Duplicate it to change it.'));
		}

		$this->checks->assertValid(template: $template);

		// Preserve identity + the not-built-in invariant.
		$template['id'] = $templateId;
		$template['builtIn'] = false;

		return $this->store->save(object: $template);
	}//end update()

	/**
	 * Duplicate an existing template into a new, editable copy.
	 *
	 * The copy clears `builtIn` and the OR identity fields so OpenRegister mints
	 * a fresh object; the original is never touched.
	 *
	 * @param string $templateId The template UUID to duplicate
	 * @param string|null $newName Optional name for the copy (defaults to "<name> (copy)")
	 *
	 * @throws RuntimeException When the source template is missing
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed> The created copy
	 */
	#[Override]
	public function duplicate(string $templateId, ?string $newName = null): array {
		$source = $this->get(templateId: $templateId);
		if ($source === null) {
			throw new NotFoundException(message: $this->translate(text: 'Process template not found.'));
		}

		$copy = $source;
		unset($copy['id'], $copy['uuid'], $copy['@self']);
		$copy['builtIn'] = false;
		$copy['name'] = ($newName ?? (($source['name'] ?? 'Template') . ' (copy)'));

		return $this->store->save(object: $copy);
	}//end duplicate()

	/**
	 * Delete a process template. Built-in templates are read-only and refused.
	 *
	 * @param string $templateId The template UUID
	 *
	 * @throws RuntimeException When the template is built-in (read-only) or missing
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return void
	 */
	#[Override]
	public function delete(string $templateId): void {
		$existing = $this->get(templateId: $templateId);
		if ($existing === null) {
			throw new NotFoundException(message: $this->translate(text: 'Process template not found.'));
		}

		if (($existing['builtIn'] ?? false) === true) {
			throw new RuntimeException($this->translate(text: 'A built-in template is read-only and cannot be deleted.'));
		}

		$this->objects->deleteObject(
			(new RegisterOptions())->deletion(schema: 'process-template', uuid: $templateId)
		);
	}//end delete()

	/**
	 * Validate a template's state-machine transition graph (fail closed).
	 *
	 * The graph rules are OpenRegister's (LifecycleTransitionsValidator, the entry
	 * point for a lifecycle kept as data): empty states, a missing or undeclared
	 * initial state, malformed or dangling transitions, a declared state no
	 * transition touches (unreachable) and a guard token outside KNOWN_GUARDS.
	 * Two template-shape rules stay here: stateMachine must be an object, and a
	 * transition names ONE from-state, because ProcessTemplatePolicyResolver reads
	 * a single from-state per edge and would skip a list (and its chair_only).
	 * Without OpenRegister's validator the template is refused, never accepted.
	 *
	 * @param array<string, mixed> $template The template payload
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array{valid: bool, errors: string[]} Validation result with human-readable errors
	 */
	#[Override]
	public function validateStateMachine(array $template): array {
		return $this->checks->validateStateMachine(template: $template, knownGuards: self::KNOWN_GUARDS);
	}//end validateStateMachine()

	/**
	 * The urgency policy a governance body runs the urgent procedure under, or null.
	 *
	 * Null when the body has no template, the template has no `urgencyPolicy`
	 * (every unmodified built-in template), or the policy no longer validates:
	 * the absence of a policy never falls back to permissive defaults.
	 *
	 * @param string|null $governanceBodyId The governance body UUID, or null
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/process-configuration/spec.md#requirement-per-template-urgency-policy
	 *
	 * @return array<string, mixed>|null The policy, or null when the procedure is unavailable
	 */
	#[Override]
	public function resolveUrgencyPolicyForBody(?string $governanceBodyId): ?array {
		$template = $this->store->bodyTemplate(governanceBodyId: $governanceBodyId);
		$policy   = ($template['urgencyPolicy'] ?? null);
		if (is_array($policy) === false || $this->checks->urgencyPolicyErrors(policy: $policy) !== []) {
			return null;
		}

		return $policy;
	}//end resolveUrgencyPolicyForBody()

	/**
	 * Resolve a governance body's assigned template into the guard policy
	 * override shape, or null when the body has no usable template (caller then
	 * falls back to the built-in hardcoded domain policy — fail-safe).
	 *
	 * @param string|null $governanceBodyId The governance body UUID, or null
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed>|null The guard policy override, or null to fall back
	 */
	public function resolvePolicyForBody(?string $governanceBodyId): ?array {
		$template = $this->store->bodyTemplate(governanceBodyId: $governanceBodyId);
		return $this->resolver->resolve(template: $template);
	}//end resolvePolicyForBody()

	/**
	 * Resolve a governance body's template default voting rule, or null.
	 *
	 * @param string|null $governanceBodyId The governance body UUID, or null
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array{voteThreshold?: string, abstentionHandling?: string, tieBreakRule?: string}|null
	 */
	public function resolveVotingRuleForBody(?string $governanceBodyId): ?array {
		$template = $this->store->bodyTemplate(governanceBodyId: $governanceBodyId);
		return $this->resolver->resolveVotingRule(template: $template);
	}//end resolveVotingRuleForBody()

}//end class
