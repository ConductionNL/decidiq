<?php

/**
 * Unit tests for SavedObjectNormaliser: a saved OpenRegister object comes
 * back as an array, whatever saveObject() returned.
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
 * @spec openspec/specs/voting-system/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\SavedObjectNormaliser;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;

final class SavedObjectNormaliserTest extends TestCase {

	/**
	 * A saved ObjectEntity comes back as its serialised array, not as the fallback.
	 *
	 * @return void
	 */
	public function testAnObjectEntityIsSerialised(): void {
		$entity = $this->createStub(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'o-1', 'title' => 'Motion 4']);

		$result = (new SavedObjectNormaliser())->toArray($entity, ['id' => 'fallback']);

		$this->assertSame(['id' => 'o-1', 'title' => 'Motion 4'], $result);
	}//end testAnObjectEntityIsSerialised()

	/**
	 * A saved array is returned as it is.
	 *
	 * @return void
	 */
	public function testAnArrayIsReturnedAsItIs(): void {
		$result = (new SavedObjectNormaliser())->toArray(['id' => 'o-2'], ['id' => 'fallback']);

		$this->assertSame(['id' => 'o-2'], $result);
	}//end testAnArrayIsReturnedAsItIs()

	/**
	 * Anything else gives the original payload back.
	 *
	 * @return void
	 */
	public function testAnythingElseGivesTheFallback(): void {
		$normaliser = new SavedObjectNormaliser();
		$fallback   = ['id' => 'fallback', 'title' => 'Original'];

		$this->assertSame($fallback, $normaliser->toArray(null, $fallback));
		$this->assertSame($fallback, $normaliser->toArray('saved', $fallback));
		$this->assertSame($fallback, $normaliser->toArray(new \stdClass(), $fallback));
	}//end testAnythingElseGivesTheFallback()
}//end class
