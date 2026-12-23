<?php

/**
 * Unit tests for DocumentVersionReader on files in the user's own files:
 * the path there, refusals, and the version label counted from the stored
 * Nextcloud versions.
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
 * @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md#requirement-req-ann-004-annotations-survive-re-versioning-labeled-with-their-source-version
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2.

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Service\DocumentVersionReader;
use OCA\Decidiq\Service\PaperLocator;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * A file in the user's own files is labelled one past the versions
 * Nextcloud keeps of it.
 *
 * @covers \OCA\Decidiq\Service\DocumentVersionReader
 *
 * @uses \OCA\Decidiq\Exception\MissingObjectException
 */
class DocumentVersionReaderCoverageTest extends TestCase {

	/**
	 * A reader whose user folder answers the given node for file 5.
	 *
	 * @param Node|null        $node     What the user's folder holds as file 5
	 * @param Node|\Throwable|null $versions What the root answers for the versions folder
	 * @param string|null      $asked    Collects the versions path asked for
	 * @param string|null      $relative The node's path relative to the user folder
	 *
	 * @return DocumentVersionReader
	 */
	private function reader(?Node $node, Node|\Throwable|null $versions=null, ?string &$asked=null, ?string $relative='/Raad/Nota.pdf'): DocumentVersionReader {
		$userFolder = $this->createMock(originalClassName: Folder::class);
		$userFolder->method('getFirstNodeById')->with(5)->willReturn($node);
		$userFolder->method('getRelativePath')->willReturn($relative);

		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getUserFolder')->with('carol')->willReturn($userFolder);
		$root->method('get')->willReturnCallback(
			static function (string $path) use ($versions, &$asked): Node {
				$asked = $path;
				if ($versions instanceof \Throwable) {
					throw $versions;
				}

				if ($versions === null) {
					throw new NotFoundException('none');
				}

				return $versions;
			}
		);

		return new DocumentVersionReader(
			rootFolder: $root,
			objectService: $this->createMock(originalClassName: ObjectServiceInterface::class),
			locator: $this->createMock(originalClassName: PaperLocator::class)
		);
	}//end reader()

	/**
	 * A readable file owned by carol at the given internal path.
	 *
	 * @param string $internal The internal path
	 * @param bool   $owned    Whether the file has an owner
	 *
	 * @return File
	 */
	private function file(string $internal, bool $owned=true): File {
		$owner = $this->createMock(originalClassName: IUser::class);
		$owner->method('getUID')->willReturn('carol');

		$file = $this->createMock(originalClassName: File::class);
		$file->method('getMTime')->willReturn(1765000000);
		$file->method('getName')->willReturn('Nota.pdf');
		$file->method('getPath')->willReturn('/carol/files' . substr($internal, 5));
		$file->method('isReadable')->willReturn(true);
		$file->method('getInternalPath')->willReturn($internal);
		$file->method('getOwner')->willReturn($owned === true ? $owner : null);
		return $file;
	}//end file()

	/**
	 * A node with a name.
	 *
	 * @param string $name The name
	 *
	 * @return Node
	 */
	private function named(string $name): Node {
		$node = $this->createMock(originalClassName: Node::class);
		$node->method('getName')->willReturn($name);
		return $node;
	}//end named()

	/**
	 * No user or no positive file id is a missing document.
	 *
	 * @return void
	 */
	public function testABlankUserOrFileIdIsMissing(): void {
		$reader = $this->reader(node: null);

		foreach ([['', 5], ['carol', 0]] as [$user, $id]) {
			try {
				$reader->current(userId: $user, fileId: $id);
				self::fail(message: 'Expected a missing document');
			} catch (MissingObjectException $e) {
				self::assertSame(expected: 'Document not found.', actual: $e->getMessage());
			}
		}
	}//end testABlankUserOrFileIdIsMissing()

	/**
	 * Stored versions of the file's own name are counted; other names are not.
	 *
	 * @return void
	 */
	public function testAnOwnFileIsLabelledPastItsStoredVersions(): void {
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getDirectoryListing')->willReturn(
			[$this->named(name: 'Nota.pdf.v1700000000'), $this->named(name: 'Nota.pdf.v1710000000'), $this->named(name: 'Andere.pdf.v1700000000'), $this->named(name: 'Nota.pdf.vX')]
		);

		$asked   = null;
		$current = $this->reader(node: $this->file(internal: 'files/Raad/Nota.pdf'), versions: $folder, asked: $asked)
			->current(userId: 'carol', fileId: 5);

