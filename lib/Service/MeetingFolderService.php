<?php

/**
 * Decidiq Meeting Folder Service
 *
 * Creates the structured Files folder tree for a meeting:
 * "Decidesk/<body>/<date> <title>/" with "Agenda Documents" and
 * "Minutes" subfolders (nextcloud-integration spec, Files requirement).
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
 * @spec openspec/specs/nextcloud-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use OCA\Decidiq\Kernel\Contracts\MeetingFolderServiceInterface;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Builds the per-meeting document folder structure via OpenRegister's
 * FileService (the motion dossier-folder pattern, extended with the
 * spec's body/date/title hierarchy and the two standard subfolders).
 *
 * ## Access-control note (documented limitation)
 *
 * Folders are created in the OpenRegister app storage. Per-member
 * read/write differentiation (body members read, secretary/chair write)
 * requires the groupfolders app with ACL support; plain app storage
 * cannot express per-object ACLs. Until a groupfolders integration is
 * configured, visibility follows the register's sharing configuration.
 * This limitation is recorded in the spec delta.
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 *
 * @psalm-api Reached through MeetingFolderServiceInterface, so psalm sees no caller of its public methods.
 */
class MeetingFolderService implements MeetingFolderServiceInterface {

	/**
	 * Subfolders created under every meeting folder.
	 *
	 * @var string[]
	 */
	public const SUBFOLDERS = [
		'Agenda Documents',
		'Minutes',
	];

	/**
	 * Constructor for MeetingFolderService.
	 *
	 * @param ContainerInterface $container DI container (lazy-loads OpenRegister's FileService + ObjectService)
	 * @param LoggerInterface $logger The logger
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Ensure the folder tree for a meeting exists (idempotent, fail-soft).
	 *
	 * @param array<string, mixed> $meeting Meeting object payload (post-create)
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return string|null The created meeting folder path, or null on failure
	 */
	#[Override]
	public function ensureMeetingFolders(array $meeting): ?string {
		$title = (string)($meeting['title'] ?? ($meeting['name'] ?? ''));
		$uuid = (string)($meeting['id'] ?? ($meeting['@self']['id'] ?? ''));
		if ($title === '' && $uuid === '') {
			return null;
		}

		try {
			$path = $this->createTree(meeting: $meeting, title: $title, uuid: $uuid);

			$this->logger->info('Decidiq: meeting folder tree ensured', ['path' => $path, 'meetingId' => $uuid]);
			return $path;
		} catch (Throwable $e) {
			// Fail soft: a meeting must never fail to save because Files is unavailable.
			$this->logger->warning(
				'Decidiq: meeting folder creation failed',
				['meetingId' => $uuid, 'error' => $e->getMessage()]
			);
			return null;
		}//end try

	}//end ensureMeetingFolders()

	/**
	 * Create the meeting's folder and its subfolders.
	 *
	 * @param array<string, mixed> $meeting The meeting
	 * @param string               $title   The meeting title
	 * @param string               $uuid    The meeting id
	 *
	 * @return string The meeting folder path
	 */
	private function createTree(array $meeting, string $title, string $uuid): string {
		if (class_exists('OCA\OpenRegister\Service\FileService') === false) {
			throw new RuntimeException('OpenRegister is not available to hold the meeting folders.');
		}

		$segments    = $this->folderSegments(meeting: $meeting, ids: ['title' => $title, 'uuid' => $uuid]);
		$fileService = $this->container->get('OCA\OpenRegister\Service\FileService');

		$path = (new MeetingFileTree())->createPath(fileService: $fileService, segments: $segments);
		foreach (self::SUBFOLDERS as $subfolder) {
			$fileService->createFolder($path . '/' . $subfolder);
		}

		return $path;
	}//end createTree()

