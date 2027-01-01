<?php

/**
 * Decidiq Agenda Item Links Guard Listener
 *
 * Before an agenda item or an agenda template is stored, through decidiq's
 * routes, OpenRegister's object API or an import, its links are checked and
 * normalised by AgendaItemLinks (agenda-item-links, REQ-AIL-002-S3). A link
 * that is not a place in this Nextcloud refuses the save; a valid one is
 * stored as its path.
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Exception\AgendaItemLinksRefusedException;
use OCA\Decidiq\Service\AgendaItemLinks;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Refuses or normalises the links of an agenda item or template entries.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
 */
final class AgendaItemLinksGuardListener implements IEventListener {

	/**
	 * The schemas whose saves carry links.
	 *
	 * @var string[]
	 */
	public const SCHEMAS = ['agenda-item', 'agenda-template'];

	/**
	 * Constructor.
	 *
	 * @param AgendaItemLinks $links Checks and normalises links
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
	 */
	public function __construct(
		private readonly AgendaItemLinks $links,
	) {
	}//end __construct()

	/**
	 * Check the links of the row about to be stored.
	 *
	 * @param Event $event An ObjectCreatingEvent or ObjectUpdatingEvent
	 *
	 * @return void
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
	 */
	#[Override]
	public function handle(Event $event): void {
		$row = $this->rowOf(event: $event);
		if ($row === null) {
			return;
		}

		try {
			$changes = $this->changes(row: $row);
		} catch (AgendaItemLinksRefusedException $refusal) {
			(new SaveGuardEvent())->refuse(event: $event, message: $refusal->getMessage());
			return;
		}

		$this->applyChanges(event: $event, changes: $changes);
	}//end handle()

	/**
	 * Put the normalised fields over the modified data of the save.
	 *
	 * @param Event                $event   The event
	 * @param array<string, mixed> $changes The fields that change
	 *
	 * @return void
	 */
	private function applyChanges(Event $event, array $changes): void {
		$isSave = $event instanceof ObjectCreatingEvent || $event instanceof ObjectUpdatingEvent;
		if ($changes === [] || $isSave === false) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), $changes));
	}//end applyChanges()

	/**
	 * The row about to be stored: the entity's payload with the modified data over it.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The row, or null when the event is not a save of an entity
	 */
	private function rowOf(Event $event): ?array {
		if ($event instanceof ObjectCreatingEvent === false && $event instanceof ObjectUpdatingEvent === false) {
			return null;
		}

		$entity = (new SaveGuardEvent())->entityOf(event: $event);
		if (is_object($entity) === false) {
			return null;
		}

		return array_merge((new EntityPayloadReader())->payloadOf(entity: $entity), $event->getModifiedData());
	}//end rowOf()

	/**
	 * The normalised `links` of an item and of each template entry, for
	 * the fields that change; none when nothing changes.
	 *
	 * @param array<string, mixed> $row The row about to be stored
	 *
	 * @return array<string, mixed>
	 *
	 * @throws AgendaItemLinksRefusedException When a link is refused
	 */
	private function changes(array $row): array {
		$changes = [];
		if (array_key_exists('links', $row) === true && $this->links->normalise(links: $row['links']) !== $row['links']) {
			$changes['links'] = $this->links->normalise(links: $row['links']);
		}

		if (is_array($row['items'] ?? null) === true) {
			$items = $this->itemsNormalised(items: $row['items']);
			if ($items !== $row['items']) {
				$changes['items'] = $items;
			}
		}

		return $changes;
	}//end changes()

	/**
	 * The template entries with the `links` of each one normalised.
	 *
	 * @param array<int|string, mixed> $items The template entries
	 *
	 * @return array<int|string, mixed>
	 *
	 * @throws AgendaItemLinksRefusedException When a link is refused
	 */
	private function itemsNormalised(array $items): array {
		foreach ($items as $index => $item) {
			if (is_array($item) === true && array_key_exists('links', $item) === true) {
				$items[$index]['links'] = $this->links->normalise(links: $item['links']);
			}
		}

		return $items;
	}//end itemsNormalised()
}//end class
