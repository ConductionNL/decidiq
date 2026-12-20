<?php

/**
 * Unit tests for QesGuard.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-3.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Lifecycle;

use OCA\Decidiq\Lifecycle\QesGuard;
use OCA\Decidiq\Service\IEIDASSignatureService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Tests for QesGuard.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-3.1
 */
class QesGuardTest extends TestCase {

	/**
	 * Build a QesGuard wired to a stubbed ObjectService chain.
	 *
	 * @param array<string, mixed> $resolution Resolution row returned by find()
	 * @param array<int, array<string, mixed>> $minutesRows Minutes rows returned by findAll()
	 * @param array<string, array{valid:bool}> $certResults Map of thumbprint => verdict
	 *
	 * @return QesGuard
	 */
	private function makeGuard(array $resolution, array $minutesRows, array $certResults): QesGuard {
		$objectService = $this->createMock(ObjectServiceInterface::class);

		$resolutionEntity = $this->createMock(ObjectEntity::class);
		$resolutionEntity->method('jsonSerialize')->willReturn($resolution);
		$resolutionEntity->method('getObject')->willReturn($resolution);

		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($resolutionEntity) {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'decision') {
					return $resolutionEntity;
				}

				return null;
			}
		);

		$objectService->method('findAll')->willReturn($minutesRows);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$signatureService = $this->createMock(IEIDASSignatureService::class);
		$signatureService->method('validateCertificateChain')->willReturnCallback(
			function (string $thumbprint) use ($certResults): array {
				$verdict = ($certResults[$thumbprint] ?? ['valid' => false]);
				return [
					'valid' => (bool)($verdict['valid'] ?? false),
					'issuer' => null,
					'trustListLevel' => null,
					'message' => '',
				];
			}
		);

		return new QesGuard(
			logger: $this->createMock(LoggerInterface::class),
			signatureService: $signatureService,
			objectService: $objectService,
		);

	}//end makeGuard()

	/**
	 * canConclude returns allowed:true when every required signer has a valid
	 * cert chain attached to the signed Minutes row.
	 *
	 * @return void
	 */
	public function testAllowsWhenAllSignersHaveValidQes(): void {
		$guard = $this->makeGuard(
			resolution: ['meetingIntegration' => 'meet-1'],
			minutesRows: [
				[
					'meetingIntegration' => 'meet-1',
					'version' => 'signed',
					'signedBy' => [
						['signerUuid' => 'm-1', 'certificateThumbprint' => 'thumb-a'],
						['signerUuid' => 'm-2', 'certificateThumbprint' => 'thumb-b'],
					],
				],
			],
			certResults: [
				'thumb-a' => ['valid' => true],
				'thumb-b' => ['valid' => true],
			]
		);

		$result = $guard->canConclude('res-1', ['m-1', 'm-2']);

		$this->assertTrue($result['allowed']);
		$this->assertSame([], $result['missing']);
		$this->assertSame([], $result['invalid']);

	}//end testAllowsWhenAllSignersHaveValidQes()

	/**
	 * canConclude refuses when a required signer is missing from signedBy.
	 *
	 * @return void
	 */
	public function testBlocksWhenSignerMissing(): void {
		$guard = $this->makeGuard(
			resolution: ['meetingIntegration' => 'meet-1'],
			minutesRows: [
				[
					'meetingIntegration' => 'meet-1',
					'version' => 'signed',
					'signedBy' => [
						['signerUuid' => 'm-1', 'certificateThumbprint' => 'thumb-a'],
					],
				],
			],
			certResults: ['thumb-a' => ['valid' => true]]
		);

		$result = $guard->canConclude('res-1', ['m-1', 'm-2']);

		$this->assertFalse($result['allowed']);
		$this->assertContains('m-2', $result['missing']);
		$this->assertStringContainsString('missing QES signatures', $result['reason']);

	}//end testBlocksWhenSignerMissing()

	/**
	 * canConclude marks a signer with an invalid cert chain as invalid.
	 *
	 * @return void
	 */
	public function testBlocksWhenCertChainInvalid(): void {
		$guard = $this->makeGuard(
			resolution: ['meetingIntegration' => 'meet-1'],
			minutesRows: [
				[
					'meetingIntegration' => 'meet-1',
					'version' => 'signed',
					'signedBy' => [
						['signerUuid' => 'm-1', 'certificateThumbprint' => 'thumb-a'],
						['signerUuid' => 'm-2', 'certificateThumbprint' => 'thumb-b'],
					],
				],
			],
			certResults: [
				'thumb-a' => ['valid' => true],
				'thumb-b' => ['valid' => false],
			]
		);

		$result = $guard->canConclude('res-1', ['m-1', 'm-2']);

		$this->assertFalse($result['allowed']);
		$this->assertContains('m-2', $result['invalid']);
		$this->assertStringContainsString('invalid QES certificate chain', $result['reason']);

	}//end testBlocksWhenCertChainInvalid()

	/**
	 * canConclude rejects an empty resolutionId immediately.
	 *
	 * @return void
	 */
	public function testRejectsEmptyResolutionId(): void {
		$guard = $this->makeGuard(resolution: [], minutesRows: [], certResults: []);
		$result = $guard->canConclude('', ['m-1']);

		$this->assertFalse($result['allowed']);
		$this->assertSame('resolutionId is required.', $result['reason']);

	}//end testRejectsEmptyResolutionId()

	/**
	 * canConclude treats a missing signed Minutes row as "all signers missing".
	 *
	 * @return void
	 */
	public function testTreatsMissingSignedMinutesAsAllMissing(): void {
		$guard = $this->makeGuard(
			resolution: ['meetingIntegration' => 'meet-1'],
			minutesRows: [
				[
					'meetingIntegration' => 'meet-1',
					'version' => 'draft',
					'signedBy' => [],
				],
			],
			certResults: []
		);

		$result = $guard->canConclude('res-1', ['m-1', 'm-2']);

		$this->assertFalse($result['allowed']);
		$this->assertSame(['m-1', 'm-2'], $result['missing']);

	}//end testTreatsMissingSignedMinutesAsAllMissing()

	/**
	 * Signatures on minutes that are not yet the signed version do not count:
	 * an approved row carrying a signedBy list still leaves every signer missing.
	 *
	 * @return void
	 */
	public function testSignaturesOnUnsignedMinutesDoNotCount(): void {
		$guard = $this->makeGuard(
			resolution: ['meetingIntegration' => 'meet-1'],
			minutesRows: [
				[
					'meetingIntegration' => 'meet-1',
					'version' => 'approved',
					'signedBy' => [
						['signerUuid' => 'm-1', 'certificateThumbprint' => 'thumb-a'],
					],
				],
			],
			certResults: ['thumb-a' => ['valid' => true]]
		);

		$result = $guard->canConclude('res-1', ['m-1']);

		$this->assertFalse($result['allowed']);
		$this->assertSame(['m-1'], $result['missing']);

	}//end testSignaturesOnUnsignedMinutesDoNotCount()

}//end class
