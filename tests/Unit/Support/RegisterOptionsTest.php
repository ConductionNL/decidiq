<?php

/**
 * Unit tests for RegisterOptions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Support;

use OCA\Decidiq\Support\RegisterOptions;
use PHPUnit\Framework\TestCase;

/**
 * The options point at the decidiq register and the schema the caller names.
 */
class RegisterOptionsTest extends TestCase {

	/**
	 * Save options carry the schema, the register and the id.
	 *
	 * @return void
	 */
	public function testSavePointsAtTheSchemaAndId(): void {
		$options = (new RegisterOptions())->save(schema: 'decision', uuid: 'd-1');

		$this->assertSame(expected: 'decidiq', actual: $options->target->register);
		$this->assertSame(expected: 'decision', actual: $options->target->schema);
		$this->assertSame(expected: 'd-1', actual: $options->uuid);
	}//end testSavePointsAtTheSchemaAndId()

	/**
	 * Save options for a new object carry no id.
	 *
	 * @return void
	 */
	public function testSaveWithoutIdLeavesItNull(): void {
		$this->assertNull(actual: (new RegisterOptions())->save(schema: 'goal')->uuid);
	}//end testSaveWithoutIdLeavesItNull()

	/**
	 * Find options carry the schema and the register.
	 *
	 * @return void
	 */
	public function testFindPointsAtTheSchema(): void {
		$options = (new RegisterOptions())->find(schema: 'goal');

		$this->assertSame(expected: 'decidiq', actual: $options->register);
		$this->assertSame(expected: 'goal', actual: $options->schema);
	}//end testFindPointsAtTheSchema()

	/**
	 * A patch carries the id, the fields and the schema.
	 *
	 * @return void
	 */
	public function testPatchPointsAtTheSchemaAndObject(): void {
		$patch = (new RegisterOptions())->patch(schema: 'agenda-item', objectId: 'a-1', data: ['status' => 'done']);

		$this->assertSame(expected: 'a-1', actual: $patch->objectId);
		$this->assertSame(expected: ['status' => 'done'], actual: $patch->data);
		$this->assertSame(expected: 'agenda-item', actual: $patch->target->schema);
	}//end testPatchPointsAtTheSchemaAndObject()
}//end class
