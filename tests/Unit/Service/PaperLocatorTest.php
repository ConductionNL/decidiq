<?php

/**
 * Unit tests for PaperLocator.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\PaperLocator;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\Files\Config\ICachedMountInfo;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Locating a paper file on a meeting or agenda item: reachability, ownership and the meeting.
 */
#[CoversClass(\OCA\Decidiq\Service\PaperLocator::class)]
class PaperLocatorTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The root folder.
	 *
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder&MockObject $root;

	/**
	 * The mount cache.
	 *
	 * @var IUserMountCache&MockObject
	 */
	private IUserMountCache&MockObject $mounts;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Locator under test.
	 *
	 * @var PaperLocator
	 */
	private PaperLocator $locator;

	/**
	 * Build the locator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->root    = $this->createMock(IRootFolder::class);
		$this->mounts  = $this->createMock(IUserMountCache::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->locator = new PaperLocator(objectService: $this->objects, rootFolder: $this->root, logger: $this->logger, mountCache: $this->mounts);
	}//end setUp()

	/**
	 * A mount of the given user.
	 *
	 * @param string $uid The uid.
	 *
	 * @return ICachedMountInfo&MockObject
	 */
	private function mount(string $uid): ICachedMountInfo&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$mount = $this->createMock(ICachedMountInfo::class);
		$mount->method('getUser')->willReturn($user);
		return $mount;
	}//end mount()

	/**
	 * A file whose parent folder carries the given name, or whose parent cannot be read.
	 *
	 * @param string|null $parent The parent folder's name, null for an unreadable parent.
	 *
	 * @return File&MockObject
	 */
	private function file(?string $parent): File&MockObject {
		$file = $this->createMock(File::class);
		if ($parent === null) {
			$file->method('getParent')->willThrowException(new \RuntimeException('no parent'));
			return $file;
		}

		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn($parent);
		$file->method('getParent')->willReturn($folder);
		return $file;
	}//end file()

	/**
	 * A file outside the root is found through a user mount; an unreachable mount is skipped and logged.
	 *
	 * @return void
	 */
	public function testFileReachedThroughASecondMount(): void {
		$file = $this->file('MEETING-1');
		$this->root->method('getFirstNodeById')->willReturn(null);
		$this->mounts->method('getMountsForFileId')->with(7)->willReturn([$this->mount('broken'), $this->mount('ann')]);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getFirstNodeById')->with(7)->willReturn($file);
		$this->root->method('getUserFolder')->willReturnCallback(
			static function (string $uid) use ($userFolder): Folder {
				if ($uid === 'broken') {
					throw new \RuntimeException('no storage');
				}

				return $userFolder;
			}
		);
		$this->logger->expects(self::once())->method('debug')
			->with('Decidiq: paper not reachable through a mount', ['fileId' => 7, 'exception' => 'no storage']);

		$located = $this->locator->locate(schema: 'meeting', objectId: 'meeting-1', data: ['title' => 'Raad'], fileId: 7);

		$this->assertSame(['meeting' => ['title' => 'Raad'], 'agendaItemId' => null, 'file' => $file, 'fileId' => 7], $located);
	}//end testFileReachedThroughASecondMount()

	/**
	 * A file found nowhere is not located.
	 *
	 * @return void
	 */
	public function testUnreachableFileIsNotLocated(): void {
		$this->root->method('getFirstNodeById')->willReturn(null);
		$this->mounts->method('getMountsForFileId')->willReturn([]);

		$this->assertNull($this->locator->locate(schema: 'meeting', objectId: 'm', data: [], fileId: 7));
	}//end testUnreachableFileIsNotLocated()

	/**
	 * Without a recorded rendition, a blank object id or an unreadable parent does not own the file.
	 *
	 * @return void
	 */
	public function testFileNotOwnedWithoutRenditionOrFolder(): void {
		$this->root->method('getFirstNodeById')->willReturnOnConsecutiveCalls($this->file('m'), $this->file(null));
		$data = ['paperRenditions' => ['junk', ['pdfFileId' => 8]]];

		$this->assertNull($this->locator->locate(schema: 'meeting', objectId: '  ', data: $data, fileId: 7));
		$this->assertNull($this->locator->locate(schema: 'meeting', objectId: 'm', data: $data, fileId: 7));
	}//end testFileNotOwnedWithoutRenditionOrFolder()

	/**
	 * A recorded source file on an agenda item whose meeting cannot be read is stamped without a meeting.
	 *
	 * @return void
	 */
	public function testAgendaItemWithUnreadableMeeting(): void {
		$file = $this->file(null);
		$this->root->method('getFirstNodeById')->willReturn($file);
		$this->objects->method('find')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects(self::once())->method('warning')
			->with('Decidiq: meeting of a paper unreadable; stamping it', ['meetingId' => 'm-1', 'exception' => 'db down']);

		$located = $this->locator->locate(schema: 'agenda-item', objectId: 'i-1', data: ['meeting' => ' m-1 ', 'paperRenditions' => [['sourceFileId' => '7']]], fileId: 7);

		$this->assertSame([], $located['meeting']);
		$this->assertSame('i-1', $located['agendaItemId']);
	}//end testAgendaItemWithUnreadableMeeting()

	/**
	 * An agenda item's meeting is read; a missing meeting or none named gives an empty one.
	 *
	 * @return void
	 */
	public function testAgendaItemMeeting(): void {
		$this->root->method('getFirstNodeById')->willReturn($this->file('i-1'));
		$meeting = $this->createMock(ObjectEntity::class);
		$meeting->method('getObject')->willReturn(['title' => 'Raad']);
		$this->objects->expects(self::exactly(2))->method('find')->willReturnOnConsecutiveCalls($meeting, null);

		$found   = $this->locator->locate(schema: 'agenda-item', objectId: 'i-1', data: ['meeting' => 'm-1'], fileId: 7);
		$missing = $this->locator->locate(schema: 'agenda-item', objectId: 'i-1', data: ['meeting' => 'm-2'], fileId: 7);
		$none    = $this->locator->locate(schema: 'agenda-item', objectId: 'i-1', data: [], fileId: 7);

		$this->assertSame(['title' => 'Raad'], $found['meeting']);
		$this->assertSame([], $missing['meeting']);
		$this->assertSame([], $none['meeting']);
	}//end testAgendaItemMeeting()

}//end class
