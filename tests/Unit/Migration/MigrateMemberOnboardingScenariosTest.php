<?php

/**
 * Scenarios of member-onboarding-in-plain-words on the repair step that copies
 * the onboarding rows onto the schema named in plain words.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Migration;

use OCA\Decidiq\Migration\MigrateMemberOnboarding;
use OCA\Decidiq\Service\SettingsService;
use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * MigrateMemberOnboarding over an in-memory store.
 *
 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
 */
class MigrateMemberOnboardingScenariosTest extends TestCase {

	/**
	 * The migration over a store holding one sworn-in onboarding row.
	 *
	 * @return array{0: MigrateMemberOnboarding, 1: object}
	 */
	private function migration(): array {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$store = $this->makeObjectService(
			onboardings: [
				[
					'id' => 'traject-1',
					'person' => 'person-rachid',
					'targetBody' => 'body-raad',
					'trigger' => 'council-turnover-batch',
					'beëdigingsType' => 'oath',
					'swearingInDate' => '2026-03-30',
					'lifecycle' => 'completed',
				],
			],
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);

		return [new MigrateMemberOnboarding($settings, $container, $this->createMock(LoggerInterface::class)), $store];
	}//end migration()

	/**
	 * Scenario: A value lands on a declared property. The beëdigingsType lands on
	 * installationType, the date on installedOn, and every written key is one the
	 * target declares.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
	 */
	public function testAValueLandsOnADeclaredProperty(): void {
		[$migration, $store] = $this->migration();
		$migration->run(output: $this->createMock(IOutput::class));

		$saved = $store->savedFor('member-onboarding');
		self::assertCount(1, $saved);
		self::assertSame('oath', $saved[0]['installationType']);
		self::assertSame('2026-03-30', $saved[0]['installedOn']);
		self::assertArrayNotHasKey('beëdigingsType', $saved[0]);
		self::assertArrayNotHasKey('swearingInDate', $saved[0]);

		$declared = array_keys(MergedRegisterSchema::forSlug(slug: 'member-onboarding')['properties']);
		unset($saved[0]['id']);
		self::assertSame([], array_values(array_diff(array_keys($saved[0]), $declared)), 'no undeclared property is written');
	}//end testAValueLandsOnADeclaredProperty()

	/**
	 * Scenario: The step runs twice. A second run copies nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
	 */
	public function testTheStepRunsTwice(): void {
		[$migration, $store] = $this->migration();
		$migration->run(output: $this->createMock(IOutput::class));
		$migration->run(output: $this->createMock(IOutput::class));

		self::assertCount(1, $store->savedFor('member-onboarding'));
	}//end testTheStepRunsTwice()

	/**
	 * Both renamed schemas declare the origin the step reads back, or OpenRegister
	 * would discard it and every run would copy every record again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
	 */
	public function testBothTargetsDeclareTheOrigin(): void {
		foreach (['member-onboarding', 'member-offboarding'] as $slug) {
			self::assertArrayHasKey('migratedFromObject', MergedRegisterSchema::forSlug(slug: $slug)['properties'], $slug);
		}
	}//end testBothTargetsDeclareTheOrigin()

	/**
	 * Scenario: A company admits a director. Joining a board is a member
	 * onboarding with an installation date and an installation type, in those words.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
	 */
	public function testACompanyAdmitsADirector(): void {
		$payload = [
			'person' => 'person-director',
			'targetBody' => 'body-rvb',
			'targetRole' => 'member',
			'trigger' => 'appointment',
			'steps' => [],
			'lifecycle' => 'started',
			'installedOn' => '2027-01-04',
			'installationType' => 'appointment-by-shareholders',
		];

		self::assertSame([], MergedRegisterSchema::violations(slug: 'member-onboarding', payload: $payload));
	}//end testACompanyAdmitsADirector()

