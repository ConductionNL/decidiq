<?php

/**
 * Tests for reading and vetting the host of an outcome callback URL.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\CallbackHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Only an https URL yields a host, and loopback, private and reserved hosts are refused.
 */
final class CallbackHostTest extends TestCase {

	/**
	 * The host of an https URL, '' for any other scheme or an unparsable URL.
	 *
	 * @return void
	 */
	public function testOnlyAnHttpsUrlYieldsAHost(): void {
		self::assertSame('consumer.example.org', (new CallbackHost())->httpsHostOf(url: 'https://consumer.example.org/hook'));
		self::assertSame('', (new CallbackHost())->httpsHostOf(url: 'http://consumer.example.org/hook'));
		self::assertSame('', (new CallbackHost())->httpsHostOf(url: 'https:///no-host'));
		self::assertSame('', (new CallbackHost())->httpsHostOf(url: 'not a url'));
	}//end testOnlyAnHttpsUrlYieldsAHost()

	/**
	 * Hosts that are refused as callback targets.
	 *
	 * @return array<string, array{string}>
	 */
	public static function privateHosts(): array {
		return [
			'localhost'       => ['localhost'],
			'loopback ipv4'   => ['127.0.0.1'],
			'rfc1918'         => ['10.1.2.3'],
			'link-local'      => ['169.254.1.1'],
			'mdns suffix'     => ['printer.local'],
			'localhost name'  => ['app.localhost'],
			'upper-case name' => ['LOCALHOST'],
		];
	}//end privateHosts()

	/**
	 * A loopback, private, reserved or local host is private.
	 *
	 * @param string $host The host.
	 *
	 * @return void
	 */
	#[DataProvider('privateHosts')]
	public function testAPrivateHostIsRefused(string $host): void {
		self::assertTrue((new CallbackHost())->isPrivate(host: $host));
	}//end testAPrivateHostIsRefused()

	/**
	 * A public name or public IP is not private.
	 *
	 * @return void
	 */
	public function testAPublicHostIsAdmitted(): void {
		self::assertFalse((new CallbackHost())->isPrivate(host: 'consumer.example.org'));
		self::assertFalse((new CallbackHost())->isPrivate(host: '8.8.8.8'));
	}//end testAPublicHostIsAdmitted()
}//end class
