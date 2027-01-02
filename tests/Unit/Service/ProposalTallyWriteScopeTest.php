<?php

/**
 * Unit tests for ProposalTallyWriteScope.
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
 * @spec openspec/specs/citizen-participation/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ProposalTallyWriteScope;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProposalTallyWriteScopeTest extends TestCase {

	public function testScopeIsClosedOutsideARun(): void {
		$this->assertFalse((new ProposalTallyWriteScope())->isOpen());

	}//end testScopeIsClosedOutsideARun()

	public function testScopeIsOpenInsideRunAndSeenByOtherInstances(): void {
		$scope   = new ProposalTallyWriteScope();
		$other   = new ProposalTallyWriteScope();
		$results = [];

		$scope->run(write: function () use ($scope, $other, &$results): void {
			$results = [$scope->isOpen(), $other->isOpen()];
		});

		$this->assertSame([true, true], $results);
		$this->assertFalse($other->isOpen());

	}//end testScopeIsOpenInsideRunAndSeenByOtherInstances()

	public function testRunReturnsWhatTheWriteReturned(): void {
		$scope = new ProposalTallyWriteScope();

		$this->assertSame('saved', $scope->run(write: fn (): string => 'saved'));

	}//end testRunReturnsWhatTheWriteReturned()

	public function testScopeClosesAgainWhenTheWriteThrows(): void {
		$scope = new ProposalTallyWriteScope();

		try {
			$scope->run(write: function (): void {
				throw new RuntimeException('save failed');
			});
			$this->fail('The exception must propagate.');
		} catch (RuntimeException $exception) {
			$this->assertSame('save failed', $exception->getMessage());
		}

		$this->assertFalse($scope->isOpen());

	}//end testScopeClosesAgainWhenTheWriteThrows()

	public function testNestedRunsKeepTheScopeOpenUntilTheOutermostEnds(): void {
		$scope = new ProposalTallyWriteScope();
		$seen  = [];

		$scope->run(write: function () use ($scope, &$seen): void {
			$scope->run(write: fn (): null => null);
			$seen[] = $scope->isOpen();
		});
		$seen[] = $scope->isOpen();

		$this->assertSame([true, false], $seen);

	}//end testNestedRunsKeepTheScopeOpenUntilTheOutermostEnds()

	public function testSaveProposalSavesInsideTheScopeToTheBudgetProposalSchema(): void {
		$proposal = ['title' => 'Bike shelter', 'votesFor' => 3];
		$service  = new class() {

			public ?array $saved = null;

			public mixed $options = null;

			public ?bool $openDuringSave = null;

			public function saveObject(array $object, mixed $options): string {
				$this->saved          = $object;
				$this->options        = $options;
				$this->openDuringSave = (new ProposalTallyWriteScope())->isOpen();
				return 'entity';
			}
		};

		$result = ProposalTallyWriteScope::saveProposal(objectService: $service, proposal: $proposal);

		$this->assertSame('entity', $result);
		$this->assertSame($proposal, $service->saved);
		$this->assertTrue($service->openDuringSave);
		$this->assertNotNull($service->options);
		$this->assertFalse((new ProposalTallyWriteScope())->isOpen());

	}//end testSaveProposalSavesInsideTheScopeToTheBudgetProposalSchema()
}//end class