	/**
	 * The path segments of a meeting's folder: Decidesk, the body, then date and title.
	 *
	 * @param array<string, mixed>                $meeting Meeting object payload
	 * @param array{title: string, uuid: string} $ids     The meeting's title and UUID
	 *
	 * @return array<int, string> The folder path segments, outermost first
	 */
	private function folderSegments(array $meeting, array $ids): array {
		$bodyName = $this->resolveBodyName(meeting: $meeting);
		$date = $this->resolveDate(meeting: $meeting);

		$segments = ['Decidesk'];
		if ($bodyName !== '') {
			$segments[] = $this->sanitize(name: $bodyName);
		}

		$leafName = $ids['uuid'];
		if ($ids['title'] !== '') {
			$leafName = $ids['title'] . $this->sessionSuffix(meeting: $meeting, uuid: $ids['uuid']);
		}

		$segments[] = trim($date . ' ' . $this->sanitize(name: $leafName));

		return $segments;

	}//end folderSegments()

	/**
	 * What keeps a session's folder apart from its sibling sessions' folders.
	 *
	 * A session takes its evening's body and date, so two sessions with the
	 * same title would otherwise share one folder, and the second session's
	 * subtitles and recording files would overwrite the first's. A session
	 * (a meeting with a `parentMeeting`) therefore carries its own uuid,
	 * whole, since only the whole uuid is sure to differ; a meeting that is
	 * no session keeps its folder name.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 * @param string               $uuid    The meeting's uuid.
	 *
	 * @return string The suffix, empty for a meeting that is no session.
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-005-each-parallel-session-keeps-its-own-recording-and-subtitles
	 */
	private function sessionSuffix(array $meeting, string $uuid): string {
		$parent = $meeting['parentMeeting'] ?? null;
		if (is_string($parent) === false || trim($parent) === '' || $uuid === '') {
			return '';
		}

		return ' (' . $uuid . ')';
	}//end sessionSuffix()

	/**
	 * Write a file into a subfolder of a meeting's folder tree (fail-soft).
	 *
	 * Ensures the meeting folder tree exists (idempotent), resolves the
	 * requested subfolder node via the OpenRegister FileService, and writes
	 * the given content. An existing file with the same name is overwritten
	 * (putContent) so re-generation updates the document in place.
	 *
	 * @param array<string, mixed> $meeting Meeting object payload
	 * @param string $subfolder Subfolder name (e.g. 'Minutes')
	 * @param string $fileName File name including extension
	 * @param string $content File content (text or binary)
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 *
	 * @return string|null The full file path on success, or null on failure
	 */
	public function writeMeetingFile(array $meeting, string $subfolder, string $fileName, string $content): ?string {
		$meetingPath = $this->ensureMeetingFolders(meeting: $meeting);
		if ($meetingPath === null) {
			return null;
		}

		try {
			$fileService = $this->container->get('OCA\OpenRegister\Service\FileService');

			$safeName = $this->sanitize(name: $fileName);
			$folderPath = $meetingPath . '/' . $this->sanitize(name: $subfolder);

			// CreateFolder is idempotent and returns the (existing or new) Folder node.
			$folderNode = $fileService->createFolder($folderPath);

			(new MeetingFileTree())->putFile(folderNode: $folderNode, name: $safeName, content: $content);

			$filePath = $folderPath . '/' . $safeName;
			$this->logger->info('Decidiq: meeting file written', ['path' => $filePath]);
			return $filePath;
		} catch (Throwable $e) {
			// Fail soft, same posture as ensureMeetingFolders: document generation
			// surfaces the failure to the caller (null), nothing fatals.
			$this->logger->warning(
				'Decidiq: meeting file write failed',
				['subfolder' => $subfolder, 'fileName' => $fileName, 'error' => $e->getMessage()]
			);
			return null;
		}//end try

	}//end writeMeetingFile()

	/**
	 * Find a file in a meeting subfolder, or null when it is not there.
	 *
	 * @param array<string, mixed> $meeting   Meeting object payload
	 * @param string               $subfolder Subfolder name
	 * @param string               $fileName  File name including extension
	 *
	 * @spec openspec/changes/archive/2026-10-10-live-public-livestream/specs/meeting-broadcast/spec.md#requirement-req-lstr-007-a-caption-track-is-public-only-after-the-clerk-releases-it
	 *
	 * @return \OCP\Files\File|null The file, or null when it does not exist or Files is unavailable
	 */
	public function meetingFile(array $meeting, string $subfolder, string $fileName): ?\OCP\Files\File {
		$meetingPath = $this->ensureMeetingFolders(meeting: $meeting);
		if ($meetingPath === null) {
			return null;
		}

		return $this->fileNode(folderPath: $meetingPath . '/' . $this->sanitize(name: $subfolder), name: $this->sanitize(name: $fileName));

	}//end meetingFile()

