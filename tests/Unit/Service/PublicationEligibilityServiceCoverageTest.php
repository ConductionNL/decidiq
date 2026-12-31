<?php

/**
 * Edge-case tests for PublicationEligibilityService.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Service\PublicationEligibilityService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Empty file names, unknown source types and a failing object lookup.
 */
#[CoversClass(\OCA\Decidiq\Service\PublicationEligibilityService::class)]
#[UsesClass(\OCA\Decidiq\Service\ConfidentialityRestrictions::class)]
#[UsesClass(\OCA\Decidiq\Service\ThemeTimelineBuilder::class)]
#[UsesClass(\OCA\Decidiq\Service\Records\SecurityClassification::class)]
class PublicationEligibilityServiceCoverageTest extends TestCase {

	/**
	 * An empty or whitespace-only file name is not on the deny-list.
	 *
	 * @return void
	 */
	public function testAnEmptyFileNameIsNotDenied(): void {
		$service = new PublicationEligibilityService(
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->createMock(ObjectServiceInterface::class),
		);

		self::assertFalse($service->isFileDenied(fileName: ''));
		self::assertFalse($service->isFileDenied(fileName: '   '));
	}//end testAnEmptyFileNameIsNotDenied()

	/**
	 * A source type that is not one of the known kinds is refused after it loads.
	 *
	 * @return void
	 */
	public function testAnUnknownSourceTypeIsRefused(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('obj-1');
		$entity->setObject(['title' => 'Iets']);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::once())->method('find')->willReturn($entity);
		$service = new PublicationEligibilityService(logger: $this->createMock(LoggerInterface::class), objectService: $objects);

		$this->expectException(AccessDeniedException::class);
		$this->expectExceptionMessage('Unknown publication source type: poster');
		$service->assertEligible(sourceType: 'poster', sourceId: 'obj-1');
	}//end testAnUnknownSourceTypeIsRefused()

	/**
	 * A lookup that throws is logged and reported as an item that could not be loaded.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLoggedAndReportedAsMissing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('database gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')
			->with('Decidiq publication: failed to load source object', ['exception' => 'database gone']);
		$service = new PublicationEligibilityService(logger: $logger, objectService: $objects);

		$this->expectException(MissingObjectException::class);
		$this->expectExceptionMessage('The item could not be loaded.');
		$service->assertEligible(sourceType: 'decision', sourceId: 'dec-1');
	}//end testAFailingLookupIsLoggedAndReportedAsMissing()
}//end class
