<?php

/**
 * Unit tests for DecisionIntegrationService.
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
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for the contract-decision hub integration service:
 * outcome status derivation, idempotent create-decision, and SSRF guard.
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
class DecisionIntegrationServiceTest extends TestCase {

	/**
	 * Service under test.
	 *
	 * @var DecisionIntegrationService
	 */
	private DecisionIntegrationService $service;

	/**
	 * Mock DI container.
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
	 * Mock audit log service.
	 *
	 * @var AuditLogService&MockObject
	 */
	private AuditLogService&MockObject $auditLog;

	/**
	 * Mock app config backing the decision-type registry.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * The decisionType vocabulary the mocked app config serves.
	 *
	 * Empty by default, so DecisionTypeRegistry falls back to its shipped
	 * seed. Tests that exercise an admin-edited vocabulary overwrite it.
	 *
	 * @var list<string>
	 */
	private array $configuredTypes = [];

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->auditLog = $this->createMock(AuditLogService::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueArray')
			->willReturnCallback(fn (): array => $this->configuredTypes);

		$this->container->method('get')
			->willReturnCallback(function (string $id) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $this->objectService;
				}

				throw new \RuntimeException("Service not found: {$id}");
			});

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, $parameters = []): string {
				$replacements = [];
				foreach ((array)$parameters as $index => $value) {
					$replacements['%' . ((int)$index + 1) . '$s'] = (string)$value;
				}

				return strtr($text, $replacements);
			}
		);

		$this->service = new DecisionIntegrationService(
			container: $this->container,
			logger: $this->createMock(LoggerInterface::class),
			auditLog: $this->auditLog,
			decisionDefaults: new DelegatedDecisionDefaults(l10n: $l10n),
			typeRegistry: new DecisionTypeRegistry(appConfig: $this->appConfig),
		);

	}//end setUp()

	/**
	 * Build an ObjectEntity double that serializes to the given array.
	 *
	 * Must be an ObjectEntity double, not a stdClass one: ObjectService::find()
	 * and ::saveObject() are typed `?ObjectEntity` / `ObjectEntity` in
	 * production, so a stdClass mock is a value the service can never hand the
	 * code under test (#399).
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

	// ─── getOutcomeEnvelope status derivation ────────────────────────────────

	/**
	 * lifecycle=decided + outcome=adopted → status=approved.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testGetOutcomeApprovedWhenDecidedAndAdopted(): void {
		$this->objectService->method('find')->willReturn(
			$this->entity([
				'id' => 'dec-1',
				'lifecycle' => 'decided',
				'outcome' => 'adopted',
				'decisionType' => 'contract',
				'decisionDate' => '2026-06-14T10:00:00Z',
			])
		);
		$this->objectService->method('findAll')->willReturn([]);

		$result = $this->service->getOutcomeEnvelope(decisionId: 'dec-1');

		self::assertNotNull($result);
		self::assertSame('approved', $result['status']);
		self::assertSame('dec-1', $result['decisionId']);
		self::assertFalse($result['signed']);

	}//end testGetOutcomeApprovedWhenDecidedAndAdopted()

	/**
	 * lifecycle=enacted + outcome=adopted → status=approved.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testGetOutcomeApprovedWhenEnactedAndAdopted(): void {
		$this->objectService->method('find')->willReturn(
			$this->entity([
				'id' => 'dec-2',
				'lifecycle' => 'enacted',
				'outcome' => 'adopted',
				'decisionType' => 'contract-renewal',
				'decisionDate' => '2026-06-14T11:00:00Z',
			])
		);
		$this->objectService->method('findAll')->willReturn([]);

		$result = $this->service->getOutcomeEnvelope(decisionId: 'dec-2');

		self::assertNotNull($result);
		self::assertSame('approved', $result['status']);

	}//end testGetOutcomeApprovedWhenEnactedAndAdopted()

	/**
	 * lifecycle=decided + outcome=rejected → status=rejected.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testGetOutcomeRejectedWhenDecidedAndRejected(): void {
		$this->objectService->method('find')->willReturn(
			$this->entity([
				'id' => 'dec-3',
				'lifecycle' => 'decided',
				'outcome' => 'rejected',
				'decisionType' => 'report-adoption',
				'decisionDate' => '2026-06-14T12:00:00Z',
			])
		);
		$this->objectService->method('findAll')->willReturn([]);

		$result = $this->service->getOutcomeEnvelope(decisionId: 'dec-3');

		self::assertNotNull($result);
		self::assertSame('rejected', $result['status']);

	}//end testGetOutcomeRejectedWhenDecidedAndRejected()

	/**
	 * lifecycle=withdrawn → status=withdrawn regardless of outcome.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testGetOutcomeWithdrawnWhenWithdrawn(): void {
		$this->objectService->method('find')->willReturn(
			$this->entity([
				'id' => 'dec-4',
				'lifecycle' => 'withdrawn',
				'outcome' => 'adopted',
				'decisionType' => 'contract',
			])
		);
		$this->objectService->method('findAll')->willReturn([]);

		$result = $this->service->getOutcomeEnvelope(decisionId: 'dec-4');

		self::assertNotNull($result);
		self::assertSame('withdrawn', $result['status']);

	}//end testGetOutcomeWithdrawnWhenWithdrawn()

	/**
	 * lifecycle=draft → status=pending.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testGetOutcomePendingWhenDraft(): void {
		$this->objectService->method('find')->willReturn(
			$this->entity([
				'id' => 'dec-5',
				'lifecycle' => 'draft',
				'outcome' => '',
				'decisionType' => 'contract',
			])
		);
		$this->objectService->method('findAll')->willReturn([]);

		$result = $this->service->getOutcomeEnvelope(decisionId: 'dec-5');

		self::assertNotNull($result);
		self::assertSame('pending', $result['status']);
		self::assertNull($result['decidedAt']);

	}//end testGetOutcomePendingWhenDraft()

	/**
	 * Decision not found → getOutcomeEnvelope returns null.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testGetOutcomeReturnsNullWhenNotFound(): void {
		$this->objectService->method('find')->willReturn(null);

		$result = $this->service->getOutcomeEnvelope(decisionId: 'dec-404');

		self::assertNull($result);

	}//end testGetOutcomeReturnsNullWhenNotFound()

	// NOTE: the isAuthorizedToReadOutcome (REQ-DCDH-101) and
	// isAuthorizedToSubscribe (REQ-DCDH-102) cases that used to live here moved
	// with their implementation into DecisionIntegrationAuthorizationGuard,
	// extracted to bring this class back under the PHPMD complexity budget.
	// They are covered 1:1 in tests/Unit/Service/DecisionIntegrationAuthorizationGuardTest.php
	// — the same twelve cases, exercising the real guard.

	// ─── createDecision idempotency ──────────────────────────────────────────

	/**
	 * When a Decision with the same (sourceApp, subjectId) tuple already exists,
	 * createDecision returns the existing id with created=false (REQ-DCDH-002).
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testCreateDecisionIdempotentHitReturnsExistingId(): void {
		$existingEntity = $this->entity(['id' => 'dec-existing', 'uuid' => 'dec-existing']);
		$this->objectService->method('findAll')->willReturn([$existingEntity]);

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'contract',
				'title' => 'Test contract',
				'text' => 'Body',
				'decisionDate' => '2026-06-14T10:00:00Z',
				'sourceApp' => 'openregister',
				'subjectId' => 'obj-123',
			],
			actorId: 'alice'
		);

		self::assertTrue($result['success']);
		self::assertSame('dec-existing', $result['decisionId']);
		self::assertFalse($result['created']);

	}//end testCreateDecisionIdempotentHitReturnsExistingId()

	/**
	 * When no matching Decision exists, createDecision saves and returns created=true.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testCreateDecisionCreatesNewWhenNoTupleMatch(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$savedEntity = $this->entity(['id' => 'dec-new', 'uuid' => 'dec-new']);
		$this->objectService->method('saveObject')->willReturn($savedEntity);
		$this->auditLog->expects(self::once())->method('append');

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'contract-renewal',
				'title' => 'Renewal 2027',
				'text' => 'Renewed.',
				'decisionDate' => '2026-06-14T10:00:00Z',
				'sourceApp' => 'openregister',
				'subjectId' => 'obj-456',
			],
			actorId: 'bob'
		);

		self::assertTrue($result['success']);
		self::assertSame('dec-new', $result['decisionId']);
		self::assertTrue($result['created']);

	}//end testCreateDecisionCreatesNewWhenNoTupleMatch()

	/**
	 * A request that names no subject is never matched against an existing
	 * decision: idempotency needs both the source app and the subject.
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionWithoutASubjectSkipsTheIdempotencyLookup(): void {
		$this->objectService->expects(self::never())->method('findAll');
		$this->objectService->method('saveObject')->willReturn($this->entity(['id' => 'dec-free', 'uuid' => 'dec-free']));

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'contract',
				'title' => 'No subject',
				'text' => 'Body',
				'decisionDate' => '2026-06-14T10:00:00Z',
				'sourceApp' => 'openregister',
			],
			actorId: 'alice'
		);

		self::assertSame('dec-free', $result['decisionId']);
		self::assertTrue($result['created']);

	}//end testCreateDecisionWithoutASubjectSkipsTheIdempotencyLookup()

	/**
	 * The audit entry of a created decision names its source app, subject and type.
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionAuditsTheSourceSubjectAndType(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$this->objectService->method('saveObject')->willReturn($this->entity(['id' => 'dec-aud', 'uuid' => 'dec-aud']));
		$payload = null;
		$this->auditLog->expects(self::once())->method('append')->willReturnCallback(
			static function (string $actor, string $action, array $objectUids, array $given = []) use (&$payload): array {
				$payload = $given;
				return [];
			}
		);

		$this->service->createDecision(
			decisionData: [
				'decisionType' => 'contract',
				'title' => 'Audited',
				'text' => 'Body',
				'decisionDate' => '2026-06-14T10:00:00Z',
				'sourceApp' => 'openregister',
				'subjectId' => 'obj-789',
			],
			actorId: 'carol'
		);

		self::assertSame(['sourceApp' => 'openregister', 'subjectId' => 'obj-789', 'decisionType' => 'contract'], $payload);

	}//end testCreateDecisionAuditsTheSourceSubjectAndType()

	/**
	 * A record of a taken decision is written with its fields, as decided.
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionWritesARecordAsATakenDecision(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$captured = null;
		$savedEntity = $this->entity(data: ['id' => 'dec-brc', 'uuid' => 'dec-brc']);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured, $savedEntity) {
				$captured = $object;
				return $savedEntity;
			}
		);

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'zgw-besluit',
				'title' => 'Vergunning verleend',
				'decisionDate' => '2026-11-20',
				'sourceApp' => 'dossiq',
				'subjectId' => 'case-9',
				'externalReference' => 'besluit-1',
				'record' => [
					'besluittype' => 'https://ztc.example/besluittypen/1',
					'effectiveDate' => '2026-11-21',
					'responsibleOrganisation' => '002220647',
					'governingBody' => 'college',
					'background' => 'Getoetst aan het bestemmingsplan.',
				],
			],
			actorId: 'alice'
		);

		self::assertTrue(condition: $result['success']);
		self::assertIsArray(actual: $captured);
		self::assertSame(expected: 'decided', actual: $captured['lifecycle']);
		self::assertSame(expected: 'zgw-besluit', actual: $captured['decisionType']);
		self::assertSame(expected: 'https://ztc.example/besluittypen/1', actual: $captured['besluittype']);
		self::assertSame(expected: '2026-11-21', actual: $captured['effectiveDate']);
		self::assertSame(expected: '002220647', actual: $captured['responsibleOrganisation']);
		self::assertSame(expected: 'college', actual: $captured['governingBody']);
		self::assertSame(expected: 'Getoetst aan het bestemmingsplan.', actual: $captured['background']);
		self::assertSame(expected: 'adopted', actual: $captured['outcome']);
		self::assertSame(expected: '2026-11-20', actual: $captured['decisionDate']);

	}//end testCreateDecisionWritesARecordAsATakenDecision()

	/**
	 * A contract decision raised by procest for its case is saved with every
	 * provenance field it named, and the answer carries the decision's id.
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md#requirement-req-dcdh-002-generic-create-decision-integration-endpoint
	 *
	 * @return void
	 */
	public function testAContractDecisionFromProcestCarriesItsProvenance(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$captured    = null;
		$savedEntity = $this->entity(data: ['id' => 'dec-contract', 'uuid' => 'dec-contract']);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured, $savedEntity) {
				$captured = $object;
				return $savedEntity;
			}
		);

		$provenance = [
			'sourceApp'          => 'procest',
			'subjectRegister'    => 'zgw',
			'subjectSchema'      => 'zaak',
			'subjectId'          => 'zaak-2026-0042',
			'subjectLabel'       => 'Gunning schoonmaakcontract',
			'outcomeCallbackUrl' => 'https://procest.example/callback',
			'externalReference'  => 'gunning-1',
		];
		$result     = $this->service->createDecision(
			decisionData: array_merge(['decisionType' => 'contract', 'title' => 'Gunning schoonmaakcontract'], $provenance),
			actorId: 'alice'
		);

		self::assertTrue(condition: $result['success']);
		self::assertTrue(condition: $result['created']);
		self::assertSame(expected: 'dec-contract', actual: $result['decisionId']);
		self::assertIsArray(actual: $captured);
		self::assertSame(expected: 'contract', actual: $captured['decisionType']);
		foreach ($provenance as $field => $value) {
			self::assertSame(expected: $value, actual: ($captured[$field] ?? null), message: $field);
		}

	}//end testAContractDecisionFromProcestCarriesItsProvenance()

	/**
	 * The governance body a request names is written on the decision, so the
	 * transition guard resolves its domain instead of the restricted default.
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionWritesTheGovernanceBody(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$captured = null;
		$savedEntity = $this->entity(data: ['id' => 'dec-gb', 'uuid' => 'dec-gb']);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured, $savedEntity) {
				$captured = $object;
				return $savedEntity;
			}
		);

		$this->service->createDecision(
			decisionData: [
				'decisionType' => 'zgw-besluit',
				'title' => 'Poortgoedkeuring',
				'sourceApp' => 'dossiq',
				'subjectId' => 'case-9',
				'externalReference' => 'case-9',
				'governanceBody' => 'body-ops-1',
			],
			actorId: 'alice'
		);

		self::assertIsArray(actual: $captured);
		self::assertSame(expected: 'body-ops-1', actual: $captured['governanceBody'] ?? null);

	}//end testCreateDecisionWritesTheGovernanceBody()

	/**
	 * A record without its decision date is refused and nothing is saved.
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionRefusesARecordWithoutItsDate(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$this->objectService->expects(self::never())->method('saveObject');

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'zgw-besluit',
				'title' => 'Vergunning verleend',
				'sourceApp' => 'dossiq',
				'subjectId' => 'case-9',
				'record' => ['besluittype' => 'https://ztc.example/besluittypen/1'],
			],
			actorId: 'alice'
		);

		self::assertFalse(condition: $result['success']);
		self::assertStringContainsString(needle: 'decision date', haystack: $result['message']);

	}//end testCreateDecisionRefusesARecordWithoutItsDate()

	/**
	 * Unknown record keys never reach the saved decision, and cannot overwrite
	 * the lifecycle, the type or the provenance.
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionKeepsUnknownRecordKeysOut(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$captured = null;
		$savedEntity = $this->entity(data: ['id' => 'dec-k', 'uuid' => 'dec-k']);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured, $savedEntity) {
				$captured = $object;
				return $savedEntity;
			}
		);

		$this->service->createDecision(
			decisionData: [
				'decisionType' => 'zgw-besluit',
				'title' => 'Vergunning verleend',
				'decisionDate' => '2026-11-20',
				'sourceApp' => 'dossiq',
				'subjectId' => 'case-9',
				'record' => [
					'lifecycle' => 'archived',
					'decisionType' => 'motion',
					'sourceApp' => 'other',
					'isPublished' => true,
					'expiryDate' => '',
				],
			],
			actorId: 'alice'
		);

		self::assertIsArray(actual: $captured);
		self::assertSame(expected: 'decided', actual: $captured['lifecycle']);
		self::assertSame(expected: 'zgw-besluit', actual: $captured['decisionType']);
		self::assertSame(expected: 'dossiq', actual: $captured['sourceApp']);
		self::assertArrayNotHasKey(key: 'isPublished', array: $captured);
		self::assertArrayNotHasKey(key: 'expiryDate', array: $captured);

	}//end testCreateDecisionKeepsUnknownRecordKeysOut()

	/**
	 * A raise that names its governance body writes it onto the decision, so
	 * the decision's domain resolves from that body.
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionWritesTheTrimmedGovernanceBody(): void {
		$captured = $this->capturedCreate(extra: ['governanceBody' => ' b-ops ']);

		self::assertSame(expected: 'b-ops', actual: $captured['governanceBody'] ?? null);
		self::assertSame(expected: 'draft', actual: $captured['lifecycle']);

	}//end testCreateDecisionWritesTheTrimmedGovernanceBody()

	/**
	 * An empty or non-string governance body is left out: a uuid field cannot
	 * hold an empty string, and the decision then keeps the restricted domain.
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionLeavesAnEmptyGovernanceBodyOut(): void {
		foreach (['', '   ', ['id' => 'b-ops'], null] as $value) {
			$captured = $this->capturedCreate(extra: ['governanceBody' => $value]);
			self::assertArrayNotHasKey(key: 'governanceBody', array: $captured);
		}

	}//end testCreateDecisionLeavesAnEmptyGovernanceBodyOut()

	/**
	 * The object createDecision() saves for a gate approval raise plus $extra.
	 *
	 * @param array<string, mixed> $extra Extra decision data
	 *
	 * @return array<string, mixed> The saved object
	 */
	private function capturedCreate(array $extra): array {
		$this->setUp();
		$this->objectService->method('findAll')->willReturn([]);
		$captured = null;
		$savedEntity = $this->entity(data: ['id' => 'dec-g', 'uuid' => 'dec-g']);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured, $savedEntity) {
				$captured = $object;
				return $savedEntity;
			}
		);

		$this->service->createDecision(
			decisionData: [
				'decisionType' => 'advice',
				'title' => 'Besluit goedkeuren',
				'sourceApp' => 'dossiq',
				'subjectId' => 'case-7',
			] + $extra,
			actorId: 'alice'
		);

		self::assertIsArray(actual: $captured);

		return $captured;

	}//end capturedCreate()

	/**
	 * A created decision is a draft that carries its outcome (adopted by default) and its provenance.
	 *
	 * @return void
	 */
	public function testCreateDecisionWritesADraftWithItsOutcomeAndProvenance(): void {
		$defaulted = $this->capturedCreate(extra: []);
		$stated    = $this->capturedCreate(extra: ['outcome' => 'rejected']);

		self::assertSame('draft', $defaulted['lifecycle']);
		self::assertSame('adopted', $defaulted['outcome']);
		self::assertSame('rejected', $stated['outcome']);
		self::assertSame('advice', $stated['decisionType']);
		self::assertSame('dossiq', $stated['sourceApp']);
		self::assertSame('case-7', $stated['subjectId']);
	}//end testCreateDecisionWritesADraftWithItsOutcomeAndProvenance()

	/**
	 * Without a subject id there is no provenance tuple to look up, so nothing is searched and a new decision is saved.
	 *
	 * @return void
	 */
	public function testCreateDecisionSearchesNoExistingDecisionWithoutASubjectId(): void {
		$this->objectService->expects(self::never())->method('findAll');
		$this->objectService->method('saveObject')->willReturn($this->entity(['id' => 'dec-n', 'uuid' => 'dec-n']));

		$result = $this->service->createDecision(
			decisionData: ['decisionType' => 'advice', 'title' => 'T', 'text' => 'B', 'sourceApp' => 'dossiq'],
			actorId: 'alice'
		);

		self::assertTrue($result['created']);
	}//end testCreateDecisionSearchesNoExistingDecisionWithoutASubjectId()

	/**
	 * A flow-raised decision without a `text` derives it from the delegation
	 * context (the ask's question), so the created object carries the full
	 * schema-required triple (title, text, decisionType) from birth. An empty
	 * `decisionDate` is omitted entirely — an empty string is not a valid
	 * `date-time` value.
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionDerivesTextFromDelegationContext(): void {
		$this->objectService->method('findAll')->willReturn([]);

		$captured = null;
		$savedEntity = $this->entity(['id' => 'dec-ctx', 'uuid' => 'dec-ctx']);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured, $savedEntity) {
				$captured = $object;
				return $savedEntity;
			}
		);

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'advice',
				'sourceApp' => 'dossiq',
				'subjectRegister' => 'dossiq',
				'subjectSchema' => 'case',
				'subjectId' => 'case-9',
				'subjectLabel' => 'Vergunning Hoofdstraat 12',
				'externalReference' => 'case-9',
				'context' => [
					'question' => 'Kan de vergunning worden verleend?',
					'advisor' => 'jan',
				],
			],
			actorId: 'alice'
		);

		self::assertTrue($result['success']);
		self::assertIsArray($captured);
		self::assertSame('Kan de vergunning worden verleend?', $captured['text']);
		self::assertSame('Vergunning Hoofdstraat 12', $captured['title']);
		self::assertSame('advice', $captured['decisionType']);
		self::assertArrayNotHasKey('decisionDate', $captured);

	}//end testCreateDecisionDerivesTextFromDelegationContext()

	/**
	 * With no text and no usable delegation context, the fallback text and
	 * title name the source app and the subject, so the decision is still
	 * schema-valid from birth and traceable to the case it was raised for.
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionFallbackTextNamesTheSource(): void {
		$this->objectService->method('findAll')->willReturn([]);

		$captured = null;
		$savedEntity = $this->entity(['id' => 'dec-fb', 'uuid' => 'dec-fb']);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured, $savedEntity) {
				$captured = $object;
				return $savedEntity;
			}
		);

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'bezwaar-decision',
				'sourceApp' => 'dossiq',
				'subjectRegister' => 'dossiq',
				'subjectSchema' => 'case',
				'subjectId' => 'case-42',
				'externalReference' => 'case-42',
			],
			actorId: 'alice'
		);

		self::assertTrue($result['success']);
		self::assertIsArray($captured);
		self::assertSame('Decision requested by dossiq for case case-42.', $captured['text']);
		self::assertSame('Decision requested by dossiq', $captured['title']);
		self::assertNotSame('', trim((string)$captured['title']));
		self::assertNotSame('', trim((string)$captured['text']));

	}//end testCreateDecisionFallbackTextNamesTheSource()

	/**
	 * A caller-supplied text always wins over the delegation context.
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionKeepsSuppliedText(): void {
		$this->objectService->method('findAll')->willReturn([]);

		$captured = null;
		$savedEntity = $this->entity(['id' => 'dec-sup', 'uuid' => 'dec-sup']);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured, $savedEntity) {
				$captured = $object;
				return $savedEntity;
			}
		);

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'contract',
				'title' => 'Contract 2027',
				'text' => 'The supplied body.',
				'decisionDate' => '2026-09-01T10:00:00Z',
				'sourceApp' => 'openregister',
				'subjectId' => 'obj-1',
				'context' => ['question' => 'Ignored.'],
			],
			actorId: 'bob'
		);

		self::assertTrue($result['success']);
		self::assertIsArray($captured);
		self::assertSame('The supplied body.', $captured['text']);
		self::assertSame('Contract 2027', $captured['title']);
		self::assertSame('2026-09-01T10:00:00Z', $captured['decisionDate']);

	}//end testCreateDecisionKeepsSuppliedText()

	/**
	 * An unrecognised decisionType is rejected with success=false.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testCreateDecisionRejectsUnknownDecisionType(): void {
		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'totally-made-up',
				'title' => 'Test',
				'text' => 'Body',
				'decisionDate' => '2026-06-14T10:00:00Z',
			],
			actorId: 'alice'
		);

		self::assertFalse($result['success']);
		self::assertStringContainsString('totally-made-up', $result['message']);
		// The refusal names the fix: an admin adds the type as configuration.
		self::assertStringContainsString('decision_types', $result['message']);
		self::assertStringContainsString('administrator', $result['message']);

	}//end testCreateDecisionRejectsUnknownDecisionType()

	/**
	 * A type an administrator added to the stored vocabulary is accepted.
	 *
	 * This is the whole point of decision-types-as-configuration: the create
	 * path consults the STORED vocabulary, so a new decision type is one
	 * admin edit, never a release.
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionAcceptsAdminAddedDecisionType(): void {
		$this->configuredTypes = ['motion', 'subsidy-award'];
		$this->objectService->method('findAll')->willReturn([]);
		$this->objectService->method('saveObject')->willReturn(
			$this->entity(['id' => 'dec-90', 'uuid' => 'dec-90'])
		);

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'subsidy-award',
				'title' => 'Subsidie 2027',
				'text' => 'Toekenning subsidie.',
			],
			actorId: 'alice'
		);

		self::assertTrue($result['success']);
		self::assertSame('dec-90', $result['decisionId']);

	}//end testCreateDecisionAcceptsAdminAddedDecisionType()

	/**
	 * A type an administrator removed from the stored vocabulary is refused.
	 *
	 * The stored list is authoritative in BOTH directions: the shipped seed
	 * carries `resolution`, and a vocabulary without it must refuse it. A
	 * validator that quietly unions the seed back in would take the
	 * vocabulary away from the administrator again.
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
	 *
	 * @return void
	 */
	public function testCreateDecisionRefusesAdminRemovedDecisionType(): void {
		$this->configuredTypes = ['motion', 'amendment'];

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => 'resolution',
				'title' => 'Test',
				'text' => 'Body',
			],
			actorId: 'alice'
		);

		self::assertFalse($result['success']);
		self::assertStringContainsString('resolution', $result['message']);

	}//end testCreateDecisionRefusesAdminRemovedDecisionType()

	/**
	 * Fleet decision types raised by dossiq's delegation services are accepted.
	 *
	 * dossiq raises `advice` (AdviceDelegationService), `bezwaar-decision`
	 * (BezwaarDecisionDelegationService) and `woo-decision` (the WOO flow);
	 * before these joined the vocabulary the hub refused them and the whole
	 * decidiq leg of the case flow failed closed. The vocabulary is now the
	 * seeded decision_types app setting, so the next such type is an admin
	 * edit rather than a release.
	 *
	 * @param string $decisionType The fleet-raised decision type slug.
	 *
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md — REQ-DCDH-002 any fleet app can raise a Decision of any decisionType.
	 *
	 * @return void
	 */
	#[DataProvider('provideDelegatedDecisionTypes')]
	public function testCreateDecisionAcceptsDelegatedDecisionType(string $decisionType): void {
		$this->objectService->method('findAll')->willReturn([]);
		$savedEntity = $this->entity(['id' => 'dec-'.$decisionType, 'uuid' => 'dec-'.$decisionType]);
		$this->objectService->method('saveObject')->willReturn($savedEntity);
		$this->auditLog->expects(self::once())->method('append');

		$result = $this->service->createDecision(
			decisionData: [
				'decisionType' => $decisionType,
				'title' => 'Delegated decision',
				'text' => 'Raised by dossiq.',
				'decisionDate' => '2026-09-01T10:00:00Z',
				'sourceApp' => 'dossiq',
				'subjectId' => 'case-789',
			],
			actorId: 'carol'
		);

		self::assertTrue($result['success']);
		self::assertSame('dec-'.$decisionType, $result['decisionId']);
		self::assertTrue($result['created']);

	}//end testCreateDecisionAcceptsDelegatedDecisionType()

	/**
	 * Decision types dossiq's delegation services send to the hub.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provideDelegatedDecisionTypes(): array {
		return [
			'advice' => ['advice'],
			'bezwaar-decision' => ['bezwaar-decision'],
			'woo-decision' => ['woo-decision'],
		];
	}//end provideDelegatedDecisionTypes()

	/**
	 * The decisionType vocabulary has exactly ONE authority.
	 *
	 * This test is the INVERSE of the parity test it replaces. The vocabulary
	 * used to be a closed list mirrored in four homes (a service constant,
	 * two Decision schema enums, and the DecisionTemplate narrowing), pinned
	 * together here; adding a type cost a release in four places. Now the
	 * stored `decision_types` app-config value is the only authority, so
	 * this test proves the other homes stayed GONE: no ALLOWED_TYPES
	 * constant, and no `enum` on any of the three schema declarations. A
	 * re-added enum would drift from the store and quietly resurrect the
	 * four-homes problem.
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
	 *
	 * @return void
	 */
	public function testDecisionTypeVocabularyHasExactlyOneAuthority(): void {
		// Home 1, retired: the service constant.
		$reflection = new \ReflectionClass(DecisionIntegrationService::class);
		self::assertFalse(
			$reflection->hasConstant('ALLOWED_TYPES'),
			'DecisionIntegrationService must not re-grow an ALLOWED_TYPES constant; the vocabulary is the decision_types app setting.'
		);

		// Homes 2 to 4, retired: the schema enums. The property must still
		// exist as a free string; only the closed list is gone.
		$settingsDir = __DIR__.'/../../../lib/Settings';
		$homes = [
			'decidesk_register.json Decision' => [
				'file' => $settingsDir.'/decidesk_register.json',
				'path' => ['components', 'schemas', 'Decision', 'properties', 'decisionType'],
			],
			'decidiq_mock_register.json Decision' => [
				'file' => $settingsDir.'/decidiq_mock_register.json',
				'path' => ['components', 'schemas', 'Decision', 'properties', 'decisionType'],
			],
			'register.d/68 DecisionTemplate' => [
				'file' => $settingsDir.'/register.d/68-unified-decision-templates.json',
				'path' => ['components', 'schemas', 'DecisionTemplate', 'properties', 'decisionType'],
			],
		];

		foreach ($homes as $label => $home) {
			$data = json_decode(json: (string) file_get_contents($home['file']), associative: true);
			self::assertIsArray($data, "{$label}: register JSON must parse");
			foreach ($home['path'] as $key) {
				self::assertArrayHasKey($key, $data, "{$label}: missing key '{$key}'");
				$data = $data[$key];
			}

			self::assertSame('string', ($data['type'] ?? null), "{$label}: decisionType must stay a string property");
			self::assertArrayNotHasKey(
				'enum',
				$data,
				"{$label}: decisionType must not declare an enum; the vocabulary is the decision_types app setting (one authority)."
			);
		}

	}//end testDecisionTypeVocabularyHasExactlyOneAuthority()

	/**
	 * The shipped seed covers every decisionType a fleet caller sends today.
	 *
	 * dossiq raises contract-renewal, contract-termination, report-adoption, advice,
	 * bezwaar-decision and woo-decision; stackiq raises contract and
	 * contract-renewal. A seed missing one of these would fail the caller
	 * closed on a fresh install before any admin ever edited the vocabulary.
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
	 *
	 * @return void
	 */
	public function testSeedCoversEveryFleetCallerType(): void {
		$fleetTypes = [
			// dossiq (case flow delegation services and the WOO flow).
			'contract-renewal',
			// A contract's termination decision (ContractDecisionRequester kind termination).
			'contract-termination',
			'report-adoption',
			'advice',
			'bezwaar-decision',
			'woo-decision',
			// The BRC of dossiq (a-zgw-besluit-is-a-taken-decision).
			'zgw-besluit',
			// stackiq (contract decisions on catalogue entries).
			'contract',
		];

		foreach ($fleetTypes as $type) {
			self::assertContains(
				$type,
				DecisionTypeRegistry::DEFAULT_TYPES,
				"Seed must cover fleet-raised type '{$type}'."
			);
		}

	}//end testSeedCoversEveryFleetCallerType()

	// ─── registerOutcomeCallback SSRF guard ──────────────────────────────────

	/**
	 * A plain HTTP callback URL is rejected (SSRF guard — scheme must be https).
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testSubscribeRejectsHttpCallbackUrl(): void {
		$result = $this->service->registerOutcomeCallback(
			decisionId: 'dec-1',
			callbackUrl: 'http://external.example.com/hook',
			actorId: 'alice'
		);

		self::assertFalse($result['success']);
		self::assertSame('ssrf_rejected', $result['code']);

	}//end testSubscribeRejectsHttpCallbackUrl()

	/**
	 * A loopback callback URL is rejected (SSRF guard — private host).
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testSubscribeRejectsLoopbackCallbackUrl(): void {
		$result = $this->service->registerOutcomeCallback(
			decisionId: 'dec-1',
			callbackUrl: 'https://localhost/hook',
			actorId: 'alice'
		);

		self::assertFalse($result['success']);
		self::assertSame('ssrf_rejected', $result['code']);

	}//end testSubscribeRejectsLoopbackCallbackUrl()

	/**
	 * A private-IP callback URL is rejected (SSRF guard — RFC-1918 range).
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testSubscribeRejectsPrivateIpCallbackUrl(): void {
		$result = $this->service->registerOutcomeCallback(
			decisionId: 'dec-1',
			callbackUrl: 'https://192.168.1.1/hook',
			actorId: 'alice'
		);

		self::assertFalse($result['success']);
		self::assertSame('ssrf_rejected', $result['code']);

	}//end testSubscribeRejectsPrivateIpCallbackUrl()

	/**
	 * A valid HTTPS public callback URL is accepted when the Decision exists.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testSubscribeAcceptsValidHttpsCallbackUrl(): void {
		$decisionEntity = $this->entity(['id' => 'dec-1', 'decisionType' => 'contract']);
		$this->objectService->method('find')->willReturn($decisionEntity);
		$savedEntity = $this->entity(['id' => 'dec-1']);
		$this->objectService->method('saveObject')->willReturn($savedEntity);
		$this->auditLog->expects(self::once())->method('append');

		$result = $this->service->registerOutcomeCallback(
			decisionId: 'dec-1',
			callbackUrl: 'https://openregister.example.com/callback/hook',
			actorId: 'alice'
		);

		self::assertTrue($result['success']);
		self::assertArrayHasKey('subscriptionId', $result);

	}//end testSubscribeAcceptsValidHttpsCallbackUrl()

	/**
	 * Subscribing stores the callback URL on the decision it names.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testSubscribeStoresTheCallbackUrlOnTheDecision(): void {
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'dec-1', 'decisionType' => 'contract']));
		$stored = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$stored) {
				$stored = $object;
				return $this->entity(['id' => 'dec-1']);
			}
		);

		$this->service->registerOutcomeCallback(
			decisionId: 'dec-1',
			callbackUrl: 'https://openregister.example.com/callback/hook',
			actorId: 'alice'
		);

		self::assertSame('https://openregister.example.com/callback/hook', $stored['outcomeCallbackUrl']);
		self::assertSame('contract', $stored['decisionType']);

	}//end testSubscribeStoresTheCallbackUrlOnTheDecision()

	/**
	 * Subscribe returns not_found when the Decision does not exist.
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-5
	 *
	 * @return void
	 */
	public function testSubscribeReturnsNotFoundWhenDecisionMissing(): void {
		$this->objectService->method('find')->willReturn(null);

		$result = $this->service->registerOutcomeCallback(
			decisionId: 'dec-404',
			callbackUrl: 'https://openregister.example.com/callback/hook',
			actorId: 'alice'
		);

		self::assertFalse($result['success']);
		self::assertSame('not_found', $result['code']);

	}//end testSubscribeReturnsNotFoundWhenDecisionMissing()
}//end class
