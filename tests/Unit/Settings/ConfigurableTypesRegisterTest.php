<?php

/**
 * Meeting types and positions as the register ships them: data per body, no new enum or schema.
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
 * @spec openspec/specs/configurable-types-domain-model/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Service\SettingsService;
use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for the configurable-types domain model.
 *
 * @spec openspec/specs/configurable-types-domain-model/spec.md
 */
class ConfigurableTypesRegisterTest extends TestCase {

	/**
	 * Scenario: A gremium defines a meeting kind that no enum contains. A meeting
	 * type is its own schema, a meeting references it by uuid, and the old enum is untouched.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configurable-types-domain-model/spec.md
	 */
	public function testAMeetingReferencesAMeetingTypeInsteadOfAnEnumValue(): void {
		$meeting = MergedRegisterSchema::forSlug(slug: 'meeting');
		$type    = MergedRegisterSchema::forSlug(slug: 'meeting-type');

		self::assertNotEmpty($type);
		self::assertArrayNotHasKey('enum', $type['properties']['name']);
		self::assertSame('meeting-type', $meeting['properties']['type']['$ref']);
		self::assertSame('uuid', $meeting['properties']['type']['format']);
		self::assertNotContains('pub quiz night', $meeting['properties']['meetingType']['enum']);

		$payload = ['name' => 'Pub quiz night', 'governanceBody' => '0b1c2d3e-0000-4000-8000-000000000002'];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'meeting-type', payload: $payload));

	}//end testAMeetingReferencesAMeetingTypeInsteadOfAnEnumValue()

	/**
	 * Scenario: A meeting type belongs to exactly one body. The body is required
	 * and is a single reference, which is what scopes the picker.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configurable-types-domain-model/spec.md
	 */
	public function testAMeetingTypeBelongsToExactlyOneBody(): void {
		$type = MergedRegisterSchema::forSlug(slug: 'meeting-type');

		self::assertContains('governanceBody', $type['required']);
		self::assertSame('string', $type['properties']['governanceBody']['type']);
		self::assertSame('governance-body', $type['properties']['governanceBody']['$ref']);
		self::assertContains('missing required property governanceBody', MergedRegisterSchema::violations(slug: 'meeting-type', payload: ['name' => 'x']));

	}//end testAMeetingTypeBelongsToExactlyOneBody()

	/**
	 * Scenario: A board declares that it has a president. A position type is
	 * declared on one body, with a seat count that defaults to one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configurable-types-domain-model/spec.md
	 */
	public function testAPositionExistsOnOneBodyWithOneSeat(): void {
		$position = MergedRegisterSchema::forSlug(slug: 'position-type');

		self::assertSame(['name', 'governanceBody'], $position['required']);
		self::assertSame('governance-body', $position['properties']['governanceBody']['$ref']);
		self::assertSame(1, $position['properties']['seats']['default']);
		self::assertContains('executive-board', MergedRegisterSchema::forSlug(slug: 'governance-body')['properties']['bodyType']['enum']);

	}//end testAPositionExistsOnOneBodyWithOneSeat()

	/**
	 * Scenario: Council member until A, faction leader until B. The membership
	 * and the position hold each carry their own end date.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configurable-types-domain-model/spec.md
	 */
	public function testMembershipAndPositionHoldHaveSeparateEndDates(): void {
		$membership = MergedRegisterSchema::forSlug(slug: 'membership');
		$hold       = MergedRegisterSchema::forSlug(slug: 'position-hold');

		self::assertArrayHasKey('endDate', $membership['properties']);
		self::assertArrayHasKey('endDate', $hold['properties']);
		self::assertTrue($hold['properties']['endDate']['nullable']);
		self::assertSame(['membership', 'position', 'holdType', 'startDate'], $hold['required']);

	}//end testMembershipAndPositionHoldHaveSeparateEndDates()

	/**
	 * Scenario: A faction leader needs no new schema. A faction is a body type and
	 * the leader is a position hold; no faction or faction membership schema ships.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configurable-types-domain-model/spec.md
	 */
	public function testAFactionLeaderIsAPositionHoldNotANewSchema(): void {
		$slugs = [];
		foreach ((SettingsService::shippedRegisterDescriptor()['components']['schemas'] ?? []) as $schema) {
			$slugs[] = ($schema['slug'] ?? '');
		}

		self::assertContains('faction', MergedRegisterSchema::forSlug(slug: 'governance-body')['properties']['bodyType']['enum']);
		self::assertContains('position-hold', $slugs);
		foreach (['fractie', 'fractie-lidmaatschap', 'faction', 'faction-membership'] as $retired) {
			self::assertNotContains($retired, $slugs);
		}

	}//end testAFactionLeaderIsAPositionHoldNotANewSchema()

}//end class
