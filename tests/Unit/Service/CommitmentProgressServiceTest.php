<?php

/**
 * CommitmentProgressService refusals the controller test leaves out: no
 * user, an unknown commitment, a note that is too long, and a commitment
 * that vanished before the entry is added.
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

use InvalidArgumentException;
use OCA\Decidiq\Service\CommitmentProgressService;
use OCA\Decidiq\Service\MeetingRoleGate;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\CommitmentProgressService::class)]
class CommitmentProgressServiceTest extends TestCase {

	/**
	 * Nobody signed in, or an unknown commitment, may add nothing; the gate is not asked.
	 *
	 * @return void
	 */
	public function testNoUserOrUnknownCommitmentMayNotAdd(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->willReturn(null);
		$gate = $this->createMock(MeetingRoleGate::class);
		$gate->expects($this->never())->method('isChairOrSecretary');
		$service = new CommitmentProgressService($objects, $gate);

		$this->assertFalse($service->canAddProgress('c-1', ''));
		$this->assertFalse($service->canAddProgress('c-unknown', 'griffier'));
	}//end testNoUserOrUnknownCommitmentMayNotAdd()

	/**
	 * A note longer than the limit is refused, translated, before anything is written.
	 *
	 * @return void
	 */
	public function testATooLongNoteIsRefused(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('patchObject');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:' . $text);
		$service = new CommitmentProgressService($objects, $this->createMock(MeetingRoleGate::class), $l10n);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('NL:The note is too long.');
		$service->addEntry('c-1', str_repeat('é', 2001));
	}//end testATooLongNoteIsRefused()

	/**
	 * A commitment that cannot be found starts a fresh progress list.
	 *
	 * @return void
	 */
	public function testAnUnknownCommitmentStartsAFreshList(): void {
		$patched = null;
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn(null);
		$objects->method('patchObject')->willReturnCallback(
			static function (ObjectPatch $patch) use (&$patched) {
				$patched = $patch;
				return new \OCA\OpenRegister\Db\ObjectEntity();
			}
		);
		$service = new CommitmentProgressService($objects, $this->createMock(MeetingRoleGate::class));

		$note     = str_repeat('é', 2000);
		$progress = $service->addEntry('c-1', ' ' . $note . ' ');

		$this->assertCount(1, $progress);
		$this->assertSame($note, $progress[0]['note']);
		$this->assertSame(['progress' => $progress], $patched->data);
	}//end testAnUnknownCommitmentStartsAFreshList()

	/**
	 * Stored entries are kept in order, malformed ones are dropped, and the new one is appended.
	 *
	 * @return void
	 */
	public function testStoredEntriesAreKeptAndMalformedOnesDropped(): void {
		$entity = new \OCA\OpenRegister\Db\ObjectEntity();
		$entity->setObject(
			[
				'progress' => [
					['date' => '2026-01-01', 'note' => 'first'],
					'garbage',
					['date' => '2026-01-02'],
					['note' => 'no date'],
					['date' => '2026-01-03', 'note' => 'third'],
				],
			]
		);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($entity);
		$objects->method('patchObject')->willReturn(new \OCA\OpenRegister\Db\ObjectEntity());
		$service = new CommitmentProgressService($objects, $this->createMock(MeetingRoleGate::class));

		$progress = $service->addEntry('c-1', 'fourth');

		$this->assertCount(3, $progress);
		$this->assertSame(
			[['date' => '2026-01-01', 'note' => 'first'], ['date' => '2026-01-03', 'note' => 'third']],
			array_slice($progress, 0, 2)
		);
		$this->assertSame('fourth', $progress[2]['note']);
	}//end testStoredEntriesAreKeptAndMalformedOnesDropped()
}//end class
