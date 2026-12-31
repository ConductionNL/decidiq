<?php

/**
 * Unit tests for PaperStampRefusedException: the refusal carries its HTTP status.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Exception;

use OCA\Decidiq\Exception\PaperStampRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A refusal is a 503 unless it names another status.
 */
#[CoversClass(\OCA\Decidiq\Exception\PaperStampRefusedException::class)]
class PaperStampRefusedExceptionTest extends TestCase {

	/**
	 * The status defaults to 503 and can be named.
	 *
	 * @return void
	 */
	public function testTheRefusalCarriesItsStatus(): void {
		$default = new PaperStampRefusedException(message: PaperStampRefusedException::NO_SERVICE);
		$named   = new PaperStampRefusedException(message: PaperStampRefusedException::UNSTAMPABLE, status: 422);

		self::assertSame(expected: 503, actual: $default->getStatus());
		self::assertSame(expected: PaperStampRefusedException::NO_SERVICE, actual: $default->getMessage());
		self::assertSame(expected: 422, actual: $named->getStatus());
	}//end testTheRefusalCarriesItsStatus()
}//end class
