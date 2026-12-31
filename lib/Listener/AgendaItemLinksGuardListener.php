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
		if ($event instanceof ObjectCreatingEvent === false && $event instanceof ObjectUpdatingEvent === false) {
			return;
		}

		$entity = (new SaveGuardEvent())->entityOf(event: $event);
		if (is_object($entity) === false) {
			return;
		}

		$row = array_merge((new EntityPayloadReader())->payloadOf(entity: $entity), $event->getModifiedData());

		try {
			$changes = $this->changes(row: $row);
		} catch (AgendaItemLinksRefusedException $refusal) {
			(new SaveGuardEvent())->refuse(event: $event, message: $refusal->getMessage());
			return;
		}

		if ($changes !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $changes));
		}
	}//end handle()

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
		if (array_key_exists('links', $row) === true) {
			$links = $this->links->normalise(links: $row['links']);
			if ($links !== $row['links']) {
				$changes['links'] = $links;
			}
		}

		if (is_array($row['items'] ?? null) === false) {
			return $changes;
		}

		$items   = $row['items'];
		$changed = false;
		foreach ($items as $index => $item) {
			if (is_array($item) === false || array_key_exists('links', $item) === false) {
				continue;
			}

			$links = $this->links->normalise(links: $item['links']);
			if ($links !== $item['links']) {
				$items[$index]['links'] = $links;
				$changed = true;
			}
		}

		if ($changed === true) {
			$changes['items'] = $items;
		}

		return $changes;
	}//end changes()
}//end class
