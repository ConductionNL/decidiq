<?php

/**
 * Unit tests for ProcessTemplateChecks: the state-machine and urgency-policy
 * checks a process template must pass before it is saved.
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
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Service\ProcessTemplateChecks;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionsValidator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class ProcessTemplateChecksTest extends TestCase {

	private ContainerInterface&MockObject $container;

	private ObjectServiceInterface&MockObject $objectService;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->container     = $this->createMock(ContainerInterface::class);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
		$this->container->method('get')->with(LifecycleTransitionsValidator::class)->willReturn(new LifecycleTransitionsValidator());
	}//end setUp()

	/**
	 * A well-formed machine with known guards is valid.
	 *
	 * @return void
	 */
	public function testAWellFormedMachineIsValid(): void {
		$result = $this->checks()->validateStateMachine(template: $this->template(), knownGuards: ['quorum_met']);
		$this->assertSame(['valid' => true, 'errors' => []], $result);
	}//end testAWellFormedMachineIsValid()

	/**
	 * A template without a state machine object is refused before OpenRegister is asked.
	 *
	 * @return void
	 */
	public function testAMissingStateMachineIsRefused(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$checks = new ProcessTemplateChecks(container: $container, objectService: $this->objectService, logger: $this->logger);

		foreach ([[], ['stateMachine' => 'draft->open']] as $template) {
			$this->assertSame(
				['valid' => false, 'errors' => ['stateMachine is required and must be an object.']],
				$checks->validateStateMachine(template: $template, knownGuards: [])
			);
		}
	}//end testAMissingStateMachineIsRefused()

	/**
	 * Without OpenRegister's validator the template is refused and the reason logged.
	 *
	 * @return void
	 */
	public function testAnUnavailableValidatorRefuses(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new class('gone') extends RuntimeException implements ContainerExceptionInterface {
		});
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('LifecycleTransitionsValidator is unavailable'));
		$checks = new ProcessTemplateChecks(container: $container, objectService: $this->objectService, logger: $this->logger);

		$result = $checks->validateStateMachine(template: $this->template(), knownGuards: []);
		$this->assertFalse($result['valid']);
		$this->assertSame(["The state machine cannot be validated: OpenRegister's lifecycle validator is not available. Update OpenRegister."], $result['errors']);
	}//end testAnUnavailableValidatorRefuses()

	/**
	 * A list as `from` is refused by decidiq on top of OpenRegister's own findings.
	 *
	 * @return void
	 */
	public function testAListFromAndAnUnknownGuardAreReported(): void {
		$template = $this->template();
		$template['stateMachine']['transitions']['open'] = ['from' => ['draft'], 'to' => 'open', 'guards' => ['moon_is_full']];

		$result = $this->checks()->validateStateMachine(template: $template, knownGuards: ['quorum_met']);
		$this->assertFalse($result['valid']);
		$this->assertSame('Each transition must declare a single from state, not a list.', $result['errors'][0]);
		$this->assertContains('Transition "open" declares unknown guard token "moon_is_full".', $result['errors']);
	}//end testAListFromAndAnUnknownGuardAreReported()

	/**
	 * A non-string initial state is read as none.
	 *
	 * @return void
	 */
	public function testANonStringInitialStateIsMissing(): void {
		$template = $this->template();
		$template['initialState'] = 3;

		$result = $this->checks()->validateStateMachine(template: $template, knownGuards: ['quorum_met']);
		$this->assertContains('A lifecycle must declare its initial state.', $result['errors']);
	}//end testANonStringInitialStateIsMissing()

	/**
	 * AssertValid passes a valid template without an urgency policy, and refuses an invalid machine.
	 *
	 * @return void
	 */
	public function testAssertValidChecksTheMachine(): void {
		$this->checks()->assertValid(template: $this->template(guards: ['quorum_met']) + ['urgencyPolicy' => null]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid state machine: stateMachine is required and must be an object.');
		$this->checks()->assertValid(template: []);
	}//end testAssertValidChecksTheMachine()

	/**
	 * An urgency policy naming an existing ratifying body passes; the body is looked up in the register.
	 *
	 * @return void
	 */
	public function testAnUrgencyPolicyWithAKnownBodyPasses(): void {
		$this->objectService->expects($this->once())->method('find')
			->with($this->identicalTo('body-1'), $this->anything())
			->willReturn($this->createMock(ObjectEntity::class));

		$this->assertSame([], $this->checks()->urgencyPolicyErrors(policy: $this->policy(body: 'body-1')));
		$this->checks()->assertValid(template: $this->template(guards: ['quorum_met']) + ['urgencyPolicy' => ['allowedTriggerRoles' => ['chair'], 'ratificationRequired' => false]]);
	}//end testAnUrgencyPolicyWithAKnownBodyPasses()

	/**
	 * An unknown or unreadable ratifying body is refused; a failed lookup is logged.
	 *
	 * @return void
	 */
	public function testAnUnknownOrUnreadableBodyIsRefused(): void {
		$this->objectService->method('find')->willReturnCallback(static function (int|string $id): ?ObjectEntity {
			if ($id === 'broken') {
				throw new RuntimeException('register down');
			}

			return null;
		});
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('ratifying body lookup failed'), $this->callback(static fn (array $context): bool => $context['ref'] === 'broken'));

		$this->assertSame(['urgencyPolicy.ratifyingBody "nope" is not a governance body.'], $this->checks()->urgencyPolicyErrors(policy: $this->policy(body: 'nope')));
		$this->assertSame(['urgencyPolicy.ratifyingBody "broken" is not a governance body.'], $this->checks()->urgencyPolicyErrors(policy: $this->policy(body: 'broken')));
	}//end testAnUnknownOrUnreadableBodyIsRefused()

	/**
	 * AssertValid refuses an invalid urgency policy with every error.
	 *
	 * @return void
	 */
	public function testAssertValidRefusesAnInvalidUrgencyPolicy(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid urgency policy: urgencyPolicy.allowedTriggerRoles must name at least one role. urgencyPolicy.ratifyingBody is required when ratificationRequired is true.');
		$this->checks()->assertValid(template: $this->template(guards: ['quorum_met']) + ['urgencyPolicy' => ['allowedTriggerRoles' => []]]);
	}//end testAssertValidRefusesAnInvalidUrgencyPolicy()

	/**
	 * The checks under test.
	 *
	 * @return ProcessTemplateChecks
	 */
	private function checks(): ProcessTemplateChecks {
		return new ProcessTemplateChecks(container: $this->container, objectService: $this->objectService, logger: $this->logger);
	}//end checks()

	/**
	 * A valid template: draft -> open -> closed.
	 *
	 * @param list<string> $guards Guards on the open transition
	 *
	 * @return array<string, mixed>
	 */
	private function template(array $guards=['quorum_met']): array {
		return [
			'initialState' => 'draft',
			'stateMachine' => [
				'states'      => [['name' => 'draft'], ['name' => 'open'], ['name' => 'closed'], 'not-an-object'],
				'transitions' => [
					'open'  => ['from' => 'draft', 'to' => 'open', 'guards' => $guards],
					'close' => ['from' => 'open', 'to' => 'closed'],
				],
			],
		];
	}//end template()

	/**
	 * A complete urgency policy ratified by the given body.
	 *
	 * @param string $body The ratifying body reference
	 *
	 * @return array<string, mixed>
	 */
	private function policy(string $body): array {
		return [
			'allowedTriggerRoles'     => ['chair', 'secretary'],
			'minimumNoticeFloorHours' => 24,
			'responseDeadlineHours'   => ['min' => 2, 'max' => 48],
			'ratificationRequired'    => true,
			'ratifyingBody'           => $body,
		];
	}//end policy()
}//end class
