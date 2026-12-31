<?php

/**
 * Unit tests for ProjectionPublishController.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\ProjectionPublishController;
use OCA\Decidiq\Kernel\Contracts\VotingRoundGuardInterface;
use OCA\Decidiq\Service\VotingRoundProjection;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/live-voting-projection/spec.md
 */
class ProjectionPublishControllerTest extends TestCase {

	/**
	 * The meeting guard.
	 *
	 * @var VotingRoundGuardInterface&MockObject
	 */
	private VotingRoundGuardInterface&MockObject $guard;

	/**
	 * The projection.
	 *
	 * @var VotingRoundProjection&MockObject
	 */
	private VotingRoundProjection&MockObject $projection;

	/**
	 * The controller under test.
	 *
	 * @var ProjectionPublishController
	 */
	private ProjectionPublishController $controller;

	/**
	 * Build the controller over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->guard      = $this->createMock(VotingRoundGuardInterface::class);
		$this->projection = $this->createMock(VotingRoundProjection::class);
		$this->guard->method('resolveMeetingIdFromVotingRound')->willReturn('meeting-1');
		$this->controller = new ProjectionPublishController(
			request: $this->createMock(IRequest::class),
			guard: $this->guard,
			projection: $this->projection,
		);

	}//end setUp()

	/**
	 * Showing a round returns the flag once the projection saved it.
	 *
	 * @return void
	 */
	public function testPublishShowsTheRound(): void {
		$this->guard->method('requireChairOrSecretary')->with('meeting-1')->willReturn(null);
		$this->projection->expects($this->once())->method('publishForProjection')->with('round-1')->willReturn(true);

		$response = $this->controller->publish('round-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['projectionPublished' => true], $response->getData());

	}//end testPublishShowsTheRound()

	/**
	 * A secret or unknown round is answered with a 404.
	 *
	 * @return void
	 */
	public function testPublishOfASecretRoundIsNotFound(): void {
		$this->guard->method('requireChairOrSecretary')->willReturn(null);
		$this->projection->method('publishForProjection')->willReturn(false);

		$response = $this->controller->publish('round-1');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertArrayHasKey('message', $response->getData());

	}//end testPublishOfASecretRoundIsNotFound()

	/**
	 * A caller who is not chair or secretary gets the guard's refusal and nothing is saved.
	 *
	 * @return void
	 */
	public function testPublishByANonChairIsRefused(): void {
		$refusal = new JSONResponse(['message' => 'Chair or secretary required'], Http::STATUS_FORBIDDEN);
		$this->guard->method('requireChairOrSecretary')->with('meeting-1')->willReturn($refusal);
		$this->projection->expects($this->never())->method('publishForProjection');

		self::assertSame($refusal, $this->controller->publish('round-1'));

	}//end testPublishByANonChairIsRefused()
}//end class
