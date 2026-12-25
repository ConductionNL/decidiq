<?php

/**
 * Commitments and confidentiality in plain words, as the merged register ships them.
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
 * @spec openspec/specs/commitment-in-plain-words/spec.md
 * @spec openspec/specs/confidentiality-in-plain-words/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for the commitment and confidentiality renames.
 *
 * @spec openspec/specs/commitment-in-plain-words/spec.md
 * @spec openspec/specs/confidentiality-in-plain-words/spec.md
 */
class PlainWordsCommitmentConfidentialityRegisterTest extends TestCase {

	/**
	 * Scenario: A works council records a promise from the board. It fits
	 * governance-commitment; the Dutch-named toezegging schema is retired.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/commitment-in-plain-words/spec.md
	 */
	public function testAWorksCouncilRecordsAPromiseFromTheBoard(): void {
		$promise = [
			'text' => 'The board reports the headcount figure before the next consultation.',
			'madeBy' => 'person-director',
			'meeting' => 'meeting-or-overleg',
			'directedTo' => 'body-works-council',
			'lifecycle' => 'open',
		];

		self::assertSame([], MergedRegisterSchema::violations(slug: 'governance-commitment', payload: $promise));
		self::assertFalse(MergedRegisterSchema::forSlug(slug: 'toezegging')['x-openregister']['active']);
	}//end testAWorksCouncilRecordsAPromiseFromTheBoard()

	/**
	 * Scenario: A letter still resolves the commitment it settles. The merged
	 * letter and term-agenda references point at the renamed schema, which is
	 * live, and not at the retired toezegging.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/commitment-in-plain-words/spec.md
	 */
	public function testALetterStillResolvesTheCommitmentItSettles(): void {
		$references = [
			'raadsinformatiebrief' => 'settledCommitment',
			'termijnagenda-item'   => 'originCommitment',
		];
		foreach ($references as $slug => $property) {
			$ref = MergedRegisterSchema::forSlug(slug: $slug)['properties'][$property]['$ref'];
			self::assertSame('governance-commitment', $ref, $slug);

			$target = MergedRegisterSchema::forSlug(slug: $ref);
			self::assertNotSame([], $target, $slug);
			self::assertNotFalse($target['x-openregister']['active'] ?? true, $slug);
		}
	}//end testALetterStillResolvesTheCommitmentItSettles()

	/**
	 * Scenario: A company restricts a board paper. It fits
	 * confidentiality-restriction; the geheimhouding schemas are retired.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/confidentiality-in-plain-words/spec.md
	 */
	public function testACompanyRestrictsABoardPaper(): void {
		$restriction = [
			'scope' => 'document',
			'ground' => 'ground-commercially-sensitive',
			'imposedBy' => 'executive-board',
			'imposedByBody' => 'body-rvb',
			'imposedAt' => '2026-12-01T10:00:00Z',
			'lifecycle' => 'imposed',
		];

		self::assertSame([], MergedRegisterSchema::violations(slug: 'confidentiality-restriction', payload: $restriction));
		foreach (['geheimhouding', 'geheimhouding-grond'] as $retired) {
			self::assertFalse(MergedRegisterSchema::forSlug(slug: $retired)['x-openregister']['active'], $retired);
		}
	}//end testACompanyRestrictsABoardPaper()

	/**
	 * Scenario: An organisation groups grounds its own way. A ground's category
	 * is a free string, so a term the app never declared is recorded as given.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/confidentiality-in-plain-words/spec.md
	 */
	public function testAnOrganisationGroupsGroundsItsOwnWay(): void {
		$ground = [
			'name' => 'Pending acquisition',
			'citation' => 'Board charter art. 12',
			'category' => 'market-sensitive-deal',
			'requiresRatification' => false,
			'active' => true,
		];

		self::assertArrayNotHasKey('enum', MergedRegisterSchema::forSlug(slug: 'confidentiality-ground')['properties']['category']);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'confidentiality-ground', payload: $ground));
	}//end testAnOrganisationGroupsGroundsItsOwnWay()
}//end class
