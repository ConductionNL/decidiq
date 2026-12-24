<?php

/**
 * Edge-case tests for ConfidentialityRatifier.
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

use OCA\Decidiq\Exception\ConfidentialityImposeRefusedException;
use OCA\Decidiq\Service\ConfidentialityImposer;
use OCA\Decidiq\Service\ConfidentialityRatifier;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A restriction whose payload cannot be read is not found.
 */
#[CoversClass(\OCA\Decidiq\Service\ConfidentialityRatifier::class)]
#[UsesClass(\OCA\Decidiq\Listener\EntityPayloadReader::class)]
#[UsesClass(\OCA\Decidiq\Exception\ConfidentialityImposeRefusedException::class)]
class ConfidentialityRatifierCoverageTest extends TestCase {

	/**
	 * A restriction entity that fails when its payload is read answers 404, and nothing is saved.
	 *
	 * @return void
	 */
	public function testAnUnreadablePayloadIsNotFound(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willThrowException(new RuntimeException('payload not readable'));
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($entity);
		$objects->expects(self::never())->method('saveObject');
		$imposer = $this->createMock(ConfidentialityImposer::class);
		$imposer->expects(self::never())->method('mayImpose');
		$ratifier = new ConfidentialityRatifier(objectService: $objects, imposer: $imposer, time: $this->createMock(ITimeFactory::class), logger: new NullLogger());

		try {
			$ratifier->ratify(userId: 'griffier', restrictionId: 'gh-1', params: ['ratificationDecision' => 'dec-1']);
			self::fail('An unreadable restriction must be refused.');
		} catch (ConfidentialityImposeRefusedException $e) {
			self::assertSame(['The restriction was not found.', 404], [$e->getMessage(), $e->getStatus()]);
		}
	}//end testAnUnreadablePayloadIsNotFound()
}//end class
