<?php

/**
 * Unit tests for PortalFieldSets: the portal's field allow-lists hang
 * together (a column or label for a field the read never returns would
 * render empty on the public portal).
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Portal;

use OCA\Decidiq\Portal\PortalFieldSets;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class PortalFieldSetsTest extends TestCase {

	/**
	 * Every calendar column and every labelled calendar field is a field the calendar read returns.
	 *
	 * @return void
	 */
	public function testCalendarColumnsAndLabelsUseReadFields(): void {
		foreach (PortalFieldSets::CALENDAR_COLUMNS as $column) {
			$this->assertContains($column['field'], PortalFieldSets::CALENDAR_FIELDS, 'column ' . $column['field']);
		}

		foreach (PortalFieldSets::CALENDAR_FIELD_CONFIGS as $field => $config) {
			$this->assertContains($field, PortalFieldSets::CALENDAR_FIELDS, 'label for ' . $field);
			$this->assertIsString($config['label']);
			$this->assertNotSame('', $config['label']);
		}
	}//end testCalendarColumnsAndLabelsUseReadFields()

	/**
	 * Every field list is a non-empty list of unique, non-empty names.
	 *
	 * @return void
	 */
	public function testEveryFieldListIsAListOfUniqueNames(): void {
		$lists = array_filter(
			(new ReflectionClass(PortalFieldSets::class))->getConstants(),
			static fn (mixed $value, string $name): bool => str_ends_with($name, '_FIELDS'),
			ARRAY_FILTER_USE_BOTH
		);
		$this->assertGreaterThanOrEqual(10, count($lists));

		foreach ($lists as $name => $fields) {
			$this->assertTrue(array_is_list($fields), $name);
			$this->assertNotSame([], $fields, $name);
			$this->assertSame(array_values(array_unique($fields)), $fields, $name . ' repeats a field');
			foreach ($fields as $field) {
				$this->assertIsString($field, $name);
				$this->assertMatchesRegularExpression('/^[a-z][A-Za-z]*$/', $field, $name);
			}
		}
	}//end testEveryFieldListIsAListOfUniqueNames()
}//end class
