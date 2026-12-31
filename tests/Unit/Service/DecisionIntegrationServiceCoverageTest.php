<?php

/**
 * Failure-path unit tests for DecisionIntegrationService.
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
 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AuditLogService;
use OCA\Decidiq\Service\DecisionIntegrationService;
use OCA\Decidiq\Service\DecisionTypeRegistry;
use OCA\Decidiq\Service\DelegatedDecisionDefaults;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for the unavailable-OpenRegister, failing-store and signing branches
 * of the decision hub integration service.
 *
 *
 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
 */
#[UsesClass(\OCA\Decidiq\Service\ObjectRef::class)]
#[UsesClass(\OCA\Decidiq\Support\RegisterOptions::class)]
#[UsesClass(\OCA\Decidiq\Service\CallbackHost::class)]
#[CoversClass(\OCA\Decidiq\Service\DecisionIntegrationService::class)]
#[UsesClass(\OCA\Decidiq\Service\DecisionTypeRegistry::class)]
#[UsesClass(\OCA\Decidiq\Service\DelegatedDecisionDefaults::class)]
#[UsesClass(\OCA\Decidiq\Support\FleetAppId::class)]
#[UsesClass(\OCA\Decidiq\Service\TakenDecisionRecord::class)]
class DecisionIntegrationServiceCoverageTest extends TestCase {

	/**
	 * Mock OpenRegister ObjectService.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Mock audit log service.
	 *
	 * @var AuditLogService&MockObject
	 */
	private AuditLogService&MockObject $auditLog;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Whether the container serves the ObjectService.
	 *
	 * @var bool
	 */
	private bool $openRegister = true;

	/**
	 * The integration registry the container serves, if any.
	 *
	 * @var object|null
	 */
	private ?object $registry = null;

	/**
	 * Service under test.
	 *
	 * @var DecisionIntegrationService
	 */
	private DecisionIntegrationService $service;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->auditLog      = $this->createMock(AuditLogService::class);
		$this->logger        = $this->createMock(LoggerInterface::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService' && $this->openRegister === true) {
					return $this->objectService;
				}

				if ($id === 'OCA\\Integriq\\Service\\IntegrationService' && $this->registry !== null) {
					return $this->registry;
				}

