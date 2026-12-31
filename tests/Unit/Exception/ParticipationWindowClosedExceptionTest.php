<?php

/**
 * Unit tests for ParticipationWindowClosedException: its place in the exception hierarchy and what it carries.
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
 *
 * @spec openspec/specs/p3-citizen-participation/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Exception;

use InvalidArgumentException;
use OCA\Decidiq\Exception\ParticipationWindowClosedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Tests for ParticipationWindowClosedException.
 */
#[CoversClass(\OCA\Decidiq\Exception\ParticipationWindowClosedException::class)]
class ParticipationWindowClosedExceptionTest extends TestCase {

	/**
	 * It is a RuntimeException and not an InvalidArgumentException, so the anonymous reaction endpoint,
	 * which answers a validation refusal specifically, keeps a closed window as coarse as a missing one.
	 *
	 * @return void
	 */
	public function testItIsARuntimeExceptionAndNotAValidationRefusal(): void {
		$closed = new ParticipationWindowClosedException(message: 'The consultation is closed.');

		$this->assertInstanceOf(expected: RuntimeException::class, actual: $closed);
		$this->assertNotInstanceOf(expected: InvalidArgumentException::class, actual: $closed);
	}//end testItIsARuntimeExceptionAndNotAValidationRefusal()

	/**
	 * The message, code and previous exception are kept as given.
	 *
	 * @return void
	 */
	public function testItKeepsTheMessageCodeAndPreviousException(): void {
		$previous = new RuntimeException('the round ended');
		$closed   = new ParticipationWindowClosedException(message: 'The budget round no longer takes proposals.', code: 7, previous: $previous);

		$this->assertSame(expected: 'The budget round no longer takes proposals.', actual: $closed->getMessage());
		$this->assertSame(expected: 7, actual: $closed->getCode());
		$this->assertSame(expected: $previous, actual: $closed->getPrevious());
	}//end testItKeepsTheMessageCodeAndPreviousException()

	/**
	 * A caller that catches \Throwable after \InvalidArgumentException still gets it, as the anonymous endpoint does.
	 *
	 * @return void
	 */
	public function testItFallsThroughToTheCoarseCatch(): void {
		$caught = null;
		try {
			try {
				throw new ParticipationWindowClosedException(message: 'closed');
			} catch (InvalidArgumentException $validation) {
				$caught = 'validation';
			}
		} catch (Throwable $other) {
			$caught = 'coarse';
		}

		$this->assertSame(expected: 'coarse', actual: $caught);
	}//end testItFallsThroughToTheCoarseCatch()
}//end class
