<?php

/**
 * One consultation schema pair, as the merged register ships it.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/one-consultation-schema/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Service\SettingsService;
use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for one-consultation-schema.
 *
 * @spec openspec/specs/one-consultation-schema/spec.md
 */
class OneConsultationSchemaRegisterTest extends TestCase {

	private const BODY = '0b1c2d3e-0000-4000-8000-000000000021';

	private const COMMITTEE = '0b1c2d3e-0000-4000-8000-000000000022';

	private const CONSULTATION = '0b1c2d3e-0000-4000-8000-000000000023';

	/**
	 * The schema keys of the retired consultation schemas.
	 *
	 * @var list<string>
	 */
	private const RETIRED = ['Adviesaanvraag', 'Advies', 'Zienswijzeronde', 'Zienswijze', 'MemberConsultation', 'MemberConsultationResponse'];

	/**
	 * The merged schemas keyed by component name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function schemas(): array {
		return (SettingsService::shippedRegisterDescriptor()['components']['schemas'] ?? []);

	}//end schemas()

	/**
	 * A consultation payload that fits the schema.
	 *
	 * @param array<string,mixed> $extra Extra properties.
	 *
	 * @return array<string,mixed> The payload.
	 */
	private static function consultation(array $extra=[]): array {
		return array_merge(
			[
				'subject'    => 'Concept-woonvisie',
				'askingBody' => self::BODY,
				'deadline'   => '2026-06-15T12:00:00Z',
				'lifecycle'  => 'open',
			],
			$extra
		);

	}//end consultation()

	/**
	 * Scenario: A works council records a constituency poll. The poll fits the
	 * generic consultation, and no other active schema models a consultation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/one-consultation-schema/spec.md#requirement-one-pair-of-schemas-models-being-asked-and-answering
	 */
	public function testAConstituencyPollIsAGenericConsultation(): void {
		$poll = self::consultation(['question' => 'Steunt u de nieuwe roosterregeling?', 'audienceType' => 'user-group', 'audienceGroup' => 'achterban', 'binding' => false]);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governance-consultation', payload: $poll));

		foreach (self::RETIRED as $key) {
			self::assertFalse(self::schemas()[$key]['x-openregister']['active'], $key . ' must not be an active second consultation schema');
		}

	}//end testAConstituencyPollIsAGenericConsultation()

	/**
	 * Scenario: A board records a formal advice request. A binding consultation of
	 * an advisory committee fits, and the committee's advice fits as a response
	 * that references it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/one-consultation-schema/spec.md#requirement-one-pair-of-schemas-models-being-asked-and-answering
	 */
	public function testAFormalAdviceIsABindingConsultationAndItsResponse(): void {
		$request = self::consultation(['audienceType' => 'bodies', 'audienceBody' => self::COMMITTEE, 'binding' => true]);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governance-consultation', payload: $request));

		$advice = ['consultation' => self::CONSULTATION, 'respondentBody' => self::COMMITTEE, 'position' => 'positive', 'text' => 'Positief advies.', 'status' => 'submitted'];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governance-consultation-response', payload: $advice));
		self::assertSame('governance-consultation', MergedRegisterSchema::forSlug(slug: 'governance-consultation-response')['properties']['consultation']['$ref']);

	}//end testAFormalAdviceIsABindingConsultationAndItsResponse()

	/**
	 * Scenario: An operator finds every binding consultation. Binding is a
	 * boolean property defaulting to false, so a filter on it splits formal
	 * instruments from informal polls.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/one-consultation-schema/spec.md#requirement-binding-is-a-field-not-a-schema-boundary
	 */
	public function testBindingIsAFilterableBoolean(): void {
		$binding = MergedRegisterSchema::forSlug(slug: 'governance-consultation')['properties']['binding'];
		self::assertSame(['boolean', false], [$binding['type'], $binding['default']]);

		$formal   = self::consultation(['binding' => true]);
		$informal = self::consultation(['binding' => false]);
		$listed   = array_filter([$formal, $informal], static fn (array $row): bool => $row['binding'] === true);
		self::assertSame([$formal], array_values($listed));

	}//end testBindingIsAFilterableBoolean()

	/**
	 * Scenario: An organisation uses its own word. The subject type is a free
	 * string, so any word fits without a schema change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/one-consultation-schema/spec.md#requirement-the-subject-vocabulary-is-configuration
	 */
	public function testTheSubjectTypeIsAFreeString(): void {
		$subjectType = MergedRegisterSchema::forSlug(slug: 'governance-consultation')['properties']['subjectType'];
		self::assertSame('string', $subjectType['type']);
		self::assertArrayNotHasKey('enum', $subjectType);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governance-consultation', payload: self::consultation(['subjectType' => 'kadernota-ronde'])));

	}//end testTheSubjectTypeIsAFreeString()

	/**
	 * Scenario: The works-council request still resolves. Its constituency
	 * consultation references the generic consultation, an active schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/one-consultation-schema/spec.md#requirement-nothing-references-a-retired-schema
	 */
	public function testTheWorksCouncilRequestReferencesTheLiveSchema(): void {
		$reference = self::schemas()['ConsultationRequest']['properties']['constituencyConsultation'];
		self::assertSame(['uuid', 'governance-consultation'], [$reference['format'], $reference['$ref']]);
		self::assertTrue(MergedRegisterSchema::forSlug(slug: 'governance-consultation')['x-openregister']['active']);

	}//end testTheWorksCouncilRequestReferencesTheLiveSchema()

	/**
	 * Scenario: The old schemas still hold their rows. Every retired schema stays
	 * declared, inactive and soft-deleting, so its rows stay readable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/one-consultation-schema/spec.md#requirement-the-superseded-schemas-are-kept-not-deleted
	 */
	public function testTheRetiredSchemasAreKeptInactiveAndNeverHardDeleted(): void {
		foreach (self::RETIRED as $key) {
			self::assertArrayHasKey($key, self::schemas());
			self::assertSame(
				['active' => false, 'hardDelete' => false],
				array_intersect_key(self::schemas()[$key]['x-openregister'], ['active' => 0, 'hardDelete' => 0]),
				$key
			);
			self::assertNotSame([], (self::schemas()[$key]['properties'] ?? []), $key . ' keeps its properties');
		}

	}//end testTheRetiredSchemasAreKeptInactiveAndNeverHardDeleted()
}//end class
