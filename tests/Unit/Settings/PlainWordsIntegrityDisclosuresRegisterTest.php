<?php

/**
 * Integrity disclosures in plain words, as the merged register ships them.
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
 * @spec openspec/specs/integrity-disclosures-in-plain-words/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for the ancillary position rename.
 *
 * @spec openspec/specs/integrity-disclosures-in-plain-words/spec.md
 */
class PlainWordsIntegrityDisclosuresRegisterTest extends TestCase {

	/**
	 * Scenario: A company records a director's other board seat. It fits
	 * ancillary-position; the Dutch-named nevenfunctie schema is retired.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integrity-disclosures-in-plain-words/spec.md
	 */
	public function testADirectorsOtherBoardSeatIsAnAncillaryPosition(): void {
		$seat = [
			'person' => 'person-director',
			'governanceBody' => 'body-rvb',
			'organisation' => 'Other Company B.V.',
			'role' => 'Supervisory board member',
			'remunerated' => true,
			'startDate' => '2026-01-01',
			'declaredAt' => '2026-01-15T09:00:00Z',
			'lifecycle' => 'reported',
		];

		self::assertSame([], MergedRegisterSchema::violations(slug: 'ancillary-position', payload: $seat));
		self::assertFalse(MergedRegisterSchema::forSlug(slug: 'nevenfunctie')['x-openregister']['active']);
	}//end testADirectorsOtherBoardSeatIsAnAncillaryPosition()

	/**
	 * A seat missing a required property is refused, so the schema is a real check.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integrity-disclosures-in-plain-words/spec.md
	 */
	public function testASeatWithoutItsOrganisationIsRefused(): void {
		$violations = MergedRegisterSchema::violations(slug: 'ancillary-position', payload: ['person' => 'person-director']);

		self::assertContains('missing required property organisation', $violations);
	}//end testASeatWithoutItsOrganisationIsRefused()
}//end class
