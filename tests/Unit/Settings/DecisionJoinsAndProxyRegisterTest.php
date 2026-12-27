<?php

/**
 * Register test: decision joins, the Membership and Person references, proxy status and slug hygiene.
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
 * The shipped register declares the decision joins, the retargeted references, the proxy
 * status, the inactive board proxy and the kebab-case slugs the data-model spec names.
 *
 * @spec openspec/specs/schemas-and-data-model/spec.md
 */
class DecisionJoinsAndProxyRegisterTest extends TestCase {

	/**
	 * Scenarios of REQ-SDM-022: meeting and agendaItem are optional, facetable references.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-022-decision-declares-its-meeting-and-agendaitem-joins
	 */
	public function testADecisionDeclaresItsMeetingAndAgendaItemJoins(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'decision');
		self::assertNotSame([], $schema);

		self::assertSame('Meeting', $schema['properties']['meeting']['$ref']);
		self::assertTrue($schema['properties']['meeting']['facetable']);
		self::assertSame('agenda-item', $schema['properties']['agendaItem']['$ref']);
		self::assertTrue($schema['properties']['agendaItem']['facetable']);

		self::assertNotContains('meeting', (array)($schema['required'] ?? []));
		self::assertNotContains('agendaItem', (array)($schema['required'] ?? []));

	}//end testADecisionDeclaresItsMeetingAndAgendaItemJoins()

	/**
	 * Scenario of REQ-SDM-022: an undeclared field is refused, a declared join is accepted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-022-decision-declares-its-meeting-and-agendaitem-joins
	 */
	public function testADecisionWithAMeetingReferenceFitsTheSchema(): void {
		$schema   = MergedRegisterSchema::forSlug(slug: 'decision');
		$required = [];
		foreach ((array)($schema['required'] ?? []) as $name) {
			$required[(string)$name] = 'x';
		}

		$payload = ($required + ['meeting' => '11111111-1111-4111-8111-111111111111']);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'decision', payload: $payload));

		$payload['meetingTypo'] = 'x';
		self::assertSame(['undeclared property meetingTypo'], MergedRegisterSchema::violations(slug: 'decision', payload: $payload));

	}//end testADecisionWithAMeetingReferenceFitsTheSchema()

	/**
	 * Scenario of REQ-SDM-023: boardMember references a Membership.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-023-conflictofinterest-boardmember-references-membership-not-the-participant-shim
	 */
	public function testAConflictOfInterestBoardMemberReferencesAMembership(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'conflict-of-interest');

		self::assertSame('Membership', $schema['properties']['boardMember']['$ref']);
		self::assertNotSame('Participant', $schema['properties']['boardMember']['$ref']);

	}//end testAConflictOfInterestBoardMemberReferencesAMembership()

	/**
	 * Scenario of REQ-SDM-024: grantor and holder reference a Person and the status is an enum.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-024-proxyauthorization-references-person-gains-proxystatus-boardproxy-is-retired
	 */
	public function testAProxyAuthorizationReferencesPersonsAndCarriesAProxyStatus(): void {
		$props = MergedRegisterSchema::forSlug(slug: 'proxy-authorization')['properties'];

		self::assertSame('Person', $props['grantor']['$ref']);
		self::assertSame('Person', $props['holder']['$ref']);
		self::assertSame(['pending-approval', 'active', 'suspended', 'revoked'], $props['proxyStatus']['enum']);
		self::assertSame('pending-approval', $props['proxyStatus']['default']);

	}//end testAProxyAuthorizationReferencesPersonsAndCarriesAProxyStatus()

	/**
	 * Scenario of REQ-SDM-024: BoardProxy is inactive but still present.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-024-proxyauthorization-references-person-gains-proxystatus-boardproxy-is-retired
	 */
	public function testTheBoardProxySchemaIsInactiveButNotRemoved(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'board-proxy');

		self::assertNotSame([], $schema);
		self::assertFalse($schema['x-openregister']['active']);

	}//end testTheBoardProxySchemaIsInactiveButNotRemoved()

	/**
	 * Scenario of REQ-SDM-025: currentEffectiveDate is an optional nullable date.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-025-governingdocument-carries-a-current-in-force-convenience-property
	 */
	public function testAGoverningDocumentCurrentEffectiveDateIsAnOptionalNullableDate(): void {
		$schema   = MergedRegisterSchema::forSlug(slug: 'governing-document');
		$property = $schema['properties']['currentEffectiveDate'];

		self::assertSame('date', $property['format']);
		self::assertTrue($property['nullable']);
		self::assertTrue($property['facetable']);
		self::assertNotContains('currentEffectiveDate', (array)($schema['required'] ?? []));

	}//end testAGoverningDocumentCurrentEffectiveDateIsAnOptionalNullableDate()

	/**
	 * Scenarios of REQ-SDM-026: the two schemas resolve under their kebab-case slug only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-026-slug-hygiene-advice-request-and-proxy-authorization
	 */
	public function testTheRenamedSchemasResolveUnderTheirKebabCaseSlug(): void {
		self::assertNotSame([], MergedRegisterSchema::forSlug(slug: 'advice-request'));
		self::assertNotSame([], MergedRegisterSchema::forSlug(slug: 'proxy-authorization'));
		self::assertSame([], MergedRegisterSchema::forSlug(slug: 'adviceRequest'));
		self::assertSame([], MergedRegisterSchema::forSlug(slug: 'proxyAuthorization'));

	}//end testTheRenamedSchemasResolveUnderTheirKebabCaseSlug()

	/**
	 * Scenarios of REQ-SDM-026: no manifest page or widget names a schema by its old camelCase
	 * slug, while the works-council quick filter on the `type` value adviceRequest stays.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-026-slug-hygiene-advice-request-and-proxy-authorization
	 */
	public function testNoManifestNamesTheOldSlugsAndTheConsultationFilterStays(): void {
		$root  = dirname(__DIR__, 3);
		$files = array_merge([$root . '/src/manifest.json'], (glob($root . '/src/manifest.d/*.json') ?: []));
		foreach ($files as $file) {
			$text = (string)file_get_contents($file);
			self::assertDoesNotMatchRegularExpression('/"schema"\s*:\s*"(adviceRequest|proxyAuthorization)"/', $text, basename($file));
		}

		$consultation = (string)file_get_contents($root . '/src/manifest.d/works-council-consultation.json');
		self::assertMatchesRegularExpression('/"filter"\s*:\s*\{\s*"type"\s*:\s*"adviceRequest"\s*\}/', $consultation);

	}//end testNoManifestNamesTheOldSlugsAndTheConsultationFilterStays()
}//end class
