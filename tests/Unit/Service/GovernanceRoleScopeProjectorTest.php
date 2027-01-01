<?php

/**
 * Unit tests for GovernanceRoleScopeProjector — projects governance-body roles
 * into OpenRegister RBAC scopes (consume-or-rbac-authorization, REQ-RBAC-001).
 * Proves chair -> both scopes, secretary -> signatory only, idempotent reconcile
 * (a re-run adds nothing), and fail-closed behaviour.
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
 * @spec openspec/changes/archive/2026-07-07-consume-or-rbac-authorization/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-001-governance-body-roles-project-into-openregister-rbac-scopes
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\GovernanceRoleScopeProjector;
use OCA\Decidiq\Service\GovernanceScopeGuard;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for GovernanceRoleScopeProjector.
 *
 * @spec openspec/changes/archive/2026-07-07-consume-or-rbac-authorization/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-001-governance-body-roles-project-into-openregister-rbac-scopes
 */
class GovernanceRoleScopeProjectorTest extends TestCase {

	/**
	 * Recorded membership per group id, shared across the group doubles.
	 *
	 * @var array<string, array<string, bool>>
	 */
	private array $groups = [];

	/**
	 * Reset recorded membership before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->groups = [];
	}//end setUp()

	/**
	 * A chair lands in BOTH the chair scope and the signatory scope; a secretary
	 * lands in the signatory scope only.
	 *
	 * @return void
	 */
	public function testChairInBothScopesSecretaryInSignatoryOnly(): void {
		$projector = $this->makeProjector(
			[
				['role' => 'chair', 'nextcloudUserId' => 'alice', 'governanceBody' => 'body-1'],
				['role' => 'secretary', 'nextcloudUserId' => 'bob', 'governanceBody' => 'body-1'],
				// A chair of a DIFFERENT body must not leak into body-1's scopes.
				['role' => 'chair', 'nextcloudUserId' => 'carol', 'governanceBody' => 'body-2'],
			]
		);

		$projector->reconcileBody('body-1');

		$chair = $this->groups['decidesk:body:body-1:chair'] ?? [];
		$signatory = $this->groups['decidesk:body:body-1:signatory'] ?? [];

		$this->assertArrayHasKey('alice', $chair, 'chair is in the chair scope');
		$this->assertArrayNotHasKey('bob', $chair, 'secretary is NOT in the chair scope');
		$this->assertArrayNotHasKey('carol', $chair, 'chair of another body does not leak');

		$this->assertArrayHasKey('alice', $signatory, 'chair is in the signatory scope');
		$this->assertArrayHasKey('bob', $signatory, 'secretary is in the signatory scope');
		$this->assertArrayNotHasKey('carol', $signatory, 'other body does not leak into signatory');
	}//end testChairInBothScopesSecretaryInSignatoryOnly()

	/**
	 * Removing a role reconciles the scopes: a former chair whose role is gone is
	 * removed from both scopes on the next reconcile.
	 *
	 * @return void
	 */
	public function testRemovingRoleReconcilesScopes(): void {
		// Pre-seed the scopes as if alice was previously a chair.
		$this->groups['decidesk:body:body-1:chair'] = ['alice' => true];
		$this->groups['decidesk:body:body-1:signatory'] = ['alice' => true];

		// Now the roster has NO chair/secretary for body-1.
		$projector = $this->makeProjector([]);
		$projector->reconcileBody('body-1');

		$this->assertArrayNotHasKey('alice', ($this->groups['decidesk:body:body-1:chair'] ?? []));
		$this->assertArrayNotHasKey('alice', ($this->groups['decidesk:body:body-1:signatory'] ?? []));
	}//end testRemovingRoleReconcilesScopes()

