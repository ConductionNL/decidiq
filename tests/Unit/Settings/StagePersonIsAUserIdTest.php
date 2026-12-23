<?php

/**
 * A stage's person is the Nextcloud user id the approval runtime writes and
 * compares (change a-stage-person-is-a-user-id): the shipped DecisionStage
 * accepts a uid in assignedPerson, re-imports at a version past every earlier
 * DecisionStage fragment, and the Zuiddrecht set fills it with uids.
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
 * @spec openspec/specs/decision-route/spec.md#requirement-polymorphic-decision-maker-assignment
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Service\ApprovalRouteStepMapper;
use OCA\Decidiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversMethod(\OCA\Decidiq\Service\SettingsService::class, 'shippedRegisterDescriptor')]
#[UsesClass(\OCA\Decidiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteStepMapper::class)]
#[UsesClass(\OCA\Decidiq\Service\SettingsService::class)]
class StagePersonIsAUserIdTest extends TestCase {

	/**
	 * The shipped DecisionStage schema, fragments merged.
	 *
	 * @return array<string, mixed>
	 */
	private static function stage(): array {
		return (SettingsService::shippedRegisterDescriptor()['components']['schemas']['DecisionStage'] ?? []);
	}//end stage()

	/**
	 * The person field takes the user id a route step names, not a Person uuid.
	 *
	 * @return void
	 */
	public function testAssignedPersonAcceptsTheUserIdARouteWrites(): void {
		$field = (self::stage()['properties']['assignedPerson'] ?? []);

		self::assertSame(expected: 'string', actual: ($field['type'] ?? null));
		self::assertArrayNotHasKey(key: 'format', array: $field, message: 'A uid is not a uuid; OpenRegister refused every person step.');
		self::assertArrayNotHasKey(key: '$ref', array: $field, message: 'A uid is not a Person object id.');

		$written = (new ApprovalRouteStepMapper())->assignedPerson(step: ['actorType' => 'person', 'actor' => 'annemiek.vos']);
		self::assertSame(expected: 'annemiek.vos', actual: $written);
	}//end testAssignedPersonAcceptsTheUserIdARouteWrites()

	/**
	 * The merged version is the new one, so installed registers re-import the field.
	 *
	 * @return void
	 */
	public function testTheStageVersionLiftsPastEveryEarlierFragment(): void {
		self::assertSame(expected: '1.7.0', actual: (self::stage()['version'] ?? null));
	}//end testTheStageVersionLiftsPastEveryEarlierFragment()

	/**
	 * The Zuiddrecht set names its person stages by user id, as the guard reads them.
	 *
	 * @return void
	 */
	public function testTheZuiddrechtStagesNameTheirPersonByUserId(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/zuiddrecht.json'), true, 512, JSON_THROW_ON_ERROR);
		$found = 0;
		array_walk_recursive(
			$set,
			static function (mixed $value, int|string $key) use (&$found): void {
				if ($key !== 'assignedPerson') {
					return;
				}

				$found++;
				self::assertMatchesRegularExpression(pattern: '/^\{\{cast:[a-z]+\.uid\}\}$/', string: (string)$value);
			}
		);
		self::assertGreaterThan(minimum: 0, actual: $found);
	}//end testTheZuiddrechtStagesNameTheirPersonByUserId()
}//end class
