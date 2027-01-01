<?php

/**
 * Unit tests for AgendaItemLinksGuardListener: a save through the object API
 * cannot store a link to another site, and a valid link is stored as its path.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Listener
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

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Exception\AgendaItemLinksRefusedException;
use OCA\Decidiq\Listener\AgendaItemLinksGuardListener;
use OCA\Decidiq\Listener\EntityPayloadReader;
use OCA\Decidiq\Listener\SaveGuardEvent;
use OCA\Decidiq\Service\AgendaItemLinks;
use OCA\Decidiq\Service\OwnAddressPath;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\IConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
 */
#[CoversClass(AgendaItemLinksGuardListener::class)]
#[UsesClass(AgendaItemLinks::class)]
#[UsesClass(OwnAddressPath::class)]
#[UsesClass(AgendaItemLinksRefusedException::class)]
#[UsesClass(EntityPayloadReader::class)]
#[UsesClass(SaveGuardEvent::class)]
final class AgendaItemLinksGuardListenerTest extends TestCase {

	/**
	 * The listener for an instance on cloud.example.org, without a web root.
	 *
	 * @return AgendaItemLinksGuardListener
	 */
	private function listener(): AgendaItemLinksGuardListener {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default) => match ($key) {
				'overwrite.cli.url' => 'https://cloud.example.org',
				'trusted_domains'   => ['cloud.example.org'],
				default             => $default,
			}
		);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getWebroot')->willReturn('');

		return new AgendaItemLinksGuardListener(links: new AgendaItemLinks(config: $config, urlGenerator: $urls));
	}//end listener()

	/**
	 * An entity whose stored row is $row.
	 *
	 * @param array<string, mixed> $row The row
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($row);
		$entity->method('jsonSerialize')->willReturn($row);

		return $entity;
	}//end entity()

	/**
	 * REQ-AIL-002-S3: an object API update with a link to another site is refused.
	 *
	 * @return void
	 */
	public function testAnUpdateWithAForeignLinkIsRefused(): void {
		$event = new ObjectUpdatingEvent($this->entity(['title' => 'Sales', 'links' => [['label' => 'News', 'path' => 'https://www.example.com/']]]));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(['message' => AgendaItemLinks::MESSAGE_FOREIGN], $event->getErrors());
	}//end testAnUpdateWithAForeignLinkIsRefused()

	/**
	 * REQ-AIL-002-S3: a javascript: address is refused the same way on a create.
	 *
	 * @return void
	 */
	public function testACreateWithAJavascriptLinkIsRefused(): void {
		$event = new ObjectCreatingEvent($this->entity(['title' => 'Sales', 'links' => [['label' => 'x', 'path' => 'javascript:alert(1)']]]));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(['message' => AgendaItemLinks::MESSAGE_FOREIGN], $event->getErrors());
	}//end testACreateWithAJavascriptLinkIsRefused()

	/**
	 * A valid address is stored as its path, without refusing the save.
	 *
	 * @return void
	 */
	public function testAValidAddressIsStoredAsItsPath(): void {
		$event = new ObjectCreatingEvent($this->entity(['title' => 'Incidents', 'links' => [['label' => 'Incidents dashboard', 'path' => 'https://cloud.example.org/apps/launchpad/board/7']]]));

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame(
			['links' => [['label' => 'Incidents dashboard', 'path' => '/apps/launchpad/board/7', 'newTab' => false]]],
			$event->getModifiedData()
		);
	}//end testAValidAddressIsStoredAsItsPath()

	/**
	 * Links already in stored form, and a row without links, change nothing.
	 *
	 * @return void
	 */
	public function testStoredLinksAndNoLinksChangeNothing(): void {
		$stored = new ObjectUpdatingEvent($this->entity(['title' => 'Incidents', 'links' => [['label' => 'Board', 'path' => '/apps/deck/board/1', 'newTab' => false]]]));
		$none   = new ObjectUpdatingEvent($this->entity(['title' => 'Incidents']));

		$this->listener()->handle($stored);
		$this->listener()->handle($none);

		self::assertSame([], $stored->getModifiedData());
		self::assertSame([], $none->getModifiedData());
		self::assertFalse($stored->isPropagationStopped());
		self::assertFalse($none->isPropagationStopped());
	}//end testStoredLinksAndNoLinksChangeNothing()

	/**
	 * The links of a template's entries are checked and normalised too.
	 *
	 * @return void
	 */
	public function testTemplateEntriesAreCheckedAndNormalised(): void {
		$valid = new ObjectCreatingEvent($this->entity(['name' => 'Weekly', 'items' => [['title' => 'Opening'], ['title' => 'Project hours', 'links' => [['label' => 'Hours board', 'path' => 'https://cloud.example.org/apps/deck/board/12']]]]]));
		$this->listener()->handle($valid);

		self::assertSame('/apps/deck/board/12', $valid->getModifiedData()['items'][1]['links'][0]['path']);
		self::assertSame(['title' => 'Opening'], $valid->getModifiedData()['items'][0]);

		$foreign = new ObjectCreatingEvent($this->entity(['name' => 'Weekly', 'items' => [['title' => 'News', 'links' => [['path' => 'https://www.example.com/']]]]]));
		$this->listener()->handle($foreign);

		self::assertTrue($foreign->isPropagationStopped());
	}//end testTemplateEntriesAreCheckedAndNormalised()

	/**
	 * An event that is not a before-save event is left alone.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$event = new Event();

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAnotherEventIsIgnored()
}//end class
