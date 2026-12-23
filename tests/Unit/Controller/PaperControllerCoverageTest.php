<?php

/**
 * Unit tests for PaperController's early refusals.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2.

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\PaperController;
use OCA\Decidiq\Kernel\Contracts\AgendaAuthorizationGuardInterface;
use OCA\Decidiq\Service\PaperDelivery;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A guard refusal, a missing session user and an unreadable object.
 */
#[CoversClass(\OCA\Decidiq\Controller\PaperController::class)]
class PaperControllerCoverageTest extends TestCase {

	/**
	 * Build the controller.
	 *
	 * @param JSONResponse|null      $denied  What the guard answers.
	 * @param IUser|null             $user    The session user.
	 * @param ObjectServiceInterface $objects The object service.
	 * @param LoggerInterface|null   $logger  The logger.
	 *
	 * @return PaperController
	 */
	private function controller(?JSONResponse $denied, ?IUser $user, ObjectServiceInterface $objects, ?LoggerInterface $logger=null): PaperController {
		$guard = $this->createMock(AgendaAuthorizationGuardInterface::class);
		$guard->method('requireUser')->willReturn($denied);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$delivery = $this->createMock(PaperDelivery::class);
		$delivery->expects($this->never())->method('deliver');

		return new PaperController(
			$this->createMock(IRequest::class),
			$guard,
			$delivery,
			$objects,
			$session,
			$l10n,
			$logger ?? $this->createMock(LoggerInterface::class)
		);
	}//end controller()

	/**
	 * The guard's refusal is returned as is.
	 *
	 * @return void
	 */
	public function testTheGuardRefusalIsReturned(): void {
		$denied  = new JSONResponse(['message' => 'denied'], Http::STATUS_FORBIDDEN);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');

		$this->assertSame($denied, $this->controller(denied: $denied, user: null, objects: $objects)->view(schema: 'meeting', objectId: 'm1', fileId: 1));
	}//end testTheGuardRefusalIsReturned()

	/**
	 * Without a session user the paper is refused with 401.
	 *
	 * @return void
	 */
	public function testWithoutAUserThePaperIsRefusedWith401(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');

		$response = $this->controller(denied: null, user: null, objects: $objects)->view(schema: 'meeting', objectId: 'm1', fileId: 1);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['message' => 'Not logged in'], $response->getData());
	}//end testWithoutAUserThePaperIsRefusedWith401()

	/**
	 * An object the caller may not read answers 404 and logs why.
	 *
	 * @return void
	 */
	public function testAnUnreadableObjectAnswers404(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('no rights'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'Decidiq: paper refused, object not readable',
			['objectId' => 'item-1', 'exception' => 'no rights']
		);

		$response = $this->controller(denied: null, user: $this->createMock(IUser::class), objects: $objects, logger: $logger)
			->view(schema: 'agenda-item', objectId: 'item-1', fileId: 1);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Not found.'], $response->getData());
	}//end testAnUnreadableObjectAnswers404()
}//end class
