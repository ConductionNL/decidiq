<?php

/**
 * The unified decision-template fragment adds one schema and retires three, in shape only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/process-configuration/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped register and the `68-unified-decision-templates.json` fragment.
 */
#[CoversNothing]
final class DecisionTemplateFragmentRegisterTest extends TestCase {

	/**
	 * The fragment as shipped.
	 *
	 * @return array<string,array<string,mixed>> The fragment's schemas by key.
	 */
	private function fragmentSchemas(): array {
		$file = dirname(__DIR__, 3).'/lib/Settings/register.d/68-unified-decision-templates.json';
		$data = json_decode((string)file_get_contents($file), true);
		$this->assertIsArray(actual: $data, message: 'the fragment must parse');

		return $data['components']['schemas'];
	}//end fragmentSchemas()

	/**
	 * The decision-template schema carries every field the spec names, with the checklist as items.
	 *
	 * @return void
	 */
	public function testTheDecisionTemplateCarriesTheNamedFields(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'decision-template');
		$this->assertNotSame(expected: [], actual: $schema, message: 'the merged register must hold the decision-template schema');

		$named = [
			'decisionType', 'context', 'templateCategory', 'stateMachine', 'votingRule', 'quorumRequired',
			'quorumRule', 'allowDecideWithoutVote', 'urgencyPolicy', 'proposedText', 'regulationSource', 'checklist',
		];
		foreach ($named as $field) {
			$this->assertArrayHasKey(key: $field, array: $schema['properties'], message: $field.' must be a declared property');
		}

		$checklist = $schema['properties']['checklist'];
		$this->assertSame(expected: 'array', actual: $checklist['type']);
		$items = $checklist['items']['properties'];
		$this->assertSame(expected: ['sequence', 'label', 'required', 'description'], actual: array_keys($items));
		$this->assertTrue(condition: $items['required']['default'], message: 'a check item is required unless said otherwise');
		$this->assertSame(expected: ['name'], actual: $schema['required'], message: 'a generic template needs no decisionType, so only a name');
	}//end testTheDecisionTemplateCarriesTheNamedFields()

	/**
	 * The three superseded schemas keep their rows and stay inactive for new ones, naming the successor.
	 *
	 * @return void
	 */
	public function testTheSupersededSchemasAreInactiveButKept(): void {
		$schemas = $this->fragmentSchemas();
		foreach (['ProcessTemplate', 'VveDecisionTemplate', 'ModelreglementPreset'] as $key) {
			$flags = $schemas[$key]['x-openregister'];
			$this->assertFalse(condition: $flags['active'], message: $key.' must be inactive');
			$this->assertFalse(condition: $flags['hardDelete'], message: $key.' must keep its existing rows');
			$this->assertStringContainsString(needle: 'DecisionTemplate', haystack: $schemas[$key]['description'], message: $key.' must name its successor');
		}

		$this->assertTrue(condition: $schemas['DecisionTemplate']['x-openregister']['active'], message: 'the successor is the active one');
	}//end testTheSupersededSchemasAreInactiveButKept()

	/**
	 * Without the fragment the base register leaves the old schemas untouched, so removing it restores them.
	 *
	 * @return void
	 */
	public function testTheBaseRegisterNeverSetsTheInactiveFlag(): void {
		$base = json_decode((string)file_get_contents(dirname(__DIR__, 3).'/lib/Settings/decidesk_register.json'), true);
		$this->assertIsArray(actual: $base);
		foreach (['ProcessTemplate', 'VveDecisionTemplate', 'ModelreglementPreset'] as $key) {
			$flag = ($base['components']['schemas'][$key]['x-openregister']['active'] ?? null);
			$this->assertNotFalse(condition: $flag, message: $key.' must not be inactive in the base register, so a rollback reactivates it');
		}
	}//end testTheBaseRegisterNeverSetsTheInactiveFlag()
}//end class
