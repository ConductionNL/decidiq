<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/decidiq
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\AuthorityUse;
use OCA\Decidiq\Service\AuthorityUseLog;
use OCA\Decidiq\Service\DelegatedAuthorityCheck;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The append-only use log, over the REAL delegated authority check.
 *
 * One in-memory object facade holds both the delegations and the written
 * uses, so a recorded use is read back the way OpenRegister would return it.
 *
 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
 */
class AuthorityUseLogTest extends TestCase {

	/**
	 * Rows per schema slug.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * The system flags of every write.
	 *
	 * @var array<int, array{rbac: bool, multitenancy: bool, schema: string}>
	 */
	private array $writes = [];

	/**
	 * Whether a save throws.
	 *
	 * @var bool
	 */
	private bool $failWrites = false;

	/**
	 * Alice holds an effective delegation for sign-fixture-letter up to 1000.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rows = [
			'authority-delegation' => [
				[
					'id'               => 'a-1',
					'status'           => 'effective',
					'validFrom'        => '2026-01-01',
					'delegateUser'     => 'alice',
					'acts'             => ['sign-fixture-letter'],
					'financialCeiling' => 1000,
				],
			],
			'authority-use'        => [],
		];
		$this->writes     = [];
		$this->failWrites = false;
	}//end setUp()

	/**
	 * The log over the in-memory facade.
	 *
	 * @return AuthorityUseLog
	 */
	private function log(): AuthorityUseLog {
		$facade = $this->createMock(ObjectServiceInterface::class);
		$facade->method('findAll')->willReturnCallback(
			function (array $config=[]): array {
				$filters = ($config['filters'] ?? []);
				$schema  = (string)($filters['schema'] ?? '');
				unset($filters['schema'], $filters['register']);
				$out = [];
				foreach (($this->rows[$schema] ?? []) as $row) {
					$match = true;
					foreach ($filters as $key => $value) {
						$match = $match && (($row[$key] ?? null) === $value);
					}

					if ($match === true) {
						$out[] = $row;
					}
				}

				return $out;
			}
		);
		$facade->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac=true, bool $_multitenancy=true): ObjectEntityInterface {
				if ($this->failWrites === true) {
					throw new RuntimeException('OpenRegister unavailable');
				}

				$schema         = (string)$options->target->schema;
				$this->writes[] = ['rbac' => $_rbac, 'multitenancy' => $_multitenancy, 'schema' => $schema];
				$id             = 'use-' . (count($this->rows[$schema]) + 1);
				$this->rows[$schema][] = ['id' => $id] + $object;
				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('getUuid')->willReturn($id);
				$entity->method('jsonSerialize')->willReturn($object);

				return $entity;
			}
		);

		$check = new DelegatedAuthorityCheck(new RegisterObjectStore($facade), $this->createMock(IGroupManager::class));

		return new AuthorityUseLog($check, $facade);
	}//end log()

	/**
	 * An authorised use is written once, naming the delegation, and listed on its subject.
	 *
	 * @return void
	 */
	public function testAnAuthorisedUseIsRecorded(): void {
		$log    = $this->log();
		$at     = new DateTimeImmutable('2026-06-01T10:00:00+00:00');
		$answer = $log->record(new AuthorityUse(actor: 'alice', act: 'sign-fixture-letter', subject: 'case-7', amount: 500.0, subjectApp: 'dossiq', moment: $at));

		self::assertTrue($answer['recorded']);
		self::assertSame('a-1', $answer['allocation']);
		self::assertSame('use-1', $answer['use']);
		self::assertSame([['rbac' => false, 'multitenancy' => false, 'schema' => 'authority-use']], $this->writes);

		$uses = $log->usesOf(subject: 'case-7');
		self::assertCount(1, $uses);
		self::assertSame('alice', $uses[0]['actor']);
		self::assertSame('a-1', $uses[0]['allocation']);
		self::assertSame('dossiq', $uses[0]['subjectApp']);
		self::assertSame('2026-06-01T10:00:00+00:00', $uses[0]['usedAt']);
		self::assertSame([], $log->usesOf(subject: ' '));
	}//end testAnAuthorisedUseIsRecorded()

	/**
	 * A use the check refuses is not written, and the answer carries the reason.
	 *
	 * @return void
	 */
	public function testAnUnauthorisedUseIsNotRecorded(): void {
		$log = $this->log();

		$stranger = $log->record(new AuthorityUse(actor: 'bob', act: 'sign-fixture-letter', subject: 'case-7'));
		self::assertFalse($stranger['recorded']);
		self::assertSame(DelegatedAuthorityCheck::REASON_NO_ALLOCATION, $stranger['reason']);

		$over = $log->record(new AuthorityUse(actor: 'alice', act: 'sign-fixture-letter', subject: 'case-7', amount: 1000.01));
		self::assertFalse($over['recorded']);
		self::assertSame(DelegatedAuthorityCheck::REASON_OVER_CEILING, $over['reason']);

		$noSubject = $log->record(new AuthorityUse(actor: 'alice', act: 'sign-fixture-letter', subject: ''));
		self::assertFalse($noSubject['recorded']);

		self::assertSame([], $this->writes);
	}//end testAnUnauthorisedUseIsNotRecorded()

	/**
	 * A write that fails is reported, not swallowed as recorded.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsNotRecorded(): void {
		$this->failWrites = true;
		$answer = $this->log()->record(new AuthorityUse(actor: 'alice', act: 'sign-fixture-letter', subject: 'case-7'));

		self::assertFalse($answer['recorded']);
		self::assertSame(AuthorityUseLog::REASON_UNWRITABLE, $answer['reason']);
		self::assertNull($answer['use']);
	}//end testAFailedWriteIsNotRecorded()

	/**
	 * The uses under a delegation are listed oldest first and can be windowed.
	 *
	 * @return void
	 */
	public function testTheUsesUnderADelegationAreListed(): void {
		$log = $this->log();
		foreach (['2026-06-03', '2026-06-01', '2026-06-02'] as $day) {
			$log->record(new AuthorityUse(actor: 'alice', act: 'sign-fixture-letter', subject: 'case-' . $day, moment: new DateTimeImmutable($day . 'T09:00:00+00:00')));
		}

		$all = $log->usesUnder(allocation: 'a-1');
		self::assertSame(['case-2026-06-01', 'case-2026-06-02', 'case-2026-06-03'], array_column($all, 'subject'));

		$window = $log->usesUnder(
			allocation: 'a-1',
			from: new DateTimeImmutable('2026-06-02T00:00:00+00:00'),
			until: new DateTimeImmutable('2026-06-02T23:59:59+00:00')
		);
		self::assertSame(['case-2026-06-02'], array_column($window, 'subject'));
		self::assertSame([], $log->usesUnder(allocation: 'other'));
		self::assertSame([], $log->usesUnder(allocation: ''));
	}//end testTheUsesUnderADelegationAreListed()

	/**
	 * A window counts its own first and last moment, and an open side never excludes.
	 *
	 * @return void
	 */
	public function testAWindowIncludesItsBoundsAndAnOpenSideExcludesNothing(): void {
		$log = $this->log();
		foreach (['2026-06-01', '2026-06-02', '2026-06-03'] as $day) {
			$log->record(
				new AuthorityUse(
					actor: 'alice',
					act: 'sign-fixture-letter',
					subject: 'case-' . $day,
					moment: new DateTimeImmutable(datetime: $day . 'T09:00:00+00:00')
				)
			);
		}

		$first  = new DateTimeImmutable(datetime: '2026-06-01T09:00:00+00:00');
		$middle = new DateTimeImmutable(datetime: '2026-06-02T09:00:00+00:00');
		$last   = new DateTimeImmutable(datetime: '2026-06-03T09:00:00+00:00');

		self::assertCount(expectedCount: 3, haystack: $log->usesUnder(allocation: 'a-1', from: $first, until: $last));
		self::assertSame(
			expected: ['case-2026-06-01', 'case-2026-06-02'],
			actual: array_column(array: $log->usesUnder(allocation: 'a-1', until: $middle), column_key: 'subject')
		);
		self::assertSame(
			expected: ['case-2026-06-02', 'case-2026-06-03'],
			actual: array_column(array: $log->usesUnder(allocation: 'a-1', from: $middle), column_key: 'subject')
		);
	}//end testAWindowIncludesItsBoundsAndAnOpenSideExcludesNothing()

	/**
	 * The schema is append-only: read for the secretariat and admins, no write.
	 *
	 * @return void
	 */
	public function testTheLogIsNotWritableThroughTheObjectApi(): void {
		$doc    = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/151-authority-use.json'), true);
		$schema = $doc['components']['schemas']['AuthorityUse'];

		self::assertSame('authority-use', $schema['slug']);
		self::assertSame(['read' => ['decidiq-secretariat', 'decidiq-administrators', 'decidesk-administrators']], $schema['authorization']);
		self::assertFalse($schema['x-openregister']['hardDelete']);
		self::assertContains('authority-use', $doc['components']['registers']['decidiq']['schemas']);
		foreach ($schema['required'] as $required) {
			self::assertArrayHasKey($required, $schema['properties']);
		}
	}//end testTheLogIsNotWritableThroughTheObjectApi()

}//end class
