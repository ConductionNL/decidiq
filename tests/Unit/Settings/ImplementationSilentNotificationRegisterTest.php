<?php

/**
 * The daily "no progress reported" rule on an adopted motion, as the merged register ships it.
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
 * Scenario "A silent motion is flagged".
 *
 * @spec openspec/specs/decision-management/spec.md
 */
class ImplementationSilentNotificationRegisterTest extends TestCase {

	/**
	 * An adopted motion whose last update is 100 days old and says on track is
	 * caught by the daily rule, and every member of the secretariat is told
	 * "No progress reported: <title>".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 */
	public function testASilentMotionIsFlaggedToTheSecretariatDaily(): void {
		$decision = MergedRegisterSchema::forSlug(slug: 'decision');
		$rule = $decision['x-openregister-notifications']['implementationSilent'];
		$filter = $rule['trigger']['filter'];

		self::assertTrue($rule['enabled']);
		self::assertSame('scheduled', $rule['trigger']['type']);
		self::assertSame(86400, $rule['trigger']['intervalSec'], 'daily');

		self::assertSame('adopted', $filter['outcome']);
		self::assertSame('notIn', $filter['implementationStatus']['operator']);
		self::assertNotContains('on-track', $filter['implementationStatus']['values'], 'on track is still silent when nothing was reported');
		self::assertContains('on-track', $decision['properties']['implementationStatus']['enum']);
		self::assertContains(['field' => 'implementationStatusDate', 'operator' => 'olderThan', 'value' => 'P90D'], $filter['any'], 'a 100-day-old update is older than 90 days');

		self::assertSame([['kind' => 'groups', 'groups' => ['decidiq-secretariat']]], $rule['recipients']);
		self::assertContains('nc-notification', $rule['channels']);
		self::assertSame(
			'No progress reported: Motie meer groen in de wijk',
			str_replace('{{title}}', 'Motie meer groen in de wijk', $rule['subject']['en'])
		);
	}//end testASilentMotionIsFlaggedToTheSecretariatDaily()
}//end class
