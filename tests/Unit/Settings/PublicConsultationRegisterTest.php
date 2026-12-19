<?php

/**
 * The shipped public-consultation schema: the public read rule and the tender link-back.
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
 * @spec openspec/specs/p3-citizen-participation/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for p3-citizen-participation (public consultation browsing, tender scope).
 *
 * @spec openspec/specs/p3-citizen-participation/spec.md
 */
class PublicConsultationRegisterTest extends TestCase {

	/**
	 * Scenario: Active consultations listed. The public group reads a consultation
	 * only once its publicationDate has passed, with the fields the list shows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md
	 */
	public function testActiveConsultationsListed(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'public-consultation');
		self::assertNotSame([], $schema);

		$public = array_values(
			array_filter(
				($schema['authorization']['read'] ?? []),
				static fn ($rule): bool => is_array($rule) === true && ($rule['group'] ?? null) === 'public'
			)
		);
		self::assertCount(1, $public, 'exactly one public read rule');
		self::assertSame(['publicationDate' => ['$lte' => '$now']], $public[0]['match']);

		// The public may only read; writing stays with signed-in users and administrators.
		foreach (['create', 'update', 'delete'] as $action) {
			self::assertNotContains('public', ($schema['authorization'][$action] ?? []), $action);
			foreach (($schema['authorization'][$action] ?? []) as $rule) {
				self::assertFalse(is_array($rule) === true && ($rule['group'] ?? null) === 'public', $action);
			}
		}

		$properties = ($schema['properties'] ?? []);
		foreach (['title', 'description', 'submissionDeadline', 'status', 'submissionCount', 'publicationDate'] as $field) {
			self::assertArrayHasKey($field, $properties, $field);
		}

	}//end testActiveConsultationsListed()

	/**
	 * Scenario: Authoring and bidding are out of scope. A tender carries a link back
	 * to the procest process that authored it, and no authoring or bid fields of its own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md
	 */
	public function testAuthoringAndBiddingAreOutOfScope(): void {
		$properties = (MergedRegisterSchema::forSlug(slug: 'public-consultation')['properties'] ?? []);

		self::assertSame('string', ($properties['procestProcessRef']['type'] ?? null));
		self::assertArrayHasKey('awardedTo', $properties);
		self::assertContains('tender', ($properties['consultationType']['enum'] ?? []));

		$authoringOrBidding = preg_grep('/^(tenderDocument|bid|bids|bidder|offer|submissionFile)/i', array_keys($properties));
		self::assertSame([], array_values($authoringOrBidding));

	}//end testAuthoringAndBiddingAreOutOfScope()

}//end class
