<?php

/**
 * Unit tests for OpenRegisterApprovalFlowGateway's flow lookup, subject,
 * run-subject, completion and delegation adapters.
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\OpenRegisterApprovalFlowGateway;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskDelegation;
use OCA\OpenRegister\Service\Flow\FlowPublishOptions;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCA\OpenRegister\Service\Task\FormCompletionRequest;
use OCA\OpenRegister\Service\Task\TaskFormCompletionInterface;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use OCA\Decidiq\Tests\Support\FlowDoubles;

#[CoversClass(\OCA\Decidiq\Service\OpenRegisterApprovalFlowGateway::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowSubject::class)]
#[UsesClass(\OCA\Decidiq\AppInfo\OpenRegisterAutoloader::class)]
class OpenRegisterApprovalFlowGatewayCoverageTest extends TestCase {

	/**
	 * A gateway over a container that answers the given services by name.
	 *
	 * @param array<string, object> $services The services by name.
	 * @param string|null           $uid      The signed-in user, if any.
	 *
	 * @return OpenRegisterApprovalFlowGateway The gateway.
	 */
	private function gateway(array $services, ?string $uid = 'secretaris'): OpenRegisterApprovalFlowGateway {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $name): object => $services[$name]);

		$session = $this->createMock(IUserSession::class);
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		return new OpenRegisterApprovalFlowGateway($container, $session);
	}//end gateway()

	/**
	 * A flow-like object with a name and uuid.
	 *
	 * @param string $name The name.
	 * @param string $uuid The uuid.
	 *
	 * @return object The flow.
	 */
	private static function flow(string $name, string $uuid): object {
		return FlowDoubles::flow(name: $name, uuid: $uuid);
	}//end flow()

	public function testAnExistingFlowIsReusedByName(): void {
		$flows = $this->createMock(FlowServiceInterface::class);
		$flows->expects($this->once())->method('findAll')->with(null, null, null, 500)->willReturn([
			self::flow('other', 'f-0'),
			self::flow('decidiq-approval-route:r1:v1', 'f-1'),
		]);
		$flows->expects($this->never())->method('save');
		$versions = $this->createMock(FlowVersionService::class);
		$versions->expects($this->never())->method('publish');

		$uuid = $this->gateway([FlowServiceInterface::class => $flows, FlowVersionService::class => $versions])
			->publishedFlowFor(['name' => 'decidiq-approval-route:r1:v1']);

		$this->assertSame('f-1', $uuid);
	}//end testAnExistingFlowIsReusedByName()

	public function testANewFlowIsStoredAndPublishedByTheSender(): void {
		$stored = self::flow('decidiq-approval-route:r2:v1', 'f-new');
		$flows  = $this->createMock(FlowServiceInterface::class);
		$flows->method('findAll')->willReturn([self::flow('other', 'f-0')]);
		$flows->expects($this->once())->method('save')->with(['name' => 'decidiq-approval-route:r2:v1'])->willReturn($stored);

		$versions = $this->createMock(FlowVersionService::class);
		$versions->expects($this->once())->method('publish')->with(
			$stored,
			$this->callback(static fn (FlowPublishOptions $o): bool => $o->publishedBy === 'secretaris')
		)->willReturn(FlowDoubles::flowVersion());

		$uuid = $this->gateway([FlowServiceInterface::class => $flows, FlowVersionService::class => $versions])
			->publishedFlowFor(['name' => 'decidiq-approval-route:r2:v1']);

		$this->assertSame('f-new', $uuid);
	}//end testANewFlowIsStoredAndPublishedByTheSender()

	public function testANewFlowWithNoSignedInUserIsPublishedAnonymously(): void {
		$stored = self::flow('', 'f-anon');
		$flows  = $this->createMock(FlowServiceInterface::class);
		$flows->method('findAll')->willReturn([]);
		$flows->method('save')->willReturn($stored);
		$versions = $this->createMock(FlowVersionService::class);
		$versions->expects($this->once())->method('publish')->with(
			$stored,
			$this->callback(static fn (FlowPublishOptions $o): bool => $o->publishedBy === null)
		)->willReturn(FlowDoubles::flowVersion());

		$this->assertSame('f-anon', $this->gateway([FlowServiceInterface::class => $flows, FlowVersionService::class => $versions], uid: null)->publishedFlowFor([]));
	}//end testANewFlowWithNoSignedInUserIsPublishedAnonymously()

	public function testASubjectDeclaresItsSchemasProperties(): void {
		$schema = new class {
			public function getProperties(): array {
				return ['approvalRouteStatus' => [], 'title' => [], 'approvalRun' => []];
			}
		};
		$mapper = new class($schema) {
			public ?string $asked = null;

			public function __construct(private object $schema) {
			}

			public function find(string $slug): object {
				$this->asked = $slug;
				return $this->schema;
			}
		};

		$subject = $this->gateway([SchemaMapper::class => $mapper])->subjectOf('zaken', 'motie');

		$this->assertSame('motie', $mapper->asked);
		$this->assertSame('zaken', $subject->register);
		$this->assertSame('motie', $subject->schema);
		$this->assertSame(['approvalRouteStatus'], $subject->routeFields);
		$this->assertSame(['approvalRun' => 'run-1'], $subject->writable(['approvalRun' => 'run-1', 'title' => 'x', 'approvalRoute' => 'r']));
	}//end testASubjectDeclaresItsSchemasProperties()

	public function testASchemaThatCannotBeReadDeclaresNothing(): void {
		$mapper = $this->getMockBuilder(SchemaMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$mapper->method('find')->willThrowException(new DoesNotExistException('gone'));

		$subject = $this->gateway([SchemaMapper::class => $mapper])->subjectOf('zaken', 'motie');

		$this->assertSame([], $subject->routeFields);
		$this->assertSame([], $subject->writable(['approvalRun' => 'run-1']));
	}//end testASchemaThatCannotBeReadDeclaresNothing()

	public function testABlankSubjectHasNoRouteTasks(): void {
		$tasks = $this->createMock(TaskMapper::class);
		$tasks->expects($this->never())->method('findByObjectUuid');

		$this->assertSame([], $this->gateway([TaskMapper::class => $tasks])->routeTasksOn('  '));
	}//end testABlankSubjectHasNoRouteTasks()

	public function testActiveRunsOfOtherOrVanishedFlowsAreNotWaitingSteps(): void {
		$tasks = $this->createMock(TaskMapper::class);
		$tasks->method('findByObjectUuid')->willReturn([]);

		$gone = new FlowRun();
		$gone->setUuid('run-gone');
		$gone->setFlowId('flow-gone');
		$other = new FlowRun();
		$other->setUuid('run-other');
		$other->setFlowId('flow-other');
		$runs = $this->createMock(FlowRunMapper::class);
		$runs->method('findActive')->willReturn([$gone, $other]);

		$flows = $this->createMock(FlowMapper::class);
		$flows->method('findByUuid')->willReturnCallback(static function (string $uuid): object {
			if ($uuid === 'flow-gone') {
				throw new DoesNotExistException('gone');
			}

			return self::flow('pipelinq-intake', $uuid);
		});

		$this->assertSame([], $this->gateway([
			TaskMapper::class    => $tasks,
			FlowRunMapper::class => $runs,
			FlowMapper::class    => $flows,
		])->routeTasksOn('dec-1'));
	}//end testActiveRunsOfOtherOrVanishedFlowsAreNotWaitingSteps()

	/**
	 * A run mapper whose runs carry a subject.
	 *
	 * @param string $subject The subject uuid.
	 *
	 * @return object The mapper.
	 */
	private function runsWithSubject(string $subject): object {
		return new class($subject) {
			public function __construct(private string $subject) {
			}

			public function findByUuid(string $uuid): object {
				return new class($uuid, $this->subject) {
				public function __construct(private string $uuid, private string $subject) {
				}

				public function getFlowId(): string {
					return 'flow-of-' . $this->uuid;
				}

				public function getSubjectUuid(): string {
					return $this->subject;
				}

				public function getSubjectSchema(): string {
					return 'motie';
				}
				};
			}
		};
	}//end runsWithSubject()

	/**
	 * A flow mapper naming flow-of-run-1 an approval route and the rest something else.
	 *
	 * @return FlowMapper The mapper.
	 */
	private function flows(): FlowMapper {
		$flows = $this->createMock(FlowMapper::class);
		$flows->method('findByUuid')->willReturnCallback(static function (string $uuid): object {
			if ($uuid === 'flow-of-run-missing') {
				throw new DoesNotExistException('gone');
			}

			return self::flow(($uuid === 'flow-of-run-1') ? 'decidiq-approval-route:r1:v1' : 'pipelinq-intake', $uuid);
		});

		return $flows;
	}//end flows()

	public function testAnApprovalRunNamesItsSubjectSchemaAndFlow(): void {
		$gateway = $this->gateway([FlowRunMapper::class => $this->runsWithSubject('mot-1'), FlowMapper::class => $this->flows()]);

		$this->assertSame(['subject' => 'mot-1', 'schema' => 'motie', 'flow' => 'decidiq-approval-route:r1:v1'], $gateway->approvalRunSubject('run-1'));
	}//end testAnApprovalRunNamesItsSubjectSchemaAndFlow()

	public function testOtherRunsBlankRunsVanishedFlowsAndSubjectlessRunsHaveNoApprovalSubject(): void {
		$gateway = $this->gateway([FlowRunMapper::class => $this->runsWithSubject('mot-1'), FlowMapper::class => $this->flows()]);
		$this->assertNull($gateway->approvalRunSubject(' '));
		$this->assertNull($gateway->approvalRunSubject('run-2'));
		$this->assertNull($gateway->approvalRunSubject('run-missing'));

		$subjectless = $this->gateway([FlowRunMapper::class => $this->runsWithSubject(''), FlowMapper::class => $this->flows()]);
		$this->assertNull($subjectless->approvalRunSubject('run-1'));
	}//end testOtherRunsBlankRunsVanishedFlowsAndSubjectlessRunsHaveNoApprovalSubject()

	public function testATaskIsCompletedAsTheNamedActorWithItsAnswers(): void {
		$completion = $this->createMock(TaskFormCompletionInterface::class);
		$completion->expects($this->once())->method('complete')->with(
			$this->callback(static fn (FormCompletionRequest $r): bool => $r->uuid === 'task-1'
				&& $r->answer->outcome === 'rejected'
				&& $r->answer->resultText === null
				&& $r->answer->comment === 'Niet akkoord'
				&& $r->data === ['returnToStep' => 'step-1-1']),
			'j.jansen'
		)->willReturn(FlowDoubles::task());

		$this->gateway([TaskFormCompletionInterface::class => $completion])
			->completeTask('task-1', 'rejected', '  Niet akkoord ', ['returnToStep' => 'step-1-1'], 'j.jansen');
	}//end testATaskIsCompletedAsTheNamedActorWithItsAnswers()

	public function testABlankCommentIsSentAsNoComment(): void {
		$completion = $this->createMock(TaskFormCompletionInterface::class);
		$completion->expects($this->once())->method('complete')->with(
			$this->callback(static fn (FormCompletionRequest $r): bool => $r->answer->comment === null && $r->data === []),
			'lisa'
		)->willReturn(FlowDoubles::task());

		$this->gateway([TaskFormCompletionInterface::class => $completion])->completeTask('task-1', 'approved', '   ', [], 'lisa');
	}//end testABlankCommentIsSentAsNoComment()

	public function testATaskIsDelegatedInTheAssigneesName(): void {
		$tasks = $this->createMock(TaskServiceInterface::class);
		$tasks->expects($this->once())->method('delegate')->with(
			$this->callback(static fn (TaskActorRef $ref): bool => $ref->uuid === 'task-1' && $ref->actor === 'burgemeester'),
			$this->callback(static fn (TaskDelegation $d): bool => $d->delegate === 'loco' && $d->mandate === 'mandaat-7')
		)->willReturn(FlowDoubles::task());

		$this->gateway([TaskServiceInterface::class => $tasks])->delegateTask('task-1', 'loco', 'mandaat-7', 'burgemeester');
	}//end testATaskIsDelegatedInTheAssigneesName()

	public function testAMissingOptionsClassIsRefusedByName(): void {
		$gateway = $this->gateway([]);
		$method  = new \ReflectionMethod($gateway, 'optionsClass');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The installed OpenRegister has no OCA\\OpenRegister\\Nope, so approval routes cannot run as flows.');
		$method->invoke($gateway, 'OCA\\OpenRegister\\Nope');
	}//end testAMissingOptionsClassIsRefusedByName()

	public function testAMissingServiceIsRefusedByName(): void {
		$gateway = $this->gateway([]);
		$method  = new \ReflectionMethod($gateway, 'service');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The installed OpenRegister has no OCA\\OpenRegister\\NoService, so approval routes cannot run as flows.');
		$method->invoke($gateway, 'OCA\\OpenRegister\\NoService');
	}//end testAMissingServiceIsRefusedByName()
}//end class
