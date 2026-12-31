<?php

/**
 * Edge-case tests for DecisionTypeRegistry.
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

use InvalidArgumentException;
use OCA\Decidiq\Service\DecisionTypeRegistry;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A submitted type that is not text is refused before anything is stored.
 */
#[CoversClass(\OCA\Decidiq\Service\DecisionTypeRegistry::class)]
class DecisionTypeRegistryCoverageTest extends TestCase {

	/**
	 * A non-text entry is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testANonTextTypeIsRefused(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects(self::never())->method('setValueString');
		$config->expects(self::never())->method('setValueArray');
		$registry = new DecisionTypeRegistry(appConfig: $config);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Every decision type must be text.');
		$registry->setTypes(types: ['motion', 42]);
	}//end testANonTextTypeIsRefused()

	/**
	 * A list of text slugs is stored, trimmed and without blanks.
	 *
	 * @return void
	 */
	public function testTextTypesAreStored(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects(self::once())->method('setValueArray')->with('decidiq', self::anything(), ['motion', 'amendment']);
		$registry = new DecisionTypeRegistry(appConfig: $config);

		self::assertSame(['motion', 'amendment'], $registry->setTypes(types: [' motion ', '', 'amendment']));
	}//end testTextTypesAreStored()
}//end class
