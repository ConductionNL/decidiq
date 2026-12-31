<?php

/**
 * Unit tests for AnnotationRefusedException: the English source and its parameters.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Exception;

use OCA\Decidiq\Exception\AnnotationRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AnnotationRefusedException.
 */
#[CoversClass(\OCA\Decidiq\Exception\AnnotationRefusedException::class)]
class AnnotationRefusedExceptionTest extends TestCase {

	/**
	 * The message is filled in; the source and parameters are kept for translation.
	 *
	 * @return void
	 */
	public function testKeepsSourceAndParams(): void {
		$e = new AnnotationRefusedException('Annotation %s is closed.', ['a-1']);

		$this->assertSame('Annotation a-1 is closed.', $e->getMessage());
		$this->assertSame('Annotation %s is closed.', $e->getSource());
		$this->assertSame(['a-1'], $e->getParams());
	}//end testKeepsSourceAndParams()

	/**
	 * Without arguments the exception is empty.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$e = new AnnotationRefusedException();

		$this->assertSame('', $e->getMessage());
		$this->assertSame('', $e->getSource());
		$this->assertSame([], $e->getParams());
	}//end testDefaults()

}//end class
