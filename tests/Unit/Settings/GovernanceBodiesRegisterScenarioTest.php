<?php

/**
 * The governance body register: contact details, memberships, the universal
 * body for a corporate board, and a faction that names its parent body.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register tests for the governance-bodies scenarios the register answers.
 */
class GovernanceBodiesRegisterScenarioTest extends TestCase {

	/**
	 * A contact detail has a type and a value, and can name a person or a
	 * governance body, so a person holds several and a body holds an address.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-bodies/spec.md
	 */
	public function testAContactDetailBelongsToAPersonOrABody(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'contact-detail');

		self::assertSame(expected: ['type', 'value'], actual: $schema['required']);
		self::assertSame(expected: ['email', 'phone', 'fax', 'cell', 'address', 'url'], actual: $schema['properties']['type']['enum']);
		self::assertSame(expected: 'Person', actual: $schema['properties']['person']['$ref']);
		self::assertSame(expected: 'governance-body', actual: $schema['properties']['governanceBody']['$ref']);

	}//end testAContactDetailBelongsToAPersonOrABody()

	/**
	 * A corporate board is the universal governance body: the register has no
	 * Board or BoardMember schema, the body type holds the supervisory board,
	 * and the corporate profile seeds one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-bodies/spec.md
	 */
	public function testACorporateBoardIsAGovernanceBody(): void {
		self::assertSame(expected: [], actual: MergedRegisterSchema::forSlug(slug: 'board'));
		self::assertSame(expected: [], actual: MergedRegisterSchema::forSlug(slug: 'board-member'));

		$bodyTypes = MergedRegisterSchema::forSlug(slug: 'governance-body')['properties']['bodyType']['enum'];
		self::assertContains(needle: 'supervisory-board', haystack: $bodyTypes);

		$seeds = $this->seeds(profile: 'corporate');
		self::assertArrayHasKey(key: 'raad-van-commissarissen-acme-bv', array: $seeds);
		self::assertSame(expected: 'supervisory-board', actual: $seeds['raad-van-commissarissen-acme-bv']['bodyType']);

	}//end testACorporateBoardIsAGovernanceBody()

	/**
	 * A faction is a governance body of its own type that points at its
	 * parent body.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-bodies/spec.md
	 */
	public function testAFactionNamesItsParentBody(): void {
		$properties = MergedRegisterSchema::forSlug(slug: 'governance-body')['properties'];

		self::assertContains(needle: 'faction', haystack: $properties['bodyType']['enum']);
		self::assertSame(expected: 'governance-body', actual: $properties['parentBody']['$ref']);
		self::assertTrue(condition: $properties['parentBody']['nullable']);

	}//end testAFactionNamesItsParentBody()

	/**
	 * The seeds of a profile for one schema, by slug.
	 *
	 * @param string $profile The profile file name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function seeds(string $profile): array {
		$doc     = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/profiles/' . $profile . '.json'), true);
		$objects = [];
		foreach (($doc['x-openregister']['seedData']['objects']['governance-body'] ?? []) as $object) {
			$objects[$object['slug']] = $object;
		}

		return $objects;

	}//end seeds()
}//end class
