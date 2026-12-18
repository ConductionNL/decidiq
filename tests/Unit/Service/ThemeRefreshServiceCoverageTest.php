<?php

/**
 * Unit tests for ThemeRefreshService's edges: a register that cannot be
 * read, and a published version whose payload is missing or malformed.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Kernel\Contracts\PublicationServiceInterface;
use OCA\Decidiq\Service\ThemeRefreshService;
use OCA\Decidiq\Service\ThemeTimelineBuilder;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Without a comparable published timeline the theme is republished; an
 * unreadable register refreshes nothing.
 *
 * @covers \OCA\Decidiq\Service\ThemeRefreshService
 */
class ThemeRefreshServiceCoverageTest extends TestCase {

	/**
	 * A register that cannot be read is logged and refreshes nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterRefreshesNothing(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$publications = $this->createMock(originalClassName: PublicationServiceInterface::class);
		$publications->expects($this->never())->method('rectify');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Decidiq theme refresh: governance-theme could not be read', ['exception' => 'db down']);

		$service = new ThemeRefreshService($objects, $this->createMock(originalClassName: ThemeTimelineBuilder::class), $publications, $logger);

		self::assertSame(expected: ['republished' => [], 'unchanged' => [], 'failed' => []], actual: $service->refresh());
	}//end testAnUnreadableRegisterRefreshesNothing()

	/**
	 * A record without a payload, or a payload whose timeline is not a list,
	 * is republished.
	 *
	 * @return void
	 */
	public function testAMissingOrMalformedPayloadIsRepublished(): void {
		$schema  = '';
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('setSchema')->willReturnCallback(
			static function (string $slug) use (&$schema, &$objects): ObjectServiceInterface {
				$schema = $slug;
				return $objects;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$schema): array {
				if ($schema === 'governance-theme') {
					return [['id' => 'theme-a', 'isPublic' => true], ['id' => 'theme-b', 'isPublic' => true]];
				}

				return match ($config['filters']['sourceObject']) {
					'theme-a' => [['id' => 'rec-a', 'payloadVersion' => 1]],
					default => [['id' => 'rec-b', 'payloadVersion' => 1, 'payloadObject' => 'payload-b']],
				};
			}
		);
		$payload = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$payload->method('jsonSerialize')->willReturn(['timeline' => 'not a list']);
		$objects->expects($this->once())->method('find')->with('payload-b')->willReturn($payload);

		$timeline = $this->createMock(originalClassName: ThemeTimelineBuilder::class);
		$timeline->method('publishedEntries')->willReturn([]);
		$rectified    = [];
		$publications = $this->createMock(originalClassName: PublicationServiceInterface::class);
		$publications->method('rectify')->willReturnCallback(
			static function (string $recordId) use (&$rectified): array {
				$rectified[] = $recordId;
				return [];
			}
		);

		$service = new ThemeRefreshService($objects, $timeline, $publications, $this->createMock(originalClassName: LoggerInterface::class));

		self::assertSame(expected: ['republished' => ['theme-a', 'theme-b'], 'unchanged' => [], 'failed' => []], actual: $service->refresh());
		self::assertSame(expected: ['rec-a', 'rec-b'], actual: $rectified);
	}//end testAMissingOrMalformedPayloadIsRepublished()
}//end class
