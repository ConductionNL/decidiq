<?php

/**
 * The governing body of a decision is not the appointment target.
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
 * @spec openspec/specs/decision-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for the bestuursorgaan and targetBody fields of a decision.
 *
 * @spec openspec/specs/decision-management/spec.md
 */
class DecisionGoverningBodyRegisterTest extends TestCase {

	/**
	 * Scenario: The bestuursorgaan is not the appointment target. governingBody
	 * carries no format, while targetBody is still a uuid reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 */
	public function testGoverningBodyIsFreeTextAndTargetBodyIsAUuid(): void {
		$props = MergedRegisterSchema::forSlug(slug: 'decision')['properties'];

		self::assertSame('string', $props['governingBody']['type']);
		self::assertArrayNotHasKey('format', $props['governingBody']);
		self::assertArrayNotHasKey('$ref', $props['governingBody']);
		self::assertSame('uuid', $props['targetBody']['format']);
		self::assertSame('governance-body', $props['targetBody']['$ref']);

	}//end testGoverningBodyIsFreeTextAndTargetBodyIsAUuid()

	/**
	 * A governing body name that is no uuid passes the schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 */
	public function testAGoverningBodyNameIsNotRefused(): void {
		$violations = MergedRegisterSchema::violations(slug: 'decision', payload: ['governingBody' => 'College van B&W']);

		self::assertNotContains('governingBody is not of type string', $violations);
		self::assertNotContains('undeclared property governingBody', $violations);

	}//end testAGoverningBodyNameIsNotRefused()

}//end class
