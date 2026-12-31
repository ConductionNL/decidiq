<?php

/**
 * Decidiq Proof Package Service
 *
 * Assembles the notarial evidence package for a meeting's decision-making:
 * convocation record, quorum snapshot, votes tally, and the adopted decision
 * (resolution) texts — as structured JSON plus a human-readable markdown
 * rendition, sealed with a SHA-256 integrity hash and stored in the meeting's
 * Files folder.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @spec openspec/specs/resolution-minutes/spec.md
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Kernel\Contracts\ProofPackageServiceInterface;
use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Notarial proof package assembly (resolution-minutes spec, "Provide proof of
 * proper adoption for notarial deed").
 *
 * Honesty contract: data that was never recorded (e.g. no attendance entries,
 * no convocation notice timestamp) is reported as `recorded: false` — the
 * package never fabricates evidence.
 *
 * @spec openspec/specs/resolution-minutes/spec.md
 *
 * @psalm-api Reached through ProofPackageServiceInterface, so psalm sees no caller of its public methods.
 */
class ProofPackageService implements ProofPackageServiceInterface {
	use TranslatesParameterisedText;


	/**
	 * Minutes states that count as approved: approval comes before signing and publication.
	 *
	 * @var array<int, string>
	 */
	private const APPROVED_MINUTES_STATES = ['approved', 'signed', 'published'];

	/**
	 * Minutes states that carry the signatures.
	 *
	 * @var array<int, string>
	 */
	private const SIGNED_MINUTES_STATES = ['signed', 'published'];

	/**
	 * Attendance statuses counted as present for the quorum snapshot.
	 *
	 * @var string[]
	 */
	private const PRESENT_STATUSES = [
		'present',
		'in-person',
		'remote',
		'proxy',
	];

	/**
	 * Renders the markdown rendition of the package.
	 *
	 * @var ProofPackageMarkdownRenderer
	 */
	private readonly ProofPackageMarkdownRenderer $markdown;

	/**
	 * Constructor for ProofPackageService.
	 *
	 * @param LoggerInterface $logger The logger
	 * @param ParticipantResolver $participantResolver Canonical meeting → participants resolver
	 * @param MeetingFolderService $folderService Meeting Files folder writer
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ParticipantResolver $participantResolver,
		private readonly MeetingFolderService $folderService,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?IL10N $l10n=null,
	) {
		$this->markdown = new ProofPackageMarkdownRenderer();
	}//end __construct()

	/**
	 * Assemble the notarial proof package for a meeting and store it.
	 *
	 * @param string $meetingId UUID of the meeting
	 * @param string $generatedBy Display name of the requesting user (server session)
	 *
	 * @throws MissingObjectException When the meeting is not found
	 * @throws RuntimeException When OpenRegister or Files is unavailable
	 *
	 * @return array<string,mixed> Keys: files (string[]), sha256 (string), generatedAt (string).
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	#[Override]
	public function assemble(string $meetingId, string $generatedBy): array {
		$objectService = $this->getObjectService();

		$meeting = $this->findMeeting(objectService: $objectService, meetingId: $meetingId);

		$package = $this->buildPackage(objectService: $objectService, meeting: $meeting, meetingId: $meetingId);

		$generatedAt = (new DateTimeImmutable())->format(DATE_ATOM);
		$sha256      = hash('sha256', $this->canonicalJson(data: $package));
		$envelope    = $this->envelopeOf(
			package: $package,
			integrity: ['hash' => $sha256, 'generatedAt' => $generatedAt, 'generatedBy' => $generatedBy]
		);

		$files = $this->writePackageFiles(meeting: $meeting, envelope: $envelope);

		return ['files' => $files, 'sha256' => $sha256, 'generatedAt' => $generatedAt];

	}//end assemble()

	/**
	 * The meeting as an array, refused when it does not exist.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $meetingId     The meeting UUID
	 *
	 * @return array<string, mixed>
	 *
	 * @throws MissingObjectException When the meeting was not found
	 */
	private function findMeeting(object $objectService, string $meetingId): array {
		$meetingEntity = $objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		if ($meetingEntity === null) {
			throw new MissingObjectException(message: 'Meeting not found.');
		}

		return $meetingEntity->jsonSerialize();
	}//end findMeeting()

