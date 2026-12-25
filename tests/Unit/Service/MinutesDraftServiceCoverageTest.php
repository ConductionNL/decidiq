<?php

/**
 * Unit tests for MinutesDraftService's degraded paths: a provider check that
 * throws, a provider answer without text, OpenRegister entities in place of
 * arrays, a meeting relation stored as an object, and reads and saves that fail.
 *
 * @spec openspec/specs/meeting-transcription/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Service\MinutesDraftComposer;
use OCA\Decidiq\Service\MinutesDraftService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Decidiq\Support\RegisterOptions;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Decidiq\Service\MinutesDraftService::class)]
#[UsesClass(\OCA\Decidiq\Service\MinutesDraftComposer::class)]
#[UsesClass(\OCA\Decidiq\Service\DraftProvenance::class)]
#[UsesClass(\OCA\Decidiq\Service\MinutesDraftRun::class)]
#[UsesClass(\OCA\Decidiq\Service\MinutesOutcomes::class)]
#[UsesClass(\OCA\Decidiq\AppInfo\OpenRegisterAutoloader::class)]
#[UsesClass(RegisterOptions::class)]
class MinutesDraftServiceCoverageTest extends TestCase {

	/**
	 * The warnings the service logged, by message.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	/**
	 * The findAll configs the store received.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $reads = [];

	/**
	 * A service over the given manager and store.
	 *
	 * @param IManager    $manager The TaskProcessing manager.
	 * @param object|null $store   The OpenRegister object service, or null when absent.
	 *
	 * @return MinutesDraftService The service.
	 */
	private function service(IManager $manager, ?object $store = null): MinutesDraftService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				IManager::class => $manager,
				MinutesDraftComposer::class => new MinutesDraftComposer(),
				'OCA\OpenRegister\Service\ObjectService' => $store ?? throw new RuntimeException('no object service'),
				default => throw new RuntimeException('unexpected service ' . $id),
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message): void {
			$this->warnings[] = $message;
		});

		return new MinutesDraftService(container: $container, logger: $logger);
	}//end service()

	/**
	 * A manager with providers whose prompt answers are $output.
	 *
	 * @param array<string, mixed>|null $output The task output.
	 *
	 * @return IManager The manager.
	 */
	private function manager(?array $output = ['output' => 'Samenvatting']): IManager {
		$manager = $this->createMock(IManager::class);
		$manager->method('hasProviders')->willReturn(true);
		$manager->method('getPreferredProvider')->willThrowException(new RuntimeException('no preference'));
		$manager->method('runTask')->willReturnCallback(static function (Task $task) use ($output): Task {
			$task->setOutput($output);
			return $task;
		});

		return $manager;
	}//end manager()

	/**
	 * A store holding one transcript, related objects per schema, and a save that may fail.
	 *
	 * @param array<string, mixed>|null $transcript The transcript, or null to make find() throw.
	 * @param array<string, list<mixed>> $related   The related entities by schema.
	 * @param bool                       $saveFails Whether saveObject throws.
	 *
	 * @return object The store.
	 */
	private function store(?array $transcript, array $related = [], bool $saveFails = false): object {
		$reads = function (array $config): void {
			$this->reads[] = $config;
		};

		return new class($transcript, $related, $saveFails, $reads) {
			public array $saved = [];

			public function __construct(private ?array $transcript, private array $related, private bool $saveFails, private \Closure $reads) {
			}

			public function find(int|string $id, ?ObjectFindOptions $options = null): ?object {
				if ($this->transcript === null) {
					throw new RuntimeException('find failed');
				}

				return new class($this->transcript) {
					public function __construct(private array $data) {
					}

					public function jsonSerialize(): array {
						return $this->data;
					}
				};
			}

			public function findAll(array $config = []): array {
				($this->reads)($config);
				return ($this->related[$config['schema']] ?? []);
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				if ($this->saveFails === true) {
					throw new RuntimeException('save failed');
				}

				$this->saved[] = [$object, $options->uuid];
				return $object;
			}
		};
	}//end store()

	public function testAProviderCheckThatThrowsReadsAsNoProvider(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('hasProviders')->willThrowException(new RuntimeException('broken'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'Decidiq MinutesDraftService: hasProviders() failed',
			['error' => 'broken']
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($manager);

		$this->assertFalse((new MinutesDraftService($container, $logger))->isProviderAvailable());
	}//end testAProviderCheckThatThrowsReadsAsNoProvider()

	public function testAssemblePromptIsTheComposersPrompt(): void {
		$service = $this->service($this->manager());
		$args    = ['Begroting', [['speakerLabel' => 'Lid', 'text' => 'Over de begroting.']], [], []];

		$this->assertSame((new MinutesDraftComposer())->assemblePrompt(...$args), $service->assemblePrompt(...$args));
		$this->assertStringContainsString('Begroting', $service->assemblePrompt(...$args));
	}//end testAssemblePromptIsTheComposersPrompt()

	public function testEntitiesAndAMeetingObjectAreReadAndAnEmptyAnswerGivesAnEmptySummary(): void {
		$withObject = new class {
			public function getObject(): array {
				return ['id' => 'ai-1', 'title' => 'Opening'];
			}
		};
		$serialisable = new class {
			public function jsonSerialize(): array {
				return ['id' => 'd-1', 'title' => 'Begroting 2027', 'agendaItem' => 'ai-1'];
			}
		};
		$store = $this->store(
			transcript: ['id' => 't-1', 'meeting' => ['id' => 'm-7'], 'segments' => [['text' => 'Welkom.', 'agendaItem' => 'ai-1']]],
			related: ['agenda-item' => [$withObject, 'junk'], 'decision' => [$serialisable]]
		);

		$draft = $this->service($this->manager(output: null), $store)->generate('t-1');

		$this->assertSame(['m-7', 'm-7', 'm-7'], array_map(static fn (array $c): string => $c['filters']['_relations.meeting'], $this->reads));
		$this->assertCount(1, $draft['sections']);
		$this->assertSame('ai-1', $draft['sections'][0]['agendaItem']);
		$this->assertSame('Opening', $draft['sections'][0]['title']);
		$this->assertSame('', $draft['sections'][0]['summary']);
		$this->assertSame('', $draft['provenance']['providerId']);
		$this->assertSame('t-1', $store->saved[0][1]);
		$this->assertSame($draft['provenance'], $store->saved[0][0]['draftGeneration']);
	}//end testEntitiesAndAMeetingObjectAreReadAndAnEmptyAnswerGivesAnEmptySummary()

	public function testAMeetingListRelationUsesItsFirstEntry(): void {
		$store = $this->store(transcript: ['@self' => ['id' => 't-2'], 'relations' => ['meeting' => ['m-3', 'm-4']], 'segments' => []]);

		$this->service($this->manager(), $store)->generate('t-2');

		$this->assertSame('m-3', $this->reads[0]['filters']['_relations.meeting']);
		$this->assertSame('t-2', $store->saved[0][1]);
	}//end testAMeetingListRelationUsesItsFirstEntry()

	public function testATranscriptThatCannotBeReadIsMissing(): void {
		$this->expectException(MissingObjectException::class);
		$this->service($this->manager(), $this->store(transcript: null))->generate('t-1');
	}//end testATranscriptThatCannotBeReadIsMissing()

	public function testAProvenanceSaveThatFailsIsLoggedAndTheDraftStillReturned(): void {
		$store = $this->store(transcript: ['id' => 't-1', 'segments' => [['text' => 'Alles.']]], saveFails: true);

		$draft = $this->service($this->manager(), $store)->generate('t-1');

		$this->assertSame('Samenvatting', $draft['sections'][0]['summary']);
		$this->assertSame(['Decidiq MinutesDraftService: provenance save failed'], $this->warnings);
		$this->assertSame([], $this->reads);
	}//end testAProvenanceSaveThatFailsIsLoggedAndTheDraftStillReturned()
}//end class
