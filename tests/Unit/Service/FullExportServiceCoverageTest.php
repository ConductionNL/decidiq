<?php

/**
 * Unit tests for FullExportService edge paths: missing files, unusable
 * archives, the exports folder, and the listing of previous exports.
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

use OCA\Decidiq\Service\FullExportService;
use OCA\Decidiq\Tests\Support\FunctionShadow;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\FileService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\ITempManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;
use OCA\Decidiq\Service\FullExportStore;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge paths of the full export.
 */
#[CoversClass(\OCA\Decidiq\Service\FullExportService::class)]
#[UsesClass(\OCA\Decidiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Decidiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Decidiq\Service\FullExportRun::class)]
#[CoversClass(FullExportStore::class)]
class FullExportServiceCoverageTest extends TestCase {

	/**
	 * Temporary files to remove.
	 *
	 * @var list<string>
	 */
	private array $temps = [];

	/**
	 * Archives written to the exports folder, by name.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * Remove temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		foreach ($this->temps as $temp) {
			if (is_file($temp) === true) {
				unlink($temp);
			}
		}
	}//end tearDown()

	/**
	 * A temp manager handing out real temporary files.
	 *
	 * @return ITempManager&MockObject
	 */
	private function tempManager(): ITempManager&MockObject {
		$temp = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->willReturnCallback(
			function (): string {
				$path          = (string)tempnam(sys_get_temp_dir(), 'decidiq-export-cov');
				$this->temps[] = $path;
				return $path;
			}
		);
		return $temp;
	}//end tempManager()

	/**
	 * A folder that stores what is written to it.
	 *
	 * @return ISimpleFolder&MockObject
	 */
	private function storingFolder(): ISimpleFolder&MockObject {
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getDirectoryListing')->willReturn([]);
		$folder->method('newFile')->willReturnCallback(
			function (string $name, $content): ISimpleFile {
				$this->stored[$name] = (string)stream_get_contents($content);
				return $this->createMock(ISimpleFile::class);
			}
		);
		return $folder;
	}//end storingFolder()

	/**
	 * The service over the given collaborators.
	 *
	 * @param ObjectServiceInterface $objects   The object service.
	 * @param ContainerInterface     $container The container.
	 * @param IAppData               $appData   The app data.
	 * @param ITempManager           $temp      The temp manager.
	 * @param LoggerInterface|null   $logger    The logger.
	 *
	 * @return FullExportService
	 */
	private function service(
		ObjectServiceInterface $objects,
		ContainerInterface $container,
		IAppData $appData,
		ITempManager $temp,
		?LoggerInterface $logger=null
	): FullExportService {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-10-14 20:15:00'));

		return new FullExportService($objects, $container, $appData, $temp, $time, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end service()

	/**
	 * Object service answering the given meetings and nothing else.
	 *
	 * @param list<array<string, mixed>> $meetings The meetings.
	 *
	 * @return ObjectServiceInterface&MockObject
	 */
	private function objects(array $meetings): ObjectServiceInterface&MockObject {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static fn (array $config): array => (($config['filters']['schema'] ?? '') === 'meeting') ? ['results' => $meetings] : []
		);
		return $objects;
	}//end objects()

	/**
	 * The manifest of a stored archive.
	 *
	 * @param string $name The archive name.
	 *
	 * @return array<string, mixed>
	 */
	private function manifest(string $name): array {
		$path          = (string)tempnam(sys_get_temp_dir(), 'decidiq-export-cov-read');
		$this->temps[] = $path;
		file_put_contents($path, $this->stored[$name]);
		$zip = new ZipArchive();
		self::assertTrue($zip->open($path));
		return (array)json_decode((string)$zip->getFromName('manifest.json'), true);
	}//end manifest()

	/**
	 * Without OpenRegister's FileService every file schema is recorded as missing its files.
	 *
	 * @return void
	 */
	public function testMissingFileServiceIsRecordedPerFileSchema(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no FileService'));
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturn($this->storingFolder());

		$name = $this->service($this->objects([['id' => 'm1']]), $container, $appData, $this->tempManager())->build();

		$manifest = $this->manifest($name);
		self::assertSame('decidiq-export-20261014-201500.zip', $name);
		self::assertSame(
			[
				['schema' => 'meeting', 'reason' => 'OpenRegister FileService unavailable'],
				['schema' => 'agenda-item', 'reason' => 'OpenRegister FileService unavailable'],
				['schema' => 'decision', 'reason' => 'OpenRegister FileService unavailable'],
			],
			array_values(
				array_filter(
					$manifest['missingFiles'],
					static fn (array $m): bool => in_array($m['schema'], ['meeting', 'agenda-item', 'decision'], true)
				)
			)
		);
		self::assertSame(0, $manifest['files']);
	}//end testMissingFileServiceIsRecordedPerFileSchema()

	/**
	 * Unreadable files are logged and recorded; objects without an id are skipped.
	 *
	 * @return void
	 */
	public function testUnreadableFilesAreRecordedAndIdlessObjectsSkipped(): void {
		$fileService = $this->getMockBuilder(FileService::class)
			->disableOriginalConstructor()
			->onlyMethods(['getFiles'])
			->getMock();
		$fileService->expects(self::once())
			->method('getFiles')
			->with('m1')
			->willThrowException(new RuntimeException('folder gone'));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($fileService);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturn($this->storingFolder());
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())
			->method('warning')
			->with('Decidiq export: files of an object could not be read', ['object' => 'm1', 'exception' => 'folder gone']);

		$name = $this->service($this->objects([['title' => 'no id'], ['id' => 'm1']]), $container, $appData, $this->tempManager(), $logger)->build();

		self::assertContains(['schema' => 'meeting', 'object' => 'm1', 'reason' => 'folder gone'], $this->manifest($name)['missingFiles']);
	}//end testUnreadableFilesAreRecordedAndIdlessObjectsSkipped()

