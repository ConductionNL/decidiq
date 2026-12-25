<?php

/**
 * Tests for TranslationQueueEntryProcessor: malformed entries, unreadable
 * source minutes, and writes that fail.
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
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ITranslationAdapter;
use OCA\Decidiq\Service\TranslationQueueEntryProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Failure paths of one translation queue entry.
 */
#[CoversClass(\OCA\Decidiq\Service\TranslationQueueEntryProcessor::class)]
class TranslationQueueEntryProcessorTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The adapter.
	 *
	 * @var ITranslationAdapter&MockObject
	 */
	private ITranslationAdapter&MockObject $adapter;

	/**
	 * Build mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->adapter = $this->createMock(ITranslationAdapter::class);
		$this->adapter->method('translate')->willReturn(['success' => true, 'text' => 'Hello', 'provider' => 'p', 'message' => '']);
	}//end setUp()

	/**
	 * A fake object service.
	 *
	 * @param mixed                 $found     What find() returns, or a Throwable to throw
	 * @param array<string, mixed>  $failSaves Schema => Throwable to throw from saveObject()
	 * @param mixed                 $savedMinutes What saveObject() returns for minutes
	 *
	 * @return object
	 */
	private function objects(mixed $found, array $failSaves=[], mixed $savedMinutes=null): object {
		return new class($found, $failSaves, $savedMinutes) {
			/** @var array<int, array{0: string, 1: ?string, 2: array<string, mixed>}> */
			public array $saves = [];

			/** @var int */
			public int $finds = 0;

			/**
			 * Constructor.
			 *
			 * @param mixed                $found        Find answer
			 * @param array<string, mixed> $failSaves    Failing schemas
			 * @param mixed                $savedMinutes Minutes save answer
			 */
			public function __construct(private mixed $found, private array $failSaves, private mixed $savedMinutes) {
			}

			/**
			 * Find.
			 *
			 * @param string $id      The id
			 * @param mixed  $options The options
			 *
			 * @return mixed
			 */
			public function find(string $id, mixed $options=null): mixed {
				$this->finds++;
				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}

				return $this->found;
			}

			/**
			 * Save.
			 *
			 * @param array<string, mixed> $object  The object
			 * @param mixed                $options The options
			 *
			 * @return mixed
			 */
			public function saveObject(array $object, mixed $options=null): mixed {
				$schema = $options->target->schema;
				if (isset($this->failSaves[$schema]) === true) {
					throw $this->failSaves[$schema];
				}

				$this->saves[] = [$schema, $options->uuid, $object];
				return $schema === 'minutes' ? $this->savedMinutes : null;
			}
		};
	}//end objects()

	/**
	 * A valid queue entry.
	 *
	 * @return array<string, mixed>
	 */
	private static function entry(): array {
		return ['id' => 'q-1', 'minutesKoppeling' => 'min-1', 'sourceLocale' => 'nl', 'targetLocale' => 'en', 'attempts' => 1];
	}//end entry()

	/**
	 * A malformed entry with an id is marked failed; without an id nothing is written.
	 *
	 * @return void
	 */
	public function testMalformedEntries(): void {
		$objects   = $this->objects(found: null);
		$processor = new TranslationQueueEntryProcessor(logger: $this->logger, objectService: $objects, adapter: $this->adapter);
		$this->adapter->expects($this->never())->method('translate');

		$this->assertFalse($processor->process(entry: ['id' => 'q-1', 'minutesKoppeling' => 'min-1', 'sourceLocale' => 'nl']));
		$this->assertCount(1, $objects->saves);
		$this->assertSame(['translation-queue', 'q-1'], array_slice($objects->saves[0], 0, 2));
		$this->assertSame('failed', $objects->saves[0][2]['status']);
		$this->assertSame(1, $objects->saves[0][2]['attempts']);
		$this->assertSame('Malformed queue entry.', $objects->saves[0][2]['lastError']);

		$this->assertFalse($processor->process(entry: ['minutesKoppeling' => 'min-1', 'sourceLocale' => 'nl', 'targetLocale' => 'en']));
		$this->assertCount(1, $objects->saves);
		$this->assertSame(0, $objects->finds);
	}//end testMalformedEntries()

	/**
	 * Source minutes that cannot be read are logged and the entry fails.
	 *
	 * @return void
	 */
	public function testUnreadableSourceMinutes(): void {
		$objects   = $this->objects(found: new \RuntimeException('db down'));
		$processor = new TranslationQueueEntryProcessor(logger: $this->logger, objectService: $objects, adapter: $this->adapter);
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: MultilingualReconciliationService failed to load minutes',
			['exception' => 'db down', 'minutesId' => 'min-1']
		);

		$this->assertFalse($processor->process(entry: self::entry()));
		$this->assertSame('Source minutes not found.', $objects->saves[0][2]['lastError']);
		$this->assertSame(2, $objects->saves[0][2]['attempts']);
	}//end testUnreadableSourceMinutes()

	/**
	 * A serialisable source is read through jsonSerialize(); a failing minutes write
	 * is logged and the entry completes without a translated minutes link.
	 *
	 * @return void
	 */
	public function testFailingTranslatedMinutesWrite(): void {
		$source = new class implements \JsonSerializable {
			/**
			 * The minutes.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'min-1', 'language' => 'nl', 'content' => 'Hallo'];
			}
		};
		$objects   = $this->objects(found: $source, failSaves: ['minutes' => new \RuntimeException('read-only')]);
		$processor = new TranslationQueueEntryProcessor(logger: $this->logger, objectService: $objects, adapter: $this->adapter);
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: MultilingualReconciliationService failed to persist translated minutes',
			['exception' => 'read-only']
		);

		$this->assertTrue($processor->process(entry: self::entry()));
		$last = end($objects->saves);
		$this->assertSame('completed', $last[2]['status']);
		$this->assertSame('', $last[2]['translatedMinutesKoppeling']);
	}//end testFailingTranslatedMinutesWrite()

	/**
	 * A minutes save that returns no object leaves the link empty.
	 *
	 * @return void
	 */
	public function testMinutesSaveWithoutAnObject(): void {
		$source = new class {
			/**
			 * The minutes.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['id' => 'min-1'];
			}
		};
		$objects   = $this->objects(found: $source, savedMinutes: 'not-an-object');
		$processor = new TranslationQueueEntryProcessor(logger: $this->logger, objectService: $objects, adapter: $this->adapter);

		$this->assertTrue($processor->process(entry: self::entry()));
		$this->assertSame('', end($objects->saves)[2]['translatedMinutesKoppeling']);
		$minutes = $objects->saves[1][2];
		$this->assertSame('Translated from unknown by reconciliation engine (source minutes min-1).', $minutes['reconciliationNotes']);
	}//end testMinutesSaveWithoutAnObject()

	/**
	 * A saved minutes object's id becomes the translated minutes link.
	 *
	 * @return void
	 */
	public function testSavedMinutesIdIsLinked(): void {
		$saved = new class implements \JsonSerializable {
			/**
			 * The saved minutes.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'min-2'];
			}
		};
		$objects   = $this->objects(found: $saved, savedMinutes: $saved);
		$processor = new TranslationQueueEntryProcessor(logger: $this->logger, objectService: $objects, adapter: $this->adapter);
		$this->logger->expects($this->never())->method('warning');

		$this->assertTrue($processor->process(entry: self::entry()));
		$this->assertSame('min-2', end($objects->saves)[2]['translatedMinutesKoppeling']);
	}//end testSavedMinutesIdIsLinked()

	/**
	 * A failing queue update is logged and does not stop the run.
	 *
	 * @return void
	 */
	public function testFailingQueueUpdateIsLogged(): void {
		$objects   = $this->objects(found: null, failSaves: ['translation-queue' => new \RuntimeException('locked')]);
		$processor = new TranslationQueueEntryProcessor(logger: $this->logger, objectService: $objects, adapter: $this->adapter);
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: MultilingualReconciliationService failed to update queue entry',
			['exception' => 'locked', 'entryId' => 'q-1']
		);

		$this->assertFalse($processor->process(entry: self::entry()));
		$this->assertSame([], $objects->saves);
	}//end testFailingQueueUpdateIsLogged()
}//end class
