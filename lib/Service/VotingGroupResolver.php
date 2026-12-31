<?php

/**
 * Decidiq VotingGroupResolver
 *
 * Turns a voting group into the meeting participants who may vote in a round.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-voting-groups-chosen-when-a-round-opens/specs/voting-group-presets/spec.md#requirement-req-vgp-002-chair-can-select-a-voting-group-preset-when-opening-a-votinground
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IL10N;
use Throwable;

/**
 * A voting group's persons, as the participants of one meeting.
 *
 * A group holds person ids; a round's eligibility is a list of the meeting's
 * participant ids. A person is matched to a participant the way the rest of
 * the app matches them ({@see PersonParticipantLookup}): the Nextcloud user id
 * first, then the e-mail address. The candidates are only the meeting's own
 * participants (the active members of its body), so a person who left the
 * body matches nobody and is reported as left out (REQ-VGP-005).
 *
 * 🔴 A GROUP THAT RESOLVES TO NOBODY IS REFUSED. A round with no participant
 * relations is open to every member of the body, so an empty resolution would
 * silently widen the vote from the group to everyone. It is refused instead.
 *
 * @spec openspec/changes/archive/2026-11-24-voting-groups-chosen-when-a-round-opens/specs/voting-group-presets/spec.md#requirement-req-vgp-002-chair-can-select-a-voting-group-preset-when-opening-a-votinground
 */
class VotingGroupResolver {
	use TranslatesText;


	/**
	 * The fields a person and a participant are matched on, strongest first.
	 *
	 * @var list<string>
	 */
	private const MATCH_ORDER = ['nextcloudUserId', 'email'];

	/**
	 * Constructor.
	 *
	 * @param ParticipantResolver    $participants  The meeting's participants and body.
	 * @param ObjectServiceInterface $objectService OpenRegister's object contract, for the group and its persons.
	 * @param IL10N|null             $l10n          Translates the refusals.
	 * @param RecusalGuard|null      $recusals      Names the members recused on a round's matter; null skips that check.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-groups-chosen-when-a-round-opens/specs/voting-group-presets/spec.md#requirement-req-vgp-002-chair-can-select-a-voting-group-preset-when-opening-a-votinground
	 */
	public function __construct(
		private readonly ParticipantResolver $participants,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?IL10N $l10n=null,
		private readonly ?RecusalGuard $recusals=null,
	) {
	}//end __construct()

	/**
	 * Leave the members recused on the round's matter out of its eligible participants (REQ-COIR-002).
	 *
	 * They move to the excluded ones, so quorum and an absolute majority are worked out against the
	 * people who may vote. A declaration read that fails raises, so the round does not open.
	 *
	 * @param array{type: string, id: string}   $subject The voted motion or amendment
	 * @param array<string, array<int, string>> $split   The preset participants split into `eligible` and `excluded`
	 *
	 * @return array<string, array<int, string>>
	 *
	 * @throws \RuntimeException When the declarations cannot be read.
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
	 */
	public function withoutRecused(array $subject, array $split): array {
		$eligible = array_values($split['eligible']);
		if ($this->recusals === null || $eligible === []) {
			return $split;
		}

		$recused = $this->recusedOf(subject: $subject, participantIds: $eligible);

		return [
			'eligible' => array_values(array_diff($eligible, $recused)),
			'excluded' => array_merge($split['excluded'], $recused),
		];
	}//end withoutRecused()

	/**
	 * The participants among `$participantIds` that are recused on the round's matter (REQ-COIR-002).
	 *
	 * Empty without a guard or without participants. A declaration read that fails raises, so the
	 * round does not open.
	 *
	 * @param array{type: string, id: string} $subject        The voted motion or amendment
	 * @param array<int, string>              $participantIds The Participant ids to check
	 *
	 * @return array<int, string> The recused ones, in the order given
	 *
	 * @throws \RuntimeException When the declarations cannot be read.
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
	 */
	public function recusedOf(array $subject, array $participantIds): array {
		if ($this->recusals === null || $participantIds === []) {
			return [];
		}

		$round = ['relations' => [['schema' => $subject['type'], 'id' => $subject['id']]]];

		return $this->recusals->recusedAmong(round: $round, participantIds: array_values($participantIds));
	}//end recusedOf()

