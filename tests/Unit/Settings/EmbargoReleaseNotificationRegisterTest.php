<?php

/**
 * The embargo-released notice of a paper: the declarative rule of the
 * digital-document schema, read from the merged register.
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
 * @spec openspec/specs/embargo-geheimhouding/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Scenario "Embargo-released notification follows the actual flip" (REQ-EMB-008 trigger 2).
 */
class EmbargoReleaseNotificationRegisterTest extends TestCase {

	/**
	 * The notice fires on the update that sets embargoActive to false, to the readers of the paper
	 * and the members, with a Dutch and an English subject naming the paper. It has no schedule or
	 * create trigger, so no notice exists for a paper whose flip has not run.
	 *
	 * @return void
	 */
	public function testTheReleaseNoticeFiresOnTheFlipAndOnlyThen(): void {
		$rules = (MergedRegisterSchema::forSlug(slug: 'digital-document')['x-openregister-notifications'] ?? []);
		self::assertArrayHasKey(key: 'embargoReleased', array: $rules);
		$notice = $rules['embargoReleased'];

		self::assertTrue(condition: $notice['enabled']);
		self::assertSame(expected: 'updated', actual: $notice['trigger']['type']);
		self::assertSame(
			expected: ['field' => 'embargoActive', 'operator' => 'equals', 'value' => false],
			actual: $notice['trigger']['condition']
		);
		self::assertSame(expected: ['nc-notification'], actual: $notice['channels']);
		self::assertSame(expected: ['object-acl', 'groups'], actual: array_column($notice['recipients'], 'kind'));
		self::assertStringContainsString(needle: '{{name}}', haystack: $notice['subject']['nl']);
		self::assertStringContainsString(needle: '{{name}}', haystack: $notice['subject']['en']);
	}//end testTheReleaseNoticeFiresOnTheFlipAndOnlyThen()
}//end class
