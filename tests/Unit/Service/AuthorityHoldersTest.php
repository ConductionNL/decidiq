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
use OCA\Decidiq\Service\AuthorityHolders;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The authorities an account holds and the holders of an act, over a neutral fixture act.
 *
 * The rows go through the REAL RegisterObjectStore over an in-memory object
 * facade that applies the schema and status filters the way OpenRegister does.
 *
 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
 */
class AuthorityHoldersTest extends TestCase {

	/**
	 * A row that grants account `alice` the fixture act `sign-fixture-letter`.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $overrides=[]): array {
		return array_replace(
			[
				'id'           => 'a-1',
				'type'         => 'mandate',
				'validFrom'    => '2026-01-01',
				'status'       => 'effective',
				'delegateUser' => 'alice',
				'acts'         => ['sign-fixture-letter'],
			],
			$overrides
		);
	}//end row()

	/**
	 * Build the service over the given rows.
	 *
	 * @param array<int, array<string, mixed>>  $rows       The stored delegations.
	 * @param array<string, array<int, string>> $members    Group id to member accounts.
	 * @param bool                              $unreadable Whether the facade throws.
	 *
	 * @return AuthorityHolders
	 */
	private function holders(array $rows, array $members=[], bool $unreadable=false): AuthorityHolders {
		$facade = $this->createMock(ObjectServiceInterface::class);
		$facade->method('findAll')->willReturnCallback(
			static function (array $config=[]) use ($rows, $unreadable): array {
				if ($unreadable === true) {
					throw new RuntimeException('OpenRegister unavailable');
				}

				$filters = ($config['filters'] ?? []);
				$out     = [];
				foreach ($rows as $row) {
					if (($filters['schema'] ?? '') !== 'authority-delegation') {
						continue;
					}

					if (isset($filters['status']) === true && ($row['status'] ?? '') !== $filters['status']) {
						continue;
					}

					$out[] = $row;
				}

				return $out;
			}
		);
		$facade->method('find')->willReturnCallback(
			function (int|string $id) use ($rows): ?ObjectEntityInterface {
				foreach ($rows as $row) {
					if (($row['id'] ?? '') === (string)$id) {
						$entity = $this->createMock(ObjectEntityInterface::class);
						$entity->method('jsonSerialize')->willReturn($row);

						return $entity;
					}
				}

				return null;
			}
		);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $gid): bool => in_array($uid, ($members[$gid] ?? []), true)
		);

		return new AuthorityHolders(new RegisterObjectStore($facade), $groups);
	}//end holders()

	/**
	 * Only the account's own in-force delegation is listed, with its acts and ceiling.
	 *
	 * @return void
	 */
	public function testTheAccountsInForceDelegationsAreListed(): void {
		$answer = $this->holders(
			rows: [
				$this->row(['financialCeiling' => 25000, 'validTo' => '2026-12-31']),
				$this->row(['id' => 'a-2', 'status' => 'withdrawn']),
				$this->row(['id' => 'a-3', 'delegateUser' => 'bob']),
				$this->row(['id' => 'a-4', 'acts' => []]),
				$this->row(['id' => 'a-5', 'validTo' => '2026-05-31']),
			]
		)->heldBy(actor: 'alice', moment: new DateTimeImmutable('2026-06-01'));

		self::assertTrue($answer['readable']);
		self::assertSame(
			[
				[
					'allocation'       => 'a-1',
					'acts'             => ['sign-fixture-letter'],
					'financialCeiling' => 25000.0,
					'validTo'          => '2026-12-31',
					'delegateGroup'    => null,
				],
			],
			$answer['authorities']
		);
	}//end testTheAccountsInForceDelegationsAreListed()

	/**
	 * A group delegation is listed for a member and not for a non-member.
	 *
	 * @return void
	 */
	public function testAGroupDelegationIsListedForItsMembers(): void {
		$holders = $this->holders(
			rows: [$this->row(['delegateUser' => null, 'delegateGroup' => 'fixture-signers'])],
			members: ['fixture-signers' => ['bob']]
		);

		$member = $holders->heldBy(actor: 'bob');
		self::assertCount(1, $member['authorities']);
		self::assertSame('fixture-signers', $member['authorities'][0]['delegateGroup']);
		self::assertSame([], $holders->heldBy(actor: 'carol')['authorities']);
		self::assertSame([], $holders->heldBy(actor: ' ')['authorities']);
	}//end testAGroupDelegationIsListedForItsMembers()

	/**
	 * The holders of an act are those whose delegation covers it within its ceiling.
	 *
	 * @return void
	 */
	public function testTheHoldersOfAnActAreNamed(): void {
		$holders = $this->holders(
			rows: [
				$this->row(['financialCeiling' => 1000]),
				$this->row(['id' => 'a-2', 'delegateUser' => null, 'delegateGroup' => 'fixture-signers']),
				$this->row(['id' => 'a-3', 'delegateUser' => 'carol', 'acts' => ['other-act']]),
			]
		);

		self::assertSame(
			['readable' => true, 'users' => [], 'groups' => ['fixture-signers'], 'allocations' => ['a-2']],
			$holders->holdersOf(act: 'sign-fixture-letter', amount: 5000.0)
		);
		self::assertSame(
			['readable' => true, 'users' => ['alice'], 'groups' => ['fixture-signers'], 'allocations' => ['a-1', 'a-2']],
			$holders->holdersOf(act: 'sign-fixture-letter')
		);
		self::assertSame([], $holders->holdersOf(act: '')['allocations']);
	}//end testTheHoldersOfAnActAreNamed()

	/**
	 * An ondermandaat under a withdrawn parent holds nothing.
	 *
	 * @return void
	 */
	public function testALapsedOndermandaatHoldsNothing(): void {
		$answer = $this->holders(
			rows: [
				$this->row(['parentAllocation' => 'parent']),
				$this->row(['id' => 'parent', 'delegateUser' => 'dirk', 'subMandatePermitted' => true, 'status' => 'withdrawn']),
			]
		);

		self::assertSame([], $answer->holdersOf(act: 'sign-fixture-letter')['users']);
		self::assertSame([], $answer->heldBy(actor: 'alice')['authorities']);
	}//end testALapsedOndermandaatHoldsNothing()

	/**
	 * An unreadable register says so in both answers, never an empty list.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterIsNotAnEmptyList(): void {
		$holders = $this->holders(rows: [$this->row()], unreadable: true);

		self::assertFalse($holders->heldBy(actor: 'alice')['readable']);
		self::assertFalse($holders->holdersOf(act: 'sign-fixture-letter')['readable']);
	}//end testAnUnreadableRegisterIsNotAnEmptyList()

}//end class
