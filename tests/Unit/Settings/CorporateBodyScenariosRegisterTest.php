<?php

/**
 * Corporate governance-body scenarios as the merged register and the corporate
 * example set ship them: the universal meeting, the seeded board meeting and
 * minutes, and the remuneration record.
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
 * @spec openspec/specs/governance-bodies/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Service\SettingsService;
use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for governance-bodies.
 *
 * @spec openspec/specs/governance-bodies/spec.md
 */
class CorporateBodyScenariosRegisterTest extends TestCase {

	/**
	 * The corporate example set's seeded objects, by schema slug.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function corporate(): array {
		$path = __DIR__ . '/../../../lib/Settings/profiles/corporate.json';
		return json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)['x-openregister']['seedData']['objects'];

	}//end corporate()

	/**
	 * Scenario: Pre-filled meeting from a corporate governance body. A meeting
	 * of a supervisory board is the universal meeting referencing the body, and
	 * no board-meeting schema exists.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-bodies/spec.md
	 */
	public function testASupervisoryBoardMeetsInTheUniversalMeeting(): void {
		$slugs = array_column((SettingsService::shippedRegisterDescriptor()['components']['schemas'] ?? []), 'slug');
		self::assertNotContains('board-meeting', $slugs);
		self::assertContains('supervisory-board', MergedRegisterSchema::forSlug(slug: 'governance-body')['properties']['bodyType']['enum']);

		$meeting = [
			'title'          => 'RvC-vergadering Q3 2026',
			'meetingType'    => 'regular',
			'scheduledDate'  => '2026-07-16T14:00:00Z',
			'meetingMode'    => 'hybrid',
			'lifecycle'      => 'draft',
			'governanceBody' => '0b1c2d3e-0000-4000-8000-000000000051',
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'meeting', payload: $meeting));
		self::assertSame('governance-body', MergedRegisterSchema::forSlug(slug: 'meeting')['properties']['governanceBody']['$ref']);

	}//end testASupervisoryBoardMeetsInTheUniversalMeeting()

	/**
	 * Scenario: Corporate meeting + minutes seeded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-bodies/spec.md
	 */
	public function testTheCorporateSetSeedsTheBoardMeetingAndItsMinutes(): void {
		$objects = self::corporate();
		self::assertContains('rvc-vergadering-2025-q2', array_column($objects['meeting'], 'slug'));
		self::assertContains('notulen-rvc-2025-q2', array_column($objects['minutes'], 'slug'));

	}//end testTheCorporateSetSeedsTheBoardMeetingAndItsMinutes()

	/**
	 * Scenario: The company secretary records the chair's fee. A 32000 EUR fixed
	 * fee with 1500 EUR expenses for the chair's position hold, linked to the
	 * deciding decision, fits; the secretariat may create it; and the corporate
	 * set carries exactly that record on the chair's hold.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-drm-001-a-position-holders-remuneration-is-recorded-per-year
	 */
	public function testTheSecretaryRecordsTheChairsFeeOnTheHold(): void {
		$record = [
			'positionHold'     => '0b1c2d3e-0000-4000-8000-000000000052',
			'person'           => '0b1c2d3e-0000-4000-8000-000000000053',
			'governanceBody'   => '0b1c2d3e-0000-4000-8000-000000000051',
			'year'             => 2026,
			'fixedFee'         => 32000,
			'expenseAllowance' => 1500,
			'currency'         => 'EUR',
			'setByDecision'    => '0b1c2d3e-0000-4000-8000-000000000054',
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'mandate-remuneration', payload: $record));

		$schema = MergedRegisterSchema::forSlug(slug: 'mandate-remuneration');
		self::assertContains('decidiq-secretariat', $schema['authorization']['create']);
		self::assertSame('position-hold', $schema['properties']['positionHold']['$ref']);

		$chair = array_values(array_filter(self::corporate()['mandate-remuneration'], static fn (array $row): bool => $row['slug'] === 'rem-janneke-rvc-2026'));
		self::assertSame(['ph-janneke-rvc-chair', 32000, 1500, 'bezoldiging-rvc-2026'], [$chair[0]['positionHold'], $chair[0]['fixedFee'], $chair[0]['expenseAllowance'], $chair[0]['setByDecision']]);

	}//end testTheSecretaryRecordsTheChairsFeeOnTheHold()
}//end class
