<?php

/**
 * Decidiq Participant Resolver Service
 *
 * Centralised resolver that translates a meeting UUID into its participant list
 * via the canonical schema path: meeting → governanceBody → participants.
 *
 * All five previously-diverging participant-filter sites (AgendaController,
 * MinutesController, LiveMeetingController, VotingService, DecidiqToolProvider)
 * delegate to this service so that schema correctness is enforced in one place.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use OCA\Decidiq\Kernel\Contracts\ParticipantResolverInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves participants for a meeting through the canonical schema path.
 *
 * The participant schema has no direct `relations.meeting` field; the canonical
 * path is: meeting.relations[schema=governance-body] → governanceBodyId →
 * participants where relations.governance-body = governanceBodyId.
 *
 * Every call that previously filtered participants by the non-existent
 * `@self.relations.meeting` filter is routed through this service instead.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2
 *
 * @psalm-api Reached through ParticipantResolverInterface, so psalm sees no caller of its public methods.
 */
class ParticipantResolver implements ParticipantResolverInterface {
	/**
	 * Every role a membership can carry; any of them makes its holder take part in the body's meetings.
	 *
	 * @var array<int, string>
	 */
	private const MEMBERSHIP_ROLES = ['chair', 'vice-chair', 'secretary', 'treasurer', 'member', 'observer', 'guest'];