	/**
	 * The participants of a meeting a voting group stands for, and the members it left out.
	 *
	 * @param string      $groupId   The voting group's id.
	 * @param string      $meetingId The meeting the round opens in.
	 * @param string|null $bodyId    The round's body; null means the meeting's body.
	 *
	 * @return array{participantIds: list<string>, excluded: list<array{id: string, name: string}>} The eligible participants and the left-out members.
	 *
	 * @throws InvalidArgumentException When the group does not exist, is inactive, belongs to another body, or leaves nobody to vote.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-groups-chosen-when-a-round-opens/specs/voting-group-presets/spec.md#requirement-req-vgp-005-the-chair-sees-who-a-voting-group-left-out
	 */
	public function resolve(string $groupId, string $meetingId, ?string $bodyId = null): array {
		$group = $this->usableGroup(groupId: $groupId, bodyId: ($bodyId ?? $this->participants->resolveGovernanceBodyId(meetingId: $meetingId)));
		$candidates = $this->participants->resolveMeetingParticipants(meetingId: $meetingId);

		$participantIds = [];
		$excluded = [];
		foreach (self::memberIds(group: $group) as $personId) {
			$person = $this->read(id: $personId, schema: 'person');
			$matched = $this->matchedParticipant(person: $person, candidates: $candidates);
			if ($matched === null) {
				$excluded[] = ['id' => $personId, 'name' => self::nameOf(person: $person, fallback: $personId)];
				continue;
			}

			$participantIds[$matched] = $matched;
		}

		if ($participantIds === []) {
			throw new InvalidArgumentException($this->translate(text: 'No member of this voting group is a participant of the meeting.'));
		}

		return ['participantIds' => array_values($participantIds), 'excluded' => $excluded];
	}//end resolve()

	/**
	 * The participant a person maps to, or null when the person is unknown or not a participant.
	 *
	 * @param array<string, mixed>|null        $person     The person, or null when unreadable.
	 * @param array<int, array<string, mixed>> $candidates The meeting's participants.
	 *
	 * @return string|null The participant id.
	 */
	private function matchedParticipant(?array $person, array $candidates): ?string {
		if ($person === null) {
			return null;
		}

		return self::participantFor(person: $person, candidates: $candidates);
	}//end matchedParticipant()

	/**
	 * The group, when it exists, is active and belongs to the round's body.
	 *
	 * @param string      $groupId The group's id.
	 * @param string|null $bodyId  The round's body.
	 *
	 * @return array<string, mixed> The group.
	 *
	 * @throws InvalidArgumentException When it cannot be used for this round.
	 */
	private function usableGroup(string $groupId, ?string $bodyId): array {
		$group = $this->read(id: $groupId, schema: 'voting-group');
		if ($group === null) {
			throw new InvalidArgumentException($this->translate(text: 'The voting group does not exist.'));
		}

		$refusal = $this->refusalFor(group: $group, bodyId: $bodyId);
		if ($refusal !== null) {
			throw new InvalidArgumentException($refusal);
		}

		return $group;
	}//end usableGroup()

	/**
	 * Why a voting group cannot be used for the body, or null when it can.
	 *
	 * @param array<string, mixed> $group  The group.
	 * @param string|null          $bodyId The body.
	 *
	 * @return string|null The translated refusal.
	 */
	private function refusalFor(array $group, ?string $bodyId): ?string {
		if (($group['active'] ?? true) === false) {
			return $this->translate(text: 'The voting group is not active.');
		}

		if (self::inBody(group: $group, bodyId: $bodyId) === false) {
			return $this->translate(text: 'The voting group belongs to another body.');
		}

		return null;
	}//end refusalFor()

