<?php

/**
 * Unit tests for DecisionPublicationService failure paths: unknown decision,
 * unreadable type, unreadable confidentiality and a failed write.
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
 * @spec openspec/specs/public-publication/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ActivityPublisherService;
use OCA\Decidiq\Service\ConfidentialityRestrictions;
use OCA\Decidiq\Service\DecisionPublicationService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for DecisionPublicationService.
 *
 *
 * @spec openspec/specs/public-publication/spec.md
 */
#[CoversClass(\OCA\Decidiq\Service\DecisionPublicationService::class)]
class DecisionPublicationServiceCoverageTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A scriptable ObjectService fake recording schema switches and writes.
	 *
	 * @param \Closure $find The find(id, schema) behaviour.
	 * @param \Closure $save The saveObject(object) behaviour.
	 *
	 * @return object
	 */
	private function objectService(\Closure $find, \Closure $save): object {
		return new class($find, $save) {
			/** @var list<string> */
			public array $schemas = [];
			/** @var list<array<string, mixed>> */
			public array $saved = [];
			private string $schema = '';

			public function __construct(private \Closure $find, private \Closure $save) {
			}

			public function setRegister(string $register): void {
			}

			public function setSchema(string $schema): void {
				$this->schema    = $schema;
				$this->schemas[] = $schema;
			}

			public function find(string $id): mixed {
				return ($this->find)($id, $this->schema);
			}

			public function saveObject(array $object, mixed $options): mixed {
				$this->saved[] = $object;
				return ($this->save)($object);
			}
		};
	}//end objectService()

	/**
	 * An entity whose getObject() answers the given data.
	 *
	 * @param array<string, mixed> $data The object.
	 *
	 * @return object
	 */
	private function entity(array $data): object {
		return new class($data) {
			public function __construct(private array $data) {
			}

			public function getObject(): array {
				return $this->data;
			}
		};
	}//end entity()

	/**
	 * A service over the given object service and confidentiality reader.
	 *
	 * @param object      $objectService   The OpenRegister object service.
	 * @param object|null $confidentiality What the container answers for the restrictions reader.
	 * @param bool        $inject          Whether to inject an unrestricting reader.
	 *
	 * @return DecisionPublicationService
	 */
	private function service(object $objectService, ?object $confidentiality=null, bool $inject=true): DecisionPublicationService {
		$reader = null;
		if ($inject === true) {
			$reader = $this->createMock(ConfidentialityRestrictions::class);
			$reader->method('isDecisionRestricted')->willReturn(false);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objectService, $confidentiality) {
				if ($id === 'OCA\OpenRegister\Service\ObjectService') {
					return $objectService;
				}

				if ($id === ConfidentialityRestrictions::class) {
					return $confidentiality;
				}

				throw new RuntimeException('no ' . $id);
			}
		);

		return new DecisionPublicationService(container: $container, logger: $this->logger, confidentiality: $reader);
	}//end service()

	/**
	 * An adopted, unpublished decision.
	 *
	 * @return array<string, mixed>
	 */
	private function decision(): array {
		return ['id' => 'd1', 'title' => 'Besluit', 'outcome' => 'adopted', 'isPublished' => 'internal', 'type' => 'type-1'];
	}//end decision()

	/**
	 * OpenRegister's DoesNotExistException for the decision answers 404.
	 *
	 * @return void
	 */
	public function testUnknownDecisionIsNotFound(): void {
		$store = $this->objectService(
			static fn () => throw new DoesNotExistException('gone'),
			static fn () => null
		);

		$result = $this->service($store)->publish(decisionId: 'd404', actorUid: 'alice');

		$this->assertSame(Http::STATUS_NOT_FOUND, $result['status']);
		$this->assertSame('Decision "d404" not found.', $result['data']['message']);
		$this->assertSame([], $store->saved);
	}//end testUnknownDecisionIsNotFound()

	/**
	 * Publishing an adopted, unpublished decision stamps it public with the time and records who did it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions/spec.md
	 */
	public function testAnAdoptedDecisionIsStampedPublicWithItsTime(): void {
		$decision = $this->decision();
		$store    = $this->objectService(
			function (string $id, string $schema) use ($decision) {
				if ($schema === 'decision-template') {
					return null;
				}

				return $this->entity($decision);
			},
			fn (array $object) => $this->entity($object)
		);
		$this->logger->expects($this->once())
			->method('info')
			->with('Decidiq: Decision published', ['id' => 'd1', 'publishedBy' => 'alice']);

		$before = new \DateTimeImmutable('-1 minute');
		$result = $this->service($store)->publish(decisionId: 'd1', actorUid: 'alice');

		$this->assertSame(Http::STATUS_OK, $result['status']);
		$this->assertCount(1, $store->saved);
		$this->assertSame('public', $store->saved[0]['isPublished']);
		$this->assertGreaterThanOrEqual($before, new \DateTimeImmutable($store->saved[0]['publishedAt']));
		$this->assertSame('public', $result['data']['isPublished']);
		$this->assertSame($store->saved[0]['publishedAt'], $result['data']['publishedAt']);
	}//end testAnAdoptedDecisionIsStampedPublicWithItsTime()

	/**
	 * An unreadable type is logged, the schema is restored, and publication goes ahead without a clause.
	 *
	 * @return void
	 */
	public function testUnreadableTypeIsLoggedAndSchemaRestored(): void {
		$decision = $this->decision();
		$store    = $this->objectService(
			function (string $id, string $schema) use ($decision) {
				if ($schema === 'decision-template') {
					throw new RuntimeException('type store down');
				}

				return $this->entity($decision);
			},
			fn (array $object) => $this->entity($object + ['version' => 2])
		);
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'Decidiq: could not read a decision type for the remedy clause',
				['type' => 'type-1', 'reason' => 'type store down']
			);

		$result = $this->service($store)->publish(decisionId: 'd1', actorUid: 'alice');

		$this->assertSame(Http::STATUS_OK, $result['status']);
		$this->assertSame(['decision', 'decision-template', 'decision'], $store->schemas);
		$this->assertSame('public', $store->saved[0]['isPublished']);
		$this->assertArrayNotHasKey('legalRemedyClause', $store->saved[0]);
		$this->assertSame(2, $result['data']['version']);
	}//end testUnreadableTypeIsLoggedAndSchemaRestored()

	/**
	 * A type that does not exist leaves the decision unstamped.
	 *
	 * @return void
	 */
	public function testMissingTypePublishesWithoutClause(): void {
		$decision = $this->decision();
		$store    = $this->objectService(
			fn (string $id, string $schema) => ($schema === 'decision-template') ? null : $this->entity($decision),
			fn (array $object) => $this->entity($object)
		);

		$result = $this->service($store)->publish(decisionId: 'd1', actorUid: 'alice');

		$this->assertSame(Http::STATUS_OK, $result['status']);
		$this->assertArrayNotHasKey('legalRemedyClause', $result['data']);
		$this->assertSame('decision', end($store->schemas));
	}//end testMissingTypePublishesWithoutClause()

	/**
	 * A published decision is logged with its publisher and announced under its own title.
	 *
	 * @return void
	 */
	public function testPublicationIsLoggedWithItsActorAndAnnouncedByTitle(): void {
		$decision = $this->decision();
		$store    = $this->objectService(
			fn (string $id, string $schema) => ($schema === 'decision-template') ? null : $this->entity($decision),
			fn (array $object) => $this->entity($object)
		);
		$announced = new class() {
			/** @var list<array<string, mixed>> */
			public array $activities = [];

			public function publishGovernanceEvent(array $activity): void {
				$this->activities[] = $activity;
			}
		};
		$reader    = $this->createMock(ConfidentialityRestrictions::class);
		$reader->method('isDecisionRestricted')->willReturn(false);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($store, $announced) {
				if ($id === 'OCA\OpenRegister\Service\ObjectService') {
					return $store;
				}

				if ($id === ActivityPublisherService::class) {
					return $announced;
				}

				throw new RuntimeException('no ' . $id);
			}
		);
		$this->logger->expects($this->once())
			->method('info')
			->with('Decidiq: Decision published', ['id' => 'd1', 'publishedBy' => 'alice']);

		$service = new DecisionPublicationService(container: $container, logger: $this->logger, confidentiality: $reader);
		$result  = $service->publish(decisionId: 'd1', actorUid: 'alice');

		$this->assertSame(Http::STATUS_OK, $result['status']);
		$this->assertCount(1, $announced->activities);
		$this->assertSame('Besluit', $announced->activities[0]['title']);
		$this->assertSame('d1', $announced->activities[0]['objectUuid']);
	}//end testPublicationIsLoggedWithItsActorAndAnnouncedByTitle()

	/**
	 * A container that answers no restrictions reader refuses with 503 and writes nothing.
	 *
	 * @return void
	 */
	public function testUnusableConfidentialityReaderRefuses(): void {
		$decision = $this->decision();
		$store    = $this->objectService(fn () => $this->entity($decision), static fn () => null);

		$result = $this->service($store, new \stdClass(), false)->publish(decisionId: 'd1', actorUid: 'alice');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $result['status']);
		$this->assertSame(
			'The decision was not published: its confidentiality could not be checked. Try again in a moment.',
			$result['data']['message']
		);
		$this->assertSame([], $store->saved);
	}//end testUnusableConfidentialityReaderRefuses()

	/**
	 * A failed write is logged and answers 503.
	 *
	 * @return void
	 */
	public function testFailedWriteIsLoggedAndRefused(): void {
		$decision = $this->decision();
		unset($decision['type']);
		$store = $this->objectService(
			fn () => $this->entity($decision),
			static fn () => throw new RuntimeException('disk full')
		);
		$this->logger->expects($this->once())
			->method('error')
			->with('Decidiq: Failed to publish Decision', ['id' => 'd1', 'exception' => 'disk full']);

		$result = $this->service($store)->publish(decisionId: 'd1', actorUid: 'alice');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $result['status']);
		$this->assertSame('The decision could not be published. Try again.', $result['data']['message']);
	}//end testFailedWriteIsLoggedAndRefused()

}//end class