	/**
	 * The package wrapped with its integrity block.
	 *
	 * @param array<string, mixed>  $package   The proof package
	 * @param array<string, string> $integrity The `hash`, `generatedAt` and `generatedBy`
	 *
	 * @return array<string, mixed>
	 */
	private function envelopeOf(array $package, array $integrity): array {
		return [
			'package' => $package,
			'integrity' => [
				'algorithm' => 'sha256',
				'hash' => $integrity['hash'],
				'canonical' => 'JSON, recursively key-sorted, no whitespace, UTF-8',
				'verification' => 'Recompute sha256 over the canonical JSON of the "package" member and compare.',
			],
			'generatedAt' => $integrity['generatedAt'],
			'generatedBy' => $integrity['generatedBy'],
		];
	}//end envelopeOf()

	/**
	 * Gather the evidence members of the proof package for a meeting.
	 *
	 * @param object $objectService OpenRegister ObjectService
	 * @param array<string, mixed> $meeting Serialized meeting
	 * @param string $meetingId UUID of the meeting
	 *
	 * @return array<string, mixed> Keys: meeting, convocation, quorum, votes, decisions
	 */
	private function buildPackage(object $objectService, array $meeting, string $meetingId): array {
		$agendaItems = $this->fetchRelated(objectService: $objectService, schema: 'agenda-item', meetingId: $meetingId);
		$votingRounds = $this->fetchRelated(objectService: $objectService, schema: 'voting-round', meetingId: $meetingId);
		$decisions = $this->fetchRelated(objectService: $objectService, schema: 'decision', meetingId: $meetingId);
		$minutes = $this->currentMinutes(rows: $this->fetchRelated(objectService: $objectService, schema: 'minutes', meetingId: $meetingId));
		$participants = $this->participantResolver->resolveMeetingParticipants(meetingId: $meetingId);

		return [
			'meeting' => [
				'id' => ($meeting['id'] ?? ($meeting['@self']['id'] ?? $meetingId)),
				'title' => (string)($meeting['title'] ?? ''),
				'meetingType' => (string)($meeting['meetingType'] ?? ''),
				'scheduledDate' => (string)($meeting['scheduledDate'] ?? ''),
				'location' => (string)($meeting['location'] ?? ''),
				'lifecycle' => (string)($meeting['lifecycle'] ?? ''),
			],
			'convocation' => $this->buildConvocation(meeting: $meeting, agendaItems: $agendaItems),
			'quorum' => $this->buildQuorumSnapshot(meeting: $meeting, participants: $participants),
			'votes' => $this->buildVotesTally(votingRounds: $votingRounds),
			'decisions' => $this->buildDecisionTexts(decisions: $decisions),
			'minutes' => $this->buildMinutes(minutes: $minutes),
			'signatures' => $this->buildSignatures(minutes: $minutes),
		];

	}//end buildPackage()

	/**
	 * The current version of a meeting's minutes, when there are any.
	 *
	 * @param array<int, array<string, mixed>> $rows The minutes recorded for the meeting.
	 *
	 * @return array<string, mixed>|null The highest version, or null when none is recorded.
	 */
	private function currentMinutes(array $rows): ?array {
		$current = null;
		foreach ($rows as $row) {
			if ($current === null || (int)($row['version'] ?? 0) > (int)($current['version'] ?? 0)) {
				$current = $row;
			}
		}

		return $current;

	}//end currentMinutes()

