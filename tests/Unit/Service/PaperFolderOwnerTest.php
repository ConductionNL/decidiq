<?php

/**
 * Unit tests for PaperFolderOwner: the meeting or agenda item whose uuid
 * names a paper's folder.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Decidiq\Service\PaperFolderOwner;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A paper belongs to a decidiq meeting or agenda item only when its folder
 * is named by one; anything else has no owner.
 *
 * @covers \OCA\Decidiq\Service\PaperFolderOwner
 */
class PaperFolderOwnerTest extends TestCase {

	private const UUID = '11111111-2222-4333-8444-555555555555';

	private ObjectServiceInterface&MockObject $objects;

	private ListenerSchemaResolverInterface&MockObject $schemas;

	private LoggerInterface&MockObject $logger;

	private PaperFolderOwner $owner;

	/**
	 * The owner lookup over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->schemas = $this->createMock(originalClassName: ListenerSchemaResolverInterface::class);
		$this->logger  = $this->createMock(originalClassName: LoggerInterface::class);
		$this->owner   = new PaperFolderOwner(objectService: $this->objects, schemaResolver: $this->schemas, logger: $this->logger);
	}//end setUp()

	/**
	 * A file in a folder with the given name.
	 *
	 * @param string $folder The folder name
	 *
	 * @return File
	 */
	private function fileIn(string $folder): File {
		$parent = $this->createMock(originalClassName: Folder::class);
		$parent->method('getName')->willReturn($folder);
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getParent')->willReturn($parent);
		return $file;
	}//end fileIn()

	/**
	 * A file whose folder cannot be read has no owner.
	 *
	 * @return void
	 */
	public function testAFileWithoutAReadableFolderHasNoOwner(): void {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getParent')->willThrowException(new NotFoundException('root'));
		$this->objects->expects($this->never())->method('find');

		self::assertNull(actual: $this->owner->ownerOf(node: $file));
	}//end testAFileWithoutAReadableFolderHasNoOwner()

	/**
	 * A folder not named by a uuid is not looked up.
	 *
	 * @return void
	 */
	public function testAFolderNotNamedByAUuidHasNoOwner(): void {
		$this->objects->expects($this->never())->method('find');

		self::assertNull(actual: $this->owner->ownerOf(node: $this->fileIn(folder: 'Raadsstukken')));
	}//end testAFolderNotNamedByAUuidHasNoOwner()

	/**
	 * A lookup that throws is logged at debug level and gives no owner.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLoggedAndGivesNoOwner(): void {
		$this->objects->method('find')->willThrowException(new \RuntimeException('not in decidiq'));
		$this->logger->expects($this->once())->method('debug')->with(
			'Decidiq: no decidiq object for a paper folder',
			['folder' => self::UUID, 'error' => 'not in decidiq']
		);

		self::assertNull(actual: $this->owner->ownerOf(node: $this->fileIn(folder: self::UUID)));
	}//end testAFailingLookupIsLoggedAndGivesNoOwner()

	/**
	 * A meeting or agenda item owns the paper; another schema or no object does not.
	 *
	 * @return void
	 */
	public function testOnlyAMeetingOrAgendaItemOwnsThePaper(): void {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn(['title' => 'Raad']);
		$this->objects->method('find')->willReturnOnConsecutiveCalls($entity, $entity, null);
		$this->schemas->method('schemaSlug')->willReturnOnConsecutiveCalls('meeting', 'decision');

		self::assertSame(
			expected: ['objectId' => self::UUID, 'schema' => 'meeting', 'object' => ['title' => 'Raad']],
			actual: $this->owner->ownerOf(node: $this->fileIn(folder: self::UUID))
		);
		self::assertNull(actual: $this->owner->ownerOf(node: $this->fileIn(folder: self::UUID)));
		self::assertNull(actual: $this->owner->ownerOf(node: $this->fileIn(folder: self::UUID)));
	}//end testOnlyAMeetingOrAgendaItemOwnsThePaper()
}//end class
