<?php

/**
 * The action-item schema is a read-only projection over the CalDAV VTODOs,
 * read from the merged register.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/action-item-board-via-deck-leaf/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Scenarios of action-item-board-via-deck-leaf, proven against the register.
 */
class ActionItemProjectionRegisterTest extends TestCase {

	/**
	 * The object source the action-item schema declares.
	 *
	 * @return array<string, mixed>
	 */
	private static function objectSource(): array {
		$schema = MergedRegisterSchema::forSlug(slug: 'action-item');
		self::assertNotSame([], $schema, 'the register ships an action-item schema');
		self::assertArrayHasKey('x-openregister-object-source', $schema);

		return $schema['x-openregister-object-source'];
	}//end objectSource()

	/**
	 * Scenario "Projection rejects writes": the projection is declared read-only.
	 *
	 * @return void
	 */
	public function testTheProjectionIsDeclaredReadOnly(): void {
		self::assertTrue(self::objectSource()['readOnly']);
	}//end testTheProjectionIsDeclaredReadOnly()

	/**
	 * Scenario "Projection binds to the OR capability": a declarative binding to
	 * the CalDAV VTODO source, with no local copy of the items in the schema.
	 *
	 * @return void
	 */
	public function testTheProjectionIsBoundToTheVtodoSource(): void {
		self::assertSame('caldav-vtodo', self::objectSource()['provider']);

		$schema = MergedRegisterSchema::forSlug(slug: 'action-item');
		self::assertSame(['provider', 'readOnly'], array_keys(self::objectSource()));
		self::assertArrayNotHasKey('x-openregister-lifecycle', $schema);
	}//end testTheProjectionIsBoundToTheVtodoSource()

}//end class
