<?php

/**
 * Decidiq Own Address Path
 *
 * Resolves an address to its path under the web root, or refuses it when it is
 * not a place in this Nextcloud (agenda-item-links).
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
 * The path of an address in this Nextcloud, relative to the web root.
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
 */
final class OwnAddressPath {

	/**
	 * Constructor.
	 *
	 * @param IConfig       $config       Reads overwrite.cli.url and trusted_domains
	 * @param IURLGenerator $urlGenerator Gives the web root
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * The path of an address relative to the web root, query and fragment kept.
	 *
	 * @param string $address A path or an http(s) address
	 *
	 * @return string The path, starting with a slash
	 *
	 * @throws AgendaItemLinksRefusedException When it is not a place in this Nextcloud
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
	 */
	public function pathOf(string $address): string {
		$parts = $this->partsOf(address: $address);
		$path  = $this->underWebRoot(parts: $parts);

		// A path that starts with two slashes would open as a protocol-relative
		// address on another site, whatever "." and ".." segments produced it.
		if (str_starts_with($path, '//') === true) {
			throw $this->foreign();
		}

		return $path.$this->tail(parts: $parts);
	}//end pathOf()

	/**
	 * The parsed address, refused when it is malformed or names another site.
	 *
	 * @param string $address A path or an http(s) address
	 *
	 * @return array<string, mixed> The parts
	 *
	 * @throws AgendaItemLinksRefusedException When it is not a place in this Nextcloud
	 */
	private function partsOf(string $address): array {
		$parts = parse_url($address);
		if ($parts === false || $this->isMalformed(address: $address, parts: $parts) === true) {
			throw $this->foreign();
		}

		if (isset($parts['scheme']) === true || isset($parts['host']) === true) {
			$this->assertOwnSite(parts: $parts);
		}

		return $parts;
	}//end partsOf()

	/**
	 * Whether an address is empty, protocol-relative, holds a control character, space or backslash, or carries credentials.
	 *
	 * @param string               $address The address
	 * @param array<string, mixed> $parts   The parsed address
	 *
	 * @return bool
	 */
	private function isMalformed(string $address, array $parts): bool {
		$bad = ($address === '' || str_starts_with($address, '//') === true || preg_match('/[\x00-\x20\\\\]/', $address) === 1);
		return ($bad === true || isset($parts['user']) === true || isset($parts['pass']) === true);
	}//end isMalformed()

	/**
	 * Refuse an address whose scheme is not http(s) or whose host is not the instance's own.
	 *
	 * @param array<string, mixed> $parts The parsed address
	 *
	 * @return void
	 *
	 * @throws AgendaItemLinksRefusedException When it names another site
	 */
	private function assertOwnSite(array $parts): void {
		$scheme = strtolower((string) ($parts['scheme'] ?? ''));
		if (in_array($scheme, ['http', 'https'], true) === false || isset($parts['host']) === false) {
			throw $this->foreign();
		}

		$host = strtolower($parts['host']);
		if (isset($parts['port']) === true) {
			$host .= ':'.$parts['port'];
		}

		if ($this->isOwnHost(host: $host) === false) {
			throw $this->foreign();
		}
	}//end assertOwnSite()

	/**
	 * The resolved path with the web root taken off.
	 *
	 * @param array<string, mixed> $parts The parsed address
	 *
	 * @return string The path, starting with a slash
	 *
	 * @throws AgendaItemLinksRefusedException When the path is not under the web root
	 */
	private function underWebRoot(array $parts): string {
		$path = self::resolveDots(path: ($parts['path'] ?? ''));
		if ($path === '' || str_starts_with($path, '/') === false) {
			throw $this->foreign();
		}

		$rest = $this->afterWebRoot(path: $path);
		if ($rest !== null) {
			return $rest;
		}

		if ($this->isStoredForm(parts: $parts, resolved: $path) === false) {
			throw $this->foreign();
		}

		return $path;
	}//end underWebRoot()

	/**
	 * The path with the web root taken off, or null when the path is not under it.
	 *
	 * @param string $path The resolved path
	 *
	 * @return string|null The rest of the path, "/" when it is the web root itself; the path as is when the instance has no web root
	 */
	private function afterWebRoot(string $path): ?string {
		$webRoot = rtrim($this->urlGenerator->getWebroot(), '/');
		if ($webRoot === '') {
			return $path;
		}

		if ($path !== $webRoot && str_starts_with($path, $webRoot.'/') === false) {
			return null;
		}

		$rest = substr($path, strlen($webRoot));
		if ($rest === '') {
			return '/';
		}

		return $rest;
	}//end afterWebRoot()

	/**
	 * The query and fragment of an address, as they are appended to its path.
	 *
	 * @param array<string, mixed> $parts The parsed address
	 *
	 * @return string
	 */
	private function tail(array $parts): string {
		$tail = '';
		if (isset($parts['query']) === true) {
			$tail .= '?'.$parts['query'];
		}

		if (isset($parts['fragment']) === true) {
			$tail .= '#'.$parts['fragment'];
		}

		return $tail;
	}//end tail()

	/**
	 * The refusal for an address that is not a place in this Nextcloud.
	 *
	 * @return AgendaItemLinksRefusedException
	 */
	private function foreign(): AgendaItemLinksRefusedException {
		return new AgendaItemLinksRefusedException(message: AgendaItemLinks::MESSAGE_FOREIGN);
	}//end foreign()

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
		$own = array_merge($this->cliHostEntry(), $this->trustedDomainEntries());
		foreach ($own as $entry) {
			$pattern = '/^'.str_replace('\\*', '[^.:\/]+', preg_quote($entry, '/')).'$/';
			if (preg_match($pattern, $host) === 1) {
				return true;
			}
		}

		return false;
	}//end isOwnHost()

	/**
	 * The host (with its port when given) of overwrite.cli.url, as a list of at most one entry.
	 *
	 * @return array<int, string>
	 */
	private function cliHostEntry(): array {
		$cli = parse_url((string) $this->config->getSystemValue('overwrite.cli.url', ''));
		if (is_array($cli) === false || isset($cli['host']) === false) {
			return [];
		}

		$cliHost = strtolower($cli['host']);
		if (isset($cli['port']) === true) {
			$cliHost .= ':'.$cli['port'];
		}

		return [$cliHost];
	}//end cliHostEntry()

	/**
	 * The configured trusted domains, trimmed and lower-cased; anything not a non-blank string is left out.
	 *
	 * @return array<int, string>
	 */
	private function trustedDomainEntries(): array {
		$trusted = $this->config->getSystemValue('trusted_domains', []);
		if (is_array($trusted) === false) {
			return [];
		}

		$entries = [];
		foreach ($trusted as $domain) {
			if (is_string($domain) === true && trim($domain) !== '') {
				$entries[] = strtolower(trim($domain));
			}
		}

		return $entries;
	}//end trustedDomainEntries()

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
			$segments = self::withSegment(segments: $segments, segment: $segment);
		}

		return '/'.implode('/', $segments);
	}//end resolveDots()

	/**
	 * The segments with one more path segment applied: "." changes nothing, ".." drops the last one.
	 *
	 * @param array<int, string> $segments The segments so far
	 * @param string             $segment  The next segment
	 *
	 * @return array<int, string>
	 */
	private static function withSegment(array $segments, string $segment): array {
		if ($segment === '.') {
			return $segments;
		}

		if ($segment === '..') {
			array_pop($segments);
			return $segments;
		}

		$segments[] = $segment;
		return $segments;
	}//end withSegment()
}//end class
