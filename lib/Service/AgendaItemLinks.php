<?php

/**
 * Decidiq Agenda Item Links
 *
 * Checks and normalises the links of an agenda item or a template entry
 * (agenda-item-links). A link points at a place in this Nextcloud: a path
 * under the web root, or an http(s) address on one of the instance's own
 * addresses. It is stored as its path relative to the web root, so it opens
 * on whichever address the viewer uses. Anything else is refused.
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
	 * Constructor.
	 *
	 * @param IConfig       $config       Reads overwrite.cli.url and trusted_domains
	 * @param IURLGenerator $urlGenerator Gives the web root
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly IURLGenerator $urlGenerator,
	) {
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

		$stored = [];
		foreach ($links as $link) {
			$stored[] = $this->normaliseOne(link: $link);
		}

		return $stored;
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

		$path  = $this->pathOf(address: trim($link['path']));
		$label = '';
		if (is_string($link['label'] ?? null) === true) {
			$label = trim($link['label']);
		}

		if ($label === '') {
			$label = $path;
		}

		return [
			'label'  => mb_substr($label, 0, self::MAX_LABEL_LENGTH),
			'path'   => $path,
			'newTab' => ($link['newTab'] ?? false) === true,
		];
	}//end normaliseOne()

	/**
	 * The path of an address relative to the web root, query and fragment kept.
	 *
	 * @param string $address A path or an http(s) address
	 *
	 * @return string The path, starting with a slash
	 *
	 * @throws AgendaItemLinksRefusedException When it is not a place in this Nextcloud
	 */
	private function pathOf(string $address): string {
		if ($address === '' || str_starts_with($address, '//') === true || preg_match('/[\x00-\x20\\\\]/', $address) === 1) {
			throw new AgendaItemLinksRefusedException(message: self::MESSAGE_FOREIGN);
		}

		$parts = parse_url($address);
		if ($parts === false || isset($parts['user']) === true || isset($parts['pass']) === true) {
			throw new AgendaItemLinksRefusedException(message: self::MESSAGE_FOREIGN);
		}

		if (isset($parts['scheme']) === true || isset($parts['host']) === true) {
			$scheme = strtolower($parts['scheme'] ?? '');
			if (($scheme !== 'http' && $scheme !== 'https') || isset($parts['host']) === false) {
				throw new AgendaItemLinksRefusedException(message: self::MESSAGE_FOREIGN);
			}

			$host = strtolower($parts['host']);
			if (isset($parts['port']) === true) {
				$host .= ':'.$parts['port'];
			}

			if ($this->isOwnHost(host: $host) === false) {
				throw new AgendaItemLinksRefusedException(message: self::MESSAGE_FOREIGN);
			}
		}

		$path = self::resolveDots(path: ($parts['path'] ?? ''));
		if ($path === '' || str_starts_with($path, '/') === false) {
			throw new AgendaItemLinksRefusedException(message: self::MESSAGE_FOREIGN);
		}

		$webRoot = rtrim($this->urlGenerator->getWebroot(), '/');
		if ($webRoot !== '') {
			if ($path === $webRoot || str_starts_with($path, $webRoot.'/') === true) {
				$path = substr($path, strlen($webRoot));
				if ($path === '') {
					$path = '/';
				}
			} elseif ($this->isStoredForm(parts: $parts, resolved: $path) === false) {
				throw new AgendaItemLinksRefusedException(message: self::MESSAGE_FOREIGN);
			}
		}

		// A path that starts with two slashes would open as a protocol-relative
		// address on another site, whatever "." and ".." segments produced it.
		if (str_starts_with($path, '//') === true) {
			throw new AgendaItemLinksRefusedException(message: self::MESSAGE_FOREIGN);
		}

		if (isset($parts['query']) === true) {
			$path .= '?'.$parts['query'];
		}

		if (isset($parts['fragment']) === true) {
			$path .= '#'.$parts['fragment'];
		}

		return $path;
	}//end pathOf()

	/**
	 * Whether an address is a stored link: a path already relative to the web
	 * root, as kept on an item that is updated or copied. It has no scheme or
	 * host and no dot segments, so it cannot climb out of the web root.
	 *
	 * @param array<string, mixed> $parts    The parsed address
	 * @param string               $resolved The path with its dot segments resolved
	 *
	 * @return bool
	 */
	private function isStoredForm(array $parts, string $resolved): bool {
		if (isset($parts['scheme']) === true || isset($parts['host']) === true) {
			return false;
		}

		$raw = (string) ($parts['path'] ?? '');
		return $raw === $resolved && str_contains($raw, '//') === false;
	}//end isStoredForm()

	/**
	 * Whether a host (with its port when given) is one of the instance's own
	 * addresses: the host of overwrite.cli.url or a trusted domain. A wildcard
	 * in a trusted domain stands for one host label, never for any host.
	 *
	 * @param string $host The lower-case host, with ":port" when the address had one
	 *
	 * @return bool
	 */
	private function isOwnHost(string $host): bool {
		$own = [];
		$cli = parse_url((string) $this->config->getSystemValue('overwrite.cli.url', ''));
		if (is_array($cli) === true && isset($cli['host']) === true) {
			$cliHost = strtolower($cli['host']);
			if (isset($cli['port']) === true) {
				$cliHost .= ':'.$cli['port'];
			}

			$own[] = $cliHost;
		}

		$trusted = $this->config->getSystemValue('trusted_domains', []);
		if (is_array($trusted) === true) {
			foreach ($trusted as $domain) {
				if (is_string($domain) === true && trim($domain) !== '') {
					$own[] = strtolower(trim($domain));
				}
			}
		}

		foreach ($own as $entry) {
			$pattern = '/^'.str_replace('\\*', '[^.:\/]+', preg_quote($entry, '/')).'$/';
			if (preg_match($pattern, $host) === 1) {
				return true;
			}
		}

		return false;
	}//end isOwnHost()

	/**
	 * A path with its "." and ".." segments resolved; ".." never climbs above the root.
	 *
	 * @param string $path The path of an address
	 *
	 * @return string
	 */
	private static function resolveDots(string $path): string {
		if ($path === '' || str_starts_with($path, '/') === false) {
			return $path;
		}

		$segments = [];
		foreach (explode('/', substr($path, 1)) as $segment) {
			if ($segment === '.') {
				continue;
			}

			if ($segment === '..') {
				array_pop($segments);
				continue;
			}

			$segments[] = $segment;
		}

		return '/'.implode('/', $segments);
	}//end resolveDots()
}//end class
