<?php

/**
 * The shipped participatory-budget schema: results stay unread until published.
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
 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-budget-results-visualization
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for p3-citizen-participation (budget results visualization).
 *
 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-budget-results-visualization
 */
class ParticipatoryBudgetResultsRegisterTest extends TestCase {

	/**
	 * Scenario: Results withheld before publication. The public group reads a
	 * round only once its publicationDate has passed, and nothing in the schema
	 * gives a round that date or a result summary before staff publish it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-budget-results-visualization
	 */
	public function testResultsWithheldBeforePublication(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'participatory-budget');
		self::assertNotSame([], $schema);

		$public = array_values(
			array_filter(
				($schema['authorization']['read'] ?? []),
				static fn ($rule): bool => is_array($rule) === true && ($rule['group'] ?? null) === 'public'
			)
		);
		self::assertCount(1, $public, 'exactly one public read rule');
		self::assertSame(['publicationDate' => ['$lte' => '$now']], $public[0]['match']);
		self::assertNotContains('public', ($schema['authorization']['read'] ?? []), 'no unconditional public read');

		$properties = ($schema['properties'] ?? []);
		foreach (['publicationDate', 'resultsSummary'] as $field) {
			self::assertArrayHasKey($field, $properties, $field);
			self::assertArrayNotHasKey('default', $properties[$field], $field . ' has no default, so an unpublished round carries none');
		}

		self::assertArrayHasKey('resultsPublished', $properties);
		self::assertNotTrue(($properties['resultsPublished']['default'] ?? false), 'resultsPublished does not start true');

	}//end testResultsWithheldBeforePublication()
}//end class
