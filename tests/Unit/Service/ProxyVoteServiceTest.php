<?php

/**
 * Unit tests for ProxyVoteService.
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
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AuditLogService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\ParticipantToPersonMembershipResolver;
use OCA\Decidiq\Service\ProxyVoteService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for ProxyVoteService.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
 */
class ProxyVoteServiceTest extends TestCase {

	/**
	 * Tracker for audit log calls.
	 *
	 * @var \ArrayObject<int, array<string, mixed>>
	 */
	private \ArrayObject $auditCalls;

	/**
	 * Build a service wired to in-memory rows.
	 *
	 * @param array<int, array<string, mixed>> &$rows Existing rows
	 * @param array<int, array<string, mixed>> &$saved Captured saves
	 * @param bool $findAllFail When true the ObjectService::findAll() call throws (fail-closed path)
	 * @param array<int, array<string, string>> $participants Fixture `participant` rows: ['uuid' => .., 'nextcloudUserId' => ..]
	 * @param array<string, array<int, string>> $chairsByMeeting Map of meetingId => Nextcloud UIDs holding chair/secretary role
	 * @param array<string, array{person: string, membership: string}|null> $crosswalk Non-identity Participant->Person/Membership map for
	 *                                                                                 tests that need to prove resolution actually ran
	 *                                                                                 (or fails); defaults to an identity map
	 *                                                                                 (person = participantId) so every pre-existing
	 *                                                                                 'g-1'/'h-1'-style assertion holds.
	 * @param bool $saveObjectFails When true, ObjectService::saveObject() throws (exercises the
	 *                              transition() catch branch around the write)
	 * @param bool $rowsAsEntities When true, findAll()'s normal (register/schema-context) path returns
	 *                             ObjectEntity doubles instead of raw arrays, exercising forMeeting()'s
	 *                             is_object()/jsonSerialize() conversion branch
	 *
	 * @return ProxyVoteService
	 */
	private function makeService(
		array &$rows,
		array &$saved,
		bool $findAllFail = false,
		array $participants = [],
		array $chairsByMeeting = [],
		array $crosswalk = [],
		bool $saveObjectFails = false,
		bool $rowsAsEntities = false,
	): ProxyVoteService {
		$rowsRef = &$rows;
		$savedRef = &$saved;
		$participantsRef = $participants;
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use (&$rowsRef, $findAllFail, $participantsRef, $rowsAsEntities): array {
				if ($findAllFail === true) {
					throw new \RuntimeException('OpenRegister unavailable');
				}

				$filters = ($config['filters'] ?? []);
				if (array_key_exists('nextcloudUserId', $filters) === true) {
					$out = [];
					foreach ($participantsRef as $participant) {
						if (($participant['nextcloudUserId'] ?? null) !== $filters['nextcloudUserId']) {
							continue;
						}

						$entity = $this->createMock(ObjectEntity::class);
						$entity->method('jsonSerialize')->willReturn($participant);
						$out[] = $entity;
					}

					return $out;
				}

				// ObjectService::prepareFindAllConfig() reads filters.register /
				// filters.schema as the register/schema CONTEXT, not as object
				// fields — a top-level 'register'/'schema' key is ignored and the
				// query then runs with no context and returns nothing. This mock
				// previously treated every filter key as a row field, so a caller
				// using the top-level (broken) shape still got rows here: the mock
				// could not tell the working call from the one that silently
				// returns [] in production. Model the real contract instead.
				$context = ['register', 'schema'];
				if (isset($filters['register'], $filters['schema']) === false) {
					// No register/schema context reached the engine: production
					// returns an empty array here (it does NOT throw), so the
					// caller cannot tell "no proxies" from "never looked". Repeat
					// that here so a regression to the top-level shape turns this
					// suite red instead of passing on fixture data.
					return [];
				}

				$out = [];
				foreach ($rowsRef as $row) {
					$matches = true;
					foreach ($filters as $k => $v) {
						if (in_array($k, $context, true) === true) {
							continue;
						}

						if (($row[$k] ?? null) !== $v) {
							$matches = false;
							break;
						}
					}

					if ($matches === true) {
						$out[] = $row;
					}
				}

				if ($rowsAsEntities === true) {
					$wrapped = [];
					foreach ($out as $row) {
						$entity = $this->createMock(ObjectEntity::class);
						$entity->method('jsonSerialize')->willReturn($row);
						$wrapped[] = $entity;
					}

					return $wrapped;
				}

				return $out;
			}
		);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use (&$rowsRef) {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				foreach ($rowsRef as $row) {
					if (($row['id'] ?? null) === $id) {
						$entity = $this->createMock(ObjectEntity::class);
						$entity->method('jsonSerialize')->willReturn($row);
						$entity->method('getObject')->willReturn($row);
						return $entity;
					}
				}

				return null;
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$savedRef, &$rowsRef, $saveObjectFails): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				if ($saveObjectFails === true) {
					throw new \RuntimeException('OpenRegister save unavailable');
				}

