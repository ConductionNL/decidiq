<?php

/**
 * The host of an outcome callback URL and whether it points at a private address.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Reads the https host of a callback URL and refuses loopback, private and reserved targets (SSRF mitigation).
 *
 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
 */
final class CallbackHost {

	/**
	 * Hostnames that always identify the local machine.
	 *
	 * @var list<string>
	 */
	private const LOOPBACK_HOSTS = [
		'localhost',
		'127.0.0.1',
		'::1',
		'0.0.0.0',
	];

	/**
	 * The host of an https URL, or an empty string for anything else.
	 *
	 * @param string $url The callback URL
	 *
	 * @return string The host, or '' when the URL is not https or has no host
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
	 */
	public function httpsHostOf(string $url): string {
		$parsed = parse_url($url);
		if (is_array($parsed) === false || ($parsed['scheme'] ?? '') !== 'https') {
			return '';
		}

		return ($parsed['host'] ?? '');
	}//end httpsHostOf()

	/**
	 * Whether a hostname or IP literal is a private, loopback, link-local or reserved target.
	 *
	 * @param string $host Hostname or IP literal from the callback URL
	 *
	 * @return bool True when the host is private and should be blocked
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
	 */
	public function isPrivate(string $host): bool {
		$ipAddress = filter_var($host, FILTER_VALIDATE_IP);
		if ($ipAddress !== false) {
			return filter_var(
				$ipAddress,
				FILTER_VALIDATE_IP,
				FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
			) === false;
		}

		// Explicit loopback names, and the `.local` (mDNS) and `.localhost` reserved suffixes.
		$lower = strtolower($host);
		return in_array($lower, self::LOOPBACK_HOSTS, true) === true
			|| preg_match('/\.local(host)?$/', $lower) === 1;
	}//end isPrivate()
}//end class
