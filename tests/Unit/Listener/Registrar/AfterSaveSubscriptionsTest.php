<?php

/**
 * Unit tests for AfterSaveSubscriptions: every schema-scoped object listener
 * names a real listener, an OpenRegister object event, and only schemas the
 * register declares (a typo would silently never fire).
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener\Registrar;

use OCA\Decidiq\Listener\Registrar\AfterSaveSubscriptions;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use PHPUnit\Framework\TestCase;

final class AfterSaveSubscriptionsTest extends TestCase {

	/**
	 * Every entry has the three keys, an object event and an existing listener.
	 *
	 * @return void
	 */
	public function testEveryEntryNamesAnObjectEventAndAListener(): void {
		$events = [ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class];
		foreach ($this->entries() as $label => $entry) {
			$this->assertSame(['event', 'listener', 'schemas'], array_keys($entry), $label);
			$this->assertContains($entry['event'], $events, $label);
			$this->assertTrue(class_exists($entry['listener']), $label . ' names a listener class that does not exist');
			$this->assertNotSame([], $entry['schemas'], $label . ' must be scoped to at least one schema');
		}
	}//end testEveryEntryNamesAnObjectEventAndAListener()

	/**
	 * Every schema slug an entry is scoped to is declared by the merged register.
	 *
	 * @return void
	 */
	public function testEverySchemaIsDeclaredByTheRegister(): void {
		$declared = $this->declaredSlugs();
		$this->assertNotEmpty($declared);
		foreach ($this->entries() as $label => $entry) {
			foreach ($entry['schemas'] as $schema) {
				$this->assertIsString($schema, $label);
				$this->assertArrayHasKey($schema, $declared, $label . ' is scoped to "' . $schema . '", which the register does not declare');
			}
		}
	}//end testEverySchemaIsDeclaredByTheRegister()

	/**
	 * No listener is subscribed twice to the same event, which would run it twice per save.
	 *
	 * @return void
	 */
	public function testNoListenerIsSubscribedTwiceToOneEvent(): void {
		$seen = [];
		foreach ($this->entries() as $label => $entry) {
			$key = $entry['event'] . ' ' . $entry['listener'];
			$this->assertArrayNotHasKey($key, $seen, $label . ' repeats ' . ($seen[$key] ?? ''));
			$seen[$key] = $label;
		}

		$this->assertNotEmpty(AfterSaveSubscriptions::BEFORE_FEED);
		$this->assertNotEmpty(AfterSaveSubscriptions::AFTER_FEED);
	}//end testNoListenerIsSubscribedTwiceToOneEvent()

	/**
	 * Both tables, labelled by table and position.
	 *
	 * @return array<string, array{event: string, listener: string, schemas: list<string>}>
	 */
	private function entries(): array {
		$entries = [];
		foreach (['BEFORE_FEED' => AfterSaveSubscriptions::BEFORE_FEED, 'AFTER_FEED' => AfterSaveSubscriptions::AFTER_FEED] as $table => $rows) {
			foreach ($rows as $i => $row) {
				$entries[$table . '#' . $i] = $row;
			}
		}

		return $entries;
	}//end entries()

	/**
	 * The schema slugs the base register and its fragments declare.
	 *
	 * @return array<string, true>
	 */
	private function declaredSlugs(): array {
		$settings = __DIR__ . '/../../../../lib/Settings';
		$declared = [];
		foreach (array_merge([$settings . '/decidesk_register.json'], (glob($settings . '/register.d/*.json') ?: [])) as $file) {
			$data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			foreach (($data['components']['schemas'] ?? []) as $name => $schema) {
				if (is_array($schema) === true) {
					$declared[($schema['slug'] ?? strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', (string) $name)))] = true;
				}
			}
		}

		return $declared;
	}//end declaredSlugs()
}//end class
