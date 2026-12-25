<?php

/**
 * Unit tests for the row shapes MeetingDossierBackfill reads.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\Records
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

namespace OCA\Decidiq\Tests\Unit\Service\Records;

use OCA\Decidiq\Service\Records\MeetingDossierBackfill;
use OCA\Decidiq\Service\Records\MeetingDossierLink;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Plain-array rows, junk rows, non-string meetings and an unreadable dossier schema.
 */
#[CoversClass(\OCA\Decidiq\Service\Records\MeetingDossierBackfill::class)]
class MeetingDossierBackfillRowsTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The meeting link.
	 *
	 * @var MeetingDossierLink&MockObject
	 */
	private MeetingDossierLink&MockObject $link;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->link    = $this->createMock(MeetingDossierLink::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The backfill under test.
	 *
	 * @return MeetingDossierBackfill
	 */
	private function backfill(): MeetingDossierBackfill {
		return new MeetingDossierBackfill(objectService: $this->objects, meetingLink: $this->link, logger: $this->logger);
	}//end backfill()

	/**
	 * Array rows are read by id or @self id; junk rows and non-string meetings become empty pairs.
	 *
	 * @return void
	 */
	public function testRowShapes(): void {
		$this->objects->method('findAll')->willReturn(
			[
				['id' => 'd-1', 'meeting' => 'm-1'],
				['@self' => ['id' => 'd-2'], 'meeting' => ['id' => 'm-2']],
				'junk',
			]
		);
		$calls = [];
		$this->link->method('link')->willReturnCallback(
			static function (string $meetingId, string $dossierId) use (&$calls): bool {
				$calls[] = [$meetingId, $dossierId];
				return $meetingId !== '';
			}
		);

		$this->assertSame(1, $this->backfill()->fill());
		$this->assertSame([['m-1', 'd-1'], ['', 'd-2'], ['', '']], $calls);
	}//end testRowShapes()

	/**
	 * An unreadable dossier schema links nothing and is logged.
	 *
	 * @return void
	 */
	public function testUnreadableDossiersLinkNothing(): void {
		$this->objects->method('findAll')->willThrowException(new \RuntimeException('no schema'));
		$this->link->expects(self::never())->method('link');
		$this->logger->expects(self::once())->method('info')
			->with('Decidiq: MeetingDossierBackfill found no dossiers', ['exception' => 'no schema']);

		$this->assertSame(0, $this->backfill()->fill());
	}//end testUnreadableDossiersLinkNothing()

}//end class
