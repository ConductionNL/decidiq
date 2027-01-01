<?php

/**
 * Unit tests for LiveAgendaItemController: the guard decides before anything is written.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Decidiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Decidiq\Controller\LiveAgendaItemController;
use OCA\Decidiq\Kernel\Contracts\AgendaAuthorizationGuardInterface;
use OCA\Decidiq\Service\AgendaProposalDecision;
use OCA\Decidiq\Service\LiveAgendaItemEditor;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(LiveAgendaItemController::class)]
class LiveAgendaItemControllerTest extends TestCase {

	/**
	 * The request double.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The editor double.
	 *
	 * @var LiveAgendaItemEditor&MockObject
	 */
	private LiveAgendaItemEditor&MockObject $editor;

	/**
	 * The proposal decision double.
	 *
	 * @var AgendaProposalDecision&MockObject
	 */
	private AgendaProposalDecision&MockObject $proposals;

	/**
	 * The guard double.
	 *
	 * @var AgendaAuthorizationGuardInterface&MockObject
	 */
	private AgendaAuthorizationGuardInterface&MockObject $guard;

	/**
	 * The controller under test.
	 *
	 * @var LiveAgendaItemController
	 */
	private LiveAgendaItemController $controller;

	/**
	 * Build the controller over doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request    = $this->createMock(IRequest::class);
		$this->editor     = $this->createMock(LiveAgendaItemEditor::class);
		$this->proposals  = $this->createMock(AgendaProposalDecision::class);
		$this->guard      = $this->createMock(AgendaAuthorizationGuardInterface::class);
		$this->controller = new LiveAgendaItemController(
			request: $this->request,
			editor: $this->editor,
			proposals: $this->proposals,
			guard: $this->guard,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * A chair's edit is stored and answered with the stored changes.
	 *
	 * @return void
	 */
	public function testAChairEditsAnItem(): void {
		$this->guard->method('requireChairOrAdmin')->with('m-1')->willReturn(null);
		$this->request->method('getParams')->willReturn(['title' => 'New']);
		$this->editor->expects($this->once())->method('update')->with('m-1', 'ai-2', ['title' => 'New'])->willReturn(['title' => 'New']);

		$response = $this->controller->update('m-1', 'ai-2');

		self::assertSame(200, $response->getStatus());
		self::assertSame(['success' => true, 'item' => ['title' => 'New']], $response->getData());
	}//end testAChairEditsAnItem()

	/**
	 * A chair's new item answers 201 with the stored item.
	 *
	 * @return void
	 */
	public function testAChairAddsAnItem(): void {
		$this->guard->method('requireChairOrAdmin')->willReturn(null);
		$this->request->method('getParams')->willReturn(['title' => 'Urgent']);
		$this->editor->expects($this->once())->method('add')->with('m-1', ['title' => 'Urgent'])->willReturn(['id' => 'ai-3', 'title' => 'Urgent']);

		$response = $this->controller->create('m-1');

		self::assertSame(201, $response->getStatus());
		self::assertSame(['success' => true, 'item' => ['id' => 'ai-3', 'title' => 'Urgent']], $response->getData());
	}//end testAChairAddsAnItem()

	/**
	 * A member gets the guard's 403 and nothing is added, edited or removed.
	 *
	 * @return void
	 */
	public function testAMemberIsRefusedAndNothingIsWritten(): void {
		$this->guard->method('requireChairOrAdmin')->willReturn(new JSONResponse(['message' => 'Forbidden'], 403));
		$this->editor->expects($this->never())->method('add');
		$this->editor->expects($this->never())->method('update');
		$this->editor->expects($this->never())->method('remove');

		self::assertSame(403, $this->controller->create('m-1')->getStatus());
		self::assertSame(403, $this->controller->update('m-1', 'ai-2')->getStatus());
		self::assertSame(403, $this->controller->destroy('m-1', 'ai-2')->getStatus());
	}//end testAMemberIsRefusedAndNothingIsWritten()

	/**
	 * A caller who is not signed in gets the guard's 401 before the chair check.
	 *
	 * @return void
	 */
	public function testASignedOutCallerIsRefused(): void {
		$this->guard->method('requireUser')->willReturn(new JSONResponse(['message' => 'Unauthorized'], 401));
		$this->guard->expects($this->never())->method('requireChairOrAdmin');
		$this->editor->expects($this->never())->method('remove');

		self::assertSame(401, $this->controller->destroy('m-1', 'ai-2')->getStatus());
	}//end testASignedOutCallerIsRefused()

	/**
	 * A chair's removal answers 200; an item of another meeting answers 400.
	 *
	 * @return void
	 */
	public function testAChairRemovesAnItemOfTheMeetingOnly(): void {
		$this->guard->method('requireChairOrAdmin')->willReturn(null);
		$this->editor->method('remove')->willReturnCallback(
			static function (string $meetingId, string $itemId): void {
				if ($itemId === 'ai-other') {
					throw new InvalidArgumentException('This agenda item is not on this meeting.');
				}
			}
		);

		self::assertSame(200, $this->controller->destroy('m-1', 'ai-2')->getStatus());
		self::assertSame(400, $this->controller->destroy('m-1', 'ai-other')->getStatus());
	}//end testAChairRemovesAnItemOfTheMeetingOnly()

	/**
	 * An unexpected failure answers 500 without its details.
	 *
	 * @return void
	 */
	public function testAFailureAnswersAGeneric500(): void {
		$this->guard->method('requireChairOrAdmin')->willReturn(null);
		$this->request->method('getParams')->willReturn(['title' => 'New']);
		$this->editor->method('update')->willThrowException(new RuntimeException('database gone'));

		$response = $this->controller->update('m-1', 'ai-2');

		self::assertSame(500, $response->getStatus());
		self::assertSame(['message' => 'An internal error occurred.'], $response->getData());
	}//end testAFailureAnswersAGeneric500()

	/**
	 * A chair's decision on a proposal is passed on with its reason and answered with what was written.
	 *
	 * @return void
	 */
	public function testAChairRejectsAProposalWithAReason(): void {
		$this->guard->method('requireChairOrAdmin')->with('m-1')->willReturn(null);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default=null) => (['decision' => 'reject', 'reason' => 'Te laat'][$key] ?? $default)
		);
		$this->proposals->expects($this->once())->method('decide')->with('m-1', 'ai-9', 'reject', 'Te laat')->willReturn(['status' => 'rejected']);

		$response = $this->controller->proposal('m-1', 'ai-9');

		self::assertSame(200, $response->getStatus());
		self::assertSame(['success' => true, 'item' => ['status' => 'rejected']], $response->getData());
	}//end testAChairRejectsAProposalWithAReason()

	/**
	 * A member may not decide a proposal, and a refused decision answers 400.
	 *
	 * @return void
	 */
	public function testAMemberMayNotDecideAProposalAndABadDecisionIs400(): void {
		$this->guard->method('requireChairOrAdmin')->willReturnOnConsecutiveCalls(new JSONResponse([], 403), null);
		$this->proposals->expects($this->once())->method('decide')->willThrowException(new InvalidArgumentException('The decision is accept or reject.'));

		self::assertSame(403, $this->controller->proposal('m-1', 'ai-9')->getStatus());
		self::assertSame(400, $this->controller->proposal('m-1', 'ai-9')->getStatus());
	}//end testAMemberMayNotDecideAProposalAndABadDecisionIs400()
}//end class