	/**
	 * Scenario: An anonymous visitor asks for the collection. The schema's own
	 * authorization block decides, and it names authenticated.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
	 */
	public function testTheCollectionIsForAuthenticatedReaders(): void {
		foreach (['member-onboarding', 'member-offboarding'] as $slug) {
			$read = MergedRegisterSchema::forSlug(slug: $slug)['authorization']['read'];
			self::assertSame(['authenticated'], $read, $slug);
			self::assertNotContains('public', $read);
		}
	}//end testTheCollectionIsForAuthenticatedReaders()

	/**
	 * An in-memory object service.
	 *
	 * @param array<int,array<string,mixed>> $onboardings Legacy onboarding rows.
	 *
	 * @return object
	 */
	private function makeObjectService(
		array $onboardings = [],
	): object {
		return new class($onboardings) {
			/**
			 * The schema currently selected.
			 *
			 * @var string
			 */
			private string $currentSchema = '';

			/**
			 * Saves, as [schema, payload] pairs.
			 *
			 * @var array<int,array{0:string,1:array<string,mixed>}>
			 */
			public array $saves = [];

			/**
			 * Constructor.
			 *
			 * @param array<int,array<string,mixed>> $onboardings Legacy onboarding rows.
			 *
			 * @return void
			 */
			public function __construct(
				private array $onboardings,
			) {
			}//end __construct()

			/**
			 * Payloads saved for one schema, each carrying the id it was given.
			 *
			 * @param string $schema The schema slug.
			 *
			 * @return array<int,array<string,mixed>> The payloads.
			 */
			public function savedFor(string $schema): array {
				$out = [];
				foreach ($this->saves as $index => $save) {
					if ($save[0] === $schema) {
						$out[] = ($save[1] + ['id' => $schema . '-' . ($index + 1)]);
					}
				}

				return $out;
			}//end savedFor()

			/**
			 * Run an operation as the system user.
			 *
			 * @param callable $operation The operation to run.
			 *
			 * @return mixed The operation's result.
			 */
			public function runAsSystem(callable $operation): mixed {
				return $operation();
			}//end runAsSystem()

			/**
			 * Select the register.
			 *
			 * @param string $register The register slug.
			 *
			 * @return void
			 */
			public function setRegister(string $register): void {
			}//end setRegister()

			/**
			 * Select the schema.
			 *
			 * @param string $schema The schema slug.
			 *
			 * @return void
			 */
			public function setSchema(string $schema): void {
				$this->currentSchema = $schema;

			}//end setSchema()

			/**
			 * Return the rows for the selected schema.
			 *
			 * @param array<string,mixed> $filters Slug lookups.
			 *
			 * @return array<int,array<string,mixed>> The rows.
			 */
			public function findAll(array $filters = []): array {
				// A slug lookup goes through `@self`, for any schema: every `$ref`
				// property declares `format: uuid`, so a seeded slug must be
				// resolved before it is written.
				$slug = (string)($filters['filters']['@self']['slug'] ?? '');
				if ($slug !== '') {
					return [['id' => 'uuid-of-' . $slug]];
				}

				$saved = [];
				foreach ($this->saves as $index => $save) {
					if ($save[0] === $this->currentSchema) {
						$saved[] = ($save[1] + ['id' => $this->currentSchema . '-' . ($index + 1)]);
					}
				}

				return match ($this->currentSchema) {
					'onboarding-traject' => $this->onboardings,
					'member-onboarding' => $saved,
					default => [],
				};

			}//end findAll()

			/**
			 * Record a save, and hand back an object carrying an id.
			 *
			 * @param string $register The register slug.
			 * @param string $schema The schema slug.
			 * @param array<string,mixed> $object The payload.
			 *
			 * @return array<string,mixed> The saved object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				// OpenRegister stores only the properties a schema declares
				// (MagicMapper::prepareObjectDataForTable), so neither does this store.
				$declared = (MergedRegisterSchema::forSlug(slug: $schema)['properties'] ?? []);
				if ($declared !== []) {
					$object = array_intersect_key($object, $declared);
				}

				$this->saves[] = [$schema, $object];

				return ($object + ['id' => $schema . '-' . count($this->saves)]);
			}//end saveObject()
		};

	}//end makeObjectService()
}//end class