	/**
	 * Whether the group belongs to the body.
	 *
	 * @param array<string, mixed> $group  The group.
	 * @param string|null          $bodyId The body.
	 *
	 * @return bool
	 */
	private static function inBody(array $group, ?string $bodyId): bool {
		if ($bodyId === null) {
			return false;
		}

		return self::refOf(value: ($group['governanceBody'] ?? null)) === $bodyId;
	}//end inBody()

	/**
	 * An object of decidiq's register as an array, or null when it cannot be read.
	 *
	 * @param string $id     The object's id.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null The object.
	 */
	private function read(string $id, string $schema): ?array {
		try {
			$entity = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: 'decidiq', schema: $schema));
		} catch (Throwable $e) {
			return null;
		}

		return self::asArray(entity: $entity);
	}//end read()

	/**
	 * A found entity as an array, or null when it is none.
	 *
	 * @param mixed $entity The entity found.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function asArray(mixed $entity): ?array {
		if (is_object($entity) === true && method_exists($entity, 'jsonSerialize') === true) {
			$entity = $entity->jsonSerialize();
		}

		if (is_array($entity) === false) {
			return null;
		}

		return $entity;
	}//end asArray()

	/**
	 * The person ids of a group, in order, once each.
	 *
	 * @param array<string, mixed> $group The group.
	 *
	 * @return list<string> The ids.
	 */
	private static function memberIds(array $group): array {
		$members = ($group['members'] ?? []);
		if (is_array($members) === false) {
			$members = [];
		}

		$ids = [];
		foreach ($members as $member) {
			$id = self::refOf(value: $member);
			if ($id !== null) {
				$ids[$id] = $id;
			}
		}

		return array_values($ids);
	}//end memberIds()

	/**
	 * The id of the meeting participant a person is, matched on the Nextcloud user id, then the e-mail address.
	 *
	 * @param array<string, mixed>             $person     The person.
	 * @param array<int, array<string, mixed>> $candidates The meeting's participants.
	 *
	 * @return string|null The participant id, or null when none matches.
	 */
	private static function participantFor(array $person, array $candidates): ?string {
		foreach (self::MATCH_ORDER as $field) {
			$match = self::matchOn(field: $field, person: $person, candidates: $candidates);
			if ($match !== null) {
				return $match;
			}
		}

		return null;
	}//end participantFor()

	/**
	 * The id of the first participant whose field equals the person's, or null.
	 *
	 * @param string                           $field      The field to compare.
	 * @param array<string, mixed>             $person     The person.
	 * @param array<int, array<string, mixed>> $candidates The meeting's participants.
	 *
	 * @return string|null
	 */
	private static function matchOn(string $field, array $person, array $candidates): ?string {
		$value = strtolower(trim((string)($person[$field] ?? '')));
		if ($value === '') {
			return null;
		}

		foreach ($candidates as $participant) {
			if (strtolower(trim((string)($participant[$field] ?? ''))) === $value) {
				return self::refOf(value: $participant);
			}
		}

		return null;
	}//end matchOn()

	/**
	 * What to call a person in the notice: their name, else the id.
	 *
	 * @param array<string, mixed>|null $person   The person, or null when it could not be read.
	 * @param string                    $fallback The person's id.
	 *
	 * @return string The name.
	 */
	private static function nameOf(?array $person, string $fallback): string {
		$name = trim((string)($person['name'] ?? ''));
		if ($name === '') {
			$name = trim((string)($person['givenName'] ?? '').' '.(string)($person['familyName'] ?? ''));
		}

		if ($name === '') {
			return $fallback;
		}

		return $name;
	}//end nameOf()

	/**
	 * The id a reference names: a uuid string, or an object with an id.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string|null The id.
	 */
	private static function refOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['@self']['id'] ?? ($value['uuid'] ?? null)));
		}

		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end refOf()
}//end class
