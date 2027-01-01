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
	 * One line per link of an agenda item: the prefix, its label (its address when it has none) and its address.
	 *
	 * A link without a path that starts with a slash is left out.
	 *
	 * @param array<string, mixed> $item   Agenda item payload
	 * @param string               $base   The address of this Nextcloud; a trailing slash is dropped
	 * @param string               $prefix What each line starts with, such as '- Link: '
	 *
	 * @return array<int, string> Markdown lines, possibly none
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-004-links-show-wherever-members-follow-the-agenda
	 */
	public static function lines(array $item, string $base, string $prefix): array {
		$base  = rtrim($base, '/');
		$lines = [];
		foreach ((array) ($item['links'] ?? []) as $link) {
			if (is_array($link) === true && is_string($link['path'] ?? null) === true && str_starts_with($link['path'], '/') === true) {
				$address = $base.$link['path'];
				$label   = trim((string) ($link['label'] ?? ''));
				if ($label === '') {
					$label = $address;
				}

				$lines[] = $prefix.$label.' <'.$address.'>';
			}
		}

		return $lines;
	}//end lines()
}//end class
