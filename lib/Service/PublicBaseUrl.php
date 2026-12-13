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
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-001-reverse-proxy-base-url-configuration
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
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-001-reverse-proxy-base-url-configuration
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-002-cors-allowed-origins-include-reverse-proxy-domain
 */
final class PublicBaseUrl {

	/**
	 * The app config key an admin sets to override the base URL.
	 */
	public const OVERRIDE_KEY = 'public_base_url';

	/**
	 * Not instantiable: pure functions only.
	 */
	private function __construct() {

	}//end __construct()

	/**
	 * The effective base URL: the override when valid, else overwrite.cli.url
	 * when valid, else an empty string. Never ends in a slash.
	 *
	 * @param string $override The admin override (app config public_base_url)
	 * @param string $cliUrl   Nextcloud's overwrite.cli.url
	 *
	 * @return string The base URL, or '' when none is configured
	 *
	 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-001-reverse-proxy-base-url-configuration
	 */
	public static function resolve(string $override, string $cliUrl): string {
		foreach ([$override, $cliUrl] as $candidate) {
			$candidate = rtrim(trim($candidate), '/');
			if (self::originOf(url: $candidate) !== '') {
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
	 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-002-cors-allowed-origins-include-reverse-proxy-domain
	 */
	public static function originOf(string $url): string {
		$parts = parse_url($url);
		if ($parts === false || isset($parts['scheme'], $parts['host']) === false) {
			return '';
		}

		$scheme = strtolower($parts['scheme']);
		if (in_array($scheme, ['http', 'https'], true) === false || $parts['host'] === '') {
			return '';
		}

		$origin = $scheme.'://'.strtolower($parts['host']);
		$port   = ($parts['port'] ?? null);
		$default = 443;
		if ($scheme === 'http') {
			$default = 80;
		}

		if ($port !== null && $port !== $default) {
			$origin .= ':'.$port;
		}

		return $origin;
	}//end originOf()
}//end class
