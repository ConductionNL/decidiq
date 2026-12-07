<?php

/**
 * Committee Meeting Agenda
 *
 * The meeting side of a committee step: which meeting of a body takes the next
 * item, putting a subject on it, and what the body decided on that item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use OCP\AppFramework\Utility\ITimeFactory;
use Throwable;

/**
 * Places a subject on a body's next meeting and reads the body's decision on it.
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
class CommitteeMeetingAgenda {
	/**
	 * Meeting lifecycles that take no new agenda item.
	 *
	 * @var list<string>
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private const CLOSED_MEETING_STATES = ['closed', 'cancelled', 'archived', 'completed'];

	/**
	 * The body's decision outcomes that settle a committee step.
	 *
	 * @var list<string>
	 */
	public const SETTLING_OUTCOMES = ['adopted', 'rejected'];

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectStore $store       Reads meetings, agenda items and decisions.
	 * @param ITimeFactory        $timeFactory The clock that says which meetings are still to come.
	 */
	public function __construct(
		private readonly RegisterObjectStore $store,
		private readonly ITimeFactory $timeFactory,
	) {
	}//end __construct()

	/**
	 * The body's next regular meeting that still takes items, or null.
	 *
	 * @param string $bodyId The governance body.
	 *
	 * @return array<string, mixed>|null The meeting.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function nextMeeting(string $bodyId): ?array {
		if (trim($bodyId) === '') {
			return null;
		}

		$open = array_filter(
			$this->store->findAll(schema: 'meeting', filters: ['governanceBody' => $bodyId, 'meetingType' => 'regular']),
			fn (array $meeting): bool => $this->takesItems(meeting: $meeting)
		);
		usort($open, static fn (array $a, array $b): int => (strtotime((string)$a['scheduledDate']) <=> strtotime((string)$b['scheduledDate'])));

		return ($open[0] ?? null);
	}//end nextMeeting()

	/**
	 * Whether a meeting still takes agenda items: regular, not closed, and still to come.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 *
	 * @return bool True when an item can be put on it.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function takesItems(array $meeting): bool {
		$open = ($meeting['meetingType'] ?? '') === 'regular'
			&& in_array((string)($meeting['lifecycle'] ?? ''), self::CLOSED_MEETING_STATES, true) === false;
		if ($open === false || (string)($meeting['scheduledDate'] ?? '') === '') {
			return false;
		}

		try {
			return new DateTimeImmutable((string)$meeting['scheduledDate']) > $this->timeFactory->getDateTime();
		} catch (Throwable) {
			return false;
		}
	}//end takesItems()

	/**
	 * Put an item on a meeting's agenda, after its last item.
	 *
	 * @param array<string, mixed> $meeting     The meeting.
	 * @param string               $title       The item's title.
	 * @param string               $description The item's description.
	 *
	 * @return array<string, mixed> The agenda item.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function placeOn(array $meeting, string $title, string $description): array {
		$meetingId = (string)$meeting['id'];
		$order     = 0;
		foreach ($this->store->findAll(schema: 'agenda-item', filters: ['meeting' => $meetingId]) as $item) {
			$order = max($order, (int)($item['orderNumber'] ?? 0));
		}

		return $this->store->save(
			schema: 'agenda-item',
			object: [
				'title'       => $title,
				'description' => $description,
				'itemType'    => 'decision',
				'orderNumber' => ($order + 1),
				'meeting'     => $meetingId,
			]
		);
	}//end placeOn()

	/**
	 * What the body decided on an agenda item: `adopted`, `rejected`, or '' while it has not.
	 *
	 * @param string $agendaItemId The agenda item.
	 *
	 * @return string The outcome.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function outcomeOn(string $agendaItemId): string {
		if (trim($agendaItemId) === '') {
			return '';
		}

		foreach ($this->store->findAll(schema: 'decision', filters: ['agendaItem' => $agendaItemId]) as $decision) {
			if (self::refOf(value: ($decision['agendaItem'] ?? null)) !== $agendaItemId) {
				// A filter the store dropped returns every decision; only this item's count.
				continue;
			}

			$outcome = (string)($decision['outcome'] ?? '');
			if (in_array($outcome, self::SETTLING_OUTCOMES, true) === true) {
				return $outcome;
			}
		}

		return '';
	}//end outcomeOn()

	/**
	 * A reference's id, whether stored as a string or as an object.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public static function refOf(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['@self']['id'] ?? null));
		}

		if (is_string($value) === true || is_int($value) === true) {
			return trim((string)$value);
		}

		return '';
	}//end refOf()
}//end class
