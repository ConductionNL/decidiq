<?php

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\AgendaItemLinksRefusedException;
use OCA\Decidiq\Service\OwnAddressPath;
use OCP\IConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OwnAddressPath::class)]
final class OwnAddressPathTest extends TestCase {

	private function address(string $webRoot): OwnAddressPath {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default) => match ($key) {
				'overwrite.cli.url' => 'https://cloud.example.org'.$webRoot,
				'trusted_domains'   => ['cloud.example.org', 'nc.internal:8080'],
				default             => $default,
			}
		);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getWebroot')->willReturn($webRoot);

		return new OwnAddressPath(config: $config, urlGenerator: $urls);
	}//end address()

	public function testAnOwnAddressUnderAWebRootLosesTheWebRootAndKeepsQueryAndFragment(): void {
		$path = $this->address(webRoot: '/nextcloud')->pathOf(address: 'https://nc.internal:8080/nextcloud/apps/deck/board/1?a=1#card');
		$this->assertSame('/apps/deck/board/1?a=1#card', $path);
	}

	public function testAStoredPathUnderAWebRootIsAccepted(): void {
		$this->assertSame('/apps/deck/board/1', $this->address(webRoot: '/nextcloud')->pathOf(address: '/apps/deck/board/1'));
	}

	public function testTheWebRootItselfIsTheRoot(): void {
		$this->assertSame('/', $this->address(webRoot: '/nextcloud')->pathOf(address: '/nextcloud'));
	}

	public function testADoubleSlashAfterTheWebRootIsRefused(): void {
		$this->expectException(AgendaItemLinksRefusedException::class);
		$this->address(webRoot: '/nextcloud')->pathOf(address: '/nextcloud//evil.example');
	}

	public function testAnotherSiteIsRefused(): void {
		$this->expectException(AgendaItemLinksRefusedException::class);
		$this->address(webRoot: '')->pathOf(address: 'https://example.com/apps/deck');
	}
}
