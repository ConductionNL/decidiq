<?php

/**
 * Role to group mapping for the register's authorization rules.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-prr-001-administrators-see-and-map-rights-per-record-type
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\RoleGroupMappingInterface;
use Override;

/**
 * The register's read and write rules name decidiq's own groups
 * (decidiq-administrators, decidiq-secretariat, decidiq-publication-flow).
 * OpenRegister evaluates those rules with literal group names, so an
 * administrator who wants the Griffie group to edit minutes cannot say so
 * without editing the register JSON.
 *
 * This class holds the mapping from each decidiq role to extra Nextcloud
 * groups, and rewrites the authorization blocks of the merged register
 * before it is imported: wherever a rule names a role's group, the mapped
 * groups are added next to it. The role's own group keeps working, so a
 * mapping can only widen who holds a role, never lock the administrators out.
 *
 * Both levels are rewritten: OpenRegister takes the register-level block as
 * the baseline of every schema that has no rules of its own, so a mapping
 * applied to the schema blocks alone would leave those schemas on the old
 * groups.
 *
 * `authenticated` and `public` are not roles and cannot be mapped.
 *
 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-prr-001-administrators-see-and-map-rights-per-record-type
 *
 * @psalm-api Reached through RoleGroupMappingInterface, so psalm sees no caller of its public methods.
 */
class RoleGroupMapping implements RoleGroupMappingInterface {

	/**
	 * Keep only known roles and non-empty, distinct group names.
	 *
	 * @param array<mixed> $mapping The mapping as stored or posted.
	 *
	 * @return array<string, list<string>> The clean mapping, every role present.
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-prr-001-administrators-see-and-map-rights-per-record-type
	 */
	#[Override]
	public function normalise(array $mapping): array {
		$clean = [];
		foreach (array_keys(self::ROLES) as $role) {
			$clean[$role] = $this->namesOf(groups: ($mapping[$role] ?? []));
		}

		return $clean;
	}//end normalise()

	/**
	 * The non-empty group names of one role, trimmed and unique.
	 *
	 * @param mixed $groups The stored value for one role.
	 *
	 * @return list<string> The names.
	 */
	private function namesOf(mixed $groups): array {
		if (is_array($groups) === false) {
			return [];
		}

		$trimmed = array_map(trim(...), array_filter($groups, is_string(...)));
		$names   = array_filter($trimmed, static fn (string $name): bool => $name !== '');

		return array_values(array_unique($names));
	}//end namesOf()

	/**
	 * Decode the stored mapping.
	 *
	 * @param string $json The app config value.
	 *
	 * @return array<string, list<string>> The mapping, every role present.
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-prr-001-administrators-see-and-map-rights-per-record-type
	 */
	public function decode(string $json): array {
		$decoded = json_decode($json, true);
		if (is_array($decoded) === false) {
			$decoded = [];
		}

		return $this->normalise(mapping: $decoded);
	}//end decode()

	/**
	 * A short signature of the mapping, so a changed mapping re-imports the
	 * register (the import skips a version it has already seen).
	 *
	 * @param array<string, list<string>> $mapping The normalised mapping.
	 *
	 * @return string Empty when nothing is mapped.
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-prr-001-administrators-see-and-map-rights-per-record-type
	 */
	public function signature(array $mapping): string {
		$mapped = array_filter($mapping);
		if ($mapped === []) {
			return '';
		}

		ksort($mapped);
		return substr(md5((string) json_encode($mapped)), 0, 8);
	}//end signature()

	/**
	 * Add the mapped groups to every rule of the register and its schemas.
	 *
	 * @param array<string,mixed>         $config  The merged register configuration.
	 * @param array<string, list<string>> $mapping The normalised mapping.
	 *
	 * @return array<string,mixed> The configuration with rewritten rules.
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-prr-001-administrators-see-and-map-rights-per-record-type
	 */
	public function rewrite(array $config, array $mapping): array {
		$extra = $this->extraGroupsByName(mapping: $mapping);
		if ($extra === []) {
			return $config;
		}

		foreach (['registers', 'schemas'] as $section) {
			$config = $this->rewriteSection(config: $config, section: $section, extra: $extra);
		}

		return $config;
	}//end rewrite()

	/**
	 * The configuration with the authorization blocks of one section rewritten.
	 *
	 * @param array<string,mixed>         $config  The merged register configuration.
	 * @param string                      $section The components section.
	 * @param array<string, list<string>> $extra   The extra groups by name.
	 *
	 * @return array<string,mixed>
	 */
	private function rewriteSection(array $config, string $section, array $extra): array {
		$items = ($config['components'][$section] ?? []);
		if (is_array($items) === false) {
			return $config;
		}

		foreach ($items as $key => $item) {
			if (is_array($item) === false || is_array($item['authorization'] ?? null) === false) {
				continue;
			}

			$config['components'][$section][$key]['authorization'] = $this->rewriteBlock(
				block: $item['authorization'],
				extra: $extra
			);
		}

		return $config;
	}//end rewriteSection()

