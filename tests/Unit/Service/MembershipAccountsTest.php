<?php

/**
 * Unit tests for MembershipAccounts and the repair step that uses it.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Migration\CopyPersonAccountsToMemberships;
use OCA\Decidiq\Service\MembershipAccounts;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A membership carries its person's account, so OpenRegister rules can match members on it (REQ-GBD-014).
 */
#[CoversClass(MembershipAccounts::class)]
class MembershipAccountsTest extends TestCase {

	/**
	 * The patches sent, as [uuid => data].
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $patches = [];

	/**
	 * The filters of each membership read.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $reads = [];

	/**
	 * A membership gets its person's account; one that already carries it or a person without an account changes nothing.
	 *
	 * @return void
	 */
	public function testCorrectionForCopiesThePersonsAccount(): void {
		$accounts = new MembershipAccounts(objectService: $this->objectService(memberships: []));

		self::assertSame(['account' => 'remco'], $accounts->correctionFor(membership: ['person' => 'p-remco']));
		self::assertSame(['account' => 'remco'], $accounts->correctionFor(membership: ['person' => ['id' => 'p-remco'], 'nextcloudUserId' => 'mallory']));
		self::assertNull($accounts->correctionFor(membership: ['person' => 'p-remco', 'nextcloudUserId' => 'remco']));
		self::assertSame(['account' => null], $accounts->correctionFor(membership: ['person' => 'p-gone', 'nextcloudUserId' => 'old']));
		self::assertNull($accounts->correctionFor(membership: ['person' => 'p-none']));
		self::assertNull($accounts->correctionFor(membership: []));
	}//end testCorrectionForCopiesThePersonsAccount()

	/**
	 * A person's memberships get the person's new account; ones already right are left alone.
	 *
	 * @return void
	 */
	public function testSyncPersonPatchesOnlyTheMembershipsThatDiffer(): void {
		$accounts = new MembershipAccounts(
			objectService: $this->objectService(
				memberships: [
					['@self' => ['id' => 'ms-1'], 'person' => 'p-remco'],
					['@self' => ['id' => 'ms-2'], 'person' => 'p-remco', 'nextcloudUserId' => 'remco'],
					['id' => 'ms-3', 'person' => 'p-remco', 'nextcloudUserId' => 'someone'],
				]
			)
		);

		$accounts->syncPerson(personId: 'p-remco', person: ['nextcloudUserId' => 'remco']);
		self::assertSame(['ms-1' => ['nextcloudUserId' => 'remco'], 'ms-3' => ['nextcloudUserId' => 'remco']], $this->patches);
		self::assertSame('p-remco', $this->reads[0]['person']);
	}//end testSyncPersonPatchesOnlyTheMembershipsThatDiffer()

	/**
	 * The repair step fills every membership once; a second run changes nothing.
	 *
	 * @return void
	 */
	public function testTheRepairStepBackfillsOnce(): void {
		$memberships = [
			['@self' => ['id' => 'ms-1'], 'person' => 'p-remco'],
			['@self' => ['id' => 'ms-2'], 'person' => 'p-sara', 'nextcloudUserId' => 'sara'],
			['@self' => ['id' => 'ms-3'], 'person' => 'p-none'],
		];
		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('info')->with('Person accounts copied onto memberships: 1 updated.');
		$step = new CopyPersonAccountsToMemberships(
			accounts: new MembershipAccounts(objectService: $this->objectService(memberships: $memberships)),
			logger: $this->createMock(LoggerInterface::class)
		);

		self::assertSame('Copy Decidiq person accounts onto their memberships', $step->getName());
		$step->run(output: $output);
		self::assertSame(['ms-1' => ['nextcloudUserId' => 'remco']], $this->patches);
	}//end testTheRepairStepBackfillsOnce()

	/**
	 * An unavailable register makes the repair step warn, not fail.
	 *
	 * @return void
	 */
	public function testTheRepairStepWarnsWhenTheRegisterIsDown(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('register down'));
		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('warning');

		(new CopyPersonAccountsToMemberships(
			accounts: new MembershipAccounts(objectService: $objects),
			logger: $this->createMock(LoggerInterface::class)
		))->run(output: $output);
	}//end testTheRepairStepWarnsWhenTheRegisterIsDown()

	/**
	 * An object service over the persons p-remco, p-sara and p-none and the given memberships.
	 *
	 * @param list<array<string, mixed>> $memberships The memberships
	 *
	 * @return ObjectServiceInterface
	 */
	private function objectService(array $memberships): ObjectServiceInterface {
		$persons = ['p-remco' => 'remco', 'p-sara' => 'sara', 'p-none' => ''];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id) use ($persons): ObjectEntity {
				if (isset($persons[$id]) === false) {
					throw new DoesNotExistException('gone');
				}

				return $this->entity(row: ['nextcloudUserId' => $persons[$id]]);
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function (array $config, bool $rbac=true, bool $multitenancy=true) use ($memberships): array {
				self::assertFalse($rbac, 'memberships are read with the app\'s own authority');
				self::assertFalse($multitenancy, 'memberships are read across organisations');
				$this->reads[] = $config['filters'];
				return array_map(fn (array $row): ObjectEntity => $this->entity(row: $row), $memberships);
			}
		);
		$objects->method('patchObject')->willReturnCallback(
			function (ObjectPatch $patch): ObjectEntity {
				$this->patches[$patch->objectId] = $patch->data;
				return $this->entity(row: $patch->data);
			}
		);

		return $objects;
	}//end objectService()

	/**
	 * An entity serialising to the row.
	 *
	 * @param array<string, mixed> $row The row
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($row);
		return $entity;
	}//end entity()
}//end class
