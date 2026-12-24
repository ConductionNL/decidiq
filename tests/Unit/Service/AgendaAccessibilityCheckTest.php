<?php

/**
 * Unit tests for AgendaAccessibilityCheck: which files of a meeting and its
 * agenda items are handed to the document accessibility gate.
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
 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-003-publication-gate-on-failing-documents-with-recorded-override
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2.

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AgendaAccessibilityCheck;
use OCA\Decidiq\Service\DocumentPublicationGate;
use OCA\Decidiq\Support\OpenRegisterFiles;
use OCP\Files\Node;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The meeting's files and each identifiable item's files go to the gate,
 * tagged with their source and the meeting's governance body.
 */
#[CoversClass(\OCA\Decidiq\Service\AgendaAccessibilityCheck::class)]
#[UsesClass(\OCA\Decidiq\Service\AgendaRules::class)]
class AgendaAccessibilityCheckTest extends TestCase {

	/**
	 * A file node.
	 *
	 * @param int    $id   The file id
	 * @param string $name The file name
	 *
	 * @return Node
	 */
	private function node(int $id, string $name): Node {
		$node = $this->createMock(type: Node::class);
		$node->method('getId')->willReturn($id);
		$node->method('getName')->willReturn($name);
		return $node;
	}//end node()

	/**
	 * OpenRegister files with a file service over a source id => nodes map.
	 *
	 * @param bool                     $installed Whether OpenRegister is installed
	 * @param array<string, list<Node>> $files     The files per source id
	 *
	 * @return OpenRegisterFiles
	 */
	private function files(bool $installed, array $files=[]): OpenRegisterFiles {
		$fileService = new class ($files) {
			/**
			 * @param array<string, list<Node>> $files The files per source id
			 */
			public function __construct(private array $files) {
			}

			/**
			 * @param string $id The source object
			 *
			 * @return list<Node>
			 */
			public function getFiles(string $id): array {
				return $this->files[$id] ?? [];
			}
		};

		$openRegister = $this->createMock(type: OpenRegisterFiles::class);
		$openRegister->method('installed')->willReturn($installed);
		$openRegister->method('fileService')->willReturn($fileService);
		return $openRegister;
	}//end files()

	/**
	 * The meeting's and each item's files go to the gate with their source;
	 * an item without an id is skipped, an entity's uuid is used.
	 *
	 * @return void
	 */
	public function testMeetingAndItemFilesGoToTheGate(): void {
		$entity = new class {
			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['title' => 'Entity item'];
			}

			/**
			 * @return string
			 */
			public function getUuid(): string {
				return 'item-2';
			}
		};

		$files = $this->files(
			installed: true,
			files: [
				'meeting-1' => [$this->node(id: 1, name: 'Agenda.pdf')],
				'item-1'    => [$this->node(id: 2, name: 'Voorstel.pdf')],
				'item-2'    => [$this->node(id: 3, name: 'Bijlage.pdf')],
			]
		);

		$override = ['reason' => 'urgent'];
		$gate     = $this->createMock(type: DocumentPublicationGate::class);
		$gate->expects($this->once())->method('check')->with(
			[
				['fileId' => 1, 'fileName' => 'Agenda.pdf', 'sourceObject' => 'meeting-1', 'sourceSchema' => 'meeting', 'governanceBody' => 'body-1'],
				['fileId' => 2, 'fileName' => 'Voorstel.pdf', 'sourceObject' => 'item-1', 'sourceSchema' => 'agenda-item', 'governanceBody' => 'body-1'],
				['fileId' => 3, 'fileName' => 'Bijlage.pdf', 'sourceObject' => 'item-2', 'sourceSchema' => 'agenda-item', 'governanceBody' => 'body-1'],
			],
			['acknowledged' => true]
		)->willReturn($override);

		$check = new AgendaAccessibilityCheck(documentGate: $gate, files: $files);

		self::assertSame(
			expected: $override,
			actual: $check->overrideFor(
				publication: [
					'meetingId' => 'meeting-1',
					'meeting'   => ['governanceBody' => 'body-1'],
					'items'     => [['id' => 'item-1'], ['title' => 'No id'], $entity],
				],
				consent: ['acknowledged' => true]
			)
		);
	}//end testMeetingAndItemFilesGoToTheGate()

	/**
	 * A meeting without a governance body hands the gate a null body.
	 *
	 * @return void
	 */
	public function testAMeetingWithoutABodyHasANullBody(): void {
		$gate = $this->createMock(type: DocumentPublicationGate::class);
		$gate->expects($this->once())->method('check')->with(
			[['fileId' => 4, 'fileName' => 'A.pdf', 'sourceObject' => 'meeting-1', 'sourceSchema' => 'meeting', 'governanceBody' => null]],
			[]
		)->willReturn(null);

		$check = new AgendaAccessibilityCheck(
			documentGate: $gate,
			files: $this->files(installed: true, files: ['meeting-1' => [$this->node(id: 4, name: 'A.pdf')]])
		);

		self::assertNull(actual: $check->overrideFor(publication: ['meetingId' => 'meeting-1', 'meeting' => [], 'items' => []], consent: []));
	}//end testAMeetingWithoutABodyHasANullBody()

	/**
	 * Without OpenRegister, or when it is not installed, there are no papers to check.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNoDocumentsAreChecked(): void {
		$gate = $this->createMock(type: DocumentPublicationGate::class);
		$gate->expects($this->exactly(2))->method('check')->with([], [])->willReturn(null);

		$publication = ['meetingId' => 'meeting-1', 'meeting' => [], 'items' => [['id' => 'i']]];

		self::assertNull(actual: (new AgendaAccessibilityCheck(documentGate: $gate))->overrideFor(publication: $publication, consent: []));
		self::assertNull(
			actual: (new AgendaAccessibilityCheck(documentGate: $gate, files: $this->files(installed: false)))->overrideFor(publication: $publication, consent: [])
		);
	}//end testWithoutOpenRegisterNoDocumentsAreChecked()
}//end class
