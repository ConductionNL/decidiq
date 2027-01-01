<?php

/**
 * Unit tests for AppointmentMemberships: a failing save never breaks the
 * enactment, and is logged.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AppointmentMemberships;
use OCA\Decidiq\Service\DecisionContextResolver;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Materialising memberships is fail-soft.
 */
#[CoversClass(\OCA\Decidiq\Service\AppointmentMemberships::class)]
#[UsesClass(\OCA\Decidiq\Service\AppointmentPositionHolds::class)]
#[UsesClass(\OCA\Decidiq\Service\DecisionContextResolver::class)]
class AppointmentMembershipsTest extends TestCase {

	/**
	 * A membership that cannot be saved is logged, and the decision is not touched.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedNotThrown(): void {
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->with(
			['role' => 'wethouder', 'startDate' => '2026-12-01', 'governanceBody' => 'body-college', 'person' => 'p-1']
		)->willThrowException(new \RuntimeException('validation failed'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Decidiq: decision enacted but appointment Membership materialization failed',
			['id' => 'dec-1', 'exception' => 'validation failed']
		);

		$memberships = new AppointmentMemberships(objectService: $objects, logger: $logger, contextResolver: new DecisionContextResolver(logger: $logger));
		$memberships->materialize(
			decision: [
				'candidates'  => [['person' => 'p-1']],
				'targetRole'  => 'wethouder',
				'targetBody'  => 'body-college',
				'enactedAt'   => '2026-12-01',
			],
			decisionId: 'dec-1'
		);
	}//end testAFailingSaveIsLoggedNotThrown()

	/**
	 * Every candidate gets a membership; positions pair by index, and the ids go back onto the decision.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-management/spec.md#scenario-an-external-not-yet-registered-candidate-is-materialized-by-name
	 * @spec openspec/specs/decision-management/spec.md#scenario-multiple-candidates-for-multiple-posts-pair-by-index
	 */
	public function testEveryCandidateGetsAMembershipPairedWithAPositionAndTheIdsGoBackOnTheDecision(): void {
		$saved = [];
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved): ObjectEntityInterface {
				$saved[] = [$options->target->schema, $options->uuid, $object];
				$id = 'm-' . count($saved);

				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn(['id' => $id]);

				return $entity;
			}
		);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$memberships = new AppointmentMemberships(objectService: $objects, logger: $logger, contextResolver: new DecisionContextResolver(logger: $logger));
		$memberships->materialize(
			decision: [
				'candidates'  => [['person' => ['id' => 'p-1']], ['externalName' => 'Jansen']],
				'targetRole'  => 'wethouder',
				'targetBody'  => ['id' => 'body-college'],
				'targetPosts' => ['post-a', 'post-b'],
				'enactedAt'   => '2026-12-01',
			],
			decisionId: 'dec-1'
		);

		$this->assertSame(
			['membership', null, ['role' => 'wethouder', 'startDate' => '2026-12-01', 'governanceBody' => 'body-college', 'person' => 'p-1']],
			$saved[0]
		);
		$this->assertSame('position-hold', $saved[1][0]);
		$this->assertSame('m-1', $saved[1][2]['membership']);
		$this->assertSame('post-a', $saved[1][2]['position']);
		$this->assertSame('dec-1', $saved[1][2]['appointedBy']);
		$this->assertSame(
			['membership', null, ['role' => 'wethouder', 'startDate' => '2026-12-01', 'governanceBody' => 'body-college', 'label' => 'Jansen']],
			$saved[2]
		);
		$this->assertSame('post-b', $saved[3][2]['position']);
		$this->assertSame('m-3', $saved[3][2]['membership']);
		$this->assertSame(['m-1', 'm-3'], $saved[4][2]['appointedMemberships']);
		$this->assertSame(['decision', 'dec-1'], [$saved[4][0], $saved[4][1]]);
	}//end testEveryCandidateGetsAMembershipPairedWithAPositionAndTheIdsGoBackOnTheDecision()

	/**
	 * A decision that already holds its memberships is left alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-management/spec.md#scenario-materialization-does-not-run-twice
	 */
	public function testADecisionWithMembershipsAlreadyIsNotMaterialisedTwice(): void {
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');
		$logger = $this->createMock(type: LoggerInterface::class);

		$memberships = new AppointmentMemberships(objectService: $objects, logger: $logger, contextResolver: new DecisionContextResolver(logger: $logger));
		$memberships->materialize(
			decision: ['candidates' => [['person' => 'p-1']], 'appointedMemberships' => ['m-0']],
			decisionId: 'dec-1'
		);
	}//end testADecisionWithMembershipsAlreadyIsNotMaterialisedTwice()

	/**
	 * A decision without candidates writes nothing.
	 *
	 * @return void
	 */
	public function testADecisionWithoutCandidatesWritesNothing(): void {
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');
		$logger = $this->createMock(type: LoggerInterface::class);

		$memberships = new AppointmentMemberships(objectService: $objects, logger: $logger, contextResolver: new DecisionContextResolver(logger: $logger));
		$memberships->materialize(decision: ['candidates' => []], decisionId: 'dec-1');
	}//end testADecisionWithoutCandidatesWritesNothing()

	/**
	 * A decision with candidates but no target body stores nothing and says why.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-015-a-membership-always-has-a-body
	 */
	public function testADecisionWithoutATargetBodyStoresNothingAndLogsWhy(): void {
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Decidiq: decision enacted with candidates but no target body; no memberships were stored',
			['id' => 'dec-1']
		);

		$memberships = new AppointmentMemberships(objectService: $objects, logger: $logger, contextResolver: new DecisionContextResolver(logger: $logger));
		$memberships->materialize(
			decision: ['candidates' => [['person' => 'p-1']], 'targetRole' => 'wethouder', 'enactedAt' => '2026-12-01'],
			decisionId: 'dec-1'
		);
	}//end testADecisionWithoutATargetBodyStoresNothingAndLogsWhy()
}//end class
