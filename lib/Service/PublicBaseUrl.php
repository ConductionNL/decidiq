<?php

/**
 * Decidiq public base URL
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-001
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * The address the outside world reaches this instance on when it runs behind
 * a reverse proxy, and the browser origin that address belongs to.
 *
 * An admin override (app config `public_base_url`) wins over Nextcloud's
 * `overwrite.cli.url`; neither set means no configured address, and callers
 * keep their own default. A value that is not an absolute http(s) URL with a
 * host is ignored rather than published.
 *
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-001
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-002
 */
final class PublicBaseUrl {

	/**
	 * The app config key an admin sets to override the base URL.
	 */
	public const OVERRIDE_KEY = 'public_base_url';

	/**
	 * The effective base URL: the override when valid, else overwrite.cli.url
	 * when valid, else an empty string. Never ends in a slash.
	 *
	 * @param string $override The admin override (app config public_base_url)
	 * @param string $cliUrl   Nextcloud's overwrite.cli.url
	 *
	 * @return string The base URL, or '' when none is configured
	 *
	 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-001
	 */
	public function resolve(string $override, string $cliUrl): string {
		foreach ([$override, $cliUrl] as $candidate) {
			$candidate = rtrim(trim($candidate), '/');
			if ($this->originOf(url: $candidate) !== '') {
				return $candidate;
			}
		}

		return '';
	}//end resolve()

	/**
	 * The browser origin (scheme, host and a non-default port) of a URL.
	 *
	 * An Access-Control-Allow-Origin value is an origin, never a URL with a
	 * path: `https://gemeente.amsterdam.nl/intranet` is served to the origin
	 * `https://gemeente.amsterdam.nl`.
	 *
	 * @param string $url An absolute http(s) URL
	 *
	 * @return string The origin, or '' when the URL is not absolute http(s)
	 *
	 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-002
	 */
	public function originOf(string $url): string {
		$parts = self::httpParts(url: $url);
		if ($parts === null) {
			return '';
		}

		$scheme = strtolower($parts['scheme']);
		return $scheme.'://'.strtolower($parts['host']).self::portSuffix(scheme: $scheme, port: $parts['port']);
	}//end originOf()

	/**
	 * The parse_url() parts of an absolute http(s) URL, or null for anything else.
	 *
	 * @param string $url The URL.
	 *
	 * @return array{scheme: string, host: string, port: int|null}|null The parts, or null.
	 */
	private static function httpParts(string $url): ?array {
		$parts = parse_url($url);
		if ($parts === false) {
			return null;
		}

		$http = ['scheme' => ($parts['scheme'] ?? ''), 'host' => ($parts['host'] ?? ''), 'port' => ($parts['port'] ?? null)];
		if (self::isHttp(parts: $http) === false) {
			return null;
		}

		return $http;
	}//end httpParts()

	/**
	 * Whether parse_url() parts name an http(s) scheme and a non-empty host.
	 *
	 * @param array<string, mixed> $parts The parse_url() parts.
	 *
	 * @return bool True when they do.
	 */
	private static function isHttp(array $parts): bool {
		return isset($parts['scheme'], $parts['host']) === true
			&& in_array(strtolower($parts['scheme']), ['http', 'https'], true) === true
			&& $parts['host'] !== '';
	}//end isHttp()

	/**
	 * The `:port` suffix of an origin, empty for the scheme's default port.
	 *
	 * @param string   $scheme The lower-case scheme.
	 * @param int|null $port   The URL's explicit port, if any.
	 *
	 * @return string The suffix.
	 */
	private static function portSuffix(string $scheme, ?int $port): string {
		$default = 443;
		if ($scheme === 'http') {
			$default = 80;
		}

		if ($port !== null && $port !== $default) {
			return ':'.$port;
		}

		return '';
	}//end portSuffix()
}//end class
