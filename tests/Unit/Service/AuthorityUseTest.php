<?php

/**
 * Unit tests for AuthorityUse: the value object keeps what it is given and
 * defaults the optional parts to "no amount, no app, now".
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
 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use Error;
use OCA\Decidiq\Service\AuthorityUse;
use PHPUnit\Framework\TestCase;

final class AuthorityUseTest extends TestCase {

	/**
	 * With only the required parts the amount and moment are null and the app is empty.
	 *
	 * @return void
	 */
	public function testOptionalPartsDefaultToNothing(): void {
		$use = new AuthorityUse(actor: 'alice', act: 'approve-invoice', subject: 'obj-1');

		$this->assertSame('alice', $use->actor);
		$this->assertSame('approve-invoice', $use->act);
		$this->assertSame('obj-1', $use->subject);
		$this->assertNull($use->amount);
		$this->assertSame('', $use->subjectApp);
		$this->assertNull($use->moment);
	}//end testOptionalPartsDefaultToNothing()

	/**
	 * Every part given is kept as given, including a zero amount.
	 *
	 * @return void
	 */
	public function testGivenPartsAreKept(): void {
		$moment = new DateTimeImmutable('2026-12-30T10:00:00+00:00');
		$use    = new AuthorityUse('bob', 'sign-contract', 'obj-2', 0.0, 'shillinq', $moment);

		$this->assertSame(0.0, $use->amount);
		$this->assertSame('shillinq', $use->subjectApp);
		$this->assertSame($moment, $use->moment);
	}//end testGivenPartsAreKept()

	/**
	 * The object is read-only: a use that was recorded cannot be rewritten afterwards.
	 *
	 * @return void
	 */
	public function testAUseCannotBeChangedAfterwards(): void {
		$use = new AuthorityUse(actor: 'alice', act: 'approve-invoice', subject: 'obj-1');

		$this->expectException(Error::class);
		$use->amount = 5000.0;
	}//end testAUseCannotBeChangedAfterwards()
}//end class