	/**
	 * Per record type, who may read, create, change and delete it: the
	 * schema's own rules, or the register's baseline when it has none (the
	 * way OpenRegister applies them).
	 *
	 * @param array<string,mixed> $config The merged, rewritten configuration.
	 *
	 * @return list<array{slug: string, title: string, inherited: bool, rules: array<string, list<array{group: string, conditional: bool}>>}>
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-prr-001-administrators-see-and-map-rights-per-record-type
	 */
	#[Override]
	public function overview(array $config): array {
		$baseline = $this->baseline(config: $config);
		$schemas = ($config['components']['schemas'] ?? []);
		if (is_array($schemas) === false) {
			return [];
		}

		$rows = [];
		foreach ($schemas as $key => $schema) {
			if (is_array($schema) === false) {
				continue;
			}

			$rows[] = [
				'slug'      => (string) ($schema['slug'] ?? $key),
				'title'     => (string) ($schema['title'] ?? $key),
				'inherited' => (is_array($schema['authorization'] ?? null) === false),
				'rules'     => $this->rulesOf(block: self::blockOf(schema: $schema, baseline: $baseline)),
			];
		}

		usort($rows, static fn (array $left, array $right): int => strcmp($left['title'], $right['title']));
		return $rows;
	}//end overview()

	/**
	 * The schema's own authorization block, or the register baseline it inherits.
	 *
	 * @param array<string, mixed> $schema   The schema.
	 * @param array<string, mixed> $baseline The register's baseline block.
	 *
	 * @return array<string, mixed> The block in force.
	 */
	private static function blockOf(array $schema, array $baseline): array {
		if (is_array($schema['authorization'] ?? null) === true) {
			return $schema['authorization'];
		}

		return $baseline;
	}//end blockOf()

	/**
	 * The described rules of one authorization block, per action.
	 *
	 * @param array<string,mixed> $block The authorization block.
	 *
	 * @return array<string, list<array{group: string, conditional: bool}>> The rules per action.
	 */
	private function rulesOf(array $block): array {
		$rules = [];
		foreach (['read', 'create', 'update', 'delete'] as $action) {
			$rules[$action] = $this->describe(rules: ($block[$action] ?? []));
		}

		return $rules;
	}//end rulesOf()

	/**
	 * The register-level authorization block: the rules of every schema
	 * without rules of its own.
	 *
	 * @param array<string,mixed> $config The configuration.
	 *
	 * @return array<mixed> The block, or [] when there is none.
	 */
	private function baseline(array $config): array {
		$registers = ($config['components']['registers'] ?? []);
		if (is_array($registers) === false || $registers === []) {
			return [];
		}

		$first = reset($registers);
		if (is_array($first) === false || is_array($first['authorization'] ?? null) === false) {
			return [];
		}

		return $first['authorization'];
	}//end baseline()

	/**
	 * The groups of one action's rules, each marked when it holds a condition.
	 *
	 * @param mixed $rules The action's rules.
	 *
	 * @return list<array{group: string, conditional: bool}> One entry per rule.
	 */
	private function describe(mixed $rules): array {
		if (is_array($rules) === false) {
			return [];
		}

		$out = [];
		foreach ($rules as $rule) {
			$group = $this->groupOf(rule: $rule);
			if ($group === '') {
				continue;
			}

			$out[] = ['group' => $group, 'conditional' => is_array($rule)];
		}

		return $out;
	}//end describe()

	/**
	 * Group name to the groups mapped onto its role.
	 *
	 * @param array<string, list<string>> $mapping The normalised mapping.
	 *
	 * @return array<string, list<string>> Keyed by the role's group names.
	 */
	private function extraGroupsByName(array $mapping): array {
		$extra = [];
		foreach (self::ROLES as $role => $names) {
			$groups = ($mapping[$role] ?? []);
			if ($groups === []) {
				continue;
			}

			foreach ($names as $name) {
				$extra[$name] = $groups;
			}
		}

		return $extra;
	}//end extraGroupsByName()

	/**
	 * Rewrite one authorization block: action => list of rules.
	 *
	 * @param array<mixed>                $block The block.
	 * @param array<string, list<string>> $extra Group name to added groups.
	 *
	 * @return array<mixed> The rewritten block.
	 */
	private function rewriteBlock(array $block, array $extra): array {
		foreach ($block as $action => $rules) {
			if (is_array($rules) === false) {
				continue;
			}

			$out = [];
			foreach ($rules as $rule) {
				$out[] = $rule;
				$name  = $this->groupOf(rule: $rule);
				foreach (($extra[$name] ?? []) as $group) {
					$out[] = $this->withGroup(rule: $rule, group: $group);
				}
			}

			$block[$action] = $this->distinct(rules: $out);
		}

		return $block;
	}//end rewriteBlock()

	/**
	 * The group a rule names: the rule itself, or its `group` key.
	 *
	 * @param mixed $rule A string or a conditional rule.
	 *
	 * @return string The group name, or '' when there is none.
	 */
	private function groupOf(mixed $rule): string {
		if (is_string($rule) === true) {
			return $rule;
		}

		if (is_array($rule) === true && is_string($rule['group'] ?? null) === true) {
			return $rule['group'];
		}

		return '';
	}//end groupOf()

	/**
	 * The same rule for another group; a condition stays as it is.
	 *
	 * @param mixed  $rule  A string or a conditional rule.
	 * @param string $group The group to name.
	 *
	 * @return mixed The rule for that group.
	 */
	private function withGroup(mixed $rule, string $group): mixed {
		if (is_array($rule) === true) {
			$rule['group'] = $group;
			return $rule;
		}

		return $group;
	}//end withGroup()

	/**
	 * Drop repeated rules, keeping the first of each.
	 *
	 * @param list<mixed> $rules The rules.
	 *
	 * @return list<mixed> Distinct rules in order.
	 */
	private function distinct(array $rules): array {
		$seen = [];
		$out  = [];
		foreach ($rules as $rule) {
			$key = (string) json_encode($rule);
			if (isset($seen[$key]) === true) {
				continue;
			}

			$seen[$key] = true;
			$out[]      = $rule;
		}

		return $out;
	}//end distinct()
}//end class
