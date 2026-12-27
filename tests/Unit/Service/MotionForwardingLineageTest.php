<?php

/**
 * Tests for MotionForwardingLineage.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\GovernanceBodyNames;
use OCA\Decidiq\Service\MotionForwardingLineage;
use OCA\Decidiq\Service\MotionLinkResolver;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The motion page reads where a motion went and where it came from.
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
 */
#[CoversClass(MotionForwardingLineage::class)]
#[UsesClass(GovernanceBodyNames::class)]
class MotionForwardingLineageTest extends TestCase {

	/**
	 * Objects by id, as the object service returns them.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $objects = [];

	/**
	 * The governance bodies findAll returns.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $bodies = [];

	/**
	 * The meeting of each motion, and the body of each meeting.
	 *
	 * @var array<string, string>
	 */
	private array $meetings = ['source-1' => 'meet-1', 'copy-1' => 'meet-2'];

	/**
	 * Build the class under test over the doubles.
	 *
	 * @return MotionForwardingLineage
	 */
	private function lineage(): MotionForwardingLineage {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('find')->willReturnCallback(
			fn (int|string $id): ?ObjectEntity => isset($this->objects[(string)$id]) ? $this->entity($this->objects[(string)$id]) : null
		);
		$objectService->method('findAll')->willReturnCallback(
			fn (): array => array_map(fn (array $body): ObjectEntity => $this->entity($body), $this->bodies)
		);

		$links = $this->createMock(MotionLinkResolver::class);
		$links->method('resolveMeetingId')->willReturnCallback(fn (string $motionId): ?string => ($this->meetings[$motionId] ?? null));
		$participants = $this->createMock(ParticipantResolver::class);
		$participants->method('resolveGovernanceBodyId')->willReturnCallback(
			static fn (string $meetingId): ?string => ['meet-1' => 'body-1', 'meet-2' => 'body-2'][$meetingId] ?? null
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				MotionLinkResolver::class => $links,
				ParticipantResolver::class => $participants,
				default => throw new RuntimeException('not wired: '.$id),
			}
		);

		return new MotionForwardingLineage(container: $container, objectService: $objectService);

	}//end lineage()

	/**
	 * Wrap a payload in an ObjectEntity double.
	 *
	 * @param array<string, mixed> $object The payload.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $object): ObjectEntity {
		$entity = $this->getMockBuilder(ObjectEntity::class)
			->disableOriginalConstructor()
			->onlyMethods(['jsonSerialize', 'getObject'])
			->getMock();
		$entity->method('jsonSerialize')->willReturn($object);
		$entity->method('getObject')->willReturn($object);
		return $entity;

	}//end entity()

	/**
	 * Seed a forwarded pair: source-1 in body-1 forwarded to copy-1 in body-2.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objects = [
			'source-1' => [
				'id' => 'source-1',
				'decisionType' => 'motion',
				'notes' => [
					['title' => 'Bestaand', 'body' => 'vrije tekst'],
					['title' => 'Doorgestuurd naar', 'body' => json_encode(['targetBodyId' => 'body-2', 'forwardedMotionId' => 'copy-1', 'forwardedAt' => '2026-12-01T10:00:00+00:00'])],
				],
			],
			'copy-1' => [
				'id' => 'copy-1',
				'decisionType' => 'motion',
				'notes' => [
					['title' => 'Doorgestuurd van', 'body' => json_encode(['sourceMotionId' => 'source-1', 'targetBodyId' => 'body-2', 'forwardedAt' => '2026-12-01T10:00:00+00:00'])],
				],
			],
			'decision-1' => ['id' => 'decision-1', 'decisionType' => 'meeting-outcome'],
			'body-1' => ['id' => 'body-1', 'name' => 'Gemeenteraad'],
			'body-2' => ['id' => 'body-2', 'name' => 'Commissie Wonen'],
		];
		$this->bodies = [
			['id' => 'body-1', 'name' => 'Gemeenteraad'],
			['id' => 'body-3', 'name' => 'Auditcommissie'],
			['id' => 'body-2', 'name' => 'Commissie Wonen'],
			['id' => 'body-4', 'name' => 'Opgeheven commissie', 'active' => false],
			['id' => 'body-5', 'name' => ''],
		];

	}//end setUp()

	/**
	 * Scenario: Source motion shows forwarding information.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-source-motion-shows-forwarding-information
	 *
	 * @return void
	 */
	public function testSourceMotionNamesWhereItWent(): void {
		$overview = $this->lineage()->overview(motionId: 'source-1');

		self::assertSame(
			[['bodyId' => 'body-2', 'bodyName' => 'Commissie Wonen', 'motionId' => 'copy-1', 'forwardedAt' => '2026-12-01T10:00:00+00:00']],
			$overview['forwardedTo']
		);
		self::assertNull($overview['forwardedFrom']);
		self::assertSame('body-1', $overview['bodyId']);

	}//end testSourceMotionNamesWhereItWent()

	/**
	 * Scenario: Forwarded motion shows its source.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-forwarded-motion-shows-its-source
	 *
	 * @return void
	 */
	public function testForwardedMotionNamesItsSource(): void {
		$overview = $this->lineage()->overview(motionId: 'copy-1');

		self::assertSame(
			['motionId' => 'source-1', 'bodyId' => 'body-1', 'bodyName' => 'Gemeenteraad', 'forwardedAt' => '2026-12-01T10:00:00+00:00'],
			$overview['forwardedFrom']
		);
		self::assertSame([], $overview['forwardedTo']);

	}//end testForwardedMotionNamesItsSource()

	/**
	 * The targets are the active bodies other than the motion's own, by name.
	 *
	 * @return void
	 */
	public function testTargetsLeaveOutTheOwnAndInactiveBodies(): void {
		$overview = $this->lineage()->overview(motionId: 'source-1');

		self::assertSame(
			[
				['id' => 'body-3', 'name' => 'Auditcommissie'],
				['id' => 'body-5', 'name' => 'body-5'],
				['id' => 'body-2', 'name' => 'Commissie Wonen'],
			],
			$overview['targets']
		);

	}//end testTargetsLeaveOutTheOwnAndInactiveBodies()

	/**
	 * A body that cannot be read is named '' and the entry stays.
	 *
	 * @return void
	 */
	public function testUnreadableBodyHasNoName(): void {
		unset($this->objects['body-2']);

		$overview = $this->lineage()->overview(motionId: 'source-1');

		self::assertSame('', $overview['forwardedTo'][0]['bodyName']);
		self::assertSame('copy-1', $overview['forwardedTo'][0]['motionId']);

	}//end testUnreadableBodyHasNoName()

	/**
	 * A motion the caller cannot read, or a decision that is not a motion, is refused.
	 *
	 * @return void
	 */
	public function testUnknownOrNonMotionIsRefused(): void {
		foreach (['missing-1', 'decision-1'] as $id) {
			try {
				$this->lineage()->overview(motionId: $id);
				self::fail('expected a refusal for '.$id);
			} catch (RuntimeException $e) {
				self::assertSame('Motion not found.', $e->getMessage());
			}
		}

	}//end testUnknownOrNonMotionIsRefused()
}//end class