	/**
	 * Find a file this service wrote, by the path writeMeetingFile() returned.
	 *
	 * @param string $path The path.
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 *
	 * @return \OCP\Files\File|null The file, or null when it is not there or Files is unavailable.
	 */
	public function fileAt(string $path): ?\OCP\Files\File {
		$slash = strrpos($path, '/');
		if ($slash === false) {
			return null;
		}

		return $this->fileNode(folderPath: substr($path, 0, $slash), name: substr($path, ($slash + 1)));

	}//end fileAt()

	/**
	 * The file with this name in this folder, or null when it is not a file or Files is unavailable.
	 *
	 * @param string $folderPath The folder path, created when missing
	 * @param string $name       The file name
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 *
	 * @return \OCP\Files\File|null The file, or null.
	 */
	private function fileNode(string $folderPath, string $name): ?\OCP\Files\File {
		try {
			$node = $this->container->get('OCA\OpenRegister\Service\FileService')->createFolder($folderPath)->get($name);
		} catch (Throwable) {
			return null;
		}

		if (($node instanceof \OCP\Files\File) === false) {
			return null;
		}

		return $node;

	}//end fileNode()

	/**
	 * Read back a file this service wrote, by the path writeMeetingFile() returned.
	 *
	 * @param string $path The path.
	 *
	 * @spec openspec/specs/case-system-exchange/spec.md#requirement-req-csdx-005-the-meeting-file-goes-back-to-the-case-system-after-approval
	 *
	 * @return string|null The content, or null when the file cannot be read.
	 */
	public function readMeetingFile(string $path): ?string {
		$slash = strrpos($path, '/');
		if ($slash === false) {
			return null;
		}

		try {
			$folder = $this->container->get('OCA\OpenRegister\Service\FileService')->createFolder(substr($path, 0, $slash));
			return (string)$folder->get(substr($path, ($slash + 1)))->getContent();
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: meeting file read failed', ['path' => $path, 'error' => $e->getMessage()]);
			return null;
		}

	}//end readMeetingFile()

	/**
	 * Resolve the governance-body display name from the meeting's relation.
	 *
	 * @param array<string, mixed> $meeting Meeting object payload
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return string Body name, or '' when not linked / not resolvable
	 */
	private function resolveBodyName(array $meeting): string {
		$bodyId = $meeting['governanceBody'] ?? ($meeting['body'] ?? ($meeting['relations']['GovernanceBody'][0] ?? null));
		if (is_string($bodyId) === false && is_array($bodyId) === false) {
			return '';
		}

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (Throwable) {
			return '';
		}

		return (new MeetingFileTree())->bodyName(objectService: $objectService, bodyId: $bodyId);
	}//end resolveBodyName()

	/**
	 * Resolve the meeting date as YYYY-MM-DD for the folder name.
	 *
	 * @param array<string, mixed> $meeting Meeting object payload
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return string Date prefix, or '' when no parseable date exists
	 */
	private function resolveDate(array $meeting): string {
		$raw = (string)($meeting['scheduledDate'] ?? ($meeting['startDate'] ?? ($meeting['date'] ?? '')));
		if ($raw === '') {
			return '';
		}

		try {
			return (new DateTimeImmutable($raw))->format('Y-m-d');
		} catch (Throwable) {
			return '';
		}

	}//end resolveDate()

	/**
	 * Sanitize a name for use as a single Files path segment.
	 *
	 * @param string $name Raw display name
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return string Path-safe segment (no slashes/backslashes/control chars)
	 */
	private function sanitize(string $name): string {
		$clean = preg_replace('/[\/\\\\:*?"<>|]+/', '-', $name) ?? '';
		$clean = preg_replace('/[[:cntrl:]]+/', '', $clean) ?? '';
		$clean = trim($clean, ' .-');
		if ($clean === '') {
			return 'meeting';
		}

		return $clean;
	}//end sanitize()
}//end class
