<?php

/**
 * Unit tests for PaperDelivery.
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
 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\PaperStampRefusedException;
use OCA\Decidiq\Service\ClosedPaperReads;
use OCA\Decidiq\Service\PaperDelivery;
use OCA\Decidiq\Service\PaperLocator;
use OCA\Decidiq\Service\PaperStamper;
use OCA\Decidiq\Service\RestrictedPaperViews;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class PaperDeliveryTest extends TestCase {

	private PaperLocator $locator;

	private PaperStamper $stamper;

	private LoggerInterface $logger;

	private RestrictedPaperViews $views;

	private ClosedPaperReads $reads;

	private PaperDelivery $delivery;

	protected function setUp(): void {
		$this->locator  = $this->createStub(PaperLocator::class);
		$this->stamper  = $this->createStub(PaperStamper::class);
		$this->logger   = $this->createStub(LoggerInterface::class);
		$this->views    = $this->createStub(RestrictedPaperViews::class);
		$this->reads    = $this->createStub(ClosedPaperReads::class);
		$this->delivery = new PaperDelivery($this->locator, $this->stamper, $this->logger, $this->views, $this->reads);

	}//end setUp()

	/**
	 * A located paper whose file answers with fixed bytes.
	 *
	 * @return array<string, mixed>
	 */
	private function paper(): array {
		$file = $this->createStub(File::class);
		$file->method('getContent')->willReturn('PDF-BYTES');
		$file->method('getName')->willReturn('agenda.pdf');
		$file->method('getMimetype')->willReturn('application/pdf');
		$file->method('getEtag')->willReturn('etag-1');

		return ['agendaItemId' => 'ai-1', 'fileId' => 7, 'meeting' => ['id' => 'm-1'], 'file' => $file];

	}//end paper()

	/**
	 * @return array{schema: string, objectId: string, data: array<string, mixed>, fileId: int}
	 */
	private function located(string $schema = 'agenda-item'): array {
		return ['schema' => $schema, 'objectId' => 'o-1', 'data' => ['title' => 'Budget'], 'fileId' => 7];

	}//end located()

	/**
	 * @return array{uid: string, displayName: string}
	 */
	private function reader(): array {
		return ['uid' => 'anna', 'displayName' => 'Anna de Vries'];

	}//end reader()

	public function testAPaperThatCannotBeLocatedIsNotFound(): void {
		$this->locator->method('locate')->willReturn(null);

		$this->assertSame(
			['refusal' => 'Not found.', 'status' => 404],
			$this->delivery->deliver(located: $this->located(), reader: $this->reader())
		);

	}//end testAPaperThatCannotBeLocatedIsNotFound()

	public function testAnOpeningThatCannotBeRecordedSendsNothing(): void {
		$this->locator->method('locate')->willReturn($this->paper());
		$this->views->method('record')->willReturn('The view could not be recorded.');

		$this->assertSame(
			['refusal' => 'The view could not be recorded.', 'status' => 503],
			$this->delivery->deliver(located: $this->located(), reader: $this->reader())
		);

	}//end testAnOpeningThatCannotBeRecordedSendsNothing()

	public function testAClosedPaperReadThatCannotBeLoggedSendsNothing(): void {
		$this->locator->method('locate')->willReturn($this->paper());
		$this->views->method('record')->willReturn(null);
		$this->reads->method('record')->willReturn('The read could not be logged.');

		$this->assertSame(
			['refusal' => 'The read could not be logged.', 'status' => 503],
			$this->delivery->deliver(located: $this->located(), reader: $this->reader())
		);

	}//end testAClosedPaperReadThatCannotBeLoggedSendsNothing()

	public function testOnlyAgendaItemPapersAreLoggedAsClosedReads(): void {
		$reads = $this->createMock(ClosedPaperReads::class);
		$reads->expects($this->never())->method('record');
		$this->locator->method('locate')->willReturn($this->paper());
		$this->views->method('record')->willReturn(null);
		$this->stamper->method('mustStamp')->willReturn(false);
		$delivery = new PaperDelivery($this->locator, $this->stamper, $this->logger, $this->views, $reads);

		$answer = $delivery->deliver(located: $this->located(schema: 'meeting'), reader: $this->reader());

		$this->assertSame('PDF-BYTES', $answer['content']);

	}//end testOnlyAgendaItemPapersAreLoggedAsClosedReads()

	public function testAPaperWithoutStampingIsSentAsStored(): void {
		$this->locator->method('locate')->willReturn($this->paper());
		$this->views->method('record')->willReturn(null);
		$this->reads->method('record')->willReturn(null);
		$this->stamper->method('mustStamp')->willReturn(false);

		$this->assertSame(
			['content' => 'PDF-BYTES', 'name' => 'agenda.pdf', 'mimeType' => 'application/pdf'],
			$this->delivery->deliver(located: $this->located(), reader: $this->reader())
		);

	}//end testAPaperWithoutStampingIsSentAsStored()

	public function testAStampedPaperIsSentAsPdfUnderItsOwnName(): void {
		$this->locator->method('locate')->willReturn($this->paper());
		$this->views->method('record')->willReturn(null);
		$this->reads->method('record')->willReturn(null);
		$this->stamper->method('mustStamp')->willReturn(true);
		$this->stamper->method('stamped')->willReturn('STAMPED-BYTES');

		$this->assertSame(
			['content' => 'STAMPED-BYTES', 'name' => 'agenda.pdf', 'mimeType' => 'application/pdf'],
			$this->delivery->deliver(located: $this->located(), reader: $this->reader())
		);

	}//end testAStampedPaperIsSentAsPdfUnderItsOwnName()

	public function testARefusedStampAnswersWithItsOwnMessageAndStatus(): void {
		$this->locator->method('locate')->willReturn($this->paper());
		$this->views->method('record')->willReturn(null);
		$this->reads->method('record')->willReturn(null);
		$this->stamper->method('mustStamp')->willReturn(true);
		$this->stamper->method('stamped')->willThrowException(new PaperStampRefusedException('Stamping is unavailable.', 409));

		$this->assertSame(
			['refusal' => 'Stamping is unavailable.', 'status' => 409],
			$this->delivery->deliver(located: $this->located(), reader: $this->reader())
		);

	}//end testARefusedStampAnswersWithItsOwnMessageAndStatus()

	public function testAnUnexpectedFailureIsLoggedAndAnsweredAsServerError(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with('Decidiq: a paper could not be opened', ['fileId' => 7, 'exception' => 'disk gone']);
		$this->locator->method('locate')->willReturn($this->paper());
		$this->views->method('record')->willReturn(null);
		$this->reads->method('record')->willReturn(null);
		$this->stamper->method('mustStamp')->willThrowException(new RuntimeException('disk gone'));
		$delivery = new PaperDelivery($this->locator, $this->stamper, $logger, $this->views, $this->reads);

		$this->assertSame(
			['refusal' => 'The paper could not be opened.', 'status' => 500],
			$delivery->deliver(located: $this->located(), reader: $this->reader())
		);

	}//end testAnUnexpectedFailureIsLoggedAndAnsweredAsServerError()
}//end class