	/**
	 * The minutes as evidence: their text once approved, otherwise their state.
	 *
	 * Minutes that are not approved are named with their current state rather
	 * than left out, so a reader sees why the package carries no minutes text.
	 *
	 * @param array<string, mixed>|null $minutes The current minutes, or null.
	 *
	 * @return array<string, mixed> The minutes member.
	 *
	 * @spec openspec/changes/archive/2026-11-20-capability-rows-get-requirements/specs/resolution-minutes/spec.md#requirement-a-meetings-evidence-is-bundled-into-one-proof-package
	 */
	private function buildMinutes(?array $minutes): array {
		if ($minutes === null) {
			return [
				'recorded' => false,
				'approved' => false,
				'state' => 'missing',
				'note' => 'No minutes are recorded for this meeting.',
			];
		}

		$state = (string)($minutes['lifecycle'] ?? 'draft');
		if (in_array($state, self::APPROVED_MINUTES_STATES, true) === false) {
			return [
				'recorded' => true,
				'approved' => false,
				'state' => $state,
				'version' => ($minutes['version'] ?? null),
				'note' => sprintf('The minutes are not approved; their current state is "%s".', $state),
			];
		}

		return [
			'recorded' => true,
			'approved' => true,
			'state' => $state,
			'id' => ($minutes['id'] ?? ($minutes['@self']['id'] ?? null)),
			'title' => (string)($minutes['title'] ?? ''),
			'version' => ($minutes['version'] ?? null),
			'approvedAt' => (string)($minutes['approvedAt'] ?? ''),
			'content' => (string)($minutes['content'] ?? ''),
		];

	}//end buildMinutes()

	/**
	 * The signatures on the minutes.
	 *
	 * @param array<string, mixed>|null $minutes The current minutes, or null.
	 *
	 * @return array{signed: bool, signedBy: array<int, string>} Whether they are signed, and by whom.
	 *
	 * @spec openspec/changes/archive/2026-11-20-capability-rows-get-requirements/specs/resolution-minutes/spec.md#requirement-a-meetings-evidence-is-bundled-into-one-proof-package
	 */
	private function buildSignatures(?array $minutes): array {
		$signers = [];
		foreach ((array)($minutes['signedBy'] ?? []) as $signer) {
			if (is_string($signer) === true && trim($signer) !== '') {
				$signers[] = trim($signer);
			}
		}

		return [
			'signed' => in_array((string)($minutes['lifecycle'] ?? ''), self::SIGNED_MINUTES_STATES, true),
			'signedBy' => $signers,
		];

	}//end buildSignatures()

