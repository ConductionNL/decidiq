<?php

/**
 * Unit tests for CaseExchangeRecords: a record that does not exist.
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

use OCA\Decidiq\Exception\CaseSystemException;
use OCA\Decidiq\Service\CaseExchangeRecords;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CaseExchangeRecords.
 */
#[CoversClass(\OCA\Decidiq\Service\CaseExchangeRecords::class)]
#[UsesClass(\OCA\Decidiq\Exception\CaseSystemException::class)]
class CaseExchangeRecordsTest extends TestCase {

	/**
	 * An unknown record answers 404.
	 *
	 * @return void
	 */
	public function testAnUnknownRecordIsNotFound(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->willReturn(null);
		$records = new CaseExchangeRecords(objectService: $objects, timeFactory: $this->createMock(ITimeFactory::class));

		try {
			$records->find(recordId: 'rec-404');
			$this->fail('An unknown record was found');
		} catch (CaseSystemException $e) {
			$this->assertSame('Exchange record not found', $e->getMessage());
			$this->assertSame(404, $e->getStatus());
		}
	}//end testAnUnknownRecordIsNotFound()

}//end class
