<?php

/**
 * Register test: the core schemas accept what the data-model spec lists.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The shipped governance body, meeting, agenda item, motion and voting round
 * schemas refuse a value outside their declared enum and keep typed fields typed.
 *
 * @spec openspec/specs/schemas-and-data-model/spec.md
 */
class SchemasAndDataModelShapeRegisterTest extends TestCase {

	/**
	 * Scenarios "GovernanceBody created with valid bodyType" and "GovernanceBody rejected with invalid bodyType".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-002-governancebody-schema
	 */
	public function testAGovernanceBodyNeedsADeclaredBodyType(): void {
		$body = ['name' => 'Gemeenteraad', 'bodyType' => 'legislative', 'domain' => 'Gemeente'];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governance-body', payload: $body));

		$body['bodyType'] = 'unknown';
		self::assertSame(
			['bodyType is not one of the enum values'],
			MergedRegisterSchema::violations(slug: 'governance-body', payload: $body)
		);

	}//end testAGovernanceBodyNeedsADeclaredBodyType()

	/**
	 * Scenario "AgendaItem created with orderNumber": the number is stored as an integer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-004-agendaitem-schema
	 */
	public function testAnAgendaItemKeepsItsOrderNumberAnInteger(): void {
		$item = ['title' => 'Bestemmingsplan', 'itemType' => 'decision', 'orderNumber' => 3];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'agenda-item', payload: $item));

		$item['orderNumber'] = '3';
		self::assertSame(
			['orderNumber is not of type integer'],
			MergedRegisterSchema::violations(slug: 'agenda-item', payload: $item)
		);

	}//end testAnAgendaItemKeepsItsOrderNumberAnInteger()

	/**
	 * Scenario "VotingRound created with secret ballot": isSecret stays a boolean.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-007-votinground-schema
	 */
	public function testAVotingRoundKeepsIsSecretABoolean(): void {
		$round = ['votingMethod' => 'for-against-abstain', 'isSecret' => true];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'voting-round', payload: $round));

		$round['isSecret'] = 'yes';
		self::assertSame(
			['isSecret is not of type boolean'],
			MergedRegisterSchema::violations(slug: 'voting-round', payload: $round)
		);

	}//end testAVotingRoundKeepsIsSecretABoolean()

}//end class
