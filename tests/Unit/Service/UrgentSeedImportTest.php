<?php

/**
 * Unit tests for UrgentSeedImport: the import runs inside SeedUrgencyGrants
 * when the container holds it, and as is when the container does not.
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
 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\SeedUrgencyGrants;
use OCA\Decidiq\Service\UrgentSeedImport;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

final class UrgentSeedImportTest extends TestCase {

	/**
	 * With SeedUrgencyGrants in the container the import is handed to it with the descriptor.
	 *
	 * @return void
	 */
	public function testTheImportRunsInsideTheGrantsWhenTheContainerHoldsThem(): void {
		$descriptor = ['decisions' => [['id' => 'd-1']]];
		$import     = static fn (): string => 'imported';

		$grants = $this->createMock(SeedUrgencyGrants::class);
		$grants->expects($this->once())
			->method('during')
			->with($descriptor, $import)
			->willReturn('imported inside grants');

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($grants);

		$result = (new UrgentSeedImport())->run($container, $descriptor, $import);

		$this->assertSame('imported inside grants', $result);
	}//end testTheImportRunsInsideTheGrantsWhenTheContainerHoldsThem()

	/**
	 * A container that cannot give the service runs the import as is.
	 *
	 * @return void
	 */
	public function testTheImportRunsAsIsWhenTheContainerCannotGiveTheGrants(): void {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no such service'));

		$result = (new UrgentSeedImport())->run($container, [], static fn (): string => 'plain import');

		$this->assertSame('plain import', $result);
	}//end testTheImportRunsAsIsWhenTheContainerCannotGiveTheGrants()

	/**
	 * Something else under that id (not the service) is ignored and the import runs as is.
	 *
	 * @return void
	 */
	public function testAWrongKindOfServiceIsIgnored(): void {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());

		$result = (new UrgentSeedImport())->run($container, [], static fn (): int => 42);

		$this->assertSame(42, $result);
	}//end testAWrongKindOfServiceIsIgnored()
}//end class
