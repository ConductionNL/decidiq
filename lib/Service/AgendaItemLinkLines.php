<?php

/**
 * Decidiq Agenda Item Link Lines
 *
 * The markdown lines that list an agenda item's links by label and address
 * in a document made for members, such as the meeting pack and the minutes.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-004-links-show-wherever-members-follow-the-agenda
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Lists the links of an agenda item as markdown lines.
 *
 * A link's path is a place inside this Nextcloud; the address is that path on
 * the instance's overwrite.cli.url. Opening it still asks for sign-in and the
 * target's own access, so only documents for members carry it.
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-004-links-show-wherever-members-follow-the-agenda
 */
final class AgendaItemLinkLines {
	/**
	 * Bundle the address the links open on.
	 *
	 * @param string $base The address of this Nextcloud; a trailing slash is dropped
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-004-links-show-wherever-members-follow-the-agenda
	 */
	public function __construct(
		private readonly string $base='',
	) {
	}//end __construct()

	/**
	 * One line per link of an agenda item: the prefix, its label (its address when it has none) and its address.
	 *
	 * A link without a path that starts with a slash is left out.
	 *
	 * @param array<string, mixed> $item   Agenda item payload
	 * @param string               $prefix What each line starts with, such as '- Link: '
	 *
	 * @return array<int, string> Markdown lines, possibly none
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-004-links-show-wherever-members-follow-the-agenda
	 */
	public function lines(array $item, string $prefix): array {
		$lines = [];
		foreach ((array) ($item['links'] ?? []) as $link) {
			$line = $this->line(link: $link, prefix: $prefix);
			if ($line !== null) {
				$lines[] = $line;
			}
		}

		return $lines;
	}//end lines()

	/**
	 * The line for one link, or null when it is not a link to a path on this instance.
	 *
	 * @param mixed  $link   One entry of the item's links
	 * @param string $prefix What the line starts with
	 *
	 * @return string|null
	 */
	private function line(mixed $link, string $prefix): ?string {
		if (is_array($link) === false || is_string($link['path'] ?? null) === false || str_starts_with($link['path'], '/') === false) {
			return null;
		}

		$address = rtrim($this->base, '/').$link['path'];
		$label   = trim((string) ($link['label'] ?? ''));
		if ($label === '') {
			$label = $address;
		}

		return $prefix.$label.' <'.$address.'>';
	}//end line()
}//end class
