<?php

/**
 * Decidiq Process Template Checks
 *
 * Validates a process template for ProcessTemplateService: its state-machine
 * graph through OpenRegister's LifecycleTransitionsValidator, and its urgency policy.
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
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraph;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionsValidator;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Process template validation (fail closed).
 *
 * @spec openspec/specs/process-configuration/spec.md
 */
class ProcessTemplateChecks {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface     $container     DI container (OpenRegister's LifecycleTransitionsValidator)
	 * @param ObjectServiceInterface $objectService Looks up a ratifying governance body
	 * @param LoggerInterface        $logger        Logs a refused template
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
	 * @param array<string, mixed> $template    The template payload
	 * @param array<int, string>   $knownGuards The guard tokens a transition may name
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array{valid: bool, errors: string[]} Validation result with human-readable errors
	 */
	public function validateStateMachine(array $template, array $knownGuards): array {
		$stateMachine = ($template['stateMachine'] ?? null);
		if (is_array($stateMachine) === false) {
			return ['valid' => false, 'errors' => ['stateMachine is required and must be an object.']];
		}

		try {
			$validator = $this->container->get(LifecycleTransitionsValidator::class);
		} catch (ContainerExceptionInterface $e) {
			$this->logger->error(
				'Decidiq: OpenRegister\'s LifecycleTransitionsValidator is unavailable; process template refused.',
				['exception' => $e]
			);
			return [
				'valid'  => false,
				'errors' => ['The state machine cannot be validated: OpenRegister\'s lifecycle validator is not available. Update OpenRegister.'],
			];
		}

		$transitions = (array)($stateMachine['transitions'] ?? []);
		$initialState = ($template['initialState'] ?? null);
		if (is_string($initialState) === false) {
			$initialState = null;
		}

		$errors = $this->listFromErrors(transitions: $transitions);
		$found = $validator->validate(
			graph: new LifecycleGraph(
				states: array_values(array_filter((array)($stateMachine['states'] ?? []), 'is_array')),
				initial: $initialState,
				transitions: $transitions,
				knownGuards: $knownGuards
			)
		);
		foreach ($found as $error) {
			$errors[] = $error['message'];
		}

		return ['valid' => ($errors === []), 'errors' => $errors];
	}//end validateStateMachine()


	/**
	 * Assert the template's state machine and urgency policy are valid.
	 *
	 * @param array<string, mixed> $template The template payload
	 *
	 * @throws InvalidArgumentException When the graph or the policy is invalid
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return void
	 */
	public function assertValid(array $template): void {
		$this->assertValidStateMachine(template: $template);
		$this->assertValidUrgencyPolicy(template: $template);
	}//end assertValid()

	/**
	 * Refuse transitions whose from is a list of states.
	 *
	 * @param array<int|string, mixed> $transitions The raw transitions[] entries
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return string[] One error per list-from transition
	 */
	private function listFromErrors(array $transitions): array {
		$errors = [];
		foreach ($transitions as $transition) {
			if (is_array($transition) === true && is_array($transition['from'] ?? null) === true) {
				$errors[] = 'Each transition must declare a single from state, not a list.';
			}
		}

		return $errors;
	}//end listFromErrors()


	/**
	 * Assert the template's state machine is valid, throwing on failure.
	 *
	 * @param array<string, mixed> $template The template payload
	 *
	 * @throws InvalidArgumentException When the graph is invalid
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return void
	 */
	private function assertValidStateMachine(array $template): void {
		$result = $this->validateStateMachine(template: $template, knownGuards: ProcessTemplateService::KNOWN_GUARDS);
		if ($result['valid'] === false) {
			throw new InvalidArgumentException('Invalid state machine: ' . implode(' ', $result['errors']));
		}

	}//end assertValidStateMachine()


	/**
	 * Assert the template's urgency policy, when it has one, can be honoured.
	 *
	 * A template without `urgencyPolicy` is valid: it leaves the urgent
	 * procedure unavailable to its bodies (resolveUrgencyPolicyForBody()).
	 *
	 * @param array<string, mixed> $template The template payload
	 *
	 * @throws InvalidArgumentException When the policy cannot be honoured (HTTP 400 at the controller)
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/process-configuration/spec.md#requirement-per-template-urgency-policy
	 *
	 * @return void
	 */
	private function assertValidUrgencyPolicy(array $template): void {
		if (array_key_exists('urgencyPolicy', $template) === false || $template['urgencyPolicy'] === null) {
			return;
		}

		$errors = $this->urgencyPolicyErrors(policy: $template['urgencyPolicy']);
		if ($errors !== []) {
			throw new InvalidArgumentException('Invalid urgency policy: ' . implode(' ', $errors));
		}

	}//end assertValidUrgencyPolicy()


	/**
	 * The faults of an urgency policy, its ratifying body looked up in the register.
	 *
	 * @param mixed $policy The `urgencyPolicy` value
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/process-configuration/spec.md#requirement-per-template-urgency-policy
	 *
	 * @return string[] Human-readable errors
	 */
	public function urgencyPolicyErrors(mixed $policy): array {
		return (new UrgencyPolicyValidator())->errors(
			policy: $policy,
			bodyExists: fn (string $ref): bool => $this->governanceBodyExists(ref: $ref)
		);
	}//end urgencyPolicyErrors()


	/**
	 * Whether a governance body reference resolves; a failed lookup answers no (fail closed).
	 *
	 * @param string $ref The governance body uuid
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/process-configuration/spec.md#requirement-per-template-urgency-policy
	 *
	 * @return bool
	 */
	private function governanceBodyExists(string $ref): bool {
		try {
			return $this->objectService->find(id: $ref, options: (new RegisterOptions())->find(schema: 'governance-body')) !== null;
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: ratifying body lookup failed; the urgency policy is refused', ['ref' => $ref, 'error' => $e->getMessage()]);
			return false;
		}

	}//end governanceBodyExists()
}//end class
