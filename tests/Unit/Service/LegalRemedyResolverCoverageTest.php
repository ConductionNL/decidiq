<?php

/**
 * Unit tests for LegalRemedyResolver's refusals of unusable remedies and the
 * wording of terms in days and in a single week.
 *
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Service\LegalRemedyResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\LegalRemedyResolver::class)]
class LegalRemedyResolverCoverageTest extends TestCase {

	/**
	 * The refusals, by remedy, with their message.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function unusable(): array {
		return [
			'not an object' => ['bezwaar', 'Each declared remedy is an object with at least a kind.'],
			'unknown kind'  => [['kind' => 'klacht'], 'Unknown remedy "klacht"; expected one of bezwaar, beroep, administratief-beroep, geen.'],
			'no kind'       => [[], 'Unknown remedy ""; expected one of bezwaar, beroep, administratief-beroep, geen.'],
			'zero term'     => [['kind' => 'beroep', 'termDays' => 0, 'body' => 'het college'], 'The beroep remedy needs the term in days; a remedy with no term cannot be acted on in time.'],
			'no body'       => [['kind' => 'beroep', 'termDays' => 42, 'body' => '  '], 'The beroep remedy needs the body it is lodged with.'],
		];
	}//end unusable()

	/**
	 *
	 * @param mixed  $remedy  The declared remedy.
	 * @param string $message The refusal.
	 */
	#[DataProvider('unusable')]
	public function testAnUnusableRemedyIsRefused(mixed $remedy, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		(new LegalRemedyResolver())->assertPublishable(['legalRemedies' => [['kind' => 'geen'], $remedy]]);
	}//end testAnUnusableRemedyIsRefused()

	/**
	 * The composed clause per term.
	 *
	 * @return array<string, array{0: int, 1: string}>
	 */
	public static function terms(): array {
		return [
			'one week' => [7, 'Bent u het niet eens met dit besluit? Dan kunt u binnen een week bezwaar maken bij het college.'],
			'one day'  => [1, 'Bent u het niet eens met dit besluit? Dan kunt u binnen een dag bezwaar maken bij het college.'],
			'ten days' => [10, 'Bent u het niet eens met dit besluit? Dan kunt u binnen tien dagen bezwaar maken bij het college.'],
			'30 days'  => [30, 'Bent u het niet eens met dit besluit? Dan kunt u binnen 30 dagen bezwaar maken bij het college.'],
		];
	}//end terms()

	/**
	 *
	 * @param int    $days   The term in days.
	 * @param string $clause The composed clause.
	 */
	#[DataProvider('terms')]
	public function testTheTermIsWrittenOut(int $days, string $clause): void {
		$resolved = (new LegalRemedyResolver())->resolve(['legalRemedies' => [['kind' => 'bezwaar', 'termDays' => $days, 'body' => ' het college ']]]);

		$this->assertSame(['kind' => 'bezwaar', 'termDays' => $days, 'body' => 'het college', 'text' => $clause], $resolved);
	}//end testTheTermIsWrittenOut()
}//end class
