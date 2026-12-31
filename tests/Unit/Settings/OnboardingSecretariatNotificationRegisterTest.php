<?php

/**
 * The created notification on a member onboarding addresses the secretariat group.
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
 * @spec openspec/specs/plain-words-for-groups-and-the-installation-step/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for plain-words-for-groups-and-the-installation-step.
 *
 * @spec openspec/specs/plain-words-for-groups-and-the-installation-step/spec.md
 */
class OnboardingSecretariatNotificationRegisterTest extends TestCase {

	/**
	 * Scenario: A company board is notified. When a director's onboarding is
	 * created, the notification goes to the secretariat group by that name, and
	 * no recipient names the retired griffie group.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/plain-words-for-groups-and-the-installation-step/spec.md
	 */
	public function testTheCreatedNotificationAddressesTheSecretariatGroup(): void {
		$rule = MergedRegisterSchema::forSlug(slug: 'member-onboarding')['x-openregister-notifications']['memberOnboardingCreated'];

		self::assertSame(expected: ['type' => 'created'], actual: $rule['trigger']);
		self::assertTrue(condition: $rule['enabled']);

		$groups = [];
		foreach ($rule['recipients'] as $recipient) {
			if (($recipient['kind'] ?? '') === 'groups') {
				$groups = array_merge($groups, $recipient['groups']);
			}
		}

		self::assertContains(needle: 'decidiq-secretariat', haystack: $groups);
		self::assertSame(expected: [], actual: preg_grep(pattern: '/griffie/i', array: $groups));

	}//end testTheCreatedNotificationAddressesTheSecretariatGroup()

}//end class