	/**
	 * A temp manager that gives no path refuses before anything is read.
	 *
	 * @return void
	 */
	public function testAnArchiveThatCannotBeCreatedIsRefused(): void {
		$temp = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->willReturn(false);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::never())->method('findAll');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The export archive could not be created.');
		$this->service($objects, $this->createMock(ContainerInterface::class), $this->createMock(IAppData::class), $temp)->build();
	}//end testAnArchiveThatCannotBeCreatedIsRefused()

	/**
	 * Without an exports folder one is created; files that are no export are ignored.
	 *
	 * @return void
	 */
	public function testLatestCreatesTheFolderAndIgnoresOtherFiles(): void {
		$stray = $this->createMock(ISimpleFile::class);
		$stray->method('getName')->willReturn('notes.txt');
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getDirectoryListing')->willReturn([$stray]);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->with(FullExportService::FOLDER)->willThrowException(new NotFoundException());
		$appData->expects(self::once())->method('newFolder')->with(FullExportService::FOLDER)->willReturn($folder);

		$service = $this->service(
			$this->createMock(ObjectServiceInterface::class),
			$this->createMock(ContainerInterface::class),
			$appData,
			$this->createMock(ITempManager::class)
		);

		self::assertNull($service->latest());
	}//end testLatestCreatesTheFolderAndIgnoresOtherFiles()

	/**
	 * Of several exports, the one whose name sorts last is the latest, wherever it is listed.
	 *
	 * @return void
	 */
	public function testLatestIsTheExportWhoseNameSortsLast(): void {
		$files = [];
		foreach (['decidiq-export-20261014-201500.zip', 'decidiq-export-20261015-080000.zip', 'decidiq-export-20261013-120000.zip'] as $name) {
			$file = $this->createMock(ISimpleFile::class);
			$file->method('getName')->willReturn($name);
			$file->method('getSize')->willReturn(1234);
			$file->method('getMTime')->willReturn(1790000000);
			$files[] = $file;
		}

		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getDirectoryListing')->willReturn($files);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturn($folder);

		$service = $this->service(
			$this->createMock(ObjectServiceInterface::class),
			$this->createMock(ContainerInterface::class),
			$appData,
			$this->createMock(ITempManager::class)
		);

		$latest = $service->latest();

		self::assertSame('decidiq-export-20261015-080000.zip', $latest['name']);
		self::assertSame(1234, $latest['size']);
	}//end testLatestIsTheExportWhoseNameSortsLast()

	/**
	 * An export name opens the file from the exports folder.
	 *
	 * @return void
	 */
	public function testOpenReturnsTheExportFile(): void {
		$file   = $this->createMock(ISimpleFile::class);
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->expects(self::once())->method('getFile')->with('decidiq-export-20261014-201500.zip')->willReturn($file);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturn($folder);

		$service = $this->service(
			$this->createMock(ObjectServiceInterface::class),
			$this->createMock(ContainerInterface::class),
			$appData,
			$this->createMock(ITempManager::class)
		);

		self::assertSame($file, $service->open('decidiq-export-20261014-201500.zip'));
	}//end testOpenReturnsTheExportFile()

	/**
	 * An archive that cannot be read back after writing is refused, and no
	 * export is stored.
	 *
	 * @return void
	 */
	public function testAnArchiveThatCannotBeReadBackIsRefused(): void {
		FunctionShadow::override('fopen', static fn (array $args, callable $real): mixed => str_contains((string)$args[0], 'decidiq-export-cov') ? false : $real(...$args));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no FileService'));
		$appData = $this->createMock(IAppData::class);
		$appData->expects(self::never())->method('getFolder');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The export archive could not be read back.');
		try {
			$this->service($this->objects([['id' => 'm1']]), $container, $appData, $this->tempManager())->build();
		} finally {
			self::assertSame([], $this->stored);
		}
	}//end testAnArchiveThatCannotBeReadBackIsRefused()
}
