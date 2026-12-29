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
	 * Without the fragment nothing else sets the inactive flag, so removing it restores the old schemas.
	 *
	 * The three schemas are defined by earlier fragments, not by the base register, so the
	 * check reads the base register and every fragment but this one, requires each schema to
	 * be defined there, and requires that none of them switches it off.
	 *
	 * @return void
	 */
	public function testNothingButTheFragmentSetsTheInactiveFlag(): void {
		$root      = dirname(__DIR__, 3).'/lib/Settings';
		$fragments = glob($root.'/register.d/*.json');
		$this->assertIsArray(actual: $fragments);
		$files = array_merge([$root.'/decidesk_register.json'], $fragments);
		$flags = [];
		foreach ($files as $file) {
			if (basename($file) === '68-unified-decision-templates.json') {
				continue;
			}

			$data = json_decode((string)file_get_contents($file), true);
			$this->assertIsArray(actual: $data, message: basename($file).' must parse');
			foreach (['ProcessTemplate', 'VveDecisionTemplate', 'ModelreglementPreset'] as $key) {
				if (isset($data['components']['schemas'][$key]) === true) {
					$flags[$key][basename($file)] = ($data['components']['schemas'][$key]['x-openregister']['active'] ?? null);
				}
			}
		}

		foreach (['ProcessTemplate', 'VveDecisionTemplate', 'ModelreglementPreset'] as $key) {
			$this->assertArrayHasKey(key: $key, array: $flags, message: $key.' must be defined without the fragment, or a rollback has nothing to restore');
			$this->assertNotContains(needle: false, haystack: $flags[$key], message: $key.' must not be inactive without the fragment');
		}
	}//end testNothingButTheFragmentSetsTheInactiveFlag()
}//end class
