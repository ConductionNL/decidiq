<?php

/**
 * Unit tests for ProcessTemplateService.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/process-configuration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Lifecycle\ProcessTemplatePolicyResolver;
use OCA\Decidiq\Service\ProcessTemplateService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionsValidator;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests CRUD + built-in protection + duplicate + transition-graph validation +
 * template-driven policy/voting-rule resolution.
 *
 * @spec openspec/specs/process-configuration/spec.md
 */
class ProcessTemplateServiceTest extends TestCase {

	/**
	 * Mock DI container; it hands out OpenRegister's real LifecycleTransitionsValidator.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock OpenRegister ObjectService.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Service under test.
	 *
	 * @var ProcessTemplateService
	 */
	private ProcessTemplateService $service;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->container->method('get')->willReturnMap([[LifecycleTransitionsValidator::class, new LifecycleTransitionsValidator()]]);

		$this->service = new ProcessTemplateService(
			logger: $this->createMock(LoggerInterface::class),
			resolver: new ProcessTemplatePolicyResolver(),
			container: $this->container,
			objectService: $this->objectService,
		);

	}//end setUp()

	/**
	 * Build an ObjectEntity mock that serializes to the given array.
	 *
	 * @param array<string, mixed> $data Object payload
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $data): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * A minimal valid template payload.
	 *
	 * @return array<string, mixed>
	 */
	private function validTemplate(): array {
		return [
			'name' => 'Test Template',
			'initialState' => 'draft',
			'stateMachine' => [
				'states' => [['name' => 'draft'], ['name' => 'proposed'], ['name' => 'decided']],
				'transitions' => [
					['from' => 'draft', 'to' => 'proposed'],
					['from' => 'proposed', 'to' => 'decided'],
				],
			],
		];
	}//end validTemplate()

	/**
	 * A valid state machine passes validation.
	 *
	 * @return void
	 */
	public function testValidateAcceptsWellFormedGraph(): void {
		$result = $this->service->validateStateMachine(template: $this->validTemplate());
		self::assertTrue(condition: $result['valid'], message: implode(' ', $result['errors']));
		self::assertSame([], $result['errors']);

	}//end testValidateAcceptsWellFormedGraph()

	/**
	 * A transition referencing an undeclared state is rejected (dangling).
	 *
	 * @return void
	 */
	public function testValidateRejectsDanglingTransition(): void {
		$template = $this->validTemplate();
		$template['stateMachine']['transitions'][] = ['from' => 'decided', 'to' => 'ghost'];

		$result = $this->service->validateStateMachine(template: $template);
		self::assertFalse(condition: $result['valid']);
		self::assertStringContainsString(needle: 'ghost', haystack: implode(' ', $result['errors']));

	}//end testValidateRejectsDanglingTransition()

	/**
	 * A state with no inbound/outbound edge (and not the initial state) is
	 * rejected as unreachable.
	 *
	 * @return void
	 */
	public function testValidateRejectsUnreachableState(): void {
		$template = $this->validTemplate();
		$template['stateMachine']['states'][] = ['name' => 'orphan'];

		$result = $this->service->validateStateMachine(template: $template);
		self::assertFalse(condition: $result['valid']);
		self::assertStringContainsString(needle: 'unreachable', haystack: strtolower(implode(' ', $result['errors'])));

	}//end testValidateRejectsUnreachableState()

	/**
	 * An unknown guard token is rejected.
	 *
	 * @return void
	 */
	public function testValidateRejectsUnknownGuard(): void {
		$template = $this->validTemplate();
		$template['stateMachine']['transitions'][0]['guards'] = ['quorum_met', 'made_up_token'];

		$result = $this->service->validateStateMachine(template: $template);
		self::assertFalse(condition: $result['valid']);
		self::assertStringContainsString(needle: 'made_up_token', haystack: implode(' ', $result['errors']));

	}//end testValidateRejectsUnknownGuard()

	/**
	 * A template without a stateMachine object is refused, and the error says so.
	 *
	 * @return void
	 */
	public function testValidateRejectsMissingStateMachine(): void {
		$template = $this->validTemplate();
		unset($template['stateMachine']);

		$result = $this->service->validateStateMachine(template: $template);
		self::assertFalse(condition: $result['valid']);
		self::assertStringContainsString(needle: 'stateMachine', haystack: implode(' ', $result['errors']));

	}//end testValidateRejectsMissingStateMachine()

	/**
	 * A graph without a named state is refused.
	 *
	 * @return void
	 */
	public function testValidateRejectsEmptyStates(): void {
		$template = $this->validTemplate();
		$template['stateMachine']['states'] = [];
		$template['stateMachine']['transitions'] = [];

		$result = $this->service->validateStateMachine(template: $template);
		self::assertFalse(condition: $result['valid']);
		self::assertStringContainsString(needle: 'state', haystack: strtolower(implode(' ', $result['errors'])));

	}//end testValidateRejectsEmptyStates()

	/**
	 * A template without an initial state is refused.
	 *
	 * @return void
	 */
	public function testValidateRejectsMissingInitialState(): void {
		$template = $this->validTemplate();
		unset($template['initialState']);

		$result = $this->service->validateStateMachine(template: $template);
		self::assertFalse(condition: $result['valid']);
		self::assertStringContainsString(needle: 'initial', haystack: strtolower(implode(' ', $result['errors'])));

	}//end testValidateRejectsMissingInitialState()

	/**
	 * An initial state that is not one of the declared states is refused by name.
	 *
	 * @return void
	 */
	public function testValidateRejectsUndeclaredInitialState(): void {
		$template = $this->validTemplate();
		$template['initialState'] = 'nowhere';

		$result = $this->service->validateStateMachine(template: $template);
		self::assertFalse(condition: $result['valid']);
		self::assertStringContainsString(needle: 'nowhere', haystack: implode(' ', $result['errors']));

	}//end testValidateRejectsUndeclaredInitialState()

	/**
	 * A transition that is not an object, or lacks its to-state, is refused.
	 *
	 * @return void
	 */
	public function testValidateRejectsMalformedTransitions(): void {
		$template = $this->validTemplate();
		$template['stateMachine']['transitions'][] = 'draft-to-decided';
		$notAnObject = $this->service->validateStateMachine(template: $template);
		self::assertFalse(condition: $notAnObject['valid']);

		$template = $this->validTemplate();
		$template['stateMachine']['transitions'][] = ['from' => 'draft'];
		$noTo = $this->service->validateStateMachine(template: $template);
		self::assertFalse(condition: $noTo['valid']);

	}//end testValidateRejectsMalformedTransitions()

	/**
	 * A transition whose from is a LIST of states is refused (fail closed).
	 *
	 * ProcessTemplatePolicyResolver reads a single from-state per edge and
	 * skips anything else, so a chair_only guard on a list-from transition would
	 * silently guard nothing if the graph were accepted.
	 *
	 * @return void
	 */
	public function testValidateRejectsListFromState(): void {
		$template = $this->validTemplate();
		$template['stateMachine']['transitions'][] = [
			'from' => ['draft', 'proposed'],
			'to' => 'decided',
			'guards' => ['chair_only'],
		];

		$result = $this->service->validateStateMachine(template: $template);
		self::assertFalse(condition: $result['valid']);
		self::assertNotSame([], $result['errors']);

	}//end testValidateRejectsListFromState()

	/**
	 * Every token of the guard catalogue is accepted.
	 *
	 * @return void
	 */
	public function testValidateAcceptsEveryKnownGuard(): void {
		$template = $this->validTemplate();
		$template['stateMachine']['transitions'][0]['guards'] = ProcessTemplateService::KNOWN_GUARDS;

		$result = $this->service->validateStateMachine(template: $template);
		self::assertTrue(condition: $result['valid'], message: implode(' ', $result['errors']));
		self::assertSame(
			['quorum_met', 'chair_only', 'all_amendments_resolved', 'legal_review_complete'],
			ProcessTemplateService::KNOWN_GUARDS
		);

	}//end testValidateAcceptsEveryKnownGuard()

	/**
	 * The graph rules are OpenRegister's: the service asks the container for
	 * OpenRegister's LifecycleTransitionsValidator and applies its verdict.
	 *
	 * @return void
	 */
	public function testValidateAsksOpenRegisterForTheGraphRules(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::once())
			->method('get')
			->with(LifecycleTransitionsValidator::class)
			->willReturn(new LifecycleTransitionsValidator());
		$service = $this->serviceWith(container: $container);

		$template = $this->validTemplate();
		$template['stateMachine']['states'][] = ['name' => 'orphan'];
		$result = $service->validateStateMachine(template: $template);

		self::assertFalse(condition: $result['valid']);
		self::assertSame(
			['State "orphan" is unreachable: no transition starts or ends in it.'],
			$result['errors']
		);

	}//end testValidateAsksOpenRegisterForTheGraphRules()

	/**
	 * Without OpenRegister's validator the template is refused, never waved through.
	 *
	 * @return void
	 */
	public function testValidateFailsClosedWithoutOpenRegisterValidator(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(
			new class('not registered') extends \RuntimeException implements NotFoundExceptionInterface {
			}
		);
		$service = $this->serviceWith(container: $container);

		$result = $service->validateStateMachine(template: $this->validTemplate());

		self::assertFalse(condition: $result['valid']);
		self::assertStringContainsString(needle: 'OpenRegister', haystack: implode(' ', $result['errors']));

	}//end testValidateFailsClosedWithoutOpenRegisterValidator()

	/**
	 * Build the service with a given DI container.
	 *
	 * @param ContainerInterface $container The container the service resolves OpenRegister's validator from
	 *
	 * @return ProcessTemplateService
	 */
	private function serviceWith(ContainerInterface $container): ProcessTemplateService {
		return new ProcessTemplateService(
			logger: $this->createMock(LoggerInterface::class),
			resolver: new ProcessTemplatePolicyResolver(),
			container: $container,
			objectService: $this->objectService,
		);

	}//end serviceWith()

	/**
	 * create() refuses an invalid graph (fail closed) and never persists.
	 *
	 * @return void
	 */
	public function testCreateRejectsInvalidGraph(): void {
		$this->objectService->expects(self::never())->method('saveObject');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid state machine: ');
		$this->service->create(template: ['name' => 'x', 'stateMachine' => ['states' => [], 'transitions' => []]]);

	}//end testCreateRejectsInvalidGraph()

	/**
	 * create() persists a valid template and forces builtIn=false.
	 *
	 * @return void
	 */
	public function testCreatePersistsAndClearsBuiltIn(): void {
		$this->objectService->expects(self::once())
			->method('saveObject')
			->willReturnCallback(
				function (array $object) {
					self::assertFalse($object['builtIn'], 'Created templates must never be built-in.');
					return $this->entity($object + ['id' => 'tpl-1']);
				}
			);

		$created = $this->service->create(template: ($this->validTemplate() + ['builtIn' => true]));
		self::assertSame('tpl-1', $created['id']);
		self::assertFalse($created['builtIn']);

	}//end testCreatePersistsAndClearsBuiltIn()

	/**
	 * update() refuses a built-in template (read-only).
	 *
	 * @return void
	 */
	public function testUpdateRefusesBuiltIn(): void {
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'tpl-1', 'builtIn' => true]));
		$this->objectService->expects(self::never())->method('saveObject');

		$this->expectException(\RuntimeException::class);
		$this->service->update(templateId: 'tpl-1', template: $this->validTemplate());

	}//end testUpdateRefusesBuiltIn()

	/**
	 * delete() refuses a built-in template (read-only).
	 *
	 * @return void
	 */
	public function testDeleteRefusesBuiltIn(): void {
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'tpl-1', 'builtIn' => true]));
		$this->objectService->expects(self::never())->method('deleteObject');

		$this->expectException(\RuntimeException::class);
		$this->service->delete(templateId: 'tpl-1');

	}//end testDeleteRefusesBuiltIn()

	/**
	 * update(), duplicate() and delete() refuse a missing template in the reader's
	 * language, without the template id.
	 *
	 * @return void
	 */
	public function testMissingTemplateRefusalIsTranslatedWithoutId(): void {
		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturnMap([['Process template not found.', [], 'Processjabloon niet gevonden.']]);
		$this->objectService->method('find')->willReturn(null);
		$service = new ProcessTemplateService(
			logger: $this->createMock(LoggerInterface::class),
			resolver: new ProcessTemplatePolicyResolver(),
			container: $this->container,
			objectService: $this->objectService,
			l10n: $l10n,
		);

		$calls = [
			static fn () => $service->update(templateId: 'tpl-404', template: []),
			static fn () => $service->duplicate(templateId: 'tpl-404'),
			static fn () => $service->delete(templateId: 'tpl-404'),
		];
		foreach ($calls as $call) {
			try {
				$call();
				self::fail('A missing template must be refused.');
			} catch (\RuntimeException $e) {
				self::assertSame('Processjabloon niet gevonden.', $e->getMessage());
			}
		}

	}//end testMissingTemplateRefusalIsTranslatedWithoutId()

	/**
	 * OpenRegister throws DoesNotExistException for an unknown id: get() answers
	 * null and update(), duplicate() and delete() refuse it as a missing template
	 * instead of letting the exception escape as a 500.
	 *
	 * @return void
	 */
	public function testUnknownIdFromOpenRegisterIsAMissingTemplate(): void {
		$this->objectService->method('find')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Object not found'));

		self::assertNull($this->service->get(templateId: 'tpl-404'));
		$calls = [
			fn () => $this->service->update(templateId: 'tpl-404', template: []),
			fn () => $this->service->duplicate(templateId: 'tpl-404'),
			fn () => $this->service->delete(templateId: 'tpl-404'),
		];
		foreach ($calls as $call) {
			try {
				$call();
				self::fail('A missing template must be refused.');
			} catch (\RuntimeException $e) {
				self::assertSame('Process template not found.', $e->getMessage());
			}
		}

	}//end testUnknownIdFromOpenRegisterIsAMissingTemplate()

	/**
	 * duplicate() copies a built-in into an editable (builtIn=false) copy with a
	 * fresh identity; the original is untouched.
	 *
	 * @return void
	 */
	public function testDuplicateClearsBuiltInAndIdentity(): void {
		$source = ($this->validTemplate() + ['id' => 'tpl-src', 'builtIn' => true, 'name' => 'Association ALV']);
		$this->objectService->method('find')->willReturn($this->entity($source));

		$this->objectService->expects(self::once())
			->method('saveObject')
			->willReturnCallback(
				function (array $object) {
					self::assertArrayNotHasKey('id', $object, 'Duplicate must drop the source id.');
					self::assertFalse($object['builtIn']);
					self::assertSame('My ALV', $object['name']);
					return $this->entity($object + ['id' => 'tpl-copy']);
				}
			);

		$copy = $this->service->duplicate(templateId: 'tpl-src', newName: 'My ALV');
		self::assertSame('tpl-copy', $copy['id']);

	}//end testDuplicateClearsBuiltInAndIdentity()

	/**
	 * resolvePolicyForBody() loads the body's template by slug and translates it;
	 * a body with no template (or no body) yields null (caller falls back).
	 *
	 * @return void
	 */
	public function testResolvePolicyForBody(): void {
		$body = $this->entity(['id' => 'body-1', 'processTemplate' => 'association-alv']);
		$template = $this->entity(
			[
				'slug' => 'association-alv',
				'quorumRequired' => true,
				'allowDecideWithoutVote' => false,
				'stateMachine' => [
					'transitions' => [['from' => 'deliberating', 'to' => 'voting', 'chairOnly' => true]],
				],
			]
		);

		// find(body) returns the body; findAll(slug) returns the template.
		$this->objectService->method('find')->willReturn($body);
		$this->objectService->method('findAll')->willReturn([$template]);

		$policy = $this->service->resolvePolicyForBody(governanceBodyId: 'body-1');
		self::assertNotNull($policy);
		self::assertContains('deliberating:voting', $policy['chairOnlyTransitions']);

		// Null body id -> null override.
		self::assertNull($this->service->resolvePolicyForBody(governanceBodyId: null));

	}//end testResolvePolicyForBody()

	/**
	 * resolveVotingRuleForBody() returns the template's default voting rule.
	 *
	 * @return void
	 */
	public function testResolveVotingRuleForBody(): void {
		$body = $this->entity(['id' => 'body-1', 'processTemplate' => 'corporate-board']);
		$template = $this->entity(
			[
				'slug' => 'corporate-board',
				'votingRule' => ['voteThreshold' => 'qualified-majority-two-thirds'],
			]
		);

		$this->objectService->method('find')->willReturn($body);
		$this->objectService->method('findAll')->willReturn([$template]);

		$rule = $this->service->resolveVotingRuleForBody(governanceBodyId: 'body-1');
		self::assertSame('qualified-majority-two-thirds', $rule['voteThreshold']);

	}//end testResolveVotingRuleForBody()
	/**
	 * create() refuses an urgency policy with inverted bounds, naming them, and persists nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/process-configuration/spec.md#requirement-per-template-urgency-policy
	 *
	 * @return void
	 */
	public function testCreateRejectsInvertedUrgencyBounds(): void {
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'raad']));
		$this->objectService->expects(self::never())->method('saveObject');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid urgency policy: urgencyPolicy.responseDeadlineHours is inverted: min 96 is above max 12.');
		$this->service->create(
			template: $this->validTemplate() + [
				'urgencyPolicy' => ['allowedTriggerRoles' => ['chair'], 'responseDeadlineHours' => ['min' => 96, 'max' => 12], 'ratifyingBody' => 'raad'],
			]
		);

	}//end testCreateRejectsInvertedUrgencyBounds()

	/**
	 * create() refuses a ratifying body the register does not hold, and one whose lookup fails.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/process-configuration/spec.md#requirement-per-template-urgency-policy
	 *
	 * @return void
	 */
	public function testCreateRejectsARatifyingBodyThatDoesNotResolve(): void {
		$this->objectService->method('find')->willReturnCallback(
			static function (string $id): ?ObjectEntity {
				if ($id === 'broken') {
					throw new \RuntimeException('database gone');
				}

				return null;
			}
		);
		$this->objectService->expects(self::never())->method('saveObject');

		foreach (['missing', 'broken'] as $ref) {
			try {
				$this->service->create(template: $this->validTemplate() + ['urgencyPolicy' => ['allowedTriggerRoles' => ['chair'], 'ratifyingBody' => $ref]]);
				self::fail('A ratifying body "' . $ref . '" was accepted.');
			} catch (\InvalidArgumentException $e) {
				self::assertStringContainsString('ratifyingBody "' . $ref . '" is not a governance body', $e->getMessage());
			}
		}

	}//end testCreateRejectsARatifyingBodyThatDoesNotResolve()

	/**
	 * create() refuses a policy that requires ratification but names no ratifying body.
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return void
	 */
	public function testCreateRejectsRatificationWithoutARatifyingBody(): void {
		$this->objectService->expects(self::never())->method('saveObject');

		foreach ([['ratificationRequired' => true], ['ratificationRequired' => true, 'ratifyingBody' => '  ']] as $extra) {
			try {
				$this->service->create(template: $this->validTemplate() + ['urgencyPolicy' => ['allowedTriggerRoles' => ['chair']] + $extra]);
				self::fail('A policy requiring ratification without a ratifying body was accepted.');
			} catch (\InvalidArgumentException $e) {
				self::assertStringContainsString('urgencyPolicy.ratifyingBody is required when ratificationRequired is true.', $e->getMessage());
			}
		}

	}//end testCreateRejectsRatificationWithoutARatifyingBody()

	/**
	 * update() checks the urgency policy too; a valid one, or none, saves.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/process-configuration/spec.md#requirement-per-template-urgency-policy
	 *
	 * @return void
	 */
	public function testUpdateChecksTheUrgencyPolicy(): void {
		$this->objectService->method('find')->willReturnCallback(
			fn (string $id): ?ObjectEntity => match ($id) {
				'tpl-1' => $this->entity(['id' => 'tpl-1', 'builtIn' => false]),
				'raad' => $this->entity(['id' => 'raad']),
				default => null,
			}
		);
		$this->objectService->expects(self::exactly(2))->method('saveObject')->willReturnCallback(fn (array $object) => $this->entity($object));

		$policy = ['allowedTriggerRoles' => ['chair'], 'minimumNoticeFloorHours' => 24, 'responseDeadlineHours' => ['min' => 12, 'max' => 96], 'ratificationRequired' => true, 'ratifyingBody' => 'raad'];
		self::assertSame($policy, $this->service->update(templateId: 'tpl-1', template: $this->validTemplate() + ['urgencyPolicy' => $policy])['urgencyPolicy']);
		self::assertArrayNotHasKey('urgencyPolicy', $this->service->update(templateId: 'tpl-1', template: $this->validTemplate()));

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('urgencyPolicy.allowedTriggerRoles must name at least one role.');
		$this->service->update(templateId: 'tpl-1', template: $this->validTemplate() + ['urgencyPolicy' => ['allowedTriggerRoles' => [], 'ratificationRequired' => false]]);

	}//end testUpdateChecksTheUrgencyPolicy()

	/**
	 * A body's urgency policy resolves only when its template carries a valid one (fail closed).
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/process-configuration/spec.md#requirement-per-template-urgency-policy
	 *
	 * @return void
	 */
	public function testTheUrgentProcedureIsUnavailableWithoutAPolicy(): void {
		$templates = [
			'with-policy' => ['slug' => 'with-policy', 'urgencyPolicy' => ['allowedTriggerRoles' => ['chair'], 'ratifyingBody' => 'raad']],
			'without-policy' => ['slug' => 'without-policy'],
			'broken-policy' => ['slug' => 'broken-policy', 'urgencyPolicy' => ['allowedTriggerRoles' => ['chair'], 'ratifyingBody' => 'gone']],
		];
		$this->objectService->method('find')->willReturnCallback(
			fn (string $id): ?ObjectEntity => match (true) {
				str_starts_with($id, 'body-') => $this->entity(['id' => $id, 'processTemplate' => substr($id, 5)]),
				$id === 'raad' => $this->entity(['id' => 'raad']),
				default => null,
			}
		);
		$this->objectService->method('findAll')->willReturnCallback(
			fn (array $config): array => [$this->entity($templates[$config['filters']['slug']])]
		);

		self::assertSame(['allowedTriggerRoles' => ['chair'], 'ratifyingBody' => 'raad'], $this->service->resolveUrgencyPolicyForBody(governanceBodyId: 'body-with-policy'));
		self::assertNull($this->service->resolveUrgencyPolicyForBody(governanceBodyId: 'body-without-policy'));
		self::assertNull($this->service->resolveUrgencyPolicyForBody(governanceBodyId: 'body-broken-policy'), 'a policy that no longer validates');
		self::assertNull($this->service->resolveUrgencyPolicyForBody(governanceBodyId: null));

	}//end testTheUrgentProcedureIsUnavailableWithoutAPolicy()
	/**
	 * list() asks for the template schema under `filters` and normalises each row.
	 *
	 * @return void
	 */
	public function testListNormalisesRows(): void {
		$this->objectService->expects(self::once())
			->method('findAll')
			->with(['filters' => ['register' => 'decidiq', 'schema' => 'process-template'], 'limit' => 1000])
			->willReturn([$this->entity(['id' => 'tpl-1']), ['id' => 'tpl-2'], 'junk']);

		self::assertSame([['id' => 'tpl-1'], ['id' => 'tpl-2'], []], $this->service->list());

	}//end testListNormalisesRows()

	/**
	 * delete() removes an editable template from the process-template schema.
	 *
	 * @return void
	 */
	public function testDeleteRemovesEditableTemplate(): void {
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'tpl-1', 'builtIn' => false]));
		$this->objectService->expects(self::once())
			->method('deleteObject')
			->with(
				self::callback(
					static fn ($deletion): bool => $deletion->uuid === 'tpl-1'
						&& $deletion->target->register === 'decidiq'
						&& $deletion->target->schema === 'process-template'
				)
			);

		$this->service->delete(templateId: 'tpl-1');

	}//end testDeleteRemovesEditableTemplate()

	/**
	 * A missing body, or one without a usable template reference, has no template.
	 *
	 * @return void
	 */
	public function testBodyWithoutTemplateResolvesNothing(): void {
		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			null,
			$this->entity(['id' => 'body-1', 'processTemplate' => '']),
			$this->entity(['id' => 'body-1', 'processTemplate' => ['id' => 'x']]),
		);
		$this->objectService->expects(self::never())->method('findAll');

		self::assertNull($this->service->resolveVotingRuleForBody(governanceBodyId: 'body-1'));
		self::assertNull($this->service->resolveVotingRuleForBody(governanceBodyId: 'body-1'));
		self::assertNull($this->service->resolveVotingRuleForBody(governanceBodyId: 'body-1'));
		self::assertNull($this->service->resolveVotingRuleForBody(governanceBodyId: ''));

	}//end testBodyWithoutTemplateResolvesNothing()

	/**
	 * A store failure while resolving the body's template is logged and falls back.
	 *
	 * @return void
	 */
	public function testBodyTemplateFailureIsLoggedAndFallsBack(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())
			->method('debug')
			->with('Decidiq: body template resolution skipped', ['error' => 'store down']);
		$this->objectService->method('find')->willThrowException(new \RuntimeException('store down'));
		$service = new ProcessTemplateService(
			logger: $logger,
			resolver: new ProcessTemplatePolicyResolver(),
			container: $this->container,
			objectService: $this->objectService,
		);

		self::assertNull($service->resolveVotingRuleForBody(governanceBodyId: 'body-1'));

	}//end testBodyTemplateFailureIsLoggedAndFallsBack()

	/**
	 * A reference that is no slug is looked up as a template UUID.
	 *
	 * @return void
	 */
	public function testTemplateReferenceFallsBackToUuidLookup(): void {
		$body     = $this->entity(['id' => 'body-1', 'processTemplate' => 'tpl-uuid']);
		$template = $this->entity(['id' => 'tpl-uuid', 'votingRule' => ['voteThreshold' => 'unanimous']]);
		$this->objectService->method('findAll')->willReturn([]);
		$this->objectService->method('find')->willReturnCallback(
			static function (string $id, $options) use ($body, $template) {
				if ($options->schema === 'governance-body') {
					return $body;
				}

				return ($id === 'tpl-uuid') ? $template : null;
			}
		);

		self::assertSame(['voteThreshold' => 'unanimous'], $this->service->resolveVotingRuleForBody(governanceBodyId: 'body-1'));

	}//end testTemplateReferenceFallsBackToUuidLookup()

	/**
	 * A reference that is neither a slug nor a known UUID has no template.
	 *
	 * @return void
	 */
	public function testUnknownTemplateReferenceResolvesNothing(): void {
		$body = $this->entity(['id' => 'body-1', 'processTemplate' => 'nope']);
		$this->objectService->method('findAll')->willReturn([]);
		$this->objectService->method('find')->willReturnCallback(
			static fn (string $id, $options) => ($options->schema === 'governance-body') ? $body : null
		);

		self::assertNull($this->service->resolveVotingRuleForBody(governanceBodyId: 'body-1'));

	}//end testUnknownTemplateReferenceResolvesNothing()

}//end class
