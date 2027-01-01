<?php

/**
 * Unit tests for AgendaItemLinks: which links are places in this Nextcloud,
 * and how they are stored.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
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

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\AgendaItemLinksRefusedException;
use OCA\Decidiq\Service\AgendaItemLinks;
use OCA\Decidiq\Service\OwnAddressPath;
use OCP\IConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
 */
#[UsesClass(OwnAddressPath::class)]
#[CoversClass(AgendaItemLinks::class)]
#[CoversClass(AgendaItemLinksRefusedException::class)]
final class AgendaItemLinksTest extends TestCase {

	/**
	 * A validator for an instance on cloud.example.org (overwrite.cli.url) that
	 * also answers on nc.internal:8080 and on any one-label subdomain of lan.test.
	 *
	 * @param string $webRoot The web root
	 *
	 * @return AgendaItemLinks
	 */
	private function links(string $webRoot=''): AgendaItemLinks {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default) => match ($key) {
				'overwrite.cli.url' => 'https://cloud.example.org'.$webRoot,
				'trusted_domains'   => ['cloud.example.org', 'nc.internal:8080', '*.lan.test'],
				default             => $default,
			}
		);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getWebroot')->willReturn($webRoot);

		return new AgendaItemLinks(config: $config, urlGenerator: $urls);
	}//end links()

	/**
	 * REQ-AIL-001-S1 and REQ-AIL-002-S1: an address of this Nextcloud is stored as its path.
	 *
	 * @return void
	 */
	public function testAnOwnAddressIsStoredAsItsPath(): void {
		$stored = $this->links()->normalise(links: [
			['label' => ' Incidents dashboard ', 'path' => 'https://cloud.example.org/apps/launchpad/board/7?view=week#top'],
			['label' => 'Lease folder', 'path' => 'http://nc.internal:8080/f/4711', 'newTab' => true],
		]);

		self::assertSame(
			[
				['label' => 'Incidents dashboard', 'path' => '/apps/launchpad/board/7?view=week#top', 'newTab' => false],
				['label' => 'Lease folder', 'path' => '/f/4711', 'newTab' => true],
			],
			$stored
		);
	}//end testAnOwnAddressIsStoredAsItsPath()

	/**
	 * REQ-AIL-001-S2: a pasted path keeps the label the editor typed.
	 *
	 * @return void
	 */
	public function testAPathKeepsItsLabel(): void {
		$stored = $this->links()->normalise(links: [['label' => 'Hours board', 'path' => '/apps/deck/board/12']]);

		self::assertSame([['label' => 'Hours board', 'path' => '/apps/deck/board/12', 'newTab' => false]], $stored);
	}//end testAPathKeepsItsLabel()

	/**
	 * An empty label is filled from the path, and a long one is cut at 255 characters.
	 *
	 * @return void
	 */
	public function testLabelDefaultAndLength(): void {
		$stored = $this->links()->normalise(links: [
			['label' => '  ', 'path' => '/apps/deck/board/12'],
			['label' => str_repeat('é', 300), 'path' => '/f/1'],
		]);

		self::assertSame('/apps/deck/board/12', $stored[0]['label']);
		self::assertSame(str_repeat('é', 255), $stored[1]['label']);
	}//end testLabelDefaultAndLength()

	/**
	 * Under a web root the stored path is relative to it, and dot segments cannot leave it.
	 *
	 * @return void
	 */
	public function testTheWebRootIsStrippedAndEnforced(): void {
		$links = $this->links(webRoot: '/nextcloud');

		self::assertSame('/apps/files/?dir=/Lease', $links->normalise(links: [['path' => 'https://cloud.example.org/nextcloud/apps/files/?dir=/Lease']])[0]['path']);
		self::assertSame('/f/9', $links->normalise(links: [['path' => '/nextcloud/apps/./deck/../../f/9']])[0]['path']);

		$this->expectException(AgendaItemLinksRefusedException::class);
		$links->normalise(links: [['path' => '/nextcloud/../other/app']]);
	}//end testTheWebRootIsStrippedAndEnforced()

	/**
	 * Under a web root a stored link (already relative to it) is kept as it is,
	 * so an item with links can be updated and copied.
	 *
	 * @return void
	 */
	public function testStoredLinksUnderAWebRootSurviveAnUpdateAndACopy(): void {
		$links  = $this->links(webRoot: '/nextcloud');
		$stored = $links->normalise(links: [['label' => 'Board', 'path' => 'https://cloud.example.org/nextcloud/apps/deck/board/1?x=1#c', 'newTab' => true]]);

		self::assertSame('/apps/deck/board/1?x=1#c', $stored[0]['path']);
		self::assertSame($stored, $links->normalise(links: $stored));
		self::assertSame($stored, $links->normalise(links: $links->normalise(links: $stored)));
	}//end testStoredLinksUnderAWebRootSurviveAnUpdateAndACopy()

	/**
	 * A stored-looking path cannot climb out of the web root.
	 *
	 * @return void
	 */
	public function testAStoredFormWithDotSegmentsIsRefused(): void {
		$this->expectException(AgendaItemLinksRefusedException::class);
		$this->links(webRoot: '/nextcloud')->normalise(links: [['path' => '/apps/../../other']]);
	}//end testAStoredFormWithDotSegmentsIsRefused()

	/**
	 * A path that leaves two slashes after the web root is stripped would open
	 * as a protocol-relative address on another site, so it is refused.
	 *
	 * @return void
	 */
	public function testTwoSlashesAfterTheWebRootAreRefused(): void {
		$this->expectException(AgendaItemLinksRefusedException::class);
		$this->links(webRoot: '/nextcloud')->normalise(links: [['path' => '/nextcloud//www.example.com']]);
	}//end testTwoSlashesAfterTheWebRootAreRefused()

	/**
	 * A wildcard trusted domain covers one host label only.
	 *
	 * @return void
	 */
	public function testAWildcardTrustedDomainCoversOneLabel(): void {
		self::assertSame('/f/1', $this->links()->normalise(links: [['path' => 'https://office.lan.test/f/1']])[0]['path']);

		$this->expectException(AgendaItemLinksRefusedException::class);
		$this->links()->normalise(links: [['path' => 'https://evil.com.lan.test.attacker.io/f/1']]);
	}//end testAWildcardTrustedDomainCoversOneLabel()

	/**
	 * Addresses that are not places in this Nextcloud.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function foreignLinks(): array {
		return [
			'another site'        => ['https://www.example.com/news'],
			'own host, other port'=> ['https://cloud.example.org:8443/f/1'],
			'protocol-relative'   => ['//www.example.com/f/1'],
			'javascript'          => ['javascript:alert(1)'],
			'data'                => ['data:text/html,hi'],
			'user info'           => ['https://user:pass@cloud.example.org/f/1'],
			'own host as user'    => ['https://cloud.example.org@www.example.com/f/1'],
			'relative path'       => ['apps/deck'],
			'backslash'           => ['/\\www.example.com'],
			'dots to two slashes' => ['/.//www.example.com/f/1'],
			'parent, two slashes' => ['/apps/..//www.example.com'],
			'own host, slashes'   => ['https://cloud.example.org/.//www.example.com'],
			'newline'             => ["/f/1\nhttps://www.example.com"],
			'empty'               => [''],
			'not a string'        => [42],
		];
	}//end foreignLinks()

	/**
	 * REQ-AIL-002-S2 and S3: every other address is refused with the message.
	 *
	 * @param mixed $path The submitted path
	 *
	 * @return void
	 */
	#[DataProvider('foreignLinks')]
	public function testAForeignLinkIsRefused(mixed $path): void {
		try {
			$this->links()->normalise(links: [['label' => 'x', 'path' => $path]]);
			self::fail('The link was accepted');
		} catch (AgendaItemLinksRefusedException $refusal) {
			self::assertSame(AgendaItemLinks::MESSAGE_FOREIGN, $refusal->getMessage());
			self::assertSame(400, $refusal->getStatus());
		}
	}//end testAForeignLinkIsRefused()

	/**
	 * REQ-AIL-001-S3: twenty links are kept, a twenty-first is refused.
	 *
	 * @return void
	 */
	public function testTheLimitOnLinks(): void {
		$twenty = array_fill(0, 20, ['path' => '/f/1']);
		self::assertCount(20, $this->links()->normalise(links: $twenty));

		$this->expectException(AgendaItemLinksRefusedException::class);
		$this->expectExceptionMessage('An agenda item can have at most 20 links');
		$this->links()->normalise(links: [...$twenty, ['path' => '/f/2']]);
	}//end testTheLimitOnLinks()

	/**
	 * No links is an empty list; a value that is not a list is refused.
	 *
	 * @return void
	 */
	public function testNoLinksAndAMalformedValue(): void {
		self::assertSame([], $this->links()->normalise(links: null));
		self::assertSame([], $this->links()->normalise(links: []));

		$this->expectException(AgendaItemLinksRefusedException::class);
		$this->links()->normalise(links: ['path' => '/f/1']);
	}//end testNoLinksAndAMalformedValue()

	/**
	 * REQ-AIL-001 and REQ-AIL-002: an address copied from the Files app is stored
	 * in the short form Nextcloud's file reference provider recognises, through
	 * a relative path, an absolute own address and a web root alike.
	 *
	 * @param string $submitted The submitted address
	 * @param string $webRoot   The web root
	 * @param string $expected  The stored path
	 *
	 * @return void
	 */
	#[DataProvider('filesAddresses')]
	public function testAFilesAddressIsStoredInItsShortForm(string $submitted, string $webRoot, string $expected): void {
		$stored = $this->links(webRoot: $webRoot)->normalise(links: [['label' => 'MT folder', 'path' => $submitted]]);

		self::assertSame(expected: [['label' => 'MT folder', 'path' => $expected, 'newTab' => false]], actual: $stored);
	}//end testAFilesAddressIsStoredInItsShortForm()

	/**
	 * Files addresses and the path each is stored as.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function filesAddresses(): array {
		return [
			'address bar'             => ['/apps/files/files/28781?dir=/MT', '', '/f/28781'],
			'address bar, openfile'   => ['/apps/files/files/28781?dir=/MT&openfile=true', '', '/f/28781'],
			'absolute, index.php'     => ['https://cloud.example.org/index.php/apps/files/files/28781?dir=/MT', '', '/f/28781'],
			'fileid query'            => ['/apps/files/?dir=/&fileid=42', '', '/f/42'],
			'openfile query'          => ['/index.php/apps/files/?dir=/&openfile=42', '', '/f/42'],
			'other view'              => ['/apps/files/recent/9?dir=/', '', '/f/9'],
			'index.php short form'    => ['/index.php/f/28781', '', '/f/28781'],
			'under a web root'        => ['https://cloud.example.org/nc/apps/files/files/5?dir=/', '/nc', '/f/5'],
			'a folder without an id'  => ['/apps/files/?dir=/MT', '', '/apps/files/?dir=/MT'],
			'not a number'            => ['/apps/files/files/abc', '', '/apps/files/files/abc'],
			'another app'             => ['/apps/deck/board/3', '', '/apps/deck/board/3'],
		];
	}//end filesAddresses()

	/**
	 * REQ-AIL-001: a Files link saved without a label is labelled with its short path.
	 *
	 * @return void
	 */
	public function testAFilesLinkWithoutALabelIsLabelledWithItsShortPath(): void {
		$stored = $this->links()->normalise(links: [['label' => '', 'path' => '/apps/files/files/7?dir=/']]);

		self::assertSame(expected: '/f/7', actual: $stored[0]['label']);
	}//end testAFilesLinkWithoutALabelIsLabelledWithItsShortPath()
}//end class
