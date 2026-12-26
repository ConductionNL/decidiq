<?php

/**
 * Unit tests for ApprovalTaskRow.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\ApprovalTaskRow;
use PHPUnit\Framework\TestCase;

/**
 * An approval-run task is read as the row the inbox and the step list show.
 *
 * The named-parameter sniff is for calls into our own code. These are PHPUnit
 * assertions and anonymous-class methods, so it does not apply (the same
 * exemption FilinqPdfTest takes).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class ApprovalTaskRowTest extends TestCase {

	/**
	 * A task double answering the getters the row reads.
	 *
	 * @param array<string, mixed> $values Overrides of the defaults.
	 *
	 * @return object
	 */
	private function task(array $values=[]): object {
		$values += [
			'uuid'       => 'task-1',
			'nodeId'     => 'approve',
			'title'      => 'Approve the budget',
			'assignee'   => 'alice',
			'dueAt'      => new DateTimeImmutable('2026-12-31T10:00:00+00:00'),
			'isTerminal' => false,
			'outcome'    => null,
			'completedBy' => null,
			'completedAt' => null,
			'comment'    => null,
			'metadata'   => null,
			'created'    => new DateTimeImmutable('2026-12-01T09:30:00+00:00'),
			'candidateUsers' => null,
		];

		return new class ($values) {
			/**
			 * Build with the values.
			 *
			 * @param array<string, mixed> $v The values.
			 */
			public function __construct(private readonly array $v) {
			}//end __construct()

			/**
			 * Answer a getter such as getNodeId from the matching value.
			 *
			 * @param string            $name The method called.
			 * @param array<int, mixed> $args The arguments, none expected.
			 *
			 * @return mixed
			 */
			public function __call(string $name, array $args): mixed {
				return $this->v[lcfirst(substr($name, 3))];
			}//end __call()
		};
	}//end task()

	/**
	 * An open task reads with its identity, empty decision fields and ISO dates.
	 *
	 * @return void
	 */
	public function testAnOpenTaskReadsAsARow(): void {
		$row = (new ApprovalTaskRow())->read($this->task(), 'run-9', 'budget-flow');

		self::assertSame('task-1', $row['uuid']);
		self::assertSame('run-9', $row['run']);
		self::assertSame('budget-flow', $row['flow']);
		self::assertSame('approve', $row['node']);
		self::assertSame('Approve the budget', $row['title']);
		self::assertSame('alice', $row['assignee']);
		self::assertSame('2026-12-31T10:00:00+00:00', $row['dueAt']);
		self::assertSame('2026-12-01T09:30:00+00:00', $row['createdAt']);
		self::assertFalse($row['terminal']);
		self::assertSame('', $row['outcome']);
		self::assertSame('', $row['decidedBy']);
		self::assertSame('', $row['decidedAt']);
		self::assertSame('', $row['comment']);
		self::assertFalse($row['lapsed']);
		self::assertSame([], $row['candidates']);
		self::assertSame([], $row['outcomes']);
	}//end testAnOpenTaskReadsAsARow()

	/**
	 * A decided task carries who decided, when, how and why.
	 *
	 * @return void
	 */
	public function testADecidedTaskCarriesItsDecision(): void {
		$row = (new ApprovalTaskRow())->read(
			$this->task(
				[
					'isTerminal'  => true,
					'outcome'     => 'approved',
					'completedBy' => 'bob',
					'completedAt' => new DateTimeImmutable('2026-12-02T12:00:00+00:00'),
					'comment'     => 'Fine by me',
				]
			),
			'run-9',
			'budget-flow'
		);

		self::assertTrue($row['terminal']);
		self::assertSame('approved', $row['outcome']);
		self::assertSame('bob', $row['decidedBy']);
		self::assertSame('2026-12-02T12:00:00+00:00', $row['decidedAt']);
		self::assertSame('Fine by me', $row['comment']);
	}//end testADecidedTaskCarriesItsDecision()

	/**
	 * Candidates and outcomes are plain string lists, and a time-out marks the task lapsed.
	 *
	 * @return void
	 */
	public function testCandidatesOutcomesAndLapseComeFromTheTask(): void {
		$row = (new ApprovalTaskRow())->read(
			$this->task(
				[
					'candidateUsers' => [3 => 'carol', 7 => 'dave'],
					'metadata'   => ['timedOut' => true, 'outcomes' => ['approved', 'rejected']],
				]
			),
			'run-9',
			'budget-flow'
		);

		self::assertSame(['carol', 'dave'], $row['candidates']);
		self::assertSame(['approved', 'rejected'], $row['outcomes']);
		self::assertTrue($row['lapsed']);
	}//end testCandidatesOutcomesAndLapseComeFromTheTask()

	/**
	 * A moment that is not a date reads as an empty string.
	 *
	 * @return void
	 */
	public function testAMomentThatIsNotADateReadsEmpty(): void {
		$row = (new ApprovalTaskRow())->read($this->task(['dueAt' => 'tomorrow', 'created' => null]), 'r', 'f');

		self::assertSame('', $row['dueAt']);
		self::assertSame('', $row['createdAt']);
	}//end testAMomentThatIsNotADateReadsEmpty()
}//end class
