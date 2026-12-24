<?php

/**
 * Failure tests for PaperDelivery.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ClosedPaperReads;
use OCA\Decidiq\Service\PaperDelivery;
use OCA\Decidiq\Service\PaperLocator;
use OCA\Decidiq\Service\PaperStamper;
use OCA\Decidiq\Service\RestrictedPaperViews;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A stamp that fails unexpectedly answers 500 and is logged.
 */
#[CoversClass(\OCA\Decidiq\Service\PaperDelivery::class)]
class PaperDeliveryCoverageTest extends TestCase {

	/**
	 * An unexpected stamping failure is logged and refused with status 500.
	 *
	 * @return void
	 */
	public function testAnUnexpectedStampFailureAnswers500(): void {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('raadsvoorstel.pdf');
		$file->method('getEtag')->willReturn('etag-1');
		$file->method('getContent')->willReturn('%PDF');

		$locator = $this->createMock(PaperLocator::class);
		$locator->method('locate')->willReturn(['file' => $file, 'fileId' => 77, 'agendaItemId' => 'item-1', 'meeting' => ['id' => 'm-1']]);
		$views = $this->createMock(RestrictedPaperViews::class);
		$views->method('record')->willReturn(null);
		$stamper = $this->createMock(PaperStamper::class);
		$stamper->method('mustStamp')->willReturn(true);
		$stamper->method('stamped')->willThrowException(new RuntimeException('no ghostscript'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')
			->with('Decidiq: a paper could not be opened', ['fileId' => 77, 'exception' => 'no ghostscript']);

		$delivery = new PaperDelivery($locator, $stamper, $logger, $views, $this->createMock(ClosedPaperReads::class));
		$result = $delivery->deliver(
			located: ['schema' => 'meeting', 'objectId' => 'm-1', 'data' => [], 'fileId' => 77],
			reader: ['uid' => 'raadslid', 'displayName' => 'Raadslid']
		);

		self::assertSame(['refusal' => 'The paper could not be opened.', 'status' => 500], $result);
	}//end testAnUnexpectedStampFailureAnswers500()
}//end class
