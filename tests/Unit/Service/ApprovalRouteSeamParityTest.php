<?php

/**
 * The seam and the in-app record path cannot diverge (REQ-ARE-005).
 *
 * An action can reach a subject's flow run two ways: another app dispatches
 * ApprovalActionRequestedEvent (the seam, ApprovalActionRequestedListener), or a
 * signed-in user records it in decidiq (ApprovalRouteController::record). Both
 * end in ApprovalRouteCommandService::recordAction, but each builds the action
 * array itself: the controller passes every parameter (empty strings, a null
 * step), the listener only the ones that are set. This test sends the same
 * action down both paths, over the same open run step, and asserts that the
 * gateway receives identical calls and that both report the same answer or
 * the same refusal.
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
 * @spec openspec/specs/approval-route-events/spec.md#requirement-req-are-005-the-seam-and-the-service-cannot-diverge
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Controller\ApprovalRouteController;
use OCA\Decidiq\Event\ApprovalActionRequestedEvent;
use OCA\Decidiq\Kernel\Contracts\SubjectClearanceServiceInterface;
use OCA\Decidiq\Listener\ApprovalActionRequestedListener;
use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalFlowSubject;
use OCA\Decidiq\Service\ApprovalRouteCommandService;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\MandateDirectory;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\Decidiq\Service\RouteActionRules;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The same action through the seam and through the controller lands the same way.
 */
#[CoversClass(ApprovalActionRequestedListener::class)]
#[CoversClass(ApprovalRouteController::class)]
#[CoversClass(ApprovalRouteCommandService::class)]
#[UsesClass(ApprovalFlowSubject::class)]
#[UsesClass(RouteActionRules::class)]
#[UsesClass(ApprovalActionRequestedEvent::class)]
class ApprovalRouteSeamParityTest extends TestCase {

	/**
	 * The subject both paths act on.
	 */
	private const SUBJECT = 'doc-1';

	/**
	 * The open step of the subject's run: it waits on sanne, lisa may act as a candidate.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function openSteps(): array {
		return [
			[
				'run'            => 'run-1',
				'route'          => 'route-7',
				'status'         => 'active',
				'task'           => 't-sanne',
				'assignedPerson' => 'sanne',
				'outcomes'       => ['endorsed', 'rejected', 'advised'],
			],
		];
	}//end openSteps()

	/**
	 * The actions both paths are given.
	 *
	 * Each case names the actor and the fields of the action; a field left out
	 * is what an empty form field or an unset event argument means.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>}>
	 */
	public static function actions(): array {
		return [
			'a plain endorsement'                 => ['sanne', ['action' => 'endorsed']],
			'a rejection sent back to step one'   => ['sanne', ['action' => 'rejected', 'comment' => 'Bijlage ontbreekt', 'returnToStep' => 1]],
			'an advice whose text is the advice'  => ['sanne', ['action' => 'advised', 'advice' => 'Akkoord onder voorwaarden']],
			'a mandated delegate signs for sanne' => ['lisa', ['action' => 'endorsed', 'onBehalfOf' => 'sanne', 'mandate' => 'm-1']],
			'an advice without text is refused'   => ['sanne', ['action' => 'advised']],
			'a verb the step does not offer'      => ['sanne', ['action' => 'vetoed']],
			'somebody the step does not name'     => ['pieter', ['action' => 'endorsed']],
		];
	}//end actions()

	/**
	 * The gateway calls and the answer of one path, over a fresh engine and gateway.
	 *
	 * @param callable(ApprovalRouteCommandService, ApprovalRouteService): array<string, mixed> $path Runs the action down one path.
	 *
	 * @return array{calls: list<list<mixed>>, answer: array<string, mixed>}
	 */
	private function travel(callable $path): array {
		$engine = $this->createStub(type: ApprovalRouteService::class);
		$engine->method('runStepsFor')->willReturn(self::openSteps());
		$engine->method('stagesFor')->willReturn([]);

		$calls   = [];
		$gateway = $this->createStub(type: ApprovalFlowGateway::class);
		$gateway->method('completeTask')->willReturnCallback(
			static function (string $task, string $outcome, string $comment, array $answers, string $actor) use (&$calls): void {
				$calls[] = ['complete', $task, $outcome, $comment, $answers, $actor];
			}
		);
		$gateway->method('delegateTask')->willReturnCallback(
			static function (string $task, string $delegate, string $mandate, string $assignee) use (&$calls): void {
				$calls[] = ['delegate', $task, $delegate, $mandate, $assignee];
			}
		);

		$mandates = $this->createStub(type: MandateDirectory::class);
		$mandates->method('assertMayActUnder')->willReturnCallback(
			static function (string $mandate, string $actor): void {
				if ($mandate !== 'm-1' || $actor !== 'lisa') {
					throw new \RuntimeException('No such mandate.');
				}
			}
		);

		$commands = new ApprovalRouteCommandService(
			store: $this->createStub(type: RegisterObjectStore::class),
			engine: $engine,
			gateway: $gateway,
			mandates: $mandates
		);

		$answer = $path($commands, $engine);

		return ['calls' => $calls, 'answer' => $answer];
	}//end travel()

