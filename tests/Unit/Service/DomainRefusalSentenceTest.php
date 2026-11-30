<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/a-raised-decision-names-its-governance-body/specs/decidesk-decision-events/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\DecisionContextResolver;
use OCA\Decidiq\Service\DomainRefusalSentence;
use PHPUnit\Framework\TestCase;

/**
 * The refusal sentence names a missing governance body only when one is missing.
 *
 * @spec openspec/changes/a-raised-decision-names-its-governance-body/specs/decidesk-decision-events/spec.md
 */
final class DomainRefusalSentenceTest extends TestCase {

	/**
	 * Restricted domain without a body: the sentence says the body is missing.
	 *
	 * @return void
	 */
	public function testRestrictedWithoutBodyNamesTheMissingBody(): void {
		$sentence = (new DomainRefusalSentence())->sentence(
			action: 'decide',
			domain: DecisionContextResolver::UNRESOLVED_DOMAIN,
			bodyId: null
		);

		self::assertStringStartsWith(
			prefix: "Transition 'decide' is not permitted in the 'restricted' domain.",
			string: $sentence
		);
		self::assertStringContainsString(needle: 'names no governance body', haystack: $sentence);

	}//end testRestrictedWithoutBodyNamesTheMissingBody()

	/**
	 * A named body (even one that is unreadable and so restricted) or a
	 * declared domain keeps the plain sentence.
	 *
	 * @return void
	 */
	public function testANamedBodyOrDeclaredDomainKeepsThePlainSentence(): void {
		self::assertSame(
			expected: "Transition 'decide' is not permitted in the 'restricted' domain.",
			actual: (new DomainRefusalSentence())->sentence(action: 'decide', domain: 'restricted', bodyId: 'b-gone')
		);
		self::assertSame(
			expected: "Transition 'decide' is not permitted in the 'association' domain.",
			actual: (new DomainRefusalSentence())->sentence(action: 'decide', domain: 'association', bodyId: null)
		);

	}//end testANamedBodyOrDeclaredDomainKeepsThePlainSentence()
}//end class
