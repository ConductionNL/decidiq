<?php

/**
 * Unit tests for QuorumVerificationService.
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
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-2.4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\QuorumVerificationService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Tests for QuorumVerificationService.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-2.4
 */
class QuorumVerificationServiceTest extends TestCase {

	/**
	 * Build a service backed by stubbed ObjectService that returns the given
	 * meeting + member rows.
	 *
	 * @param array<string, mixed> $meeting Meeting row keyed under its id
	 * @param array<int, array<string, mixed>> $members BoardMember rows
	 *
	 * @return QuorumVerificationService
	 */
	private function makeService(array $meeting, array $members): QuorumVerificationService {
		$logger = $this->createMock(LoggerInterface::class);

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($meeting): ?ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'meeting' && (string)$id === (string)($meeting['id'] ?? '')) {
					$entity = $this->createMock(ObjectEntity::class);
					$entity->method('jsonSerialize')->willReturn($meeting);
					return $entity;
				}
				return null;
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use ($members): array {
				return $members;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new QuorumVerificationService($container, $logger);
	}//end makeService()

	/**
	 * Simple-majority quorum: 5 members, 3 present (in-person/remote/proxy) → met.
	 *
	 * @return void
	 */
	public function testSimpleMajorityMet(): void {
		$meeting = [
			'id' => 'm1',
			'boardIntegration' => 'b1',
			'quorumRule' => 'simple-majority',
			'attendance' => [
				['boardMemberKoppeling' => 'p1', 'mode' => 'in-person'],
				['boardMemberKoppeling' => 'p2', 'mode' => 'remote'],
				['boardMemberKoppeling' => 'p3', 'mode' => 'proxy'],
				['boardMemberKoppeling' => 'p4', 'mode' => 'absent'],
				['boardMemberKoppeling' => 'p5', 'mode' => 'absent'],
			],
		];

		$members = [
			['id' => 'p1', 'boardIntegration' => 'b1'],
			['id' => 'p2', 'boardIntegration' => 'b1'],
			['id' => 'p3', 'boardIntegration' => 'b1'],
			['id' => 'p4', 'boardIntegration' => 'b1'],
			['id' => 'p5', 'boardIntegration' => 'b1'],
		];

		$service = $this->makeService($meeting, $members);
		$quorum = $service->computeQuorum('m1');

		$this->assertSame(5, $quorum['total']);
		$this->assertSame(3, $quorum['present']);
		$this->assertSame(3, $quorum['threshold']);
		$this->assertTrue($quorum['met']);

	}//end testSimpleMajorityMet()

	/**
	 * Two-thirds threshold computed correctly: 7 members → ceil(14/3) = 5.
	 *
	 * @return void
	 */
	public function testTwoThirdsThresholdComputation(): void {
		$meeting = [
			'id' => 'm2',
			'boardIntegration' => 'b1',
			'quorumRule' => 'qualified-majority-two-thirds',
			'attendance' => [
				['boardMemberKoppeling' => 'p1', 'mode' => 'in-person'],
				['boardMemberKoppeling' => 'p2', 'mode' => 'in-person'],
				['boardMemberKoppeling' => 'p3', 'mode' => 'in-person'],
				['boardMemberKoppeling' => 'p4', 'mode' => 'absent'],
				['boardMemberKoppeling' => 'p5', 'mode' => 'absent'],
				['boardMemberKoppeling' => 'p6', 'mode' => 'absent'],
				['boardMemberKoppeling' => 'p7', 'mode' => 'absent'],
			],
		];

		$members = [];
		for ($i = 1; $i <= 7; $i++) {
			$members[] = ['id' => 'p' . $i, 'boardIntegration' => 'b1'];
		}

		$service = $this->makeService($meeting, $members);
		$quorum = $service->computeQuorum('m2');

		$this->assertSame(7, $quorum['total']);
		$this->assertSame(5, $quorum['threshold']);
		$this->assertSame(3, $quorum['present']);
		$this->assertFalse($quorum['met']);

	}//end testTwoThirdsThresholdComputation()

	/**
	 * Explicit `quorumRequired` overrides the rule-driven computation.
	 *
	 * @return void
	 */
	public function testExplicitQuorumRequiredOverridesRule(): void {
		$meeting = [
			'id' => 'm3',
			'boardIntegration' => 'b1',
			'quorumRule' => 'simple-majority',
			'quorumRequired' => 2,
			'attendance' => [
				['boardMemberKoppeling' => 'p1', 'mode' => 'in-person'],
				['boardMemberKoppeling' => 'p2', 'mode' => 'remote'],
				['boardMemberKoppeling' => 'p3', 'mode' => 'absent'],
				['boardMemberKoppeling' => 'p4', 'mode' => 'absent'],
				['boardMemberKoppeling' => 'p5', 'mode' => 'absent'],
			],
		];

		$members = [];
		for ($i = 1; $i <= 5; $i++) {
			$members[] = ['id' => 'p' . $i, 'boardIntegration' => 'b1'];
		}

		$service = $this->makeService($meeting, $members);
		$quorum = $service->computeQuorum('m3');

		$this->assertSame(2, $quorum['threshold']);
		$this->assertTrue($quorum['met']);

	}//end testExplicitQuorumRequiredOverridesRule()

