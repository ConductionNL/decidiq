<?php

/**
 * Decidiq Agenda Item Links
 *
 * Checks and normalises the links of an agenda item or a template entry
 * (agenda-item-links). A link points at a place in this Nextcloud: a path
 * under the web root, or an http(s) address on one of the instance's own
 * addresses. It is stored as its path relative to the web root, so it opens
 * on whichever address the viewer uses; a Files address is stored in the short
 * form `/f/<id>` that Nextcloud's file reference provider recognises. Anything
 * else is refused.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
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

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Exception\AgendaItemLinksRefusedException;
use OCP\IConfig;
use OCP\IURLGenerator;

/**
 * Turns submitted links into stored links, or refuses them.
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
 */
final class AgendaItemLinks {

	/**
	 * The most links one agenda item holds.
	 */
	public const MAX_LINKS = 20;

	/**
	 * The longest label, in characters.
	 */
	public const MAX_LABEL_LENGTH = 255;

	public const MESSAGE_FOREIGN = 'Only links to places in this Nextcloud can be added. Put other links in the description.';

	public const MESSAGE_TOO_MANY = 'An agenda item can have at most 20 links';

	/**
	 * Resolves an address to its path under the web root.
	 *
	 * @var OwnAddressPath
	 */
	private readonly OwnAddressPath $address;

	/**
	 * Constructor.
	 *
	 * @param IConfig       $config       Reads overwrite.cli.url and trusted_domains
	 * @param IURLGenerator $urlGenerator Gives the web root
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
	 */
	public function __construct(
		IConfig $config,
		IURLGenerator $urlGenerator,
	) {
		$this->address = new OwnAddressPath(config: $config, urlGenerator: $urlGenerator);
	}//end __construct()

	/**
	 * The stored form of submitted links: each `{ label, path, newTab }`.
	 *
	 * @param mixed $links The submitted value: null or a list of links
	 *
	 * @return array<int, array{label: string, path: string, newTab: bool}>
	 *
	 * @throws AgendaItemLinksRefusedException When a link is not a place in this Nextcloud or there are too many
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-001-an-agenda-item-links-to-places-in-the-same-nextcloud
	 */
	public function normalise(mixed $links): array {
		if ($links === null) {
			return [];
		}

		if (is_array($links) === false || array_is_list($links) === false) {
			throw new AgendaItemLinksRefusedException(message: self::MESSAGE_FOREIGN);
		}

		if (count($links) > self::MAX_LINKS) {
			throw new AgendaItemLinksRefusedException(message: self::MESSAGE_TOO_MANY);
		}

		return array_map(fn (mixed $link): array => $this->normaliseOne(link: $link), $links);
	}//end normalise()

	/**
	 * The stored form of one link.
	 *
	 * @param mixed $link One submitted link
	 *
	 * @return array{label: string, path: string, newTab: bool}
	 *
	 * @throws AgendaItemLinksRefusedException When it is not a place in this Nextcloud
	 */
	private function normaliseOne(mixed $link): array {
		if (is_array($link) === false || is_string($link['path'] ?? null) === false) {
			throw new AgendaItemLinksRefusedException(message: self::MESSAGE_FOREIGN);
		}

		$path = self::filesShortForm(path: $this->address->pathOf(address: trim($link['path'])));

		return [
			'label'  => mb_substr($this->labelOf(link: $link, path: $path), 0, self::MAX_LABEL_LENGTH),
			'path'   => $path,
			'newTab' => ($link['newTab'] ?? false) === true,
		];
	}//end normaliseOne()

	/**
	 * The short form `/f/<id>` of a Files address: one copied from the Files
	 * address bar (`/apps/files/files/<id>?dir=…`), one with `fileid` or
	 * `openfile` in its query, and `/index.php/f/<id>`. Any other path is
	 * returned as it is.
	 *
	 * @param string $path A path relative to the web root, query and fragment included
	 *
	 * @return string
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-001-an-agenda-item-links-to-places-in-the-same-nextcloud
	 */
	public static function filesShortForm(string $path): string {
		$pattern = '#^(?:/index\.php)?(?:/apps/files(?:/[a-z-]+(?:/(\d+))?)?/?|/f/(\d+))(?:\?([^\#]*))?(?:\#.*)?$#';
		if (preg_match($pattern, $path, $match) !== 1) {
			return $path;
		}

		parse_str(($match[3] ?? ''), $query);
		$candidates = [($match[2] ?? ''), ($match[1] ?? ''), ($query['fileid'] ?? ''), ($query['openfile'] ?? '')];
		foreach ($candidates as $candidate) {
			if (is_string($candidate) === true && preg_match('/^\d+$/', $candidate) === 1) {
				return '/f/'.$candidate;
			}
		}

		return $path;
	}//end filesShortForm()

	/**
	 * The label of a link: its trimmed label, or its path when it has none.
	 *
	 * @param array<string, mixed> $link One submitted link
	 * @param string               $path Its stored path
	 *
	 * @return string
	 */
	private function labelOf(array $link, string $path): string {
		$label = '';
		if (is_string($link['label'] ?? null) === true) {
			$label = trim($link['label']);
		}

		if ($label === '') {
			return $path;
		}

		return $label;
	}//end labelOf()
}//end class
