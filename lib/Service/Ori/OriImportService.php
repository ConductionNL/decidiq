<?php

/**
 * Migrates council information from an ORI register into decidiq's own schemas.
 *
 * @category Service
 * @package  OCA\Decidiq\Service\Ori
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service\Ori;

use OCA\Decidiq\Kernel\Contracts\OriImportServiceInterface;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesKeeperInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Override;

/**
 * Reads every object of a source ORI register, maps it per the mapping table in
 * the ori-adoption design, and writes decidiq objects in dependency order.
 *
 * Every object written carries `externalReference: ori:<source uuid>`; a re-run
 * finds it by that tag and updates it instead of creating a second one, and a
 * rollback deletes exactly the tagged objects. The source register is only
 * read. A reference that resolves to nothing, or a value the mapping does not
 * know, is reported as a problem rather than dropped or stored untranslated.
 * Party-level vote results are kept as an aggregate on the voting round; no
 * per-member votes are invented from them.
 *
 * The run state lives on the instance and is reset at the start of each run.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One mapping step per ORI record type.
 * @SuppressWarnings(PHPMD.TooManyMethods)
 *
 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
 *
 * @psalm-api Reached through OriImportServiceInterface, so psalm sees no caller of its public methods.
 */
class OriImportService implements OriImportServiceInterface {

	/**
	 * The register decidiq's objects live in.
	 */
	public const TARGET_REGISTER = 'decidiq';

	/**
	 * The prefix of every import tag.
	 */
	public const TAG_PREFIX = 'ori:';

	/**
	 * The target schemas, in the order they are written.
	 */
	public const TARGET_SCHEMAS = [
		'governance-body',
		'person',
		'membership',
		'meeting',
		'digital-document',
		'agenda-item',
		'decision',
		'voting-round',
	];

	/**
	 * The domain a body the import creates gets.
	 */
	private const DOMAIN = 'municipality';

	/**
	 * The council name used when no meeting names its organisation.
	 */
	private const DEFAULT_COUNCIL = 'Council';

	/**
	 * Whether this run writes nothing.
	 *
	 * @var bool
	 */
	private bool $dryRun = false;

	/**
	 * The report of this run.
	 *
	 * @var OriImportReport
	 */
	private OriImportReport $report;

	/**
	 * Import tag => uuid of every tagged object, per target schema.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $tagged = [];

	/**
	 * Import tags already written in this run, per target schema.
	 *
	 * @var array<string, array<string, true>>
	 */
	private array $written = [];

	/**
	 * Source slug => written uuid, per source schema.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $slugs = [];

	/**
	 * Political group slug => its name.
	 *
	 * @var array<string, string>
	 */
	private array $partyNames = [];

	/**
	 * Agenda item uuid => its title.
	 *
	 * @var array<string, string>
	 */
	private array $itemTitles = [];

	/**
	 * Meeting or agenda item uuid => the meeting's start, the date its decisions were taken.
	 *
	 * @var array<string, string>
	 */
	private array $meetingDates = [];