		self::assertSame(expected: '/carol/files_versions/Raad', actual: $asked);
		self::assertSame(
			expected: ['fileVersion' => '1765000000', 'versionLabel' => 'v3', 'name' => 'Nota.pdf', 'path' => '/Raad/Nota.pdf', 'paper' => null],
			actual: $current
		);
	}//end testAnOwnFileIsLabelledPastItsStoredVersions()

	/**
	 * A file at the root of the user's files looks in the versions root.
	 *
	 * @return void
	 */
	public function testARootFileLooksInTheVersionsRoot(): void {
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getDirectoryListing')->willReturn([$this->named(name: 'Nota.pdf.v1')]);

		$asked   = null;
		$current = $this->reader(node: $this->file(internal: 'files/Nota.pdf'), versions: $folder, asked: $asked)
			->current(userId: 'carol', fileId: 5);

		self::assertSame(expected: '/carol/files_versions', actual: $asked);
		self::assertSame(expected: 'v2', actual: $current['versionLabel']);
	}//end testARootFileLooksInTheVersionsRoot()

	/**
	 * A file outside files/ or without an owner has no versions folder, so
	 * none is looked up, even where one would hold matching versions.
	 *
	 * @return void
	 */
	public function testAFileOutsideFilesOrWithoutOwnerLooksUpNoVersions(): void {
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getDirectoryListing')->willReturn([$this->named(name: 'Nota.pdf.v1')]);

		foreach ([$this->file(internal: 'appdata/Nota.pdf'), $this->file(internal: 'files/Nota.pdf', owned: false)] as $file) {
			$asked   = null;
			$current = $this->reader(node: $file, versions: $folder, asked: $asked)->current(userId: 'carol', fileId: 5);

			self::assertNull(actual: $asked);
			self::assertSame(expected: 'v1', actual: $current['versionLabel']);
		}
	}//end testAFileOutsideFilesOrWithoutOwnerLooksUpNoVersions()

	/**
	 * No versions folder, a versions path that is a file, no owner or a
	 * file outside files/ all mean no earlier version.
	 *
	 * @return void
	 */
	public function testWithoutStoredVersionsTheLabelIsV1(): void {
		$cases = [
			[$this->file(internal: 'files/Raad/Nota.pdf'), null],
			[$this->file(internal: 'files/Raad/Nota.pdf'), $this->createMock(originalClassName: File::class)],
			[$this->file(internal: 'files/Raad/Nota.pdf', owned: false), null],
			[$this->file(internal: 'appdata/Nota.pdf'), null],
		];

		foreach ($cases as [$file, $versions]) {
			self::assertSame(
				expected: 'v1',
				actual: $this->reader(node: $file, versions: $versions)->current(userId: 'carol', fileId: 5)['versionLabel']
			);
		}
	}//end testWithoutStoredVersionsTheLabelIsV1()

	/**
	 * A folder, or an unreadable file, under the id is a missing document.
	 *
	 * @return void
	 */
	public function testAFolderOrUnreadableFileIsMissing(): void {
		$unreadable = $this->createMock(originalClassName: File::class);
		$unreadable->method('isReadable')->willReturn(false);
		$unreadable->method('getPath')->willReturn('/carol/files/x');

		foreach ([$this->createMock(originalClassName: Folder::class), $unreadable] as $node) {
			try {
				$this->reader(node: $node)->current(userId: 'carol', fileId: 5);
				self::fail(message: 'Expected a missing document');
			} catch (MissingObjectException $e) {
				self::assertSame(expected: 'Document not found.', actual: $e->getMessage());
			}
		}
	}//end testAFolderOrUnreadableFileIsMissing()

	/**
	 * A file whose path the user folder cannot express is a missing document.
	 *
	 * @return void
	 */
	public function testAFileWithoutARelativePathIsMissing(): void {
		$this->expectException(MissingObjectException::class);
		$this->reader(node: $this->file(internal: 'files/Nota.pdf'), relative: null)->current(userId: 'carol', fileId: 5);
	}//end testAFileWithoutARelativePathIsMissing()

	/**
	 * A user without a files folder falls through to the paper route, which
	 * without a paper context is a missing document.
	 *
	 * @return void
	 */
	public function testAUserWithoutAFolderFallsThroughToThePaperRoute(): void {
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->expects($this->once())->method('getUserFolder')->willThrowException(new NotFoundException('no user'));
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');

		$reader = new DocumentVersionReader(
			rootFolder: $root,
			objectService: $objects,
			locator: $this->createMock(originalClassName: PaperLocator::class)
		);

		$this->expectException(MissingObjectException::class);
		$reader->current(userId: 'carol', fileId: 5);
	}//end testAUserWithoutAFolderFallsThroughToThePaperRoute()
}//end class