	/**
	 * Send the action as another app would: an ApprovalActionRequestedEvent to the listener.
	 *
	 * @param string               $actor  The actor.
	 * @param array<string, mixed> $fields The action's fields.
	 *
	 * @return array{calls: list<list<mixed>>, answer: array<string, mixed>}
	 */
	private function throughTheSeam(string $actor, array $fields): array {
		return $this->travel(
			path: function (ApprovalRouteCommandService $commands) use ($actor, $fields): array {
				$event = new ApprovalActionRequestedEvent(
					sourceApp: 'dossiq',
					subject: self::SUBJECT,
					actor: $actor,
					action: (string)$fields['action'],
					returnToStep: (int)($fields['returnToStep'] ?? 0),
					comment: (string)($fields['comment'] ?? ''),
					advice: (string)($fields['advice'] ?? ''),
					onBehalfOf: (string)($fields['onBehalfOf'] ?? ''),
					mandate: (string)($fields['mandate'] ?? ''),
				);

				$listener = new ApprovalActionRequestedListener(commandService: $commands, logger: $this->createStub(type: LoggerInterface::class));
				$listener->handle(event: $event);

				if ($event->getRefusal() !== '') {
					return ['refused' => $event->getRefusal()];
				}

				return ['recorded' => $event->isRecorded(), 'completed' => $event->isCompleted()];
			}
		);
	}//end throughTheSeam()

	/**
	 * Send the action as a signed-in user would: a POST to ApprovalRouteController::record.
	 *
	 * @param string               $actor  The session user.
	 * @param array<string, mixed> $fields The action's fields, as request parameters.
	 *
	 * @return array{calls: list<list<mixed>>, answer: array<string, mixed>}
	 */
	private function throughTheController(string $actor, array $fields): array {
		return $this->travel(
			path: function (ApprovalRouteCommandService $commands, ApprovalRouteService $engine) use ($actor, $fields): array {
				$params  = (['subject' => self::SUBJECT, 'subjectSchema' => 'document'] + $fields);
				$request = $this->createStub(type: IRequest::class);
				$request->method('getParam')->willReturnCallback(
					static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
				);

				$user = $this->createStub(type: IUser::class);
				$user->method('getUID')->willReturn($actor);
				$session = $this->createStub(type: IUserSession::class);
				$session->method('getUser')->willReturn($user);

				$controller = new ApprovalRouteController(
					request: $request,
					service: $engine,
					clearanceService: $this->createStub(type: SubjectClearanceServiceInterface::class),
					userSession: $session,
					logger: $this->createStub(type: LoggerInterface::class),
					runActions: $commands,
				);

				$data = $controller->record()->getData();
				if (isset($data['message']) === true) {
					return ['refused' => $data['message']];
				}

				return $data;
			}
		);
	}//end throughTheController()

	/**
	 * Both paths make the same gateway calls and give the same answer.
	 *
	 * @param string               $actor  The actor.
	 * @param array<string, mixed> $fields The action's fields.
	 *
	 * @return void
	 */
	#[DataProvider('actions')]
	public function testBothPathsAgree(string $actor, array $fields): void {
		$seam       = $this->throughTheSeam(actor: $actor, fields: $fields);
		$controller = $this->throughTheController(actor: $actor, fields: $fields);

		$this->assertSame(expected: $controller, actual: $seam);
	}//end testBothPathsAgree()

	/**
	 * The parity is not vacuous: an accepted action completes sanne's task with what it carries.
	 *
	 * @return void
	 */
	public function testARejectionCompletesTheStepTaskWithItsCommentAndReturn(): void {
		$seam = $this->throughTheSeam(actor: 'sanne', fields: ['action' => 'rejected', 'comment' => 'Bijlage ontbreekt', 'returnToStep' => 1]);

		$this->assertSame(
			expected: [['complete', 't-sanne', 'rejected', 'Bijlage ontbreekt', ['returnToStep' => 1], 'sanne']],
			actual: $seam['calls']
		);
		$this->assertSame(expected: ['recorded' => true, 'completed' => false], actual: $seam['answer']);
	}//end testARejectionCompletesTheStepTaskWithItsCommentAndReturn()

	/**
	 * The parity is not vacuous: a mandated delegate is handed the task before completing it.
	 *
	 * @return void
	 */
	public function testAMandatedDelegateIsHandedTheTaskThenCompletesIt(): void {
		$controller = $this->throughTheController(actor: 'lisa', fields: ['action' => 'endorsed', 'onBehalfOf' => 'sanne', 'mandate' => 'm-1']);

		$this->assertSame(
			expected: [
				['delegate', 't-sanne', 'lisa', 'm-1', 'sanne'],
				['complete', 't-sanne', 'endorsed', '', [], 'lisa'],
			],
			actual: $controller['calls']
		);
	}//end testAMandatedDelegateIsHandedTheTaskThenCompletesIt()

	/**
	 * The parity is not vacuous: a refused action reaches the gateway on neither path.
	 *
	 * @return void
	 */
	public function testARefusedActionTouchesNoTaskOnEitherPath(): void {
		$seam = $this->throughTheSeam(actor: 'sanne', fields: ['action' => 'advised']);

		$this->assertSame(expected: [], actual: $seam['calls']);
		$this->assertSame(expected: ['refused' => 'An advice needs its text.'], actual: $seam['answer']);
	}//end testARefusedActionTouchesNoTaskOnEitherPath()
}//end class
