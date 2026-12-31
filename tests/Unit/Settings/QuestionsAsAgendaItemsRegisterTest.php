<?php

/**
 * Register test: a question is an agenda item carrying a configurable kind.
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
 * The shipped register records a question as an agenda item.
 *
 * @spec openspec/specs/questions-as-agenda-items/spec.md
 */
class QuestionsAsAgendaItemsRegisterTest extends TestCase {

	/**
	 * Scenario: a works council configures a kind "Vraag aan de bestuurder" and files one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/questions-as-agenda-items/spec.md#scenario-a-works-council-records-a-question
	 */
	public function testAConfiguredKindOfQuestionIsFiledAsAnAgendaItem(): void {
		$kind = [
			'name'   => 'Vraag aan de bestuurder',
			'fields' => [['key' => 'addressee', 'label' => 'Addressee', 'type' => 'string']],
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'agenda-item-type', payload: $kind));

		$question = [
			'title'       => 'Waarom is de kantine dicht?',
			'orderNumber' => 1,
			'itemType'    => 'discussion',
			'type'        => 'f3b1c6e0-7a4d-4a52-9c1e-5d2f8a1b9e11',
			'typeFields'  => ['addressee' => 'de bestuurder'],
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'agenda-item', payload: $question));

	}//end testAConfiguredKindOfQuestionIsFiledAsAnAgendaItem()

}//end class
