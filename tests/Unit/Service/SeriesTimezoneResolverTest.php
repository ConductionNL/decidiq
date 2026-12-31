<?php

/**
 * Unit tests for SeriesTimezoneResolver.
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

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\SeriesTimezoneResolver;
use PHPUnit\Framework\TestCase;

/**
 * The series timezone comes from the template, then the body, then the creator.
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
 */
final class SeriesTimezoneResolverTest extends TestCase {

	/**
	 * A body without a timezone falls back to the creator's Nextcloud timezone.
	 *
	 * @return void
	 */
	public function testABodyWithoutATimezoneUsesTheCreators(): void {
		$resolver = new SeriesTimezoneResolver();

		$this->assertSame('Europe/Amsterdam', $resolver->resolve(template: [], body: ['name' => 'Raad'], userTimezone: 'Europe/Amsterdam'));
	}//end testABodyWithoutATimezoneUsesTheCreators()

	/**
	 * The body's timezone wins over the creator's.
	 *
	 * @return void
	 */
	public function testTheBodysTimezoneWinsOverTheCreators(): void {
		$resolver = new SeriesTimezoneResolver();

		$this->assertSame('America/Curacao', $resolver->resolve(template: [], body: ['timezone' => 'America/Curacao'], userTimezone: 'Europe/Amsterdam'));
	}//end testTheBodysTimezoneWinsOverTheCreators()

	/**
	 * A timezone already on the template is kept.
	 *
	 * @return void
	 */
	public function testTheTemplatesOwnTimezoneIsKept(): void {
		$resolver = new SeriesTimezoneResolver();

		$this->assertSame('Europe/London', $resolver->resolve(template: ['timezone' => 'Europe/London'], body: ['timezone' => 'America/Curacao'], userTimezone: 'Europe/Amsterdam'));
	}//end testTheTemplatesOwnTimezoneIsKept()

	/**
	 * An unknown name is skipped, not passed on.
	 *
	 * @return void
	 */
	public function testAnUnknownTimezoneIsSkipped(): void {
		$resolver = new SeriesTimezoneResolver();

		$this->assertSame('Europe/Amsterdam', $resolver->resolve(template: [], body: ['timezone' => 'Mars/Olympus'], userTimezone: 'Europe/Amsterdam'));
	}//end testAnUnknownTimezoneIsSkipped()

	/**
	 * With nothing usable the answer is empty, so the start's own offset stays.
	 *
	 * @return void
	 */
	public function testNothingUsableAnswersEmpty(): void {
		$resolver = new SeriesTimezoneResolver();

		$this->assertSame('', $resolver->resolve(template: ['timezone' => null], body: [], userTimezone: ''));
	}//end testNothingUsableAnswersEmpty()
}//end class