	/**
	 * Reconcile is idempotent: a second run over the same roster makes no change.
	 *
	 * @return void
	 */
	public function testReconcileIsIdempotent(): void {
		$projector = $this->makeProjector(
			[['role' => 'chair', 'nextcloudUserId' => 'alice', 'governanceBody' => 'body-1']]
		);

		$projector->reconcileBody('body-1');
		$first = $this->groups;

		$projector->reconcileBody('body-1');
		$this->assertSame($first, $this->groups, 'second reconcile is a no-op');
	}//end testReconcileIsIdempotent()

	/**
	 * An empty body id is a no-op (fail-closed: never over-grants).
	 *
	 * @return void
	 */
	public function testEmptyBodyIsNoOp(): void {
		$projector = $this->makeProjector(
			[['role' => 'chair', 'nextcloudUserId' => 'alice', 'governanceBody' => 'body-1']]
		);

		$projector->reconcileBody('');
		$this->assertSame([], $this->groups);
	}//end testEmptyBodyIsNoOp()

	/**
	 * reconcileFromMemberRow resolves the body from the row and reconciles it.
	 *
	 * @return void
	 */
	public function testReconcileFromMemberRow(): void {
		$projector = $this->makeProjector(
			[['role' => 'chair', 'nextcloudUserId' => 'alice', 'governanceBody' => 'body-1']]
		);

		$projector->reconcileFromMemberRow(['role' => 'chair', 'governanceBody' => 'body-1']);

		$this->assertArrayHasKey('alice', ($this->groups['decidesk:body:body-1:chair'] ?? []));
	}//end testReconcileFromMemberRow()

	/**
	 * A scope nobody holds has no group; the scope somebody holds has one.
	 *
	 * @return void
	 */
	public function testAScopeNobodyHoldsHasNoGroup(): void {
		$projector = $this->makeProjector(
			[['role' => 'secretary', 'nextcloudUserId' => 'bob', 'governanceBody' => 'body-1']]
		);

		$projector->reconcileBody('body-1');

		$this->assertArrayNotHasKey('decidesk:body:body-1:chair', $this->groups);
		$this->assertSame(['bob' => true], $this->groups['decidesk:body:body-1:signatory']);
	}//end testAScopeNobodyHoldsHasNoGroup()

	/**
	 * A scope whose last holder goes loses its group.
	 *
	 * @return void
	 */
	public function testTheLastHolderLeavingDeletesTheGroup(): void {
		$this->groups['decidesk:body:body-1:chair']     = ['alice' => true];
		$this->groups['decidesk:body:body-1:signatory'] = ['alice' => true];

		$this->makeProjector([])->reconcileBody('body-1');

		$this->assertSame([], $this->groups);
	}//end testTheLastHolderLeavingDeletesTheGroup()

	/**
	 * Removing a body deletes its two groups and leaves another body's alone.
	 *
	 * @return void
	 */
	public function testRemovingABodyDeletesItsGroupsOnly(): void {
		$this->groups['decidesk:body:body-1:chair']     = ['alice' => true];
		$this->groups['decidesk:body:body-1:signatory'] = ['alice' => true, 'bob' => true];
		$this->groups['decidesk:body:body-2:chair']     = ['carol' => true];

		$this->makeProjector([])->removeBody('body-1');

		$this->assertSame(['decidesk:body:body-2:chair' => ['carol' => true]], $this->groups);
	}//end testRemovingABodyDeletesItsGroupsOnly()

	/**
	 * Removing a body without an id touches no group.
	 *
	 * @return void
	 */
	public function testRemovingAnEmptyBodyIdIsNoOp(): void {
		$this->groups['decidesk:body:body-1:chair'] = ['alice' => true];
		$this->groups['decidesk:body::chair']       = ['bob' => true];

		$this->makeProjector([])->removeBody('');

		$this->assertSame(['decidesk:body:body-1:chair' => ['alice' => true], 'decidesk:body::chair' => ['bob' => true]], $this->groups);
	}//end testRemovingAnEmptyBodyIdIsNoOp()

