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

		$this->assertSame('Europe/Amsterdam', $resolver->resolve(template: [], body: ['name' => 'Raad'], settings: ['user' => 'Europe/Amsterdam']));
	}//end testABodyWithoutATimezoneUsesTheCreators()

	/**
	 * The body's timezone wins over the creator's.
	 *
	 * @return void
	 */
	public function testTheBodysTimezoneWinsOverTheCreators(): void {
		$resolver = new SeriesTimezoneResolver();

		$this->assertSame('America/Curacao', $resolver->resolve(template: [], body: ['timezone' => 'America/Curacao'], settings: ['user' => 'Europe/Amsterdam']));
	}//end testTheBodysTimezoneWinsOverTheCreators()

	/**
	 * A timezone already on the template is kept.
	 *
	 * @return void
	 */
	public function testTheTemplatesOwnTimezoneIsKept(): void {
		$resolver = new SeriesTimezoneResolver();

		$this->assertSame('Europe/London', $resolver->resolve(template: ['timezone' => 'Europe/London'], body: ['timezone' => 'America/Curacao'], settings: ['user' => 'Europe/Amsterdam']));
	}//end testTheTemplatesOwnTimezoneIsKept()

	/**
	 * An unknown name is skipped, not passed on.
	 *
	 * @return void
	 */
	public function testAnUnknownTimezoneIsSkipped(): void {
		$resolver = new SeriesTimezoneResolver();

		$this->assertSame('Europe/Amsterdam', $resolver->resolve(template: [], body: ['timezone' => 'Mars/Olympus'], settings: ['user' => 'Europe/Amsterdam']));
	}//end testAnUnknownTimezoneIsSkipped()

	/**
	 * With nothing from the series, the body or the creator, the instance default is used.
	 *
	 * @return void
	 */
	public function testTheInstanceDefaultComesAfterTheCreator(): void {
		$resolver = new SeriesTimezoneResolver();

		$this->assertSame('Europe/Brussels', $resolver->resolve(template: [], body: [], settings: ['user' => '', 'instance' => 'Europe/Brussels']));
		$this->assertSame('Europe/Amsterdam', $resolver->resolve(template: [], body: [], settings: ['user' => 'Europe/Amsterdam', 'instance' => 'Europe/Brussels']));
	}//end testTheInstanceDefaultComesAfterTheCreator()

	/**
	 * With nothing usable, and an instance default of UTC, the answer is Europe/Amsterdam.
	 *
	 * @return void
	 */
	public function testNothingUsableAnswersEuropeAmsterdam(): void {
		$resolver = new SeriesTimezoneResolver();

		$this->assertSame('Europe/Amsterdam', $resolver->resolve(template: ['timezone' => null], body: [], settings: ['user' => '']));
		$this->assertSame('Europe/Amsterdam', $resolver->resolve(template: [], body: [], settings: ['user' => '', 'instance' => 'UTC']));
		$this->assertSame('Europe/Amsterdam', $resolver->resolve(template: [], body: [], settings: ['user' => '', 'instance' => 'Mars/Olympus']));
	}//end testNothingUsableAnswersEuropeAmsterdam()
}//end class
