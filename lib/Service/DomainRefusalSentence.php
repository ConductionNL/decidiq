<?php

/**
 * Decidiq DomainRefusalSentence
 *
 * The sentence a refused transition carries when the governance domain's
 * policy does not permit it.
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
 * @spec openspec/changes/a-raised-decision-names-its-governance-body/specs/decidesk-decision-events/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Builds the refusal sentence for a transition the domain policy refuses.
 *
 * A decision that names no governance body sits in the fail-closed
 * restricted domain. Its sentence then says the body is missing and who has
 * to name it, so the refusal can be acted on instead of read as a policy of
 * its own (REQ-DDE-009). Holds no state.
 *
 * @spec openspec/changes/a-raised-decision-names-its-governance-body/specs/decidesk-decision-events/spec.md
 */
final class DomainRefusalSentence {

	/**
	 * The refusal sentence.
	 *
	 * @param string      $action The refused transition action
	 * @param string      $domain The governance domain the decision resolved to
	 * @param string|null $bodyId The governance body the decision names, or null
	 *
	 * @return string The sentence
	 *
	 * @spec openspec/changes/a-raised-decision-names-its-governance-body/specs/decidesk-decision-events/spec.md
	 */
	public function sentence(string $action, string $domain, ?string $bodyId): string {
		$sentence = "Transition '{$action}' is not permitted in the '{$domain}' domain.";
		if ($domain === DecisionContextResolver::UNRESOLVED_DOMAIN && $bodyId === null) {
			$sentence .= ' The decision names no governance body; the app that raised it has to name'
				. ' the governance body that decides it.';
		}

		return $sentence;
	}//end sentence()
}//end class