	/**
	 * A row naming no body reconciles nothing.
	 *
	 * @return void
	 */
	public function testAMemberRowWithoutBodyReconcilesNothing(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->never())->method('findAll');

		$this->makeProjector([], $objectService)->reconcileFromMemberRow(['role' => 'chair', 'nextcloudUserId' => 'alice']);

		$this->assertSame([], $this->groups);
	}//end testAMemberRowWithoutBodyReconcilesNothing()

	/**
	 * A failing read leaves the scopes as they were and logs a warning.
	 *
	 * @return void
	 */
	public function testAFailingReadLeavesScopesUnchanged(): void {
		$this->groups['decidesk:body:body-1:chair'] = ['alice' => true];
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'GovernanceRoleScopeProjector::reconcileBody failed; scopes left unchanged (deny-biased)',
			['exception' => 'db down', 'bodyId' => 'body-1']
		);

		$this->makeProjector([], $objectService, $logger)->reconcileBody('body-1');

		$this->assertSame(['decidesk:body:body-1:chair' => ['alice' => true]], $this->groups);
	}//end testAFailingReadLeavesScopesUnchanged()

	/**
	 * The backfill reconciles every governance body with an id, from either id shape.
	 *
	 * @return void
	 */
	public function testReconcileAllReconcilesEveryBody(): void {
		$schemas = [];
		$rows    = [
			'governance-body' => [['id' => 'body-1'], ['@self' => ['id' => 'body-2']], ['name' => 'no id']],
			'membership' => [
				['role' => 'chair', 'person' => 'p-alice', 'governanceBody' => 'body-1'],
				['role' => 'secretary', 'person' => 'p-bob', 'governanceBody' => 'body-2'],
			],
		];
		$current = '';
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setSchema')->willReturnCallback(
			function (string $schema) use (&$current, &$schemas, &$objectService): ObjectServiceInterface {
				$current   = $schema;
				$schemas[] = $schema;
				return $objectService;
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function () use (&$current, $rows): array {
				$entities = [];
				foreach (($rows[$current] ?? []) as $row) {
					$entity = $this->createMock(ObjectEntity::class);
					$entity->method('jsonSerialize')->willReturn($row);
					$entities[] = $entity;
				}

				return $entities;
			}
		);

		$objectService->method('find')->willReturnCallback(
			fn (string $id): ?ObjectEntity => $this->entityOf(row: ['nextcloudUserId' => substr($id, 2)])
		);

		$count = $this->makeProjector([], $objectService)->reconcileAll();

		$this->assertSame(2, $count);
		$this->assertSame('governance-body', $schemas[0]);
		$this->assertSame(['alice' => true], $this->groups['decidesk:body:body-1:chair']);
		$this->assertSame(['bob' => true], $this->groups['decidesk:body:body-2:signatory']);
		$this->assertArrayNotHasKey('decidesk:body:body-2:chair', $this->groups);
	}//end testReconcileAllReconcilesEveryBody()

	/**
	 * The legacy participant roles still count: chairman as chair, vice-chairman as vice-chair.
	 *
	 * @return void
	 */
	public function testLegacyRoleNamesAreReadAsTheirNewOnes(): void {
		$this->makeProjector(
			[
				['role' => 'chairman', 'nextcloudUserId' => 'alice', 'governanceBody' => 'body-1'],
				['role' => 'vice-chairman', 'nextcloudUserId' => 'bob', 'governanceBody' => 'body-1'],
			]
		)->reconcileBody('body-1');

		$this->assertSame(['alice' => true], $this->groups['decidesk:body:body-1:chair']);
		$this->assertSame(['alice' => true, 'bob' => true], $this->groups['decidesk:body:body-1:signatory']);
	}//end testLegacyRoleNamesAreReadAsTheirNewOnes()

	/**
	 * Only an active membership whose person has an account joins a scope; a
	 * plain member joins none.
	 *
	 * @return void
	 */
	public function testOnlyActiveMembershipsWithAnAccountCount(): void {
		$this->makeProjector(
			[
				['role' => 'chair', 'nextcloudUserId' => 'ended', 'governanceBody' => 'body-1', 'endDate' => '2000-01-31'],
				['role' => 'chair', 'nextcloudUserId' => 'future', 'governanceBody' => 'body-1', 'startDate' => '2999-01-01'],
				['role' => 'chair', 'nextcloudUserId' => null, 'governanceBody' => 'body-1'],
				['role' => 'member', 'nextcloudUserId' => 'dave', 'governanceBody' => 'body-1'],
				['role' => 'secretary', 'nextcloudUserId' => 'erin', 'governanceBody' => 'body-1', 'startDate' => '2000-01-01', 'endDate' => '2999-12-31'],
			]
		)->reconcileBody('body-1');

		$this->assertArrayNotHasKey('decidesk:body:body-1:chair', $this->groups);
		$this->assertSame(['erin' => true], $this->groups['decidesk:body:body-1:signatory']);
	}//end testOnlyActiveMembershipsWithAnAccountCount()

	/**
	 * A person's change reconciles each body they are a member of once; an
	 * empty person id reads nothing.
	 *
	 * @return void
	 */
	public function testReconcileForPersonReconcilesTheirBodies(): void {
		$this->makeProjector(
			[
				['role' => 'chair', 'nextcloudUserId' => 'alice', 'governanceBody' => 'body-1'],
				['role' => 'secretary', 'nextcloudUserId' => 'alice', 'governanceBody' => 'body-2'],
			]
		)->reconcileForPerson('p-0');

		$this->assertSame(['alice' => true], $this->groups['decidesk:body:body-1:chair']);
		$this->assertSame(['alice' => true], $this->groups['decidesk:body:body-2:signatory']);

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->never())->method('findAll');
		$this->makeProjector([], $objectService)->reconcileForPerson('');
	}//end testReconcileForPersonReconcilesTheirBodies()

	/**
	 * A failing membership read for a person is logged and changes no scope.
	 *
	 * @return void
	 */
	public function testReconcileForPersonFailingReadIsLogged(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->makeProjector([], $objectService, $logger)->reconcileForPerson('p-1');

		$this->assertSame([], $this->groups);
	}//end testReconcileForPersonFailingReadIsLogged()

	/**
	 * Build a projector whose ObjectService returns the given participant rows.
	 *
	 * @param array<int, array<string, mixed>> $participants  Participant rows
	 * @param ObjectServiceInterface|null      $objectService Object service to use instead of one over the rows
	 * @param LoggerInterface|null             $logger        Logger for the projector
	 *
	 * @return GovernanceRoleScopeProjector
	 */
	private function makeProjector(
		array $participants,
		?ObjectServiceInterface $objectService = null,
		?LoggerInterface $logger = null,
	): GovernanceRoleScopeProjector {
		$objectService ??= $this->participantService(participants: $participants);
		return $this->projectorOver(objectService: $objectService, logger: $logger);
	}//end makeProjector()

	/**
	 * An ObjectService over the given members: each row becomes a membership
	 * of its body whose person (`p-<uid>`) carries the row's account.
	 *
	 * @param array<int, array<string, mixed>> $participants Rows of role, nextcloudUserId, governanceBody and optional dates
	 *
	 * @return ObjectServiceInterface
	 */
	private function participantService(array $participants): ObjectServiceInterface {
		$memberships = [];
		$persons     = [];
		foreach ($participants as $index => $row) {
			$personId = 'p-' . $index;
			$persons[$personId] = ['id' => $personId, 'nextcloudUserId' => ($row['nextcloudUserId'] ?? null)];
			unset($row['nextcloudUserId']);
			$memberships[] = ($row + ['person' => $personId]);
		}

		return $this->memberService(memberships: $memberships, persons: $persons);
	}//end participantService()

	/**
	 * An ObjectService whose findAll returns the memberships and whose find returns the persons.
	 *
	 * @param array<int, array<string, mixed>>    $memberships Membership rows
	 * @param array<string, array<string, mixed>> $persons     Person rows by id
	 *
	 * @return ObjectServiceInterface
	 */
	private function memberService(array $memberships, array $persons): ObjectServiceInterface {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister');
		$objectService->method('setSchema');
		$objectService->method('findAll')->willReturnCallback(
			function () use ($memberships): array {
				$entities = [];
				foreach ($memberships as $row) {
					$entity = $this->createMock(ObjectEntity::class);
					$entity->method('jsonSerialize')->willReturn($row);
					$entities[] = $entity;
				}

				return $entities;
			}
		);
		$objectService->method('find')->willReturnCallback(
			fn (string $id): ?ObjectEntity => $this->entityOf(row: ($persons[$id] ?? null))
		);

		return $objectService;
	}//end memberService()

	/**
	 * An entity serialising to the row, or null for no row.
	 *
	 * @param array<string, mixed>|null $row The row
	 *
	 * @return ObjectEntity|null
	 */
	private function entityOf(?array $row): ?ObjectEntity {
		if ($row === null) {
			return null;
		}

		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($row);
		return $entity;
	}//end entityOf()

	/**
	 * Build a projector over an ObjectService and the recorded groups.
	 *
	 * @param ObjectServiceInterface $objectService The object service
	 * @param LoggerInterface|null   $logger        Logger for the projector
	 *
	 * @return GovernanceRoleScopeProjector
	 */
	private function projectorOver(ObjectServiceInterface $objectService, ?LoggerInterface $logger = null): GovernanceRoleScopeProjector {
		// A user manager that resolves any uid to a stub IUser with that UID.
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(
			function (string $uid): IUser {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				return $user;
			}
		);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('groupExists')->willReturnCallback(
			fn (string $gid): bool => isset($this->groups[$gid])
		);
		$groupManager->method('createGroup')->willReturnCallback(
			function (string $gid): void {
				if (isset($this->groups[$gid]) === false) {
					$this->groups[$gid] = [];
				}
			}
		);
		$groupManager->method('get')->willReturnCallback(
			fn (string $gid): ?IGroup => isset($this->groups[$gid]) === true ? $this->makeGroup($gid) : null
		);

		return new GovernanceRoleScopeProjector(
			$groupManager,
			$userManager,
			($logger ?? $this->createMock(LoggerInterface::class)),
			new GovernanceScopeGuard(
				$groupManager,
				$this->createMock(LoggerInterface::class),
				objectService: $objectService,
			),
			objectService: $objectService,
		);
	}//end projectorOver()

	/**
	 * Build an IGroup double backed by the shared $this->groups membership map.
	 *
	 * @param string $gid Group id
	 *
	 * @return IGroup
	 */
	private function makeGroup(string $gid): IGroup {
		if (isset($this->groups[$gid]) === false) {
			$this->groups[$gid] = [];
		}

		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturnCallback(
			function () use ($gid): array {
				$users = [];
				foreach (array_keys($this->groups[$gid]) as $uid) {
					$user = $this->createMock(IUser::class);
					$user->method('getUID')->willReturn((string)$uid);
					$users[] = $user;
				}

				return $users;
			}
		);
		$group->method('addUser')->willReturnCallback(
			function (IUser $user) use ($gid): void {
				$this->groups[$gid][$user->getUID()] = true;
			}
		);
		$group->method('removeUser')->willReturnCallback(
			function (IUser $user) use ($gid): void {
				unset($this->groups[$gid][$user->getUID()]);
			}
		);
		$group->method('delete')->willReturnCallback(
			function () use ($gid): bool {
				unset($this->groups[$gid]);
				return true;
			}
		);

		return $group;
	}//end makeGroup()
}//end class
