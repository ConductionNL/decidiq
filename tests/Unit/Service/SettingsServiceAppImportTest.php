<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value {
	if (class_exists(AppImport::class) === false) {
		/**
		 * Test double of OpenRegister's import value object (same constructor).
		 */
		final class AppImport {
			public function __construct(
				public readonly string $appId,
				public readonly array $data,
				public readonly string $version,
				public readonly bool $force,
			) {
			}
		}
	}
}

namespace OCA\Decidiq\Tests\Unit\Service {

	use OCA\Decidiq\Service\SettingsService;
	use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
	use PHPUnit\Framework\Attributes\CoversClass;
	use PHPUnit\Framework\TestCase;
	use ReflectionMethod;

	/**
	 * SettingsService hands the register import to importApp(AppImport) when OpenRegister
	 * offers it, and to importFromApp(..., force) when it does not.
	 *
	 * @spec openspec/specs/app-foundation/spec.md#requirement-register-import-on-install
	 */
	#[CoversClass(SettingsService::class)]
	final class SettingsServiceAppImportTest extends TestCase {

		private const IMPORT = ['appId' => 'decidiq', 'data' => ['info' => ['version' => '2.0.0']], 'version' => '2.0.0', 'force' => true];

		/**
		 * Call the private import step on a service built without its collaborators.
		 *
		 * @param object $importer The OpenRegister importer double.
		 *
		 * @return array The importer's result.
		 */
		private function import(object $importer): array {
			$service = (new \ReflectionClass(SettingsService::class))->newInstanceWithoutConstructor();
			return (new ReflectionMethod(SettingsService::class, 'importIntoOpenRegister'))->invoke($service, $importer, self::IMPORT);
		}

		public function testANewOpenRegisterGetsTheImportValueObject(): void {
			$importer = new class {
				public ?AppImport $seen = null;

				public function importApp(AppImport $import): array {
					$this->seen = $import;
					return ['registers' => [1]];
				}

				public function importFromApp(string $appId, array $data, string $version, bool $force = false): array {
					throw new \LogicException('the deprecated call must not be used');
				}
			};

			$this->assertSame(['registers' => [1]], $this->import($importer));
			$this->assertSame('decidiq', $importer->seen->appId);
			$this->assertSame('2.0.0', $importer->seen->version);
			$this->assertTrue($importer->seen->force);
		}

		public function testAnOlderOpenRegisterGetsTheNamedArgumentCall(): void {
			$importer = new class {
				public array $seen = [];

				public function importFromApp(string $appId, array $data, string $version, bool $force = false): array {
					$this->seen = ['appId' => $appId, 'version' => $version, 'force' => $force];
					return ['schemas' => [1]];
				}
			};

			$this->assertSame(['schemas' => [1]], $this->import($importer));
			$this->assertSame(['appId' => 'decidiq', 'version' => '2.0.0', 'force' => true], $importer->seen);
		}
	}
}
