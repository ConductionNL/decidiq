<?php

/**
 * Edge cases of EIDASSignatureService: fail-closed answers, stages without an
 * id, entities without getObject(), and lookups or writes that throw.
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
 * @spec openspec/changes/archive/2026-11-29-sign-through-the-filinq-rail/tasks.md#task-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AuditLogService;
use OCA\Decidiq\Service\EIDASSignatureService;
use OCA\Decidiq\Service\FilinqSigningRequest;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Edge cases of the signing service.
 */
#[CoversClass(\OCA\Decidiq\Service\EIDASSignatureService::class)]
#[UsesClass(\OCA\Decidiq\Support\FleetAppId::class)]
class EIDASSignatureServiceCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The audit log.
	 *
	 * @var AuditLogService&MockObject
	 */
	private AuditLogService&MockObject $audit;

	/**
	 * The service.
	 *
	 * @var EIDASSignatureService
	 */
	private EIDASSignatureService $service;

	/**
	 * Build the service with a filinq that accepts every request as sr-9.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$request = $this->createMock(FilinqSigningRequest::class);
		$request->method('payload')->willReturn(
			['documentFileId' => 1, 'documentName' => 'N.pdf', 'signers' => [], 'signatureLevel' => 'QES', 'signingMode' => 'sequential']
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($request);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event): void {
				$event->setSigningRequestId('sr-9');
				$event->setHandled(true);
			}
		);

		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->audit   = $this->createMock(AuditLogService::class);
		$this->service = new EIDASSignatureService(
			container: $container,
			logger: $this->logger,
			auditLogService: $this->audit,
			objectService: $this->objects,
			dispatcher: $dispatcher,
		);
	}//end setUp()

	/**
	 * An entity exposing getObject().
	 *
	 * @param array<string, mixed> $data The object
	 *
	 * @return object
	 */
	private function entity(array $data): object {
		return new class($data) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $data The object
			 */
			public function __construct(private readonly array $data) {
			}

			/**
			 * The object.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}
		};
	}//end entity()

	/**
	 * The fail-closed answers name the missing input.
	 *
	 * @return void
	 */
	public function testMissingInputAnswers(): void {
		$this->assertSame('requestId is required.', $this->service->fetchSigningResult(requestId: '')['message']);
		$this->assertSame('filinq reports the outcome when the signing concludes.', $this->service->fetchSigningResult(requestId: 'r')['message']);
		$this->assertSame('requestId and signature are required.', $this->service->verifySignature(requestId: '', signature: 'x')['message']);
		$this->assertSame('requestId and signature are required.', $this->service->verifySignature(requestId: 'r', signature: '')['message']);
		$this->assertFalse($this->service->verifySignature(requestId: 'r', signature: 's')['valid']);
		$this->assertSame('minutesId and at least one signature are required.', $this->service->finalizeMinutes(minutesId: '', signatureList: [['a']])['message']);
		$this->assertSame('minutesId and at least one signature are required.', $this->service->finalizeMinutes(minutesId: 'm', signatureList: [])['message']);
		$this->assertSame('Minutes are finalised when filinq reports the signing concluded.', $this->service->finalizeMinutes(minutesId: 'm', signatureList: [['a']])['message']);
	}//end testMissingInputAnswers()

	/**
	 * Sending skips a stage without an id and names the request on the others.
	 *
	 * @return void
	 */
	public function testSendingSkipsStagesWithoutId(): void {
		$this->objects->method('findAll')->willReturn(['results' => [$this->entity(['method' => 'signature']), $this->entity(['uuid' => 'st-2'])]]);
		$this->objects->expects($this->once())->method('saveObject')->with(
			['uuid' => 'st-2', 'signingReference' => 'sr-9', 'signingOutcome' => null],
			$this->callback(fn ($options): bool => $options->uuid === 'st-2'),
			false,
			false
		);

		$result = $this->service->initializeSigningRequest(minutesId: 'min-1', signatories: ['p-1']);
		$this->assertTrue($result['success']);
	}//end testSendingSkipsStagesWithoutId()

	/**
	 * A failed stage lookup while sending is logged; the request still stands.
	 *
	 * @return void
	 */
	public function testSendingWithFailingLookupIsLogged(): void {
		$this->objects->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: could not name the signing request on the signature stage',
			['minutesId' => 'min-1', 'requestId' => 'sr-9', 'exception' => 'db down']
		);
		$this->audit->expects($this->once())->method('append');

		$result = $this->service->initializeSigningRequest(minutesId: 'min-1', signatories: ['p-1']);
		$this->assertTrue($result['success']);
		$this->assertSame('sr-9', $result['requestId']);
	}//end testSendingWithFailingLookupIsLogged()

	/**
	 * Without a signing reference the stages are found by the record; non-objects
	 * and stages without an id are skipped; a JSON-only entity is read through
	 * jsonSerialize() and saved without a signing reference.
	 *
	 * @return void
	 */
	public function testResolveByRecordSkipsUnusableStages(): void {
		$json = new class implements \JsonSerializable {
			/**
			 * The object.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'st-3', 'status' => 'pending'];
			}
		};
		$this->objects->expects($this->once())->method('findAll')->with(
			['filters' => ['register' => 'decidiq', 'schema' => 'decision-stage', 'method' => 'signature', 'signedDocument' => 'min-1']],
			false,
			false
		)->willReturn(['not-an-object', $this->entity(['title' => 'no id']), $json]);

		$saved = [];
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, $options) use (&$saved) {
				$saved = [$object, $options->uuid];
				return $this->createMock(ObjectEntityInterface::class);
			}
		);
		$this->audit->expects($this->once())->method('append')->with(
			'system',
			'signature',
			['min-1', 'st-3'],
			$this->callback(fn (array $p): bool => $p['phase'] === 'resolve-signature-stage' && $p['stageId'] === 'st-3')
		);

		$this->service->resolveSignatureStage(minutesId: 'min-1');

		$this->assertSame('st-3', $saved[1]);
		$this->assertSame('adopted', $saved[0]['outcome']);
		$this->assertSame('decided', $saved[0]['status']);
		$this->assertArrayNotHasKey('signingReference', $saved[0]);
		$this->assertArrayNotHasKey('signingOutcome', $saved[0]);
	}//end testResolveByRecordSkipsUnusableStages()

	/**
	 * A failing resolution is logged, never thrown.
	 *
	 * @return void
	 */
	public function testResolveFailureIsLogged(): void {
		$this->objects->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: failed to resolve the method=signature DecisionStage',
			['minutesId' => 'min-1', 'exception' => 'db down']
		);

		$this->service->resolveSignatureStage(minutesId: 'min-1', signingReference: 'sr-9');
	}//end testResolveFailureIsLogged()

	/**
	 * Recording an unsigned outcome skips stages without an id and counts the rest.
	 *
	 * @return void
	 */
	public function testUnsignedOutcomeSkipsStagesWithoutId(): void {
		$this->objects->method('findAll')->willReturn([$this->entity(['title' => 'no id']), $this->entity(['id' => 'st-1'])]);
		$this->objects->expects($this->once())->method('saveObject');
		$this->audit->expects($this->once())->method('append')->with(
			'system',
			'signature',
			['sr-9', 'st-1'],
			['phase' => 'not-signed', 'outcome' => 'declined', 'stageId' => 'st-1']
		);

		$this->assertSame(1, $this->service->recordUnsignedOutcome(signingReference: 'sr-9', outcome: 'declined'));
	}//end testUnsignedOutcomeSkipsStagesWithoutId()

	/**
	 * A failing write while recording an unsigned outcome is logged and stops the count.
	 *
	 * @return void
	 */
	public function testUnsignedOutcomeFailureIsLogged(): void {
		$this->objects->method('findAll')->willReturn([$this->entity(['id' => 'st-1'])]);
		$this->objects->method('saveObject')->willThrowException(new \RuntimeException('locked'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: could not record the signing outcome on the signature stage',
			['signingReference' => 'sr-9', 'outcome' => 'expired', 'exception' => 'locked']
		);

		$this->assertSame(0, $this->service->recordUnsignedOutcome(signingReference: 'sr-9', outcome: 'expired'));
	}//end testUnsignedOutcomeFailureIsLogged()
}//end class
