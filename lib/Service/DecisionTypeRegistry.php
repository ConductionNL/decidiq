<?php

/**
 * Decidiq Decision Type Registry
 *
 * The single runtime authority for the decisionType vocabulary. The list of
 * valid decision types is configuration, not code: it lives in the
 * `decision_types` app-config value, seeded on install with the shipped
 * vocabulary. An administrator extends it with one occ command, no release.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/decision-types-as-configuration/specs/decidesk-contract-decision-hub/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\DecisionTypeRegistryInterface;
use OCP\IAppConfig;
use OCP\IL10N;

/**
 * Reads and validates the configured decisionType vocabulary.
 *
 * Before this class the vocabulary was a closed list mirrored in FOUR homes:
 * a service constant (`DecisionIntegrationService::ALLOWED_TYPES`), the
 * Decision enum in `decidesk_register.json`, its copy in
 * `decidiq_mock_register.json`, and the DecisionTemplate narrowing in
 * `register.d/68-unified-decision-templates.json`. Adding one type cost a
 * release touching all four, which is how dossiq's `advice` stalled and the
 * pending `woo-decision` need stalled after it. Now there is exactly ONE
 * authority: the stored `decision_types` app-config value. The schema
 * declarations carry no enum; validation is referential, against this
 * registry, at the write path.
 *
 * `DEFAULT_TYPES` is not a second authority. It is the shipped seed
 * (written into app config by {@see \OCA\Decidiq\Repair\SeedDecisionTypes})
 * and the fallback for the window before that seed has run, so a fresh
 * install never fails closed on the whole vocabulary.
 *
 * @spec openspec/changes/decision-types-as-configuration/specs/decidesk-contract-decision-hub/spec.md
 */
class DecisionTypeRegistry implements DecisionTypeRegistryInterface {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App configuration store
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Translate a refusal, falling back to the English source.
	 *
	 * @param string            $text       The English source string.
	 * @param array<int, mixed> $parameters Values for its placeholders.
	 *
	 * @return string The refusal in the reader's language.
	 */
	private function translate(string $text, array $parameters=[]): string {
		return ($this->l10n?->t($text, $parameters) ?? vsprintf($text, $parameters));
	}//end translate()

	/**
	 * Return the configured decisionType vocabulary.
	 *
	 * Reads the stored `decision_types` app-config array, keeping only
	 * non-empty strings. Falls back to the shipped seed when the row is
	 * absent or holds nothing usable, so validation never fails closed on
	 * the entire vocabulary because a seed has not run yet.
	 *
	 * @return list<string> The valid decisionType values
	 *
	 * @spec openspec/changes/decision-types-as-configuration/specs/decidesk-contract-decision-hub/spec.md
	 */
	public function getTypes(): array {
		$stored = $this->appConfig->getValueArray(AppIdentity::APP_ID, self::CONFIG_KEY, []);

		$types = [];
		foreach ($stored as $type) {
			if (is_string($type) === true && trim($type) !== '') {
				$types[] = trim($type);
			}
		}

		$types = array_values(array_unique($types));
		if (count($types) === 0) {
			return self::DEFAULT_TYPES;
		}

		return $types;
	}//end getTypes()

	/**
	 * Replace the vocabulary with the list an administrator saved.
	 *
	 * Every entry is a lowercase slug, the form callers send. A list with no
	 * usable entry is refused rather than stored: an empty stored list reads
	 * back as the shipped seed, so saving it would look like success while
	 * bringing back every type the administrator had just removed.
	 *
	 * @param array<int|string,mixed> $types The submitted types
	 *
	 * @return array<int,string> The stored vocabulary
	 *
	 * @throws \InvalidArgumentException When an entry is not a slug, or nothing is left
	 *
	 * @spec openspec/changes/decision-types-as-configuration/specs/decidesk-contract-decision-hub/spec.md
	 */
	public function setTypes(array $types): array {
		$clean = [];
		foreach ($types as $type) {
			if (is_string($type) === false) {
				throw new InvalidArgumentException($this->translate(text: 'Every decision type must be text.'));
			}

			$type = trim($type);
			if ($type === '') {
				continue;
			}

			if (preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $type) !== 1) {
				throw new InvalidArgumentException(
					$this->translate(text: '"%s" is not a valid decision type. Use lowercase letters, digits and hyphens.', parameters: [$type])
				);
			}

			$clean[] = $type;
		}//end foreach

		$clean = array_values(array_unique($clean));
		if ($clean === []) {
			throw new InvalidArgumentException($this->translate(text: 'Keep at least one decision type.'));
		}

		$this->appConfig->setValueArray(AppIdentity::APP_ID, self::CONFIG_KEY, $clean);

		return $clean;

	}//end setTypes()

	/**
	 * Whether a decisionType is part of the configured vocabulary.
	 *
	 * @param string $decisionType The decisionType value to check
	 *
	 * @return bool True when the type is configured
	 *
	 * @spec openspec/changes/decision-types-as-configuration/specs/decidesk-contract-decision-hub/spec.md
	 */
	public function isAllowed(string $decisionType): bool {
		return in_array($decisionType, $this->getTypes(), true);
	}//end isAllowed()
}//end class
