<?php

/**
 * Tests for AgendaRules: item shapes, the phase fallback and agenda versions.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AgendaRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Agenda rules edge cases.
 */
#[CoversClass(\OCA\Decidiq\Service\AgendaRules::class)]
class AgendaRulesTest extends TestCase {

	/**
	 * Arrays pass, getObject() is read, and any other object is cast.
	 *
	 * @return void
	 */
	public function testToArray(): void {
		$rules = new AgendaRules();
		$plain = new \stdClass();
		$plain->title = 'Opening';
		$entity = new class {
			/** @return array<string, string> */
			public function getObject(): array {
				return ['title' => 'Entity'];
			}
		};

		$this->assertSame(['title' => 'a'], $rules->toArray(item: ['title' => 'a']));
		$this->assertSame(['title' => 'Entity'], $rules->toArray(item: $entity));
		$this->assertSame(['title' => 'Opening'], $rules->toArray(item: $plain));
	}//end testToArray()

	/**
	 * Without a known phase or status the item is in beeldvorming; status counts when phase is unknown.
	 *
	 * @return void
	 */
	public function testPhaseOfFallsBackToBeeldvorming(): void {
		$rules = new AgendaRules();

		$this->assertSame('beeldvorming', $rules->phaseOf(itemData: []));
		$this->assertSame('beeldvorming', $rules->phaseOf(itemData: ['phase' => 'unknown', 'status' => 7]));
		$this->assertSame('besluitvorming', $rules->phaseOf(itemData: ['phase' => 'unknown', 'status' => 'besluitvorming']));
		$this->assertSame(['beeldvorming', 'oordeelsvorming'], $rules->bobTransition(itemData: []));
	}//end testPhaseOfFallsBackToBeeldvorming()

	/**
	 * A malformed version list starts over with the new version.
	 *
	 * @return void
	 */
	public function testAMalformedVersionListStartsOver(): void {
		$meeting = (new AgendaRules())->withNewAgendaVersion(meetingData: ['agendaVersion' => 2, 'agendaVersions' => 'broken'], items: []);

		$this->assertSame(3, $meeting['agendaVersion']);
		$this->assertCount(1, $meeting['agendaVersions']);
		$this->assertSame(3, $meeting['agendaVersions'][0]['version']);
	}//end testAMalformedVersionListStartsOver()

	/**
	 * REQ-AIL-006-S1: the version a published agenda records leaves an item's
	 * links out, address and label alike.
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-006-links-never-reach-the-public
	 *
	 * @return void
	 */
	public function testAPublishedVersionLeavesLinksOut(): void {
		$item    = ['id' => 'i-1', 'title' => 'Budget follow-up', 'orderNumber' => 1, 'links' => [['label' => 'Finance dashboard', 'path' => '/apps/launchpad/board/3', 'newTab' => false]]];
		$meeting = (new AgendaRules())->withNewAgendaVersion(meetingData: [], items: [$item]);

		$this->assertSame([['id' => 'i-1', 'title' => 'Budget follow-up', 'orderNumber' => 1]], $meeting['agendaVersions'][0]['items']);
		$this->assertStringNotContainsString('Finance dashboard', (string) json_encode($meeting));
		$this->assertStringNotContainsString('/apps/launchpad/board/3', (string) json_encode($meeting, JSON_UNESCAPED_SLASHES));
	}//end testAPublishedVersionLeavesLinksOut()
}//end class