	/**
	 * Missing meeting returns empty report and zero quorum.
	 *
	 * @return void
	 */
	public function testMissingMeetingProducesZeroQuorum(): void {
		$service = $this->makeService(['id' => 'other'], []);
		$quorum = $service->computeQuorum('not-found');

		$this->assertSame(0, $quorum['total']);
		$this->assertFalse($quorum['met']);

	}//end testMissingMeetingProducesZeroQuorum()

	/**
	 * Unanimous quorum requires all members present.
	 *
	 * @return void
	 */
	public function testUnanimousQuorumRule(): void {
		$meeting = [
			'id' => 'mu',
			'boardIntegration' => 'b1',
			'quorumRule' => 'unanimous',
			'attendance' => [
				['boardMemberKoppeling' => 'p1', 'mode' => 'in-person'],
				['boardMemberKoppeling' => 'p2', 'mode' => 'in-person'],
				['boardMemberKoppeling' => 'p3', 'mode' => 'in-person'],
			],
		];

		$members = [
			['id' => 'p1', 'boardIntegration' => 'b1'],
			['id' => 'p2', 'boardIntegration' => 'b1'],
			['id' => 'p3', 'boardIntegration' => 'b1'],
		];

		$service = $this->makeService($meeting, $members);
		$quorum = $service->computeQuorum('mu');

		$this->assertSame(3, $quorum['threshold']);
		$this->assertTrue($quorum['met']);

	}//end testUnanimousQuorumRule()

	/**
	 * Members of another board, non-array rows and entity rows are handled;
	 * an unknown attendance mode counts as absent; a three-quarters rule
	 * rounds up.
	 *
	 * @return void
	 */
	public function testMemberRowsAreFilteredAndNormalised(): void {
		$meeting = [
			'id' => 'mq',
			'boardIntegration' => 'b1',
			'quorumRule' => 'qualified-majority-three-quarters',
			'attendance' => [
				'not an entry',
				['mode' => 'in-person'],
				['boardMemberKoppeling' => 'p1', 'mode' => 'in-person'],
				['boardMemberKoppeling' => 'p2', 'mode' => 'teleported'],
				['boardMemberKoppeling' => 'p3'],
				['boardMemberKoppeling' => 'p9', 'mode' => 'in-person'],
			],
		];

		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['uuid' => 'p3', 'boardIntegration' => 'b1']);
		$members = [
			['id' => 'p1', 'boardIntegration' => 'b1'],
			['id' => 'p2'],
			$entity,
			'garbage',
			['id' => 'p9', 'boardIntegration' => 'b2'],
		];

		$report = $this->makeService($meeting, $members)->getAttendanceReport('mq');

		$this->assertSame(3, $report['total']);
		$this->assertSame(3, $report['threshold']);
		$this->assertSame(
			[
				['boardMemberKoppeling' => 'p1', 'status' => 'in-person'],
				['boardMemberKoppeling' => 'p2', 'status' => 'absent'],
				['boardMemberKoppeling' => 'p3', 'status' => 'absent'],
			],
			$report['members']
		);
		$this->assertFalse($this->makeService($meeting, $members)->computeQuorum('mq')['met']);
	}//end testMemberRowsAreFilteredAndNormalised()

	/**
	 * A meeting that names no board keeps every member row it is given.
	 *
	 * @return void
	 */
	public function testAMeetingWithoutABoardKeepsEveryRow(): void {
		$members = [['id' => 'p1', 'boardIntegration' => 'b1'], ['id' => 'p2', 'boardIntegration' => 'b2']];

		$report = $this->makeService(['id' => 'mn'], $members)->getAttendanceReport('mn');

		$this->assertSame(2, $report['total']);
	}//end testAMeetingWithoutABoardKeepsEveryRow()

	/**
	 * A board without members has a zero threshold and never meets quorum.
	 *
	 * @return void
	 */
	public function testAnEmptyBoardHasNoThreshold(): void {
		$quorum = $this->makeService(['id' => 'me', 'boardIntegration' => 'b1', 'quorumRequired' => 0], [])->computeQuorum('me');

		$this->assertSame(['total' => 0, 'present' => 0, 'threshold' => 0, 'met' => false], $quorum);
	}//end testAnEmptyBoardHasNoThreshold()

	/**
	 * A failing read is logged and yields an empty report.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLogged(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no service'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Decidiq: failed to build attendance report',
			['meetingId' => 'm1', 'exception' => 'no service']
		);

		$service = new QuorumVerificationService($container, $logger);

		$this->assertSame([], $service->getAttendanceReport('m1'));
	}//end testAFailingReadIsLogged()

}//end class
