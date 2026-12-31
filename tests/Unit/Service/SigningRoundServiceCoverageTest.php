<?php

/**
 * Unit tests for the refusal and sweep paths of SigningRoundService.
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
 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\IEIDASSignatureService;
use OCA\Decidiq\Service\SigningRoundService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\FileService;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Refusals of send and collect, signer normalisation and the sweep's failure handling.
 *
 *
 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
 */
#[CoversClass(\OCA\Decidiq\Service\SigningRoundService::class)]
class SigningRoundServiceCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The signing transport.
	 *
	 * @var IEIDASSignatureService&MockObject
	 */
	private IEIDASSignatureService&MockObject $signing;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Service under test.
	 *
	 * @var SigningRoundService
	 */
	private SigningRoundService $service;

	/**
	 * Build the service with a translating l10n.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->signing = $this->createMock(IEIDASSignatureService::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$l10n          = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => '[' . $text . ']');

		$this->service = new SigningRoundService(
			objectService: $this->objects,
			signatureService: $this->signing,
			fileService: $this->createMock(FileService::class),
			logger: $this->logger,
			l10n: $l10n
		);
	}//end setUp()

	/**
	 * A record entity with the given data.
	 *
	 * @param array<string,mixed> $data The data.
	 *
	 * @return ObjectEntity
	 */
	private function record(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('rec-1');
		$entity->setObject($data);
		return $entity;
	}//end record()

	/**
	 * Entries without a participant are dropped; order then index decides, duplicates collapse.
	 *
	 * @return void
	 */
	public function testOrderedSignersDropsEntriesWithoutParticipant(): void {
		$signers = $this->service->orderedSigners(
			[
				42,
				['order' => 1],
				['uuid' => 'p-late'],
				['id' => 'p-second', 'order' => '2'],
				'p-first',
				['participant' => 'p-first', 'order' => 0],
			]
		);

		$this->assertSame(['p-first', 'p-second', 'p-late'], $signers);
	}//end testOrderedSignersDropsEntriesWithoutParticipant()

	/**
	 * Sending a record that does not exist is refused, translated.
	 *
	 * @return void
	 */
	public function testSendRefusesAMissingRecord(): void {
		$this->objects->method('find')->willReturn(null);
		$this->signing->expects(self::never())->method('initializeSigningRequest');

		$this->assertSame(['success' => false, 'message' => '[The record was not found.]'], $this->service->send('minutes', 'rec-1'));
	}//end testSendRefusesAMissingRecord()

	/**
	 * A refused signing request is passed through and nothing is saved.
	 *
	 * @return void
	 */
	public function testSendPassesThroughATransportRefusal(): void {
		$this->objects->method('find')->willReturn($this->record(['signers' => ['p-1']]));
		$this->signing->expects(self::once())->method('initializeSigningRequest')
			->with('rec-1', ['p-1'], 'motion')
			->willReturn(['success' => false, 'message' => 'QSP offline']);
		$this->objects->expects(self::never())->method('saveObject');

		$this->assertSame(['success' => false, 'message' => 'QSP offline'], $this->service->send('motion', 'rec-1'));
	}//end testSendPassesThroughATransportRefusal()

	/**
	 * Collecting for an unknown subject type is refused.
	 *
	 * @return void
	 */
	public function testCollectRefusesAnUnknownSubjectType(): void {
		$this->objects->expects(self::never())->method('find');

		$this->assertSame(
			['status' => 'failed', 'message' => '[This record cannot be sent for signature.]'],
			$this->service->collect('agenda', 'rec-1')
		);
	}//end testCollectRefusesAnUnknownSubjectType()

	/**
	 * Collecting for a missing record is refused.
	 *
	 * @return void
	 */
	public function testCollectRefusesAMissingRecord(): void {
		$this->objects->method('find')->willReturn(null);

		$this->assertSame(['status' => 'failed', 'message' => '[The record was not found.]'], $this->service->collect('minutes', 'rec-1'));
	}//end testCollectRefusesAMissingRecord()

	/**
	 * An already signed record reports its stored copy without asking the transport.
	 *
	 * @return void
	 */
	public function testCollectReportsAnAlreadySignedRecord(): void {
		$this->objects->method('find')->willReturn($this->record(['signingStatus' => 'signed', 'signedCopy' => 'copy.pdf']));
		$this->signing->expects(self::never())->method('fetchSigningResult');

		$this->assertSame(
			['status' => 'signed', 'message' => '[Already signed.]', 'signedCopy' => 'copy.pdf'],
			$this->service->collect('minutes', 'rec-1')
		);
	}//end testCollectReportsAnAlreadySignedRecord()

	/**
	 * A record that is not out for signature, or has no request id, is refused.
	 *
	 * @return void
	 */
	public function testCollectRefusesARecordNotOut(): void {
		$this->objects->method('find')->willReturnOnConsecutiveCalls(
			$this->record(['signingStatus' => 'failed', 'signingRequestId' => 'req-1']),
			$this->record(['signingStatus' => 'sent'])
		);
		$this->signing->expects(self::never())->method('fetchSigningResult');
		$expected = ['status' => 'failed', 'message' => '[This record is not out for signature.]'];

		$this->assertSame($expected, $this->service->collect('minutes', 'rec-1'));
		$this->assertSame($expected, $this->service->collect('minutes', 'rec-1'));
	}//end testCollectRefusesARecordNotOut()

	/**
	 * The sweep logs a failing listing, skips rows without uuid, logs a failing collect and counts stored copies.
	 *
	 * @return void
	 */
	public function testCollectAllSentSurvivesFailures(): void {
		$this->objects->method('findAll')->willReturnCallback(
			static function (array $config): array {
				$schema = $config['filters']['schema'];
				if ($schema === 'minutes') {
					throw new \RuntimeException('index down');
				}

				if ($schema === 'meeting') {
					return ['results' => [['@self' => ['id' => 'm-boom']], 7, ['name' => 'no id']]];
				}

				return [['id' => 'd-ok']];
			}
		);
		$this->objects->method('find')->willReturnCallback(
			function (string $id): ?ObjectEntity {
				if ($id === 'm-boom') {
					throw new \RuntimeException('find failed');
				}

				return $this->record(
					['signingStatus' => 'sent', 'signingRequestId' => 'req-9', 'signers' => [['participant' => 'p-1', 'signedAt' => '2026-01-01'], 'p-2', 13]]
				);
			}
		);
		$this->signing->method('fetchSigningResult')->willReturn(['status' => 'signed', 'document' => '%PDF', 'fileName' => '', 'message' => 'ok']);
		$saved = [];
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ObjectEntity {
				$saved[] = $object;
				return $this->record($object);
			}
		);
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);

		$this->assertSame(1, $this->service->collectAllSent());

		$this->assertSame(
			[
				['Decidiq: could not list records out for signature', ['schema' => 'minutes', 'exception' => 'index down']],
				['Decidiq: collecting a signed copy failed', ['uuid' => 'm-boom', 'exception' => 'find failed']],
			],
			$warnings
		);
		$this->assertCount(1, $saved);
		$this->assertSame('motion-d-ok-signed.pdf', $saved[0]['signedCopy']);
		$signers = $saved[0]['signers'];
		$this->assertCount(2, $signers, 'A signer without participant is dropped');
		$this->assertSame(['participant' => 'p-1', 'signedAt' => '2026-01-01'], $signers[0]);
		$this->assertSame('p-2', $signers[1]['participant']);
		$this->assertSame($saved[0]['signedAt'], $signers[1]['signedAt']);
	}//end testCollectAllSentSurvivesFailures()

}//end class
