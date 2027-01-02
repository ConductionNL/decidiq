<?php

/**
 * Tests for the planned agenda report template shipped in the register configuration.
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

use PHPUnit\Framework\TestCase;

/**
 * The template takes every filter the list offers and keeps the columns, order and limit of the old report.
 *
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */
class PlannedAgendaReportTemplateTest extends TestCase {
	private const FILTERS = ['owner', 'author', 'lifecycle', 'governanceBody', 'plannedPeriod', 'expectedType', 'ownerType', 'parentItem'];

	/**
	 * The template object as the register fragment declares it.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
	 */
	private function template(): array {
		$path     = dirname(__DIR__, 3) . '/lib/Settings/register.d/141-planned-agenda-report-template.json';
		$fragment = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $fragment['components']['objects'][0];
	}

	/**
	 * Every list filter is a parameter, and the section passes each one on under its own name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
	 */
	public function testEveryListFilterIsAParameterPassedToTheSection(): void {
		$template = $this->template();
		$names    = array_column($template['parameters'], 'name');
		$passed   = array_keys($template['sections'][0]['filters']);

		$this->assertEqualsCanonicalizing(self::FILTERS, $names);
		$this->assertEqualsCanonicalizing(self::FILTERS, $passed);
		foreach ($template['sections'][0]['filters'] as $name => $filter) {
			$this->assertSame($name, $filter['$param']);
		}
	}

	/**
	 * The table keeps the old report's columns, its order by period and its 500 item limit.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
	 */
	public function testTableKeepsTheOldColumnsOrderAndLimit(): void {
		$template = $this->template();
		$section  = $template['sections'][0];

		$this->assertSame('planned-agenda', $template['slug']);
		$this->assertSame('rows', $section['type']);
		$this->assertSame(
			['subject', 'parentItem', 'governanceBody', 'plannedPeriod', 'owner', 'author', 'lifecycle'],
			array_column($section['columns'], 'field')
		);
		$this->assertSame(['field' => 'plannedPeriod', 'direction' => 'asc'], $section['sort']);
		$this->assertSame(500, $section['limit']);
	}
}
