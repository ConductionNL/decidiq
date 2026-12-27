<?php

/**
 * Decidiq AgendaCsvExport
 *
 * Reads the agenda of a meeting with the file names of its papers and
 * renders it as CSV.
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
 * @spec openspec/specs/agenda-publication/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Exports the agenda of one meeting as CSV.
 *
 * @spec openspec/specs/agenda-publication/spec.md
 */
class AgendaCsvExport {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service
	 * @param ContainerInterface     $container     DI container (OpenRegister FileService, lazily)
	 * @param LoggerInterface        $logger        Logger
	 * @param AgendaCsv              $csv           The CSV writer
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly AgendaCsv $csv=new AgendaCsv(),
	) {
	}//end __construct()

	/**
	 * The agenda of a meeting as CSV text.
	 *
	 * @param string $meetingId The meeting UUID
	 *
	 * @return string The CSV
	 *
	 * @spec openspec/specs/agenda-publication/spec.md
	 */
	public function export(string $meetingId): string {
		$items = array_values(array_filter(array_map(fn (mixed $item): array => $this->asArray(item: $item), $this->itemsOf(meetingId: $meetingId))));
		$names = [];
		foreach ($items as $item) {
			$id = (string)($item['id'] ?? ($item['@self']['id'] ?? ''));
			$names[$id] = $this->attachmentNames(itemId: $id);
		}

		return $this->csv->render(items: $items, attachments: $names);
	}//end export()

	/**
	 * The agenda items of a meeting, as the object service returns them.
	 *
	 * @param string $meetingId The meeting UUID
	 *
	 * @return array<mixed>
	 */
	private function itemsOf(string $meetingId): array {
		$where = ['register' => 'decidiq', 'schema' => 'agenda-item'];
		return $this->objectService->findAll(['filters' => ($where + ['_relations.meeting' => $meetingId])]);
	}//end itemsOf()

	/**
	 * An item as an array, whatever the object service returned.
	 *
	 * @param mixed $item One entry of the object service's result
	 *
	 * @return array<string, mixed>
	 */
	private function asArray(mixed $item): array {
		if (is_array($item) === true) {
			return $item;
		}

		if (is_object($item) === true && method_exists($item, 'jsonSerialize') === true) {
			return (array)$item->jsonSerialize();
		}

		return [];
	}//end asArray()

	/**
	 * The file names of the papers attached to an agenda item.
	 *
	 * @param string $itemId The agenda item UUID
	 *
	 * @return array<int, string>
	 */
	private function attachmentNames(string $itemId): array {
		$names = [];
		foreach ($this->papersOf(itemId: $itemId) as $node) {
			if (is_object($node) === true && method_exists($node, 'getName') === true) {
				$names[] = (string)$node->getName();
			}
		}

		return $names;
	}//end attachmentNames()

	/**
	 * The papers of an agenda item; none when the item has no id or the files cannot be listed.
	 *
	 * @param string $itemId The agenda item UUID
	 *
	 * @return array<int, mixed>
	 */
	private function papersOf(string $itemId): array {
		$listed = [];
		try {
			if ($itemId !== '') {
				$listed = $this->container->get('OCA\OpenRegister\Service\FileService')->getFiles($itemId);
			}
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: papers not listed for the export', ['agendaItem' => $itemId, 'error' => $e->getMessage()]);
		}

		return (array)$listed;
	}//end papersOf()
}//end class
