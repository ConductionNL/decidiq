<?php

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Listener\ExecutableFileGuardListener;
use OCA\Decidiq\Service\PaperFolderOwner;
use OCP\Files\Events\Node\BeforeNodeCreatedEvent;
use OCP\Files\File;
use OCP\HintException;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * An agenda item refuses executable files and takes the others.
 *
 * @spec openspec/specs/agenda-publication/spec.md
 */
class ExecutableFileGuardListenerTest extends TestCase {

	public function testExecutableExtensionsAreRecognisedInAnyCase(): void {
		$this->assertTrue(ExecutableFileGuardListener::isExecutable(name: 'setup.EXE'));
		$this->assertTrue(ExecutableFileGuardListener::isExecutable(name: 'run.sh'));
		$this->assertFalse(ExecutableFileGuardListener::isExecutable(name: 'nota.pdf'));
		$this->assertFalse(ExecutableFileGuardListener::isExecutable(name: 'noextension'));
	}//end testExecutableExtensionsAreRecognisedInAnyCase()

	public function testAnExecutableOnAnAgendaItemIsRefused(): void {
		$listener = $this->listener(owner: ['objectId' => 'i', 'schema' => 'agenda-item', 'object' => []]);

		$this->expectException(HintException::class);
		$this->expectExceptionMessage('Bestandstype niet toegestaan');
		$listener->handle(new BeforeNodeCreatedEvent($this->file(name: 'tool.exe')));
	}//end testAnExecutableOnAnAgendaItemIsRefused()

	public function testAnExecutableOnAMeetingIsLeftToItsOwnRules(): void {
		$listener = $this->listener(owner: ['objectId' => 'm', 'schema' => 'meeting', 'object' => []]);

		$listener->handle(new BeforeNodeCreatedEvent($this->file(name: 'tool.exe')));

		$this->addToAssertionCount(1);
	}//end testAnExecutableOnAMeetingIsLeftToItsOwnRules()

	public function testAPdfOnAnAgendaItemIsAccepted(): void {
		$listener = $this->listener(owner: ['objectId' => 'i', 'schema' => 'agenda-item', 'object' => []]);

		$listener->handle(new BeforeNodeCreatedEvent($this->file(name: 'nota.pdf')));

		$this->addToAssertionCount(1);
	}//end testAPdfOnAnAgendaItemIsAccepted()

	private function file(string $name): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		return $file;
	}//end file()

	private function listener(?array $owner): ExecutableFileGuardListener {
		$owners = $this->createMock(PaperFolderOwner::class);
		$owners->method('ownerOf')->willReturn($owner);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturn('Bestandstype niet toegestaan');
		return new ExecutableFileGuardListener($owners, $l10n);
	}//end listener()
}//end class