	/**
	 * Write the sealed envelope as a JSON file and a Markdown rendering into
	 * the meeting's Minutes folder.
	 *
	 * @param array<string, mixed> $meeting Serialized meeting
	 * @param array<string, mixed> $envelope The sealed envelope
	 *
	 * @throws RuntimeException When encoding fails (500) or the Files backend is unavailable (503)
	 *
	 * @return string[] The JSON path, then the Markdown path
	 */
	private function writePackageFiles(array $meeting, array $envelope): array {
		$stamp = (new DateTimeImmutable())->format('Y-m-d Hi');
		$baseName = 'Proof package ' . $stamp;

		$jsonContent = json_encode($envelope, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		if ($jsonContent === false) {
			throw new RuntimeException('Failed to encode the proof package.', 500);
		}

		$jsonPath = $this->folderService->writeMeetingFile(
			meeting: $meeting,
			subfolder: 'Minutes',
			fileName: $baseName . '.json',
			content: $jsonContent
		);

		$mdPath = $this->folderService->writeMeetingFile(
			meeting: $meeting,
			subfolder: 'Minutes',
			fileName: $baseName . '.md',
			content: $this->markdown->render(envelope: $envelope)
		);

		if ($jsonPath === null || $mdPath === null) {
			throw new RuntimeException(
				$this->translate(text: 'The proof package could not be stored: the file storage is unavailable.'),
				503
			);
		}

		return [$jsonPath, $mdPath];

	}//end writePackageFiles()

	/**
	 * Build the convocation record — honest about unrecorded notice data.
	 *
	 * @param array<string,mixed> $meeting The meeting payload
	 * @param array<int,array<string,mixed>> $agendaItems The meeting's agenda items
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	private function buildConvocation(array $meeting, array $agendaItems): array {
		usort(
			$agendaItems,
			static function (array $a, array $b): int {
				return ($a['orderNumber'] ?? 0) <=> ($b['orderNumber'] ?? 0);
			}
		);

		$agenda = [];
		foreach ($agendaItems as $item) {
			$agenda[] = [
				'orderNumber' => ($item['orderNumber'] ?? null),
				'title' => (string)($item['title'] ?? ($item['name'] ?? '')),
				'itemType' => (string)($item['itemType'] ?? ''),
			];
		}

		// The meeting record carries no dedicated notice-sent timestamp; the
		// registration date of the meeting object is the earliest verifiable
		// moment the convocation data existed in the system.
		$registeredAt = (string)($meeting['@self']['created'] ?? ($meeting['created'] ?? ''));

		return [
			'scheduledDate' => (string)($meeting['scheduledDate'] ?? ''),
			'meetingRegisteredAt' => $registeredAt,
			'noticeRecorded' => false,
			'noticeNote' => 'No explicit convocation-notice timestamp is recorded on the meeting object; '
				. 'the meeting registration date and published agenda below are the available convocation evidence.',
			'agenda' => $agenda,
		];

	}//end buildConvocation()

	/**
	 * Build the quorum snapshot from the participant roll.
	 *
	 * @param array<string,mixed> $meeting The meeting payload
	 * @param array<int,array<string,mixed>> $participants The meeting's participants
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	private function buildQuorumSnapshot(array $meeting, array $participants): array {
		$roll = [];
		$present = 0;
		$attendanceRecorded = false;

		foreach ($participants as $participant) {
			$status = (string)($participant['attendanceStatus'] ?? '');
			if ($status !== '') {
				$attendanceRecorded = true;
			}

			if (in_array($status, self::PRESENT_STATUSES, true) === true) {
				$present++;
			}

			$roll[] = [
				'displayName' => (string)($participant['displayName'] ?? ''),
				'role' => (string)($participant['role'] ?? ''),
				'attendanceStatus' => $status,
				'votingWeight' => ($participant['votingWeight'] ?? null),
			];
		}

		$required = (int)($meeting['quorumRequired'] ?? 0);

		return [
			'total' => count($participants),
			'present' => $present,
			'required' => $required,
			'met' => ($required > 0 && $present >= $required),
			'attendanceRecorded' => $attendanceRecorded,
			'participants' => $roll,
		];

	}//end buildQuorumSnapshot()

	/**
	 * Build the votes tally from the meeting's voting rounds.
	 *
	 * @param array<int,array<string,mixed>> $votingRounds The meeting's voting rounds
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	private function buildVotesTally(array $votingRounds): array {
		$tally = [];
		foreach ($votingRounds as $round) {
			$tally[] = [
				'id' => ($round['id'] ?? ($round['@self']['id'] ?? null)),
				'votingMethod' => (string)($round['votingMethod'] ?? ''),
				'isSecret' => (bool)($round['isSecret'] ?? false),
				'openedAt' => (string)($round['openedAt'] ?? ''),
				'closedAt' => (string)($round['closedAt'] ?? ''),
				'votesFor' => ($round['votesFor'] ?? null),
				'votesAgainst' => ($round['votesAgainst'] ?? null),
				'votesAbstain' => ($round['votesAbstain'] ?? null),
				'result' => (string)($round['result'] ?? ''),
				'quorumWith' => ($round['quorumWith'] ?? null),
			];
		}

		return $tally;
	}//end buildVotesTally()

	/**
	 * Build the adopted decision (resolution) texts.
	 *
	 * @param array<int,array<string,mixed>> $decisions The meeting's decisions
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	private function buildDecisionTexts(array $decisions): array {
		$texts = [];
		foreach ($decisions as $decision) {
			$texts[] = [
				'id' => ($decision['id'] ?? ($decision['@self']['id'] ?? null)),
				'title' => (string)($decision['title'] ?? ''),
				'text' => (string)($decision['text'] ?? ''),
				'outcome' => (string)($decision['outcome'] ?? ''),
				'legalBasis' => (string)($decision['legalBasis'] ?? ''),
				'decisionDate' => (string)($decision['decisionDate'] ?? ''),
				'lifecycle' => (string)($decision['lifecycle'] ?? ''),
				'enactedAt' => (string)($decision['enactedAt'] ?? ''),
			];
		}

		return $texts;
	}//end buildDecisionTexts()

	/**
	 * Canonical JSON: recursively key-sorted, no whitespace — the stable
	 * input for the integrity hash.
	 *
	 * @param mixed $data The data to canonicalise
	 *
	 * @return string Canonical JSON string
	 */
	private function canonicalJson(mixed $data): string {
		$sorted = $this->ksortRecursive(data: $data);
		$encoded = json_encode($sorted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		if ($encoded === false) {
			throw new RuntimeException('Failed to canonicalise the proof package.', 500);
		}

		return $encoded;
	}//end canonicalJson()

	/**
	 * Recursively sort associative arrays by key (lists keep their order).
	 *
	 * @param mixed $data The data to sort
	 *
	 * @return mixed The key-sorted data
	 */
	private function ksortRecursive(mixed $data): mixed {
		if (is_array($data) === false) {
			return $data;
		}

		foreach ($data as $key => $value) {
			$data[$key] = $this->ksortRecursive(data: $value);
		}

		if (array_is_list($data) === false) {
			ksort($data);
		}

		return $data;
	}//end ksortRecursive()

	/**
	 * Fetch ALL objects of a schema linked to the meeting (paged).
	 *
	 * @param object $objectService OpenRegister ObjectService
	 * @param string $schema The schema slug
	 * @param string $meetingId The meeting UUID
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function fetchRelated(object $objectService, string $schema, string $meetingId): array {
		$pageSize = 100;
		$offset = 0;
		$result = [];

		$objectService->setRegister('decidiq');
		$objectService->setSchema($schema);

		do {
			$page = $this->pageOf(
				objectService: $objectService,
				query: [
					'filters' => [
						'register' => 'decidiq',
						'schema' => $schema,
						'_relations.meeting' => $meetingId,
					],
					'limit' => $pageSize,
					'offset' => $offset,
				]
			);
			if ($page === null) {
				break;
			}

			$pageCount = count($page);
			$result = array_merge($result, $page);
			$offset += $pageSize;
		} while ($pageCount === $pageSize);

		return $result;
	}//end fetchRelated()

	/**
	 * One page of related objects as arrays, or null when the read failed (logged).
	 *
	 * @param object               $objectService OpenRegister ObjectService.
	 * @param array<string, mixed> $query         The findAll query, filters included.
	 *
	 * @return array<int,array<string,mixed>>|null The page.
	 */
	private function pageOf(object $objectService, array $query): ?array {
		try {
			$entities = $objectService->findAll($query);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: failed to fetch related objects for proof package',
				['schema' => $query['filters']['schema'], 'meetingId' => $query['filters']['_relations.meeting'], 'error' => $e->getMessage()]
			);
			return null;
		}

		return self::rowsOf(entities: $entities);
	}//end pageOf()

	/**
	 * The entities of a page as arrays; anything else is skipped.
	 *
	 * @param iterable<mixed> $entities The entities findAll returned.
	 *
	 * @return array<int,array<string,mixed>> The rows.
	 */
	private static function rowsOf(iterable $entities): array {
		$rows = [];
		foreach ($entities as $entity) {
			if (is_object($entity) === true && method_exists($entity, 'jsonSerialize') === true) {
				$rows[] = (array)$entity->jsonSerialize();
			} elseif (is_array($entity) === true) {
				$rows[] = $entity;
			}
		}

		return $rows;
	}//end rowsOf()

	/**
	 * Lazy-load the OpenRegister ObjectService from the container.
	 *
	 * @return object The OpenRegister ObjectService instance
	 */
	private function getObjectService(): object {
		// Injected (ADR-083): a property read throws nothing, so the old
		// catch was unreachable.
		return $this->objectService;
	}//end getObjectService()
}//end class
