<?php

/**
 * Decidiq ExecutableFileGuardListener
 *
 * Refuses an executable file on an agenda item, on the server, whichever
 * way the file arrives (upload dialog, WebDAV or the Files app).
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/agenda-publication/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Service\PaperFolderOwner;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\BeforeNodeCreatedEvent;
use OCP\Files\Events\Node\BeforeNodeRenamedEvent;
use OCP\Files\Events\Node\BeforeNodeWrittenEvent;
use OCP\Files\File;
use OCP\Files\Node;
use OCP\IL10N;
use Override;

/**
 * An agenda item takes no executable file.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/agenda-publication/spec.md
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class ExecutableFileGuardListener implements IEventListener {

	/**
	 * The before-events this guard answers.
	 *
	 * @var array<int, class-string>
	 */
	public const EVENTS = [
		BeforeNodeCreatedEvent::class,
		BeforeNodeWrittenEvent::class,
		BeforeNodeRenamedEvent::class,
	];

	/**
	 * File extensions refused on an agenda item.
	 *
	 * @var array<int, string>
	 */
	public const EXECUTABLE_EXTENSIONS = [
		'exe', 'sh', 'bat', 'cmd', 'com', 'msi', 'scr', 'ps1', 'vbs', 'jar', 'bin', 'app', 'apk', 'dll', 'bash', 'csh', 'run',
	];

	/**
	 * Constructor.
	 *
	 * @param PaperFolderOwner $owners Finds the record a file's folder belongs to
	 * @param IL10N            $l10n   Translator
	 */
	public function __construct(
		private readonly PaperFolderOwner $owners,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Refuse the write of an executable file into an agenda item's folder.
	 *
	 * @param Event $event The before-write event
	 *
	 * @return void
	 *
	 * @throws \OCP\HintException When the file is an executable on an agenda item
	 *
	 * @spec openspec/specs/agenda-publication/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$files = new FileWriteEvent();
		$nodes = $files->nodesOf(event: $event);
		if (($event instanceof BeforeNodeRenamedEvent) === true) {
			$nodes = [$event->getTarget()];
		}

		foreach ($nodes as $node) {
			if ($this->isRefused(node: $node) === true) {
				throw $files->refusal(event: $event, refusal: $this->l10n->t('File type not allowed'));
			}
		}
	}//end handle()

	/**
	 * Whether the node is an executable file in an agenda item's folder.
	 *
	 * @param Node $node The written node
	 *
	 * @return bool
	 */
	private function isRefused(Node $node): bool {
		if (($node instanceof File) === false || self::isExecutable(name: $node->getName()) === false) {
			return false;
		}

		$owner = $this->owners->ownerOf(node: $node);
		return $owner !== null && $owner['schema'] === 'agenda-item';
	}//end isRefused()

	/**
	 * Whether a file name ends in an executable extension.
	 *
	 * @param string $name The file name
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/agenda-publication/spec.md
	 */
	public static function isExecutable(string $name): bool {
		return in_array(strtolower((string)pathinfo($name, PATHINFO_EXTENSION)), self::EXECUTABLE_EXTENSIONS, true);
	}//end isExecutable()
}//end class