				$savedRef[] = $object;
				$existingId = ($uuid ?? ($object['id'] ?? null));
				if ($existingId !== null) {
					foreach ($rowsRef as $i => $row) {
						if (($row['id'] ?? null) === $existingId) {
							$rowsRef[$i] = array_merge($row, $object, ['id' => $existingId]);
							$row = $rowsRef[$i];
							$entity = $this->createMock(ObjectEntity::class);
							$entity->method('jsonSerialize')->willReturn($row);
							$entity->method('getObject')->willReturn($row);
							return $entity;
						}
					}
				}

				$row = array_merge(['id' => 'proxy-' . count($rowsRef)], $object);
				$rowsRef[] = $row;
				$entity = $this->createMock(ObjectEntity::class);
				$entity->method('jsonSerialize')->willReturn($row);
				$entity->method('getObject')->willReturn($row);
				return $entity;
			}
		);

		$this->auditCalls = new \ArrayObject();
		$tracker = $this->auditCalls;
		$audit = $this->createMock(AuditLogService::class);
		$audit->method('append')->willReturnCallback(
			function (string $actor, string $action, array $objectUids, array $payload = []) use ($tracker): array {
				$tracker->append(
					[
						'actor' => $actor,
						'action' => $action,
						'objectUids' => $objectUids,
						'payload' => $payload,
					]
				);
				return ['success' => true, 'entry' => [], 'message' => 'ok'];
			}
		);

		$participantResolver = $this->createMock(ParticipantResolver::class);
		$participantResolver->method('hasRole')->willReturnCallback(
			static function (string $meetingId, string $nextcloudUid, array $roles) use ($chairsByMeeting): bool {
				return in_array($nextcloudUid, ($chairsByMeeting[$meetingId] ?? []), true);
			}
		);

		// Identity crosswalk double: person = participantId, so every existing
		// assertion below that compares a `grantor`/`holder` value against the
		// original 'g-1'/'h-1'-style Participant UUID still holds — the
		// production resolver's own matching behaviour is covered by
		// ParticipantToPersonMembershipResolverTest, not re-derived here.
		$participantCrosswalk = $this->createMock(ParticipantToPersonMembershipResolver::class);
		$participantCrosswalk->method('resolve')->willReturnCallback(
			static function (string $participantId) use ($crosswalk): ?array {
				if ($participantId === '') {
					return null;
				}

				// array_key_exists, not ?? : a test may map an id explicitly to
				// null (unresolvable) and ?? would silently fall through to the
				// identity default for a null value, since isset() treats a
				// stored null the same as "not set".
				if (array_key_exists($participantId, $crosswalk) === true) {
					return $crosswalk[$participantId];
				}

				return ['person' => $participantId, 'membership' => $participantId . '-membership'];
			}
		);

		return new ProxyVoteService(
			logger: $this->createMock(LoggerInterface::class),
			auditLogService: $audit,
			participantResolver: $participantResolver,
			objectService: $objectService,
			participantCrosswalk: $participantCrosswalk,
		);

	}//end makeService()

	/**
	 * suspend transitions proxyStatus to 'suspended' and does NOT audit
	 * proxy-revoked.
	 *
	 * @return void
	 */
	public function testSuspendTransitionsWithoutRevokeAudit(): void {
		$rows = [
			[
				'id' => 'p-1',
				'meeting' => 'm-1',
				'grantor' => 'g-1',
				'holder' => 'h-1',
				'proxyStatus' => 'active',
			],
		];
		$saved = [];
		$svc = $this->makeService($rows, $saved);

		$result = $svc->suspend('p-1', 'alice');

		$this->assertTrue($result['success']);
		$this->assertSame('suspended', end($saved)['proxyStatus']);

		$calls = $this->auditCalls->getArrayCopy();
		$revokeCalls = array_filter($calls, static fn (array $c): bool => $c['action'] === 'proxy-revoked');
		$this->assertCount(0, $revokeCalls);

	}//end testSuspendTransitionsWithoutRevokeAudit()

	/**
	 * revoke transitions proxyStatus to 'revoked' and audits.
	 *
	 * @return void
	 */
	public function testRevokeTransitionsAndAudits(): void {
		$rows = [
			[
				'id' => 'p-1',
				'meeting' => 'm-1',
				'grantor' => 'g-1',
				'holder' => 'h-1',
				'proxyStatus' => 'active',
			],
		];
		$saved = [];
		$svc = $this->makeService($rows, $saved);

		$result = $svc->revoke('p-1', 'alice');

		$this->assertTrue($result['success']);
		$this->assertSame('revoked', end($saved)['proxyStatus']);

		$calls = $this->auditCalls->getArrayCopy();
		$revokeCalls = array_values(
			array_filter($calls, static fn (array $c): bool => $c['action'] === 'proxy-revoked')
		);
		$this->assertCount(1, $revokeCalls);
		$this->assertSame('alice', $revokeCalls[0]['actor']);

	}//end testRevokeTransitionsAndAudits()

	/**
	 * A transition stamps who drove it and when onto the saved proxy.
	 *
	 * @return void
	 */
	public function testATransitionStampsItsActorAndTime(): void {
		$rows = [
			[
				'id' => 'p-1',
				'meeting' => 'm-1',
				'grantor' => 'g-1',
				'holder' => 'h-1',
				'proxyStatus' => 'active',
			],
		];
		$saved = [];
		$svc = $this->makeService($rows, $saved);

		$svc->suspend('p-1', 'alice');

		$this->assertSame('alice', end($saved)['lastTransitionBy']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', end($saved)['lastTransitionAt']);
		$this->assertSame('g-1', end($saved)['grantor']);

	}//end testATransitionStampsItsActorAndTime()

	/**
	 * transition rejects unknown statuses.
	 *
	 * @return void
	 */
	public function testTransitionRejectsUnknownStatus(): void {
		$rows = [];
		$saved = [];
		$svc = $this->makeService($rows, $saved);

		$result = $svc->transition('p-1', 'bogus', 'alice');
		$this->assertSame(
			['success' => false, 'proxy' => null, 'message' => 'Unknown proxy status: bogus'],
			$result
		);

	}//end testTransitionRejectsUnknownStatus()

	/**
	 * forMeeting returns rows for the meeting, optionally filtered by status.
	 *
	 * @return void
	 */
	public function testForMeetingReturnsRowsAndFilters(): void {
		$rows = [
			['id' => 'p-1', 'meeting' => 'm-1', 'proxyStatus' => 'active'],
			['id' => 'p-2', 'meeting' => 'm-1', 'proxyStatus' => 'revoked'],
			['id' => 'p-3', 'meeting' => 'm-2', 'proxyStatus' => 'active'],
		];
		$saved = [];
		$svc = $this->makeService($rows, $saved);

		$all = $svc->forMeeting('m-1');
		$this->assertSame(2, $all['count']);

		$activeOnly = $svc->forMeeting('m-1', 'active');
		$this->assertSame(1, $activeOnly['count']);
		$this->assertSame('p-1', $activeOnly['proxies'][0]['id']);

	}//end testForMeetingReturnsRowsAndFilters()

	/**
	 * suspend()/revoke() allow the proxy's grantor or holder to transition it.
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/specs/board-proxy-voting/spec.md#requirement-req-bpv-002-only-a-party-to-the-proxy-or-an-authorized-official-may-suspend-or-revoke-it
	 *
	 * @return void
	 */
	public function testRevokeAllowsGrantorAndSuspendAllowsHolder(): void {
		$rows = [
			['id' => 'p-1', 'meeting' => 'm-1', 'grantor' => 'g-1', 'holder' => 'h-1', 'proxyStatus' => 'active'],
			['id' => 'p-2', 'meeting' => 'm-1', 'grantor' => 'g-2', 'holder' => 'h-2', 'proxyStatus' => 'active'],
		];
		$saved = [];
		$svc = $this->makeService(
			$rows,
			$saved,
			participants: [
				['uuid' => 'g-1', 'nextcloudUserId' => 'alice'],
				['uuid' => 'h-2', 'nextcloudUserId' => 'bob'],
			]
		);

		$revokeResult = $svc->revoke('p-1', 'alice', callerUid: 'alice');
		$this->assertTrue($revokeResult['success'], 'Grantor may revoke their own proxy');

		$suspendResult = $svc->suspend('p-2', 'bob', callerUid: 'bob');
		$this->assertTrue($suspendResult['success'], 'Holder may suspend a proxy held on their behalf');

	}//end testRevokeAllowsGrantorAndSuspendAllowsHolder()

	/**
	 * suspend()/revoke() reject an unrelated authenticated user (IDOR guard),
	 * leaving the proxy's status unchanged.
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/specs/board-proxy-voting/spec.md#requirement-req-bpv-002-only-a-party-to-the-proxy-or-an-authorized-official-may-suspend-or-revoke-it
	 *
	 * @return void
	 */
	public function testRevokeRejectsUnrelatedCallerAndLeavesStatusUnchanged(): void {
		$rows = [
			['id' => 'p-1', 'meeting' => 'm-1', 'grantor' => 'g-1', 'holder' => 'h-1', 'proxyStatus' => 'active'],
		];
		$saved = [];
		$svc = $this->makeService(
			$rows,
			$saved,
			participants: [
				['uuid' => 'g-1', 'nextcloudUserId' => 'alice'],
				['uuid' => 'h-1', 'nextcloudUserId' => 'bob'],
				['uuid' => 'c-1', 'nextcloudUserId' => 'carol'],
			]
		);

		$result = $svc->revoke('p-1', 'carol', callerUid: 'carol');

		$this->assertSame(
			[
				'success' => false,
				'proxy' => null,
				'message' => 'Only the person who gave the proxy, its holder, the chair or clerk of the meeting, or an admin may change its status.',
				'forbidden' => true,
			],
			$result
		);
		$this->assertSame('active', $rows[0]['proxyStatus'], 'Unrelated caller must not change the proxy status');
		$this->assertCount(0, $saved, 'No save may occur for an unauthorized transition');

	}//end testRevokeRejectsUnrelatedCallerAndLeavesStatusUnchanged()

	/**
	 * suspend()/revoke() allow a chair/clerk of the meeting to transition
	 * a proxy they are not a party to.
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/specs/board-proxy-voting/spec.md#requirement-req-bpv-002-only-a-party-to-the-proxy-or-an-authorized-official-may-suspend-or-revoke-it
	 *
	 * @return void
	 */
	public function testSuspendAllowsChairOfMeeting(): void {
		$rows = [
			['id' => 'p-1', 'meeting' => 'm-1', 'grantor' => 'g-1', 'holder' => 'h-1', 'proxyStatus' => 'active'],
		];
		$saved = [];
		$svc = $this->makeService(
			$rows,
			$saved,
			chairsByMeeting: ['m-1' => ['chair-carol']]
		);

		$result = $svc->suspend('p-1', 'chair-carol', callerUid: 'chair-carol');
		$this->assertTrue($result['success']);

	}//end testSuspendAllowsChairOfMeeting()

	/**
	 * transition() reports "Proxy not found." when no row matches the given
	 * proxyId, without attempting a write.
	 *
	 * @return void
	 */
	public function testTransitionReturnsNotFoundForUnknownProxyId(): void {
		$rows = [];
		$saved = [];
		$svc = $this->makeService($rows, $saved);

		$result = $svc->transition('missing-id', 'active', 'alice');

		$this->assertFalse($result['success']);
		$this->assertSame('Proxy not found.', $result['message']);
		$this->assertNull($result['proxy']);
		$this->assertCount(0, $saved);

	}//end testTransitionReturnsNotFoundForUnknownProxyId()

	/**
	 * transition() reports the write failure and leaves the stored row
	 * unchanged when ObjectService::saveObject() throws.
	 *
	 * @return void
	 */
	public function testTransitionFailsWhenSaveObjectThrows(): void {
		$rows = [
			['id' => 'p-1', 'meeting' => 'm-1', 'grantor' => 'g-1', 'holder' => 'h-1', 'proxyStatus' => 'active'],
		];
		$saved = [];
		$svc = $this->makeService($rows, $saved, saveObjectFails: true);

		$result = $svc->transition('p-1', 'suspended', 'alice');

		$this->assertSame(
			['success' => false, 'proxy' => null, 'message' => 'The proxy status could not be changed.'],
			$result
		);
		$this->assertSame('active', $rows[0]['proxyStatus'], 'The row must not change when the write fails');
		$this->assertCount(0, $this->auditCalls->getArrayCopy());

	}//end testTransitionFailsWhenSaveObjectThrows()

	/**
	 * forMeeting() reports a failure, not an empty register, when the rows
	 * cannot be read.
	 *
	 * @return void
	 */
	public function testForMeetingReportsFailureWhenRowsCannotBeRead(): void {
		$rows = [['id' => 'p-1', 'meeting' => 'm-1', 'proxyStatus' => 'active']];
		$saved = [];
		$svc = $this->makeService(rows: $rows, saved: $saved, findAllFail: true);

		$result = $svc->forMeeting(meetingId: 'm-1');

		$this->assertFalse(condition: $result['success']);
		$this->assertSame(expected: 0, actual: $result['count']);

	}//end testForMeetingReportsFailureWhenRowsCannotBeRead()

	/**
	 * forMeeting() converts real ObjectEntity-shaped rows (as findAll() returns
	 * in production) via jsonSerialize() before filtering by meeting — a mock
	 * that only ever hands back raw arrays cannot exercise this conversion.
	 *
	 * @return void
	 */
	public function testForMeetingConvertsObjectEntityRowsToArrays(): void {
		$rows = [
			['id' => 'p-1', 'meeting' => 'm-1', 'proxyStatus' => 'active'],
			['id' => 'p-2', 'meeting' => 'm-2', 'proxyStatus' => 'active'],
		];
		$saved = [];
		$svc = $this->makeService($rows, $saved, rowsAsEntities: true);

		$result = $svc->forMeeting('m-1');

		$this->assertTrue($result['success']);
		$this->assertSame(1, $result['count']);
		$this->assertIsArray($result['proxies'][0], 'The ObjectEntity row must be converted to an array');
		$this->assertSame('p-1', $result['proxies'][0]['id']);

	}//end testForMeetingConvertsObjectEntityRowsToArrays()

	/**
	 * suspend()/revoke() reject a caller whose own Participant record cannot
	 * be resolved to a Person by the crosswalk, even when their raw
	 * Participant UUID happens to equal the proxy's grantor field — proving
	 * the guard compares the crosswalk-resolved Person id, not the caller's
	 * raw Participant id.
	 *
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/design.md#decision-3-proxyvoteservicecontroller-rewrite--property-mapping
	 *
	 * @return void
	 */
	public function testSuspendRejectsCallerWhoseCrosswalkCannotResolveOwnIdentity(): void {
		$rows = [
			['id' => 'p-1', 'meeting' => 'm-1', 'grantor' => 'd-1', 'holder' => 'h-1', 'proxyStatus' => 'active'],
		];
		$saved = [];
		$svc = $this->makeService(
			$rows,
			$saved,
			participants: [['uuid' => 'd-1', 'nextcloudUserId' => 'dave']],
			crosswalk: ['d-1' => null],
		);

		$result = $svc->suspend('p-1', 'dave', callerUid: 'dave');

		$this->assertFalse($result['success']);
		$this->assertStringStartsWith('Only the person who gave the proxy', $result['message']);
		$this->assertSame('active', $rows[0]['proxyStatus']);
		$this->assertCount(0, $saved);

	}//end testSuspendRejectsCallerWhoseCrosswalkCannotResolveOwnIdentity()
}//end class
