<?php

/**
 * Unit tests for ParticipantResolver::isParticipant() and relation edge shapes.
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

use OCA\Decidiq\Service\ParticipantResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A meeting's participants decide who participates; account first, owner only without one.
 */
#[CoversClass(\OCA\Decidiq\Service\ParticipantResolver::class)]
#[UsesClass(\OCA\Decidiq\Service\BodyRosterReader::class)]
#[UsesClass(\OCA\Decidiq\Service\MembershipRole::class)]
class ParticipantResolverCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Resolver under test.
	 *
	 * @var ParticipantResolver
	 */
	private ParticipantResolver $resolver;

	/**
	 * Build the resolver.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		$this->resolver = new ParticipantResolver(logger: $this->createMock(LoggerInterface::class), objectService: $this->objects);
	}//end setUp()

	/**
	 * An entity double serializing to the data.
	 *
	 * @param array<string,mixed> $data The data.
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $data): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * A meeting that find() answers with null has no body.
	 *
	 * @return void
	 */
	public function testMissingMeetingHasNoBody(): void {
		$this->objects->method('find')->willReturn(null);

		$this->assertNull($this->resolver->resolveGovernanceBodyId('m-1'));
	}//end testMissingMeetingHasNoBody()

	/**
	 * Structured relations to other schemas are passed over until the body relation.
	 *
	 * @return void
	 */
	public function testStructuredRelationsSkipOtherSchemas(): void {
		$this->objects->method('find')->willReturn(
			$this->entity(['relations' => [['schema' => 'meeting-type', 'id' => 't-1'], ['schema' => 'governance-body', 'id' => 'body-1']]])
		);

		$this->assertSame('body-1', $this->resolver->resolveGovernanceBodyId('m-1'));
	}//end testStructuredRelationsSkipOtherSchemas()

	/**
	 * Participation is by account; the owner counts only for a participant without an account.
	 *
	 * @return void
	 */
	public function testIsParticipant(): void {
		$this->objects->method('find')->willReturn($this->entity(['@self' => ['relations' => ['governanceBody' => 'body-1']]]));
		$this->objects->method('findAll')->willReturn(
			[
				$this->entity(['nextcloudUserId' => 'ann', 'owner' => 'admin', 'relations' => [['schema' => 'governance-body', 'id' => 'body-1']]]),
				$this->entity(['owner' => 'bob', '@self' => ['relations' => ['governanceBody' => 'body-1']]]),
				$this->entity(['nextcloudUserId' => 'carol', 'relations' => 'not a list']),
				$this->entity(['nextcloudUserId' => 'dave', 'relations' => [['schema' => 'governance-body', 'id' => 'body-2']]]),
			]
		);

		$this->assertTrue($this->resolver->isParticipant('m-1', 'ann'));
		$this->assertTrue($this->resolver->isParticipant('m-1', 'bob'));
		$this->assertFalse($this->resolver->isParticipant('m-1', 'admin'), 'An owner does not participate for an account holder');
		$this->assertFalse($this->resolver->isParticipant('m-1', 'carol'), 'A participant without relations belongs to no body');
		$this->assertFalse($this->resolver->isParticipant('m-1', 'dave'), 'Another body\'s participant');
	}//end testIsParticipant()

}//end class