				throw new \RuntimeException("Service not found: {$id}");
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueArray')->willReturn([]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->service = new DecisionIntegrationService(
			container: $container,
			logger: $this->logger,
			auditLog: $this->auditLog,
			decisionDefaults: new DelegatedDecisionDefaults(l10n: $l10n),
			typeRegistry: new DecisionTypeRegistry(appConfig: $appConfig),
		);
	}//end setUp()

	/**
	 * Build an ObjectEntity double that serializes to the given array.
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
	 * Without OpenRegister a create fails closed and is logged.
	 *
	 * @return void
	 */
	public function testCreateDecisionWithoutOpenRegister(): void {
		$this->openRegister = false;
		$this->logger->expects(self::once())->method('error')
			->with('DecisionIntegrationService: OpenRegister unavailable', self::anything());

		$result = $this->service->createDecision(['decisionType' => 'contract'], 'alice');

		$this->assertSame(['success' => false, 'message' => 'OpenRegister is not available.'], $result);
	}//end testCreateDecisionWithoutOpenRegister()

	/**
	 * A failing idempotency lookup does not block the create; an array save result is read as-is.
	 *
	 * @return void
	 */
	public function testCreateDecisionCreatesWhenIdempotencyLookupFails(): void {
		$this->objectService->method('findAll')->willThrowException(new \RuntimeException('search down'));
		$this->objectService->expects(self::once())->method('saveObject')->willReturn($this->entity(['uuid' => 'dec-9']));
		$this->auditLog->expects(self::once())->method('append')
			->with('alice', 'integration-create', ['dec-9'], self::anything());

		$result = $this->service->createDecision(
			['decisionType' => 'contract', 'sourceApp' => 'procest', 'subjectId' => 'case-1'],
			'alice'
		);

		$this->assertSame(['success' => true, 'decisionId' => 'dec-9', 'created' => true], $result);
	}//end testCreateDecisionCreatesWhenIdempotencyLookupFails()

	/**
	 * An idempotency hit served as a plain array is resolved by its id.
	 *
	 * @return void
	 */
	public function testCreateDecisionIdempotencyHitAsArray(): void {
		$this->objectService->method('findAll')->willReturn([['id' => 'dec-existing']]);
		$this->objectService->expects(self::never())->method('saveObject');

		$result = $this->service->createDecision(
			['decisionType' => 'contract', 'sourceApp' => 'procest', 'subjectId' => 'case-1'],
			'alice'
		);

		$this->assertSame(['success' => true, 'decisionId' => 'dec-existing', 'created' => false], $result);
	}//end testCreateDecisionIdempotencyHitAsArray()

	/**
	 * A failing save is reported with the store's message and logged.
	 *
	 * @return void
	 */
	public function testCreateDecisionReportsSaveFailure(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$this->objectService->method('saveObject')->willThrowException(new \RuntimeException('disk full'));
		$this->auditLog->expects(self::never())->method('append');
		$this->logger->expects(self::once())->method('error')
			->with('DecisionIntegrationService: saveObject failed', ['exception' => 'disk full', 'actor' => 'alice']);

		$result = $this->service->createDecision(['decisionType' => 'contract'], 'alice');

		$this->assertSame(['success' => false, 'message' => 'Failed to persist decision: disk full'], $result);
	}//end testCreateDecisionReportsSaveFailure()

	/**
	 * Without OpenRegister there is no outcome envelope.
	 *
	 * @return void
	 */
	public function testGetOutcomeEnvelopeWithoutOpenRegister(): void {
		$this->openRegister = false;
		$this->logger->expects(self::once())->method('error');

		$this->assertNull($this->service->getOutcomeEnvelope('dec-1'));
	}//end testGetOutcomeEnvelopeWithoutOpenRegister()

	/**
	 * A failing find yields no outcome envelope.
	 *
	 * @return void
	 */
	public function testGetOutcomeEnvelopeWhenFindThrows(): void {
		$this->objectService->method('find')->willThrowException(new \RuntimeException('gone'));
		$this->objectService->expects(self::never())->method('findAll');

		$this->assertNull($this->service->getOutcomeEnvelope('dec-1'));
	}//end testGetOutcomeEnvelopeWhenFindThrows()

	/**
	 * A resolved signature stage marks the envelope signed with its reference, date and signers.
	 *
	 * @return void
	 */
	public function testGetOutcomeEnvelopeCarriesResolvedSignatureStage(): void {
		$this->objectService->method('find')->willReturn(
			$this->entity(['lifecycle' => 'decided', 'outcome' => 'adopted', 'decisionDate' => '2026-03-01', 'decisionType' => 'besluit'])
		);
		$this->objectService->method('findAll')->willReturn(
			[
				$this->entity(['outcome' => 'pending', 'status' => 'open']),
				['status' => 'decided', 'signedDocument' => 'doc-7', 'decidedAt' => '2026-03-02', 'signers' => ['bob', 'carol']],
			]
		);

		$envelope = $this->service->getOutcomeEnvelope('dec-1');

		$this->assertSame('approved', $envelope['status']);
		$this->assertSame('2026-03-01', $envelope['decidedAt']);
		$this->assertTrue($envelope['signed']);
		$this->assertSame('doc-7', $envelope['signingReference']);
		$this->assertSame('2026-03-02', $envelope['signedAt']);
		$this->assertSame(['bob', 'carol'], $envelope['signers']);
	}//end testGetOutcomeEnvelopeCarriesResolvedSignatureStage()

	/**
	 * An adopted signature stage prefers signingReference and signedBy.
	 *
	 * @return void
	 */
	public function testGetOutcomeEnvelopePrefersSigningReferenceAndSignedBy(): void {
		$this->objectService->method('find')->willReturn($this->entity(['lifecycle' => 'draft']));
		$this->objectService->method('findAll')->willReturn(
			[['outcome' => 'adopted', 'signingReference' => 'ref-1', 'signedDocument' => 'doc-1', 'signedBy' => 'dave', 'signers' => ['x']]]
		);

		$envelope = $this->service->getOutcomeEnvelope('dec-1');

		$this->assertSame('pending', $envelope['status']);
		$this->assertNull($envelope['decidedAt']);
		$this->assertTrue($envelope['signed']);
		$this->assertSame('ref-1', $envelope['signingReference']);
		$this->assertNull($envelope['signedAt']);
		$this->assertSame(['dave'], $envelope['signers']);
	}//end testGetOutcomeEnvelopePrefersSigningReferenceAndSignedBy()

	/**
	 * A failing signature-stage lookup degrades to unsigned and is logged as a warning.
	 *
	 * @return void
	 */
	public function testGetOutcomeEnvelopeUnsignedWhenStageLookupFails(): void {
		$this->objectService->method('find')->willReturn($this->entity(['lifecycle' => 'withdrawn']));
		$this->objectService->method('findAll')->willThrowException(new \RuntimeException('index down'));
		$this->logger->expects(self::once())->method('warning')
			->with('DecisionIntegrationService: resolveSigningInfo failed', ['decisionId' => 'dec-1', 'exception' => 'index down']);

		$envelope = $this->service->getOutcomeEnvelope('dec-1');

		$this->assertSame('withdrawn', $envelope['status']);
		$this->assertFalse($envelope['signed']);
		$this->assertNull($envelope['signingReference']);
		$this->assertSame([], $envelope['signers']);
	}//end testGetOutcomeEnvelopeUnsignedWhenStageLookupFails()

	/**
	 * Unresolved signature stages leave the envelope unsigned.
	 *
	 * @return void
	 */
	public function testGetOutcomeEnvelopeUnsignedWhenNoStageResolved(): void {
		$this->objectService->method('find')->willReturn($this->entity(['lifecycle' => 'decided', 'outcome' => 'rejected']));
		$this->objectService->method('findAll')->willReturn([['outcome' => 'rejected', 'status' => 'open']]);

		$envelope = $this->service->getOutcomeEnvelope('dec-1');

		$this->assertSame('rejected', $envelope['status']);
		$this->assertFalse($envelope['signed']);
	}//end testGetOutcomeEnvelopeUnsignedWhenNoStageResolved()

	/**
	 * A callback URL without a host is rejected as SSRF.
	 *
	 * @return void
	 */
	public function testRegisterCallbackRejectsUrlWithoutHost(): void {
		$this->objectService->expects(self::never())->method('find');

		$result = $this->service->registerOutcomeCallback('dec-1', 'https:/callback', 'alice');

		$this->assertFalse($result['success']);
		$this->assertSame('ssrf_rejected', $result['code']);
	}//end testRegisterCallbackRejectsUrlWithoutHost()

	/**
	 * A `.local` host is rejected as SSRF.
	 *
	 * @return void
	 */
	public function testRegisterCallbackRejectsMdnsHost(): void {
		$result = $this->service->registerOutcomeCallback('dec-1', 'https://printer.local/hook', 'alice');

		$this->assertSame('ssrf_rejected', $result['code']);
	}//end testRegisterCallbackRejectsMdnsHost()

	/**
	 * The integration registry's verdict decides; a refusal is an SSRF rejection.
	 *
	 * @return void
	 */
	public function testRegisterCallbackFollowsRegistryRefusal(): void {
		$this->registry = new class {
			/**
			 * Received URLs.
			 *
			 * @var list<string>
			 */
			public array $asked = [];

			/**
			 * Refuse every consumer.
			 *
			 * @param string $url The URL.
			 *
			 * @return bool
			 */
			public function isRegisteredConsumer(string $url): bool {
				$this->asked[] = $url;
				return false;
			}
		};

		$result = $this->service->registerOutcomeCallback('dec-1', 'https://example.org/hook', 'alice');

		$this->assertSame('ssrf_rejected', $result['code']);
		$this->assertSame(['https://example.org/hook'], $this->registry->asked);
	}//end testRegisterCallbackFollowsRegistryRefusal()

	/**
	 * A throwing registry falls back to accepting the public HTTPS URL.
	 *
	 * @return void
	 */
	public function testRegisterCallbackFallsBackWhenRegistryThrows(): void {
		$this->registry = new class {
			/**
			 * Fail.
			 *
			 * @param string $url The URL.
			 *
			 * @return bool
			 */
			public function isRegisteredConsumer(string $url): bool {
				throw new \RuntimeException('registry down: ' . $url);
			}
		};
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'dec-1']));
		$this->objectService->expects(self::once())->method('saveObject');

		$result = $this->service->registerOutcomeCallback('dec-1', 'https://example.org/hook', 'alice');

		$this->assertTrue($result['success']);
		$this->assertSame(md5('dec-1|https://example.org/hook'), $result['subscriptionId']);
	}//end testRegisterCallbackFallsBackWhenRegistryThrows()

	/**
	 * Without OpenRegister a callback cannot be registered.
	 *
	 * @return void
	 */
	public function testRegisterCallbackWithoutOpenRegister(): void {
		$this->openRegister = false;

		$result = $this->service->registerOutcomeCallback('dec-1', 'https://example.org/hook', 'alice');

		$this->assertSame(['success' => false, 'message' => 'OpenRegister is not available.'], $result);
	}//end testRegisterCallbackWithoutOpenRegister()

	/**
	 * A failing find is reported as not found.
	 *
	 * @return void
	 */
	public function testRegisterCallbackNotFoundWhenFindThrows(): void {
		$this->objectService->method('find')->willThrowException(new \RuntimeException('boom'));
		$this->objectService->expects(self::never())->method('saveObject');

		$result = $this->service->registerOutcomeCallback('dec-1', 'https://example.org/hook', 'alice');

		$this->assertFalse($result['success']);
		$this->assertSame('not_found', $result['code']);
	}//end testRegisterCallbackNotFoundWhenFindThrows()

	/**
	 * A failing save is reported, logged and not audited.
	 *
	 * @return void
	 */
	public function testRegisterCallbackReportsSaveFailure(): void {
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'dec-1']));
		$this->objectService->method('saveObject')->willThrowException(new \RuntimeException('locked'));
		$this->auditLog->expects(self::never())->method('append');
		$this->logger->expects(self::once())->method('error')->with(
			'DecisionIntegrationService: registerOutcomeCallback saveObject failed',
			['decisionId' => 'dec-1', 'exception' => 'locked']
		);

		$result = $this->service->registerOutcomeCallback('dec-1', 'https://example.org/hook', 'alice');

		$this->assertSame(['success' => false, 'message' => 'Failed to register callback: locked'], $result);
	}//end testRegisterCallbackReportsSaveFailure()

}//end class
