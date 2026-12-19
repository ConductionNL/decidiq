<?php

/**
 * Unit tests for the RequiresReadableRestriction trait: a restriction the
 * caller cannot read is refused as not found.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-004-opheffing-workflow-routing-into-the-normal-publication-machinery
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\ConfidentialityImposeRefusedException;
use OCA\Decidiq\Service\RequiresReadableRestriction;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RequiresReadableRestrictionTest extends TestCase {

	/**
	 * A readable restriction is returned, loaded as the caller from the host's schema.
	 *
	 * @return void
	 */
	public function testReturnsTheReadableRestriction(): void {
		$host = $this->host(answer: ['id' => 'r-1', 'status' => 'active']);
		$this->assertSame(['id' => 'r-1', 'status' => 'active'], $host->read(id: 'r-1'));
		$this->assertSame([['r-1', 'confidentiality-restriction', true]], $host->calls);
	}//end testReturnsTheReadableRestriction()

	/**
	 * Null (not readable) is refused as 404.
	 *
	 * @return void
	 */
	public function testNullIsRefusedAsNotFound(): void {
		$this->assertRefused(host: $this->host(answer: null));
	}//end testNullIsRefusedAsNotFound()

	/**
	 * An exception from OpenRegister is refused as 404 as well, not passed on.
	 *
	 * @return void
	 */
	public function testExceptionIsRefusedAsNotFound(): void {
		$this->assertRefused(host: $this->host(answer: new RuntimeException('forbidden')));
	}//end testExceptionIsRefusedAsNotFound()

	/**
	 * Assert the host refuses with a 404 ConfidentialityImposeRefusedException.
	 *
	 * @param object $host The trait host
	 *
	 * @return void
	 */
	private function assertRefused(object $host): void {
		try {
			$host->read(id: 'r-2');
			$this->fail('Expected a refusal.');
		} catch (ConfidentialityImposeRefusedException $e) {
			$this->assertSame('The restriction was not found.', $e->getMessage());
			$this->assertSame(404, $e->getStatus());
		}
	}//end assertRefused()

	/**
	 * A class using the trait whose load() answers with the given value or throws it.
	 *
	 * @param array<string, mixed>|RuntimeException|null $answer What load() gives
	 *
	 * @return object
	 */
	private function host(array|RuntimeException|null $answer): object {
		return new class($answer) {
			use RequiresReadableRestriction;

			public const SCHEMA = 'confidentiality-restriction';

			/**
			 * @var list<array{0: string, 1: string, 2: bool}>
			 */
			public array $calls = [];

			/**
			 * @param array<string, mixed>|RuntimeException|null $answer What load() gives
			 */
			public function __construct(private readonly array|RuntimeException|null $answer) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function read(string $id): array {
				return $this->readable(id: $id);
			}

			/**
			 * @return array<string, mixed>|null
			 */
			private function load(string $id, string $schema, bool $asCaller): ?array {
				$this->calls[] = [$id, $schema, $asCaller];
				if ($this->answer instanceof RuntimeException) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
	}//end host()
}//end class
