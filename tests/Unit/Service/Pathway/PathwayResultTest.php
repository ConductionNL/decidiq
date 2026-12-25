<?php

/**
 * Unit tests for PathwayResult: the outcome of a pathway step.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\Pathway
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Pathway;

use OCA\Decidiq\Service\Pathway\PathwayResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PathwayResult.
 *
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 */
#[CoversClass(\OCA\Decidiq\Service\Pathway\PathwayResult::class)]
class PathwayResultTest extends TestCase {

	/**
	 * Done carries its details and answers 200.
	 *
	 * @return void
	 */
	public function testDone(): void {
		$result = PathwayResult::done('Linked.', ['userId' => 'alice']);

		$this->assertSame(PathwayResult::DONE, $result->outcome);
		$this->assertTrue($result->isDone());
		$this->assertSame(200, $result->httpStatus());
		$this->assertSame(['outcome' => 'done', 'message' => 'Linked.', 'userId' => 'alice'], $result->toArray());
	}//end testDone()

	/**
	 * Refused answers 422 and is not done.
	 *
	 * @return void
	 */
	public function testRefused(): void {
		$result = PathwayResult::refused('No.');

		$this->assertSame(PathwayResult::REFUSED, $result->outcome);
		$this->assertFalse($result->isDone());
		$this->assertSame(422, $result->httpStatus());
		$this->assertSame(['outcome' => 'refused', 'message' => 'No.'], $result->toArray());
	}//end testRefused()

	/**
	 * Failed answers 502.
	 *
	 * @return void
	 */
	public function testFailed(): void {
		$result = PathwayResult::failed('Write failed.');

		$this->assertSame(PathwayResult::FAILED, $result->outcome);
		$this->assertSame('Write failed.', $result->message);
		$this->assertSame([], $result->details);
		$this->assertSame(502, $result->httpStatus());
	}//end testFailed()

	/**
	 * Not found answers 404.
	 *
	 * @return void
	 */
	public function testNotFound(): void {
		$result = PathwayResult::notFound('No such member.');

		$this->assertSame(PathwayResult::NOT_FOUND, $result->outcome);
		$this->assertFalse($result->isDone());
		$this->assertSame(404, $result->httpStatus());
	}//end testNotFound()

}//end class
