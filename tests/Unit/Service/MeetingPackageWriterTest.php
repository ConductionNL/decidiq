<?php

/**
 * Unit tests for MeetingPackageWriter: defensive writes and skipped papers.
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

use OCA\Decidiq\Service\MeetingPackageWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for MeetingPackageWriter.
 */
#[CoversClass(\OCA\Decidiq\Service\MeetingPackageWriter::class)]
#[UsesClass(\OCA\Decidiq\Service\PaperRenditionFilter::class)]
class MeetingPackageWriterTest extends TestCase {

	/**
	 * A folder fake: `new` and `existing` say whether newFile / get()->putContent work.
	 *
	 * @param bool $new      Whether newFile succeeds.
	 * @param bool $existing Whether the existing file can be overwritten.
	 *
	 * @return object
	 */
	private function folder(bool $new, bool $existing): object {
		return new class($new, $existing) {
			/** @var array<string, string> */
			public array $written = [];

			public function __construct(private bool $new, private bool $existing) {
			}

			public function newFile(string $name, string $content): void {
				if ($this->new === false) {
					throw new RuntimeException('exists');
				}

				$this->written[$name] = $content;
			}

			public function get(string $name): object {
				if ($this->existing === false) {
					throw new RuntimeException('locked');
				}

				$folder = $this;
				return new class($folder, $name) {
					public function __construct(private object $folder, private string $name) {
					}

					public function putContent(string $content): void {
						$this->folder->written[$this->name] = 'overwritten:' . $content;
					}
				};
			}
		};
	}//end folder()

	/**
	 * A file service fake handing out one folder per path.
	 *
	 * @param object        $folder The folder every path resolves to.
	 * @param \Closure|null $files  itemId => list of nodes, may throw.
	 *
	 * @return object
	 */
	private function fileService(object $folder, ?\Closure $files=null): object {
		return new class($folder, ($files ?? static fn (): array => [])) {
			/** @var list<string> */
			public array $paths = [];

			public function __construct(private object $folder, private \Closure $files) {
			}

			public function createFolder(string $path): object {
				$this->paths[] = $path;
				return $this->folder;
			}

			public function getFiles(string $itemId): array {
				return ($this->files)($itemId);
			}
		};
	}//end fileService()

	/**
	 * A paper node.
	 *
	 * @param string $name    The file name.
	 * @param string $content The content.
	 *
	 * @return object
	 */
	private function node(string $name, string $content): object {
		return new class($name, $content) {
			public function __construct(private string $name, private string $content) {
			}

			public function getName(): string {
				return $this->name;
			}

			public function getContent(): string {
				return $this->content;
			}
		};
	}//end node()

	/**
	 * Unresolvable item files are logged and skipped; an unprintable title gets the default folder name.
	 *
	 * @return void
	 */
	public function testUnresolvableFilesAreLoggedAndTheFolderNamedByDefault(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('debug')
			->with('Decidiq: package file resolution skipped for agenda item', ['itemId' => 'item-1', 'error' => 'no folder']);
		$folder  = $this->folder(new: true, existing: true);
		$service = $this->fileService($folder, static fn () => throw new RuntimeException('no folder'));
		$writer  = new MeetingPackageWriter(logger: $logger);

		$writer->write($service, ['packagePath' => '/pkg', 'toc' => '# TOC', 'items' => [['id' => 'item-1', 'title' => ' /:* ']]]);

		$this->assertSame(['/pkg', '/pkg/01 - Agenda item'], $service->paths);
		$this->assertSame(['00 - Table of contents.md' => '# TOC'], $folder->written);
		$this->assertSame(['files' => 0, 'skipped' => []], $writer->tally());
	}//end testUnresolvableFilesAreLoggedAndTheFolderNamedByDefault()

	/**
	 * A file that already exists is overwritten in place and still counted.
	 *
	 * @return void
	 */
	public function testAnExistingFileIsOverwritten(): void {
		$folder  = $this->folder(new: false, existing: true);
		$service = $this->fileService($folder, fn () => [$this->node('agenda.pdf', 'PDF')]);
		$writer  = new MeetingPackageWriter(logger: $this->createMock(LoggerInterface::class));

		$writer->write($service, ['packagePath' => '/pkg', 'toc' => '# TOC', 'items' => [['id' => 'item-1', 'title' => 'Budget']]]);

		$this->assertSame(
			['00 - Table of contents.md' => 'overwritten:# TOC', 'agenda.pdf' => 'overwritten:PDF'],
			$folder->written
		);
		$this->assertSame(['files' => 1, 'skipped' => []], $writer->tally());
	}//end testAnExistingFileIsOverwritten()

	/**
	 * A file that can be neither created nor overwritten is skipped with the reason.
	 *
	 * @return void
	 */
	public function testAnUnwritableFileIsSkipped(): void {
		$folder  = $this->folder(new: false, existing: false);
		$service = $this->fileService($folder, fn () => [$this->node('agenda.pdf', 'PDF')]);
		$writer  = new MeetingPackageWriter(logger: $this->createMock(LoggerInterface::class));

		$writer->write($service, ['packagePath' => '/pkg', 'toc' => '# TOC', 'items' => [['id' => 'item-1', 'title' => 'Budget']]]);

		$this->assertSame([], $folder->written);
		$this->assertSame(
			['files' => 0, 'skipped' => ['00 - Table of contents.md (locked)', 'agenda.pdf (locked)']],
			$writer->tally()
		);
	}//end testAnUnwritableFileIsSkipped()

}//end class