	/**
	 * The council body's name and uuid.
	 *
	 * @var array{name: string, uuid: string}
	 */
	private array $council = ['name' => '', 'uuid' => ''];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface         $objectService Reads the source register and writes decidiq's.
	 * @param OriExportMapper                $mapper        Reads ORI records.
	 * @param LifecycleStatesKeeperInterface $states        Lets a historic record keep its own lifecycle state on create.
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/tasks.md#2-ori-importer-data-migration-target
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly OriExportMapper $mapper,
		private readonly LifecycleStatesKeeperInterface $states,
	) {
		$this->report = new OriImportReport();
	}//end __construct()

	/**
	 * Import every object of a source ORI register.
	 *
	 * @param string $sourceRegister The source register's slug.
	 * @param string $cutoverDate    The end date given to the memberships of an inactive member (Y-m-d).
	 *
	 * @return OriImportReport
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
	 */
	#[Override]
	public function import(string $sourceRegister='ori', string $cutoverDate=''): OriImportReport {
		$this->begin(dryRun: false);

		return $this->run(sourceRegister: $sourceRegister, cutoverDate: $cutoverDate);
	}//end import()

	/**
	 * Report what an import would write, writing nothing.
	 *
	 * @param string $sourceRegister The source register's slug.
	 * @param string $cutoverDate    The end date given to the memberships of an inactive member (Y-m-d).
	 *
	 * @return OriImportReport
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
	 */
	#[Override]
	public function preview(string $sourceRegister='ori', string $cutoverDate=''): OriImportReport {
		$this->begin(dryRun: true);

		return $this->run(sourceRegister: $sourceRegister, cutoverDate: $cutoverDate);
	}//end preview()

	/**
	 * Read the source and write (or, in a dry run, report) every mapped object.
	 *
	 * @param string $sourceRegister The source register's slug.
	 * @param string $cutoverDate    The end date given to the memberships of an inactive member (Y-m-d).
	 *
	 * @return OriImportReport
	 */
	private function run(string $sourceRegister, string $cutoverDate): OriImportReport {
		if ($cutoverDate === '') {
			$cutoverDate = date('Y-m-d');
		}

		$source = [];
		foreach (OriExportMapper::SOURCE_SCHEMAS as $role => $schema) {
			$source[$role] = $this->records(register: $sourceRegister, schema: $schema);
			$this->report->read(schema: $schema, count: count($source[$role]));
		}

		$this->importCouncil(meetings: $source['meetings']);
		$this->importBodies(records: $source['bodies']);
		$this->importPersons(records: $source['persons'], cutoverDate: $cutoverDate);
		$this->importMeetings(records: $source['meetings']);
		$this->importDocuments(records: $source['documents']);
		$this->importAgendaItems(records: $source['agendaItems'], votes: $source['votes']);
		$this->importVotes(records: $source['votes']);

		return $this->report;
	}//end run()

	/**
	 * Delete every decidiq object an import wrote, and nothing else.
	 *
	 * @return OriImportReport
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
	 */
	#[Override]
	public function rollback(): OriImportReport {
		$this->begin(dryRun: false);

		return $this->removeTagged();
	}//end rollback()

	/**
	 * Report what a rollback would delete, deleting nothing.
	 *
	 * @return OriImportReport
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
	 */
	#[Override]
	public function previewRollback(): OriImportReport {
		$this->begin(dryRun: true);

		return $this->removeTagged();
	}//end previewRollback()

	/**
	 * Delete (or, in a dry run, report) every tagged object, dependants first.
	 *
	 * @return OriImportReport
	 */
	private function removeTagged(): OriImportReport {

		foreach (array_reverse(array_keys($this->tagged)) as $schema) {
			foreach ($this->tagged[$schema] as $tag => $uuid) {
				if ($this->dryRun === false) {
					$this->objectService->deleteObject(
						new ObjectDeletion(
							uuid: $uuid,
							target: new ObjectFindTarget(register: self::TARGET_REGISTER, schema: $schema)
						),
						_rbac: false,
						_multitenancy: false
					);
				}

				$this->report->wrote(action: 'deleted', schema: $schema, reference: $tag);
			}
		}

		return $this->report;
	}//end removeTagged()

	/**
	 * Reset the run state and read the tags already in decidiq.
	 *
	 * @param bool $dryRun Whether this run writes nothing.
	 *
	 * @return void
	 */
	private function begin(bool $dryRun): void {
		$this->dryRun = $dryRun;
		$this->report = new OriImportReport(dryRun: $dryRun);
		$this->slugs = [];
		$this->partyNames = [];
		$this->itemTitles = [];
		$this->meetingDates = [];
		$this->council = ['name' => '', 'uuid' => ''];
		$this->tagged = [];
		$this->written = [];

		foreach (self::TARGET_SCHEMAS as $schema) {
			$this->tagged[$schema] = [];
			foreach ($this->records(register: self::TARGET_REGISTER, schema: $schema) as $row) {
				$tag = (string)($row['externalReference'] ?? '');
				if (str_starts_with($tag, self::TAG_PREFIX) === true && $row['id'] !== '') {
					$this->tagged[$schema][$tag] = $row['id'];
				}
			}
		}
	}//end begin()

	/**
	 * The council every member and meeting belongs to: the first organisation a meeting names.
	 *
	 * @param array<int, array<string, mixed>> $meetings The source meetings.
	 *
	 * @return void
	 */
	private function importCouncil(array $meetings): void {
		$name = self::DEFAULT_COUNCIL;
		foreach ($meetings as $record) {
			$organisation = $this->mapper->readMeeting(record: $record)['organisation'];
			if ($organisation !== null) {
				$name = $organisation;
				break;
			}
		}

		$this->council = [
			'name' => $name,
			'uuid' => $this->body(kind: 'council', name: $name, bodyType: 'legislative'),
		];
	}//end importCouncil()

	/**
	 * A body the import derives rather than reads (council, executive board, committee).
	 *
	 * @param string      $kind     council, executive or committee.
	 * @param string      $name     The body's name.
	 * @param string      $bodyType The body's type.
	 * @param string|null $parent   The parent body's uuid.
	 *
	 * @return string The body's uuid.
	 */
	private function body(string $kind, string $name, string $bodyType, ?string $parent=null): string {
		$data = ['name' => $name, 'bodyType' => $bodyType, 'domain' => self::DOMAIN];
		if ($parent !== null) {
			$data['parentBody'] = $parent;
		}

		return $this->upsert(schema: 'governance-body', tag: self::TAG_PREFIX . $kind . ':' . $name, data: $data, label: $name);
	}//end body()

	/**
	 * Political groups become bodies of type political-group under the council.
	 *
	 * @param array<int, array<string, mixed>> $records The source political groups.
	 *
	 * @return void
	 */
	private function importBodies(array $records): void {
		$schema = OriExportMapper::SOURCE_SCHEMAS['bodies'];
		foreach ($records as $record) {
			$body = $this->mapper->readBody(record: $record);
			if ($body['name'] === '') {
				$this->report->problem(schema: $schema, source: $record['id'], problem: 'has no name');
				continue;
			}

			$data = $this->politicalGroupData(record: $record, body: $body);

			$uuid = $this->upsert(schema: 'governance-body', tag: self::tag(record: $record), data: $data, label: $body['name']);
			$this->remember(schema: $schema, record: $record, uuid: $uuid);
			if ($record['slug'] !== '') {
				$this->partyNames[$record['slug']] = $body['name'];
			}
		}//end foreach
	}//end importBodies()

	/**
	 * A political group's body under the council; an unknown coalition classification is reported.
	 *
	 * @param array<string, mixed> $record The source political group.
	 * @param array<string, mixed> $body   The political group, read.
	 *
	 * @return array<string, mixed> The body.
	 */
	private function politicalGroupData(array $record, array $body): array {
		$data = [
			'name' => $body['name'],
			'bodyType' => 'political-group',
			'domain' => self::DOMAIN,
			'parentBody' => $this->council['uuid'],
		];
		if ($body['seatCount'] !== null) {
			$data['seatCount'] = $body['seatCount'];
		}

		if ($body['coalitionRole'] !== null) {
			$data['coalitionRole'] = $body['coalitionRole'];
		} else if ($body['coalitionRoleSource'] !== null) {
			$this->report->problem(
				schema: OriExportMapper::SOURCE_SCHEMAS['bodies'],
				source: $record['id'],
				problem: 'unknown classification ' . json_encode($body['coalitionRoleSource'])
			);
		}

		return $data;
	}//end politicalGroupData()

	/**
	 * Council members become a person, a membership of the council (or the
	 * executive board) and a membership of their political group.
	 *
	 * @param array<int, array<string, mixed>> $records     The source members.
	 * @param string                           $cutoverDate End date of an inactive member's memberships.
	 *
	 * @return void
	 */
	private function importPersons(array $records, string $cutoverDate): void {
		$schema = OriExportMapper::SOURCE_SCHEMAS['persons'];
		foreach ($records as $record) {
			$person = $this->mapper->readPerson(record: $record);
			if ($person['name'] === '') {
				$this->report->problem(schema: $schema, source: $record['id'], problem: 'has no name');
				continue;
			}

			$tag = self::tag(record: $record);
			$personUuid = $this->upsert(schema: 'person', tag: $tag, data: ['name' => $person['name']], label: $person['name']);
			$this->remember(schema: $schema, record: $record, uuid: $personUuid);

			$this->importMemberships(record: $record, person: $person, personUuid: $personUuid, cutoverDate: $cutoverDate);
		}//end foreach
	}//end importPersons()

	/**
	 * A member's membership of the council (or executive board) and of their political group.
	 *
	 * @param array<string, mixed> $record      The source member.
	 * @param array<string, mixed> $person      The member, read.
	 * @param string               $personUuid  The person written.
	 * @param string               $cutoverDate End date of an inactive member's memberships.
	 *
	 * @return void
	 */
	private function importMemberships(array $record, array $person, string $personUuid, string $cutoverDate): void {
		$schema = OriExportMapper::SOURCE_SCHEMAS['persons'];
		$tag = self::tag(record: $record);
		$ending = [];
		if ($person['active'] === false) {
			// The schema's endDate is a date-time; the cutover is a day, so it ends at that day's start.
			$ending = ['endDate' => $cutoverDate . 'T00:00:00+00:00'];
		}

		$group = $this->politicalGroup(record: $record, person: $person);

		if ($person['role'] === null) {
			$this->report->problem(schema: $schema, source: $record['id'], problem: 'unknown role ' . json_encode($person['roleSource']));
		}

		if ($person['role'] !== null) {
			$membership = ['role' => $person['role'], 'person' => $personUuid, 'governanceBody' => $this->bodyFor(kind: (string)$person['body'])] + $ending;
			if ($group !== null) {
				$membership['party'] = $this->partyNames[(string)$person['party']];
			}

			$this->upsert(schema: 'membership', tag: $tag, data: $membership, label: $person['name']);
		}

		if ($group !== null) {
			$this->upsert(
				schema: 'membership',
				tag: $tag . '#group',
				data: ['role' => 'member', 'person' => $personUuid, 'governanceBody' => $group] + $ending,
				label: $person['name']
			);
		}
	}//end importMemberships()

	/**
	 * The political group a member belongs to, or null; a named group that was not imported is reported.
	 *
	 * @param array<string, mixed> $record The source member.
	 * @param array<string, mixed> $person The member, read.
	 *
	 * @return string|null The group's uuid.
	 */
	private function politicalGroup(array $record, array $person): ?string {
		if ($person['party'] === null) {
			return null;
		}

		$group = ($this->slugs[OriExportMapper::SOURCE_SCHEMAS['bodies']][$person['party']] ?? null);
		if ($group === null) {
			$this->report->problem(
				schema: OriExportMapper::SOURCE_SCHEMAS['persons'],
				source: $record['id'],
				problem: 'political group ' . $person['party'] . ' does not exist'
			);
		}

		return $group;
	}//end politicalGroup()

	/**
	 * The council, or the executive board created on first use.
	 *
	 * @param string $kind council or executive.
	 *
	 * @return string The body's uuid.
	 */
	private function bodyFor(string $kind): string {
		if ($kind !== 'executive') {
			return $this->council['uuid'];
		}

		return $this->body(
			kind: 'executive',
			name: $this->council['name'] . ' executive board',
			bodyType: 'executive-board',
			parent: $this->council['uuid']
		);
	}//end bodyFor()

	/**
	 * Meetings, held by a committee when they name one, else by their organisation's council.
	 *
	 * @param array<int, array<string, mixed>> $records The source meetings.
	 *
	 * @return void
	 */
	private function importMeetings(array $records): void {
		$schema = OriExportMapper::SOURCE_SCHEMAS['meetings'];
		foreach ($records as $record) {
			$meeting = $this->mapper->readMeeting(record: $record);
			$refusal = (new OriRecordRefusal())->ofMeeting(meeting: $meeting);
			if ($refusal !== null) {
				$this->report->problem(schema: $schema, source: $record['id'], problem: $refusal);
				continue;
			}

			$body = $this->meetingBody(meeting: $meeting);

			$data = [
				'title' => $meeting['title'],
				'meetingType' => $meeting['meetingType'],
				'lifecycle' => $meeting['lifecycle'],
				'scheduledDate' => $meeting['scheduledDate'],
				'governanceBody' => $body,
				'meetingMode' => 'in-person',
				'isPublic' => true,
			] + self::present(fields: $meeting, keys: ['endDate', 'location']);

			$uuid = $this->upsert(schema: 'meeting', tag: self::tag(record: $record), data: $data, label: $meeting['title']);
			$this->remember(schema: $schema, record: $record, uuid: $uuid);
			$this->meetingDates[$uuid] = $meeting['scheduledDate'];
		}//end foreach
	}//end importMeetings()

	/**
	 * The body holding a meeting: its committee when it names one, else its organisation's council.
	 *
	 * @param array<string, mixed> $meeting The source meeting, read.
	 *
	 * @return string The body's uuid.
	 */
	private function meetingBody(array $meeting): string {
		$body = $this->council['uuid'];
		if ($meeting['organisation'] !== null && $meeting['organisation'] !== $this->council['name']) {
			$body = $this->body(kind: 'council', name: $meeting['organisation'], bodyType: 'legislative');
		}

		if ($meeting['committee'] !== null) {
			$body = $this->body(kind: 'committee', name: $meeting['committee'], bodyType: 'advisory-body', parent: $body);
		}

		return $body;
	}//end meetingBody()

	/**
	 * Council documents become digital documents.
	 *
	 * @param array<int, array<string, mixed>> $records The source documents.
	 *
	 * @return void
	 */
	private function importDocuments(array $records): void {
		$schema = OriExportMapper::SOURCE_SCHEMAS['documents'];
		foreach ($records as $record) {
			$document = $this->mapper->readDocument(record: $record);
			if ($document['documentType'] === null) {
				$this->report->problem(schema: $schema, source: $record['id'], problem: 'unknown type ' . json_encode($document['typeSource']));
				continue;
			}

			$data = ['name' => $document['name'], 'documentType' => $document['documentType']]
				+ self::present(fields: $document, keys: ['classification', 'url', 'fileName', 'contentSize', 'encodingFormat']);

			$uuid = $this->upsert(schema: 'digital-document', tag: self::tag(record: $record), data: $data, label: $document['name']);
			$this->remember(schema: $schema, record: $record, uuid: $uuid);
		}
	}//end importDocuments()

	/**
	 * Agenda items, parents before their children.
	 *
	 * The item type decidiq requires is derived: decision when a vote was taken
	 * on the item, discussion when it has a description or documents, else
	 * informational.
	 *
	 * @param array<int, array<string, mixed>> $records The source agenda items.
	 * @param array<int, array<string, mixed>> $votes   The source votes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/tasks.md#2-ori-importer-data-migration-target
	 */
	private function importAgendaItems(array $records, array $votes): void {
		$voted = $this->votedAgendaItems(votes: $votes);

		$items = [];
		foreach ($records as $record) {
			$items[] = ['record' => $record, 'item' => $this->mapper->readAgendaItem(record: $record)];
		}

		foreach (self::parentsFirst(items: $items) as $entry) {
			$this->importAgendaItem(record: $entry['record'], item: $entry['item'], voted: $voted);
		}
	}//end importAgendaItems()

	/**
	 * The slugs of the agenda items that were voted on.
	 *
	 * @param array<int, array<string, mixed>> $votes The vote records
	 *
	 * @return array<string, true>
	 */
	private function votedAgendaItems(array $votes): array {
		$voted = [];
		foreach ($votes as $vote) {
			$slug = $this->mapper->readVote(record: $vote)['agendaItem'];
			if ($slug !== null) {
				$voted[$slug] = true;
			}
		}

		return $voted;
	}//end votedAgendaItems()

	/**
	 * Import one agenda item under its meeting, or report that the meeting does not exist.
	 *
	 * @param array<string, mixed>       $record The source record
	 * @param array<string, mixed>       $item   The record as the mapper read it
	 * @param array<string, true>        $voted  Slugs of the voted-on agenda items
	 *
	 * @return void
	 */
	private function importAgendaItem(array $record, array $item, array $voted): void {
		$schema  = OriExportMapper::SOURCE_SCHEMAS['agendaItems'];
		$meeting = $this->resolve(sourceRole: 'meetings', slug: $item['meeting']);
		if ($meeting === null) {
			$this->report->problem(schema: $schema, source: $record['id'], problem: 'meeting ' . json_encode($item['meeting']) . ' does not exist');
			return;
		}

		$data = $this->agendaItemData(record: $record, item: $item, meeting: $meeting, voted: isset($voted[$record['slug']]));
		$uuid = $this->upsert(schema: 'agenda-item', tag: self::tag(record: $record), data: $data, label: $item['title']);
		$this->remember(schema: $schema, record: $record, uuid: $uuid);
		$this->itemTitles[$uuid] = $item['title'];
		$this->inheritMeetingDate(item: $uuid, meeting: $meeting);
	}//end importAgendaItem()

	/**
	 * The agenda-item record: title, type, order, meeting and its references.
	 *
	 * @param array<string, mixed> $record  The source record
	 * @param array<string, mixed> $item    The record as the mapper read it
	 * @param string               $meeting The imported meeting UUID
	 * @param bool                 $voted   Whether the item was voted on
	 *
	 * @return array<string, mixed>
	 */
	private function agendaItemData(array $record, array $item, string $meeting, bool $voted): array {
		return [
			'title' => $item['title'],
			'itemType' => self::itemType(item: $item, voted: $voted),
			'orderNumber' => $item['orderNumber'],
			'meeting' => $meeting,
		] + self::present(fields: $item, keys: ['description']) + $this->itemReferences(record: $record, item: $item);
	}//end agendaItemData()

	/**
	 * Let an agenda item carry its meeting's date, when the meeting has one.
	 *
	 * @param string $item    The agenda item uuid.
	 * @param string $meeting The meeting uuid.
	 *
	 * @return void
	 */
	private function inheritMeetingDate(string $item, string $meeting): void {
		if (isset($this->meetingDates[$meeting]) === true) {
			$this->meetingDates[$item] = $this->meetingDates[$meeting];
		}
	}//end inheritMeetingDate()

	/**
	 * The date a decision on this agenda item was taken: its meeting's date, or nothing.
	 *
	 * A decided decision carries its date (the schema's terminal-completeness rule).
	 *
	 * @param string $item The agenda item uuid.
	 *
	 * @return array<string, string> `['decisionDate' => ...]`, or an empty array.
	 */
	private function decisionDate(string $item): array {
		if (isset($this->meetingDates[$item]) === false) {
			return [];
		}

		return ['decisionDate' => $this->meetingDates[$item]];
	}//end decisionDate()

	/**
	 * The item type decidiq requires, derived from what the source item holds.
	 *
	 * @param array<string, mixed> $item  The source item, read.
	 * @param bool                 $voted Whether a vote was taken on it.
	 *
	 * @return string decision, discussion or informational.
	 */
	private static function itemType(array $item, bool $voted): string {
		if ($voted === true) {
			return 'decision';
		}

		if ($item['description'] !== null || $item['documents'] !== []) {
			return 'discussion';
		}

		return 'informational';
	}//end itemType()

	/**
	 * An agenda item's documents and parent, resolved; each that resolves to nothing is reported.
	 *
	 * @param array<string, mixed> $record The source record.
	 * @param array<string, mixed> $item   The source item, read.
	 *
	 * @return array<string, mixed> `documents` and `parentItem`, when there are any.
	 */
	private function itemReferences(array $record, array $item): array {
		$schema = OriExportMapper::SOURCE_SCHEMAS['agendaItems'];
		$references = [];
		foreach ($item['documents'] as $slug) {
			$document = $this->resolve(sourceRole: 'documents', slug: $slug);
			if ($document === null) {
				$this->report->problem(schema: $schema, source: $record['id'], problem: 'document ' . $slug . ' does not exist');
				continue;
			}

			$references['documents'][] = $document;
		}

		if ($item['parentItem'] === null) {
			return $references;
		}

		$parent = $this->resolve(sourceRole: 'agendaItems', slug: $item['parentItem']);
		if ($parent === null) {
			$this->report->problem(schema: $schema, source: $record['id'], problem: 'parent agenda item ' . $item['parentItem'] . ' does not exist');
			return $references;
		}

		$references['parentItem'] = $parent;

		return $references;
	}//end itemReferences()

	/**
	 * Votes become a decision on the agenda item and the voting round that decided it.
	 *
	 * @param array<int, array<string, mixed>> $records The source votes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/tasks.md#2-ori-importer-data-migration-target
	 */
	private function importVotes(array $records): void {
		foreach ($records as $record) {
			$this->importVote(record: $record);
		}
	}//end importVotes()

	/**
	 * Import one vote as a decided decision and its voting round, or report why it was refused.
	 *
	 * @param array<string, mixed> $record The source record
	 *
	 * @return void
	 */
	private function importVote(array $record): void {
		$vote = $this->mapper->readVote(record: $record);
		$item = $this->resolve(sourceRole: 'agendaItems', slug: $vote['agendaItem']);
		$refusal = (new OriRecordRefusal())->ofVote(vote: $vote, item: $item);
		if ($item === null || $refusal !== null) {
			$this->report->problem(schema: OriExportMapper::SOURCE_SCHEMAS['votes'], source: $record['id'], problem: $refusal);
			return;
		}

		$tag   = self::tag(record: $record);
		$label = $vote['subject'];
		$round = $this->roundOfVote(record: $record, vote: $vote);

		$round['subjectDecision'] = $this->upsert(schema: 'decision', tag: $tag, data: $this->decisionOfVote(vote: $vote, item: $item), label: $label);
		$this->upsert(schema: 'voting-round', tag: $tag, data: $round, label: $label);
	}//end importVote()

	/**
	 * The decision a vote was taken on.
	 *
	 * @param array<string, mixed> $vote The vote as the mapper read it
	 * @param string               $item The imported agenda item UUID
	 *
	 * @return array<string, mixed>
	 */
	private function decisionOfVote(array $vote, string $item): array {
		return [
			'title' => $vote['subject'],
			'text' => $vote['subject'],
			'decisionType' => $vote['decisionType'],
			'lifecycle' => 'decided',
			'subjectSchema' => 'agenda-item',
			'subjectId' => $item,
			'subjectLabel' => ($this->itemTitles[$item] ?? ''),
		] + $this->decisionDate(item: $item) + self::present(fields: $vote, keys: ['outcome']);
	}//end decisionOfVote()

	/**
	 * The voting round of a vote, with its per-party results.
	 *
	 * @param array<string, mixed> $record The source record
	 * @param array<string, mixed> $vote   The vote as the mapper read it
	 *
	 * @return array<string, mixed>
	 */
	private function roundOfVote(array $record, array $vote): array {
		return [
			'votingMethod' => 'for-against-abstain',
			'isSecret' => false,
			'partyResults' => $this->partyResults(record: $record, results: $vote['partyResults']),
		] + self::present(fields: $vote, keys: ['votesFor', 'votesAgainst', 'votesAbstain'])
			+ self::present(fields: ['result' => $vote['outcome']], keys: ['result']);
	}//end roundOfVote()

	/**
	 * Party results as recorded: the party's body when it is known, else its name as given.
	 *
	 * @param array<string, mixed>             $record  The source vote.
	 * @param array<int, array<string, mixed>> $results The party results read from it.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function partyResults(array $record, array $results): array {
		$rows = [];
		foreach ($results as $result) {
			$row = [];
			if ($result['party'] !== null) {
				$row['party'] = ($this->resolve(sourceRole: 'bodies', slug: $result['party']) ?? $result['party']);
			}

			if ($result['value'] !== null) {
				$row['value'] = $result['value'];
			}

			if ($result['value'] === null) {
				$this->report->problem(
					schema: OriExportMapper::SOURCE_SCHEMAS['votes'],
					source: $record['id'],
					problem: 'unknown party vote ' . json_encode($result['valueSource'])
				);
			}

			if ($result['seatCount'] !== null) {
				$row['seatCount'] = $result['seatCount'];
			}

			$rows[] = $row;
		}

		return $rows;
	}//end partyResults()

	/**
	 * Create the tagged object, or update it when a run already wrote it.
	 *
	 * @param string               $schema The target schema.
	 * @param string               $tag    The import tag.
	 * @param array<string, mixed> $data   The object.
	 * @param string               $label  A readable name for the report.
	 *
	 * @return string The object's uuid; in a dry run a placeholder when it does not exist yet.
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/tasks.md#2-ori-importer-data-migration-target
	 */
	private function upsert(string $schema, string $tag, array $data, string $label): string {
		$existing = ($this->tagged[$schema][$tag] ?? null);
		if ($existing !== null && isset($this->written[$schema][$tag]) === true) {
			// A derived body (the council, a committee) is reached once per meeting or member; write it once.
			return $existing;
		}

		$action = 'updated';
		if ($existing === null) {
			$action = 'created';
		}
		$data['externalReference'] = $tag;

		$uuid = ($existing ?? 'dry-run:' . $tag);
		if ($this->dryRun === false) {
			// An imported record is history: a decided decision is created decided, not in the schema's initial state.
			$saved = $this->states->keepingStates(
				fn () => $this->objectService->saveObject(
					object: $data,
					options: new ObjectSaveOptions(
						target: new ObjectFindTarget(register: self::TARGET_REGISTER, schema: $schema),
						uuid: $existing
					),
					_rbac: false,
					_multitenancy: false
				)
			);
			$uuid = (string)$saved->getUuid();
		}

		$this->tagged[$schema][$tag] = $uuid;
		$this->written[$schema][$tag] = true;
		$this->report->wrote(action: $action, schema: $schema, reference: $tag, label: $label);

		return $uuid;
	}//end upsert()

	/**
	 * Remember which uuid a source slug was written to.
	 *
	 * @param string               $schema The source schema.
	 * @param array<string, mixed> $record The source record.
	 * @param string               $uuid   The uuid written.
	 *
	 * @return void
	 */
	private function remember(string $schema, array $record, string $uuid): void {
		if ($record['slug'] !== '') {
			$this->slugs[$schema][$record['slug']] = $uuid;
		}
	}//end remember()

	/**
	 * The uuid a source slug was written to, or null.
	 *
	 * @param string      $sourceRole The source schema's role in OriExportMapper::SOURCE_SCHEMAS.
	 * @param string|null $slug       The slug.
	 *
	 * @return string|null
	 */
	private function resolve(string $sourceRole, ?string $slug): ?string {
		if ($slug === null) {
			return null;
		}

		return ($this->slugs[OriExportMapper::SOURCE_SCHEMAS[$sourceRole]][$slug] ?? null);
	}//end resolve()

	/**
	 * Every object of one schema in one register, as arrays with `id` and `slug`.
	 *
	 * @param string $register The register's slug.
	 * @param string $schema   The schema's slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function records(string $register, string $schema): array {
		$rows = $this->objectService->findAll(
			config: ['filters' => ['register' => $register, 'schema' => $schema]],
			_rbac: false,
			_multitenancy: false
		);

		$records = [];
		foreach ($rows as $row) {
			if ($row instanceof ObjectEntityInterface) {
				$row = ['id' => (string)$row->getUuid()] + $row->getObject();
			}

			$row = (array)$row;
			$self = (array)($row['@self'] ?? []);
			$row['id'] = (string)($row['id'] ?? ($row['uuid'] ?? ($self['id'] ?? '')));
			$row['slug'] = (string)($row['slug'] ?? ($self['slug'] ?? ''));
			$records[] = $row;
		}

		return $records;
	}//end records()

	/**
	 * The import tag of a source record.
	 *
	 * @param array<string, mixed> $record The source record.
	 *
	 * @return string
	 */
	private static function tag(array $record): string {
		return self::TAG_PREFIX . $record['id'];
	}//end tag()

	/**
	 * The named fields that carry a value.
	 *
	 * @param array<string, mixed> $fields The fields.
	 * @param array<int, string>   $keys   The names to keep.
	 *
	 * @return array<string, mixed>
	 */
	private static function present(array $fields, array $keys): array {
		$present = [];
		foreach ($keys as $key) {
			if (($fields[$key] ?? null) !== null) {
				$present[$key] = $fields[$key];
			}
		}

		return $present;
	}//end present()

	/**
	 * Agenda items ordered so a parent comes before its children; an item whose
	 * parent never appears keeps its place at the end.
	 *
	 * @param array<int, array{record: array<string, mixed>, item: array<string, mixed>}> $items The items.
	 *
	 * @return array<int, array{record: array<string, mixed>, item: array<string, mixed>}>
	 */
	private static function parentsFirst(array $items): array {
		$ordered = [];
		$placed = [];
		$pending = $items;
		do {
			$progress = false;
			foreach ($pending as $index => $entry) {
				$parent = $entry['item']['parentItem'];
				if ($parent === null || isset($placed[$parent]) === true) {
					$ordered[] = $entry;
					$placed[$entry['record']['slug']] = true;
					unset($pending[$index]);
					$progress = true;
				}
			}
		} while ($progress === true && $pending !== []);

		return array_merge($ordered, array_values($pending));
	}//end parentsFirst()
}//end class
