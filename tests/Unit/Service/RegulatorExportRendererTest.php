<?php

/**
 * Tests for RegulatorExportRenderer: the PDF skeleton and the docudesk delegation.
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\RegulatorExportRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

if (class_exists('\\OCA\\Filinq\\Service\\PdfConversionService') === false) {
	require_once __DIR__ . '/../../Stubs/Filinq/Service/PdfConversionService.php';
}

/**
 * PDF rendering per scope and delegation to the document app.
 */
#[CoversClass(\OCA\Decidiq\Service\RegulatorExportRenderer::class)]
#[UsesClass(\OCA\Decidiq\AppInfo\OpenRegisterAutoloader::class)]
class RegulatorExportRendererTest extends TestCase {

	private const CANDIDATE = '\\OCA\\Filinq\\Service\\PdfConversionService';

	/**
	 * The container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The renderer.
	 *
	 * @var RegulatorExportRenderer
	 */
	private RegulatorExportRenderer $renderer;

	/**
	 * Build the renderer.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->renderer  = new RegulatorExportRenderer(container: $this->container, logger: $this->logger);
	}//end setUp()

	/**
	 * Render a PDF.
	 *
	 * @param string                           $scope The scope
	 * @param array<int, array<string, mixed>> $rows  The rows
	 *
	 * @return string
	 */
	private function pdf(string $scope, array $rows): string {
		return $this->renderer->render(format: 'pdf', title: 'Export', generatedAt: '2026-01-01T00:00:00+00:00', scope: $scope, rows: $rows);
	}//end pdf()

	/**
	 * The delegated service returns its blob; the arguments are passed in order.
	 *
	 * @return void
	 */
	public function testDelegatesToTheDocumentApp(): void {
		$service = new class {
			/** @var array<mixed> */
			public array $args = [];
			public function renderRegulatorExport(mixed ...$args): string {
				$this->args = $args;
				return '%PDF-delegated';
			}
		};
		$this->container->expects($this->once())->method('get')->with(self::CANDIDATE)->willReturn($service);
		$this->logger->expects($this->never())->method('warning');

		$rows = [['id' => 'r-1']];
		$this->assertSame('%PDF-delegated', $this->pdf(scope: 'minutes', rows: $rows));
		$this->assertSame(['Export', '2026-01-01T00:00:00+00:00', 'minutes', $rows], $service->args);
	}//end testDelegatesToTheDocumentApp()

	/**
	 * A non-object, an object without the method, or an empty blob falls back to the skeleton, quietly.
	 *
	 * @return void
	 */
	public function testUnusableDelegatesFallBackToTheSkeleton(): void {
		$empty = new class {
			public function renderRegulatorExport(mixed ...$args): string {
				return '';
			}
		};
		foreach (['not-an-object', new \stdClass(), $empty] as $service) {
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturn($service);
			$logger = $this->createMock(LoggerInterface::class);
			$logger->expects($this->never())->method('warning');
			$renderer = new RegulatorExportRenderer(container: $container, logger: $logger);
			$pdf      = $renderer->render(format: 'pdf', title: 'Export', generatedAt: 'now', scope: 'x', rows: []);
			$this->assertStringStartsWith('%PDF-1.4', $pdf);
			$this->assertStringContainsString('Records: 0', $pdf);
		}
	}//end testUnusableDelegatesFallBackToTheSkeleton()

	/**
	 * A delegate that throws is logged and the skeleton is rendered.
	 *
	 * @return void
	 */
	public function testThrowingDelegateIsLogged(): void {
		$this->container->method('get')->willThrowException(new \RuntimeException('boom'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: docudesk PDF delegation failed; falling back to skeleton',
			['candidate' => self::CANDIDATE, 'exception' => 'boom']
		);

		$this->assertStringStartsWith('%PDF-1.4', $this->pdf(scope: 'resolutions', rows: []));
	}//end testThrowingDelegateIsLogged()

	/**
	 * The skeleton summarises each scope's rows, with defaults for missing fields; parentheses are PDF-escaped.
	 *
	 * @return void
	 */
	public function testSkeletonSummariesPerScope(): void {
		$this->container->method('get')->willReturn(null);

		$pdf = $this->pdf(scope: 'resolutions', rows: [['resolutionNumber' => 'R-7', 'title' => 'Budget', 'type' => 'ordinary', 'status' => 'adopted'], []]);
		$this->assertStringContainsString('01. [R-7] Budget \\(ordinary\\)', $pdf);
		$this->assertStringContainsString('status adopted', $pdf);
		$this->assertStringContainsString('02. [?] \\(untitled\\) \\(?\\)', $pdf);
		$this->assertStringContainsString('Records: 2', $pdf);

		$pdf = $this->pdf(scope: 'minutes', rows: [['id' => 'm-1', 'language' => 'nl', 'version' => '2', 'hashSha256' => 'abcdef0123456789ff'], []]);
		$this->assertStringContainsString('01. Minutes m-1 \\(nl, 2\\)', $pdf);
		$this->assertStringContainsString('sha256 abcdef012345', $pdf);
		$this->assertStringNotContainsString('abcdef0123456', $pdf);
		$this->assertStringContainsString('02. Minutes ? \\(?, ?\\)', $pdf);

		$pdf = $this->pdf(scope: 'audit-log', rows: [['timestamp' => 't1', 'action' => 'create', 'actorUuid' => 'u-1', 'currentHash' => '0123456789abcdefgh'], []]);
		$this->assertStringContainsString('01. Audit t1', $pdf);
		$this->assertStringContainsString('create by u-1 \\(hash 0123456789ab\\)', $pdf);
		$this->assertStringContainsString('02. Audit ?', $pdf);
		$this->assertStringContainsString('? by ? \\(hash \\)', $pdf);
	}//end testSkeletonSummariesPerScope()
}//end class
