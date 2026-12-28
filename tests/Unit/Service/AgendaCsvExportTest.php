<?php

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AgendaCsvExport;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The export reads the meeting's items and lists the papers' file names.
 *
 * @spec openspec/specs/agenda-publication/spec.md
 */
class AgendaCsvExportTest extends TestCase {

	public function testTheExportListsTheItemsOfTheMeetingWithTheirPapers(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')->with(
			$this->callback(static fn (array $q): bool => ($q['filters']['_relations.meeting'] ?? '') === 'm-1')
		)->willReturn([['id' => 'i-1', 'orderNumber' => 1, 'title' => '1. Opening']]);

		$paper = new class() {
			public function getName(): string {
				return 'nota.pdf';
			}
		};
		$files = new class($paper) {
			public function __construct(private object $paper) {
			}

			public function getFiles(string $id): array {
				return [$this->paper];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($files);

		$csv = (new AgendaCsvExport($objects, $container, new NullLogger()))->export(meetingId: 'm-1');

		$this->assertSame('1,Opening,,,,nota.pdf', explode("\r\n", $csv)[1]);
	}//end testTheExportListsTheItemsOfTheMeetingWithTheirPapers()

	public function testAnUnavailableFileServiceLeavesTheAttachmentsEmpty(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([['id' => 'i-1', 'orderNumber' => 1, 'title' => 'Opening']]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no files'));

		$csv = (new AgendaCsvExport($objects, $container, new NullLogger()))->export(meetingId: 'm-1');

		$this->assertSame('1,Opening,,,,', explode("\r\n", $csv)[1]);
	}//end testAnUnavailableFileServiceLeavesTheAttachmentsEmpty()
}//end class