	/**
	 * Reads the active memberships of a body.
	 *
	 * @var BodyRosterReader
	 */
	private readonly BodyRosterReader $roster;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface                $logger        PSR-3 logger
	 * @param ObjectServiceInterface         $objectService The OpenRegister object service
	 * @param BodyRosterReader|null          $roster        Reads a body's memberships; built over the object service when not given
	 * @param WrittenElectorateResolver|null $memberships   The body's voting members; without it only participant rows vote
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		?BodyRosterReader $roster=null,
		private readonly ?WrittenElectorateResolver $memberships=null,
	) {
		$this->roster = ($roster ?? new BodyRosterReader(objectService: $objectService));
	}//end __construct()

	/**
	 * Get the OpenRegister ObjectService.
	 *
	 * @return object
	 */
	private function objectService(): object {
		return $this->objectService;
	}//end objectService()

	/**
	 * Resolve the governance-body UUID linked to a meeting.
	 *
	 * Returns null when the meeting cannot be found or has no governance body.
	 *
	 * @param string $meetingId Meeting UUID
	 *
	 * @return string|null The governance-body UUID or null
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2
	 */
	public function resolveGovernanceBodyId(string $meetingId): ?string {
		$objectService = $this->objectService();

		// OpenRegister's ObjectService::find() THROWS DoesNotExistException for an
		// unknown id; it does not return null. The `=== null` branch below could
		// therefore never be taken, and the exception escaped every caller — up
		// through VotingRoundGuard::requireChairOrSecretary(), whose own docblock
		// promises "fail closed: any failure yields a 401/403". An unknown
		// meetingId in a request body answered 500 instead of 403.
		//
		// "Not found" is this method's documented answer, so it is translated here
		// and only here; every other failure still propagates.
		try {
			$meetingEntity = $objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		} catch (DoesNotExistException) {
			return null;
		}

		if ($meetingEntity === null) {
			return null;
		}

		return self::governanceBodyIn(meeting: $meetingEntity->jsonSerialize());
	}//end resolveGovernanceBodyId()

	/**
	 * The governance-body UUID in a serialised meeting's relations, or null.
	 *
	 * @param array<string, mixed> $meeting The serialised meeting.
	 *
	 * @return string|null The governance-body UUID or null
	 */
	private static function governanceBodyIn(array $meeting): ?string {
		// OpenRegister serialises relations in two shapes: a structured list
		// ([{ 'schema' => ..., 'id' => ... }, ...]) and a flat object keyed by the
		// source field name ({ 'governanceBody' => '<id>', ... }). Meetings carry
		// the body link in the flat form, so both must be honoured.
		$relations = ($meeting['@self']['relations'] ?? ($meeting['relations'] ?? []));
		if (is_array($relations) === false) {
			return null;
		}

		foreach ($relations as $key => $relation) {
			if (self::isBodyRelation(key: $key, relation: $relation) === true) {
				return self::bodyIdOf(relation: $relation);
			}
		}

		return null;
	}//end governanceBodyIn()

	/**
	 * Whether one relations entry is the governance-body link, in either shape.
	 *
	 * @param int|string $key      The entry's key (the field name in the flat form).
	 * @param mixed      $relation The entry.
	 *
	 * @return bool True for the governance-body link
	 */
	private static function isBodyRelation(int|string $key, mixed $relation): bool {
		if (is_array($relation) === true) {
			return ($relation['schema'] ?? '') === 'governance-body';
		}

		// Flat form: the field name is the relation target (e.g. 'governanceBody').
		return is_string($relation) === true && $key === 'governanceBody';
	}//end isBodyRelation()

	/**
	 * The UUID of a governance-body link: the structured entry's id, or the flat string itself.
	 *
	 * @param mixed $relation The entry, already known to be the governance-body link.
	 *
	 * @return string|null The UUID, or null when a structured entry has no id
	 */
	private static function bodyIdOf(mixed $relation): ?string {
		if (is_array($relation) === true) {
			return ($relation['id'] ?? null);
		}

		return $relation;
	}//end bodyIdOf()

	/**
	 * Return all participant objects for a meeting.
	 *
	 * Resolves meeting → governanceBody → participants. Returns an empty array
	 * when the meeting or governance body cannot be resolved.
	 *
	 * @param string $meetingId Meeting UUID
	 *
	 * @return array<int, array<string, mixed>> Serialised participant objects
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2
	 */
	public function resolveMeetingParticipants(string $meetingId): array {
		$governanceBodyId = $this->resolveGovernanceBodyId(meetingId: $meetingId);
		if ($governanceBodyId === null) {
			$this->logger->warning(
				'Decidiq ParticipantResolver: no governance body linked to meeting',
				['meetingId' => $meetingId]
			);
			return [];
		}

		$objectService = $this->objectService();
		$objectService->setRegister('decidiq');
		$objectService->setSchema('participant');

		// NOTE: objects created via the standard OpenRegister object API store the
		// governance-body link as a FLAT relation keyed by the source field name —
		// `@self.relations.governanceBody` (camelCase) — NOT under the schema-slug
		// key `governance-body`. The `_relations.governance-body` findAll filter
		// therefore matches nothing for OR-object-API-created participants, which
		// previously returned an empty participant list and 403'd seeded chairs.
		//
		// Read the full participant set for the register/schema and filter in PHP
		// via relationsReference(), which honours both the structured relation list
		// and the flat field-keyed map. This mirrors how resolveGovernanceBodyId()
		// already reads the flat relation shape.
		$entities = $objectService->findAll([]);

		$participants = [];
		foreach ($entities as $entity) {
			$participant = $entity->jsonSerialize();
			if ($this->relationsReference(object: $participant, target: ['schema' => 'governance-body', 'id' => $governanceBodyId]) === false) {
				continue;
			}

			$participants[] = $participant;
		}

		return array_merge($participants, $this->membershipRows(bodyId: $governanceBodyId, participants: $participants));
	}//end resolveMeetingParticipants()

	/**
	 * Participant-shaped rows for the body's active members who have no participant row.
	 *
	 * A member whose Nextcloud account already has a participant row keeps that
	 * row, so votes stored against participant ids still resolve to the same
	 * person. Guests stay participant rows only.
	 *
	 * @param string                           $bodyId       The governance body.
	 * @param array<int, array<string, mixed>> $participants The body's participant rows.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#scenario-a-member-of-a-memberships-only-body-votes-in-a-meeting-round
	 */
	private function membershipRows(string $bodyId, array $participants): array {
		if ($this->memberships === null) {
			return [];
		}

		$known = array_fill_keys(array_map(fn (array $row): string => $this->knownAccountOf(row: $row), $participants), true);
		unset($known['']);
		$rows  = [];
		foreach ($this->memberships->resolve(bodyId: $bodyId, day: new DateTimeImmutable('today'))['electorate'] as $member) {
			if (isset($known[$member['userId']]) === false) {
				$known[$member['userId']] = true;
				$rows[] = self::membershipRow(member: $member, bodyId: $bodyId);
			}
		}

		return $rows;
	}//end membershipRows()

	/**
	 * The account a participant row already seats in the electorate, empty when it seats none.
	 *
	 * A guest row without a nextcloudUserId was added by someone for a guest without an
	 * account; its owner is who added it, not who it seats, so it must not hide that
	 * owner's own membership.
	 *
	 * @param array<string, mixed> $row A participant row.
	 *
	 * @return string The account, empty when the row seats none.
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#scenario-a-member-of-a-memberships-only-body-votes-in-a-meeting-round
	 */
	private function knownAccountOf(array $row): string {
		if (($row['role'] ?? null) === 'guest' && trim((string)($row['nextcloudUserId'] ?? '')) === '') {
			return '';
		}

		return $this->accountOf(row: $row);
	}//end knownAccountOf()

	/**
	 * The Nextcloud account of a row: its nextcloudUserId, or its owner when it has none.
	 *
	 * @param array<string, mixed> $row A participant row.
	 *
	 * @return string The account, empty when there is none.
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#scenario-a-member-of-a-memberships-only-body-votes-in-a-meeting-round
	 */
	public function accountOf(array $row): string {
		$uid = trim((string)($row['nextcloudUserId'] ?? ''));
		if ($uid === '') {
			$uid = (string)($row['owner'] ?? '');
		}

		return $uid;
	}//end accountOf()

	/**
	 * A participant-shaped row for one member of the electorate.
	 *
	 * @param array<string, mixed> $member An electorate entry (membership, person, userId, name, votingWeight).
	 * @param string               $bodyId The governance body.
	 *
	 * @return array<string, mixed>
	 */
	private static function membershipRow(array $member, string $bodyId): array {
		return [
			'id' => $member['membership'],
			'uuid' => $member['membership'],
			'membership' => $member['membership'],
			'person' => $member['person'],
			'nextcloudUserId' => $member['userId'],
			'name' => $member['name'],
			'role' => 'member',
			'votingWeight' => $member['votingWeight'],
			'governanceBody' => $bodyId,
		];
	}//end membershipRow()

	/**
	 * Determine whether a serialised object references $targetId via a relation.
	 *
	 * Honours both the structured (`{"relations.N.id": "...",
	 * "relations.N.schema": "..."}`) and the legacy flat (`{"<field>": "<id>"}`)
	 * relation shapes returned by OpenRegister.
	 *
	 * @param array<string, mixed>               $object The serialised object (jsonSerialize()).
	 * @param array{schema: string, id: string} $target The expected related schema slug and the related UUID to look for.
	 *
	 * @return bool True when the target id is referenced.
	 */
	private function relationsReference(array $object, array $target): bool {
		$relations = ($object['@self']['relations'] ?? ($object['relations'] ?? []));
		if (is_array($relations) === false) {
			return false;
		}

		foreach ($relations as $value) {
			if (self::namesTarget(value: $value, target: $target) === true) {
				return true;
			}
		}

		return false;
	}//end relationsReference()

	/**
	 * Whether one relation entry names the target: a bare id, or an object with its id and (when given) its schema.
	 *
	 * @param mixed                              $value  The relation entry.
	 * @param array{schema: string, id: string} $target The expected schema and id.
	 *
	 * @return bool
	 */
	private static function namesTarget(mixed $value, array $target): bool {
		if (is_string($value) === true) {
			return $value === $target['id'];
		}

		if (is_array($value) === false) {
			return false;
		}

		return ($value['id'] ?? null) === $target['id'] && self::schemaMatches(value: $value, schema: $target['schema']);
	}//end namesTarget()

	/**
	 * Whether a relation object's schema, when it names one, is the expected one.
	 *
	 * @param array<string, mixed> $value  The relation object.
	 * @param string               $schema The expected schema slug.
	 *
	 * @return bool
	 */
	private static function schemaMatches(array $value, string $schema): bool {
		$relSchema = ($value['schema'] ?? null);

		return $relSchema === null || $relSchema === $schema;
	}//end schemaMatches()

	/**
	 * Check whether a Nextcloud UID takes part in a meeting: an active membership of
	 * the meeting's body, or a participant row of that body (a guest, or a row the
	 * repair step could not move to a membership).
	 *
	 * A participant row matches on its nextcloudUserId, or on its `owner` when it has none.
	 *
	 * @param string $meetingId Meeting UUID
	 * @param string $nextcloudUid Nextcloud user ID to check
	 *
	 * @return bool True when the user is a participant in this meeting
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	#[Override]
	public function isParticipant(string $meetingId, string $nextcloudUid): bool {
		if (in_array($nextcloudUid, $this->membershipHolders(meetingId: $meetingId, roles: self::MEMBERSHIP_ROLES), true) === true) {
			return true;
		}

		foreach ($this->resolveMeetingParticipants(meetingId: $meetingId) as $p) {
			if (self::isParticipantRowOf(participant: $p, nextcloudUid: $nextcloudUid) === true) {
				return true;
			}
		}

		return false;
	}//end isParticipant()

	/**
	 * Whether a participant row belongs to the user: by its linked account,
	 * or by its owner when no account is linked.
	 *
	 * @param array<string, mixed> $participant  A resolved participant row.
	 * @param string               $nextcloudUid Nextcloud user ID to check.
	 *
	 * @return bool True when the row is the user's.
	 */
	private static function isParticipantRowOf(array $participant, string $nextcloudUid): bool {
		$uid = $participant['nextcloudUserId'] ?? null;
		if ($uid !== null) {
			return $uid === $nextcloudUid;
		}

		return ($participant['owner'] ?? null) === $nextcloudUid;
	}//end isParticipantRowOf()

	/**
	 * Check whether a Nextcloud UID holds one of the given roles in a meeting.
	 *
	 * The roles come from the active memberships of the meeting's body (REQ-GBD-014).
	 * A participant row of the body still counts, for a guest and for a row the
	 * repair step could not move to a membership.
	 *
	 * @param string $meetingId Meeting UUID
	 * @param string $nextcloudUid Nextcloud user ID to check
	 * @param array<string> $roles Accepted roles (e.g. ['chair', 'secretary'])
	 *
	 * @return bool True when the user holds at least one of the given roles
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	#[Override]
	public function hasRole(string $meetingId, string $nextcloudUid, array $roles): bool {
		if (in_array($nextcloudUid, $this->membershipHolders(meetingId: $meetingId, roles: $roles), true) === true) {
			return true;
		}

		foreach ($this->resolveMeetingParticipants(meetingId: $meetingId) as $p) {
			$role = $p['role'] ?? null;
			if (self::isCaller(participant: $p, nextcloudUid: $nextcloudUid) === true && in_array(needle: $role, haystack: $roles, strict: true) === true) {
				return true;
			}
		}

		return false;
	}//end hasRole()

	/**
	 * Whether a participant row is the caller (by Nextcloud id, or by owner when no id is set).
	 *
	 * @param array<string,mixed> $participant  The participant row
	 * @param string              $nextcloudUid The caller's Nextcloud uid
	 *
	 * @return bool
	 */
	private static function isCaller(array $participant, string $nextcloudUid): bool {
		$uid = $participant['nextcloudUserId'] ?? null;
		if ($uid !== null) {
			return $uid === $nextcloudUid;
		}

		return ($participant['owner'] ?? null) === $nextcloudUid;
	}//end isCaller()

	/**
	 * The accounts holding one of the roles on an active membership of the meeting's body.
	 *
	 * Only memberships whose person has an account are listed. A roster that cannot be
	 * read yields nobody here; the participant rows are still asked.
	 *
	 * @param string             $meetingId Meeting UUID
	 * @param array<int, string> $roles     Accepted roles; the legacy `chairman` and `vice-chairman` count as chair and vice-chair
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	private function membershipHolders(string $meetingId, array $roles): array {
		try {
			$bodyId = $this->resolveGovernanceBodyId(meetingId: $meetingId);
			if ($bodyId === null) {
				return [];
			}

			return array_column($this->roster->memberRoles(bodyId: $bodyId, roles: self::canonicalRoles(roles: $roles)), 'uid');
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq ParticipantResolver: could not read the body\'s memberships',
				['meetingId' => $meetingId, 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end membershipHolders()

	/**
	 * The roles by their current names, each once.
	 *
	 * @param array<int, string> $roles The roles, possibly by a legacy name.
	 *
	 * @return array<int, string>
	 */
	private static function canonicalRoles(array $roles): array {
		$names = new MembershipRole();
		return array_values(array_unique(array_map(static fn (string $role): string => $names->canonical(role: $role), $roles)));
	}//end canonicalRoles()
}//end class
