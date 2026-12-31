<?php

/**
 * Unit tests for the soft-failing writes of PublicationRepository.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\PublicationRepository;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Depublication dates and published stamps skip missing objects and never throw.
 */
#[CoversClass(\OCA\Decidiq\Service\PublicationRepository::class)]
class PublicationRepositoryTest extends TestCase {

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
	 * Repository under test.
	 *
	 * @var PublicationRepository
	 */
	private PublicationRepository $repository;

	/**
	 * Build the repository.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects    = $this->createMock(ObjectServiceInterface::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->repository = new PublicationRepository(logger: $this->logger, objectService: $this->objects);
	}//end setUp()

	/**
	 * A missing payload gets no depublication date and nothing is written.
	 *
	 * @return void
	 */
	public function testDepublicationDateSkipsMissingPayload(): void {
		$this->objects->expects(self::once())->method('find')->willReturn(null);
		$this->objects->expects(self::never())->method('saveObject');
		$this->logger->expects(self::never())->method('warning');

		$this->repository->setDepublicationDate(payloadId: 'p-1', timestamp: '2026-12-01T00:00:00Z');
	}//end testDepublicationDateSkipsMissingPayload()

	/**
	 * A failing write of the depublication date is logged, not thrown.
	 *
	 * @return void
	 */
	public function testDepublicationDateFailureIsLogged(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['title' => 'Besluit']);
		$this->objects->method('find')->willReturn($entity);
		$this->objects->expects(self::once())->method('saveObject')
			->with(['title' => 'Besluit', 'depublicationDate' => '2026-12-01T00:00:00Z'], self::anything())
			->willThrowException(new \RuntimeException('read-only'));
		$this->logger->expects(self::once())->method('warning')
			->with('Decidiq publication: failed to set depublicationDate on payload', ['exception' => 'read-only']);

		$this->repository->setDepublicationDate(payloadId: 'p-1', timestamp: '2026-12-01T00:00:00Z');
	}//end testDepublicationDateFailureIsLogged()

	/**
	 * A decision that is no longer there is not stamped.
	 *
	 * @return void
	 */
	public function testMarkPublishedSkipsMissingDecision(): void {
		$this->objects->expects(self::once())->method('find')->willReturn(null);
		$this->objects->expects(self::never())->method('saveObject');
		$this->logger->expects(self::never())->method('warning');

		$this->repository->markSourcePublished(sourceType: 'decision', sourceId: 'd-1', source: null, publishedAt: null);
	}//end testMarkPublishedSkipsMissingDecision()

	/**
	 * A failing stamp is logged, not thrown.
	 *
	 * @return void
	 */
	public function testMarkPublishedFailureIsLogged(): void {
		$this->objects->expects(self::never())->method('find');
		$this->objects->expects(self::once())->method('saveObject')
			->with(['title' => 'B', 'isPublished' => 'internal', 'publishedAt' => null], self::anything())
			->willThrowException(new \RuntimeException('locked'));
		$this->logger->expects(self::once())->method('warning')
			->with('Decidiq publication: failed to stamp source published state', ['exception' => 'locked']);

		$this->repository->markSourcePublished(sourceType: 'decision', sourceId: 'd-1', source: ['title' => 'B'], publishedAt: null);
	}//end testMarkPublishedFailureIsLogged()

}//end class
