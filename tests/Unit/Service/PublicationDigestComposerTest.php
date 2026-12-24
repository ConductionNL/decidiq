<?php

/**
 * Tests for PublicationDigestComposer: grouping per body and meeting, the
 * title per count and body, links, and bodies that cannot be named.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\PublicationDigestComposer;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The digest mail's title and body.
 */
#[CoversClass(\OCA\Decidiq\Service\PublicationDigestComposer::class)]
class PublicationDigestComposerTest extends TestCase {

	/**
	 * The composer over bodies b-1 (named Raad), b-broken (throws) and b-none (not found).
	 *
	 * @return PublicationDigestComposer
	 */
	private function composer(): PublicationDigestComposer {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id) {
				if ($id === 'b-broken') {
					throw new \RuntimeException('down');
				}

				if ($id === 'b-none') {
					return null;
				}

				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('getObject')->willReturn(['name' => 'Raad']);
				return $entity;
			}
		);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->with('decidiq.dashboard.page')->willReturn('https://nc.test/apps/decidiq/');

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->with('decidiq')->willReturn($l10n);

		return new PublicationDigestComposer(objectService: $objects, urlGenerator: $urls, l10nFactory: $factory);
	}//end composer()

	/**
	 * One event of a named body: the title names the body, the meeting is linked.
	 *
	 * @return void
	 */
	public function testOneEventOfANamedBody(): void {
		[$title, $body] = $this->composer()->compose(
			events: [['governanceBody' => 'b-1', 'meeting' => 'm-1', 'objectId' => 'x', 'objectType' => 'decision', 'title' => 'Raad 1 mei', 'summary' => 'Agenda published']],
			withLinks: true
		);

		$this->assertSame('1 update from Raad', $title);
		$this->assertSame("Raad\n  Raad 1 mei\n  - Agenda published\n  https://nc.test/apps/decidiq/meetings/m-1", $body);
	}//end testOneEventOfANamedBody()

	/**
	 * Several events of one body are grouped per meeting, and links are left out when not wanted.
	 *
	 * @return void
	 */
	public function testSeveralEventsOfOneBodyWithoutLinks(): void {
		[$title, $body] = $this->composer()->compose(
			events: [
				['governanceBody' => 'b-1', 'meeting' => 'm-1', 'objectId' => 'x', 'objectType' => 'decision', 'title' => 'Raad 1 mei', 'summary' => 'One'],
				['governanceBody' => 'b-1', 'meeting' => 'm-1', 'objectId' => 'y', 'objectType' => 'decision', 'title' => 'Raad 1 mei', 'summary' => 'Two'],
			],
			withLinks: false
		);

		$this->assertSame('2 updates from Raad', $title);
		$this->assertSame("Raad\n  Raad 1 mei\n  - One\n  - Two", $body);
	}//end testSeveralEventsOfOneBodyWithoutLinks()

	/**
	 * Bodies that cannot be named read Other; several bodies give a generic title;
	 * a decision without a meeting links to the decision; an unknown type has no link.
	 *
	 * @return void
	 */
	public function testUnnamedBodiesAndLinksPerType(): void {
		[$title, $body] = $this->composer()->compose(
			events: [
				['governanceBody' => 'b-broken', 'objectId' => 'd-1', 'objectType' => 'decision', 'title' => 'Besluit', 'summary' => 'Taken'],
				['governanceBody' => 'b-none', 'objectId' => 'v-1', 'objectType' => 'vote', 'title' => 'Stemming', 'summary' => 'Closed'],
				['objectId' => 'n-1', 'objectType' => 'note', 'title' => 'Note', 'summary' => 'Added'],
			],
			withLinks: true
		);

		$this->assertSame('3 updates from the bodies you follow', $title);
		$this->assertSame(
			"Other\n  Besluit\n  - Taken\n  https://nc.test/apps/decidiq/decisions/d-1\n\nOther\n  Stemming\n  - Closed\n\nOther\n  Note\n  - Added",
			$body
		);
	}//end testUnnamedBodiesAndLinksPerType()

	/**
	 * A single event without a body has the generic singular title.
	 *
	 * @return void
	 */
	public function testOneEventWithoutABody(): void {
		[$title] = $this->composer()->compose(events: [['objectId' => 'n-1', 'objectType' => 'note']], withLinks: false);

		$this->assertSame('1 update from the bodies you follow', $title);
	}//end testOneEventWithoutABody()

	/**
	 * Events without a meeting are grouped per object.
	 *
	 * @return void
	 */
	public function testEventsWithoutAMeetingAreGroupedPerObject(): void {
		[, $body] = $this->composer()->compose(
			events: [
				['governanceBody' => 'b-1', 'objectId' => 'd-1', 'objectType' => 'decision', 'title' => 'Eerste', 'summary' => 'A'],
				['governanceBody' => 'b-1', 'objectId' => 'd-2', 'objectType' => 'decision', 'title' => 'Tweede', 'summary' => 'B'],
			],
			withLinks: false
		);

		$this->assertSame("Raad\n  Eerste\n  - A\n  Tweede\n  - B", $body);
	}//end testEventsWithoutAMeetingAreGroupedPerObject()
}//end class
