<?php

/**
 * Tests for MinutesContextResolver.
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

use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Service\MinutesContextResolver;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Minutes, their meeting and its reference shapes.
 */
#[CoversClass(\OCA\Decidiq\Service\MinutesContextResolver::class)]
#[UsesClass(\OCA\Decidiq\Exception\MissingObjectException::class)]
class MinutesContextResolverTest extends TestCase {

	/**
	 * A resolver over an object service that finds only "min-1".
	 *
	 * @return MinutesContextResolver
	 */
	private function resolver(): MinutesContextResolver {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id): ?ObjectEntityInterface {
				if ($id !== 'min-1') {
					return null;
				}

				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn(['id' => 'min-1']);
				return $entity;
			}
		);

		return new MinutesContextResolver(objectService: $objects);
	}//end resolver()

	/**
	 * Unknown minutes and meetings are missing objects; known minutes are returned.
	 *
	 * @return void
	 */
	public function testRequireMinutesAndMeeting(): void {
		$resolver = $this->resolver();
		$this->assertSame(['id' => 'min-1'], $resolver->requireMinutes(minutesId: 'min-1'));

		try {
			$resolver->requireMinutes(minutesId: 'min-x');
			$this->fail('Expected a missing object.');
		} catch (MissingObjectException $e) {
			$this->assertSame('Minutes not found.', $e->getMessage());
		}

		$this->expectException(MissingObjectException::class);
		$this->expectExceptionMessage('Meeting not found.');
		$resolver->requireMeeting(meetingId: 'meet-x');
	}//end testRequireMinutesAndMeeting()

	/**
	 * The meeting reference is read from a property (string, id or uuid) or from the relations.
	 *
	 * @return void
	 */
	public function testLinkedMeetingIdShapes(): void {
		$resolver = $this->resolver();

		$this->assertSame('m-1', $resolver->linkedMeetingId(minutes: ['meeting' => 'm-1']));
		$this->assertSame('m-2', $resolver->linkedMeetingId(minutes: ['meeting' => ['id' => 'm-2']]));
		$this->assertSame('m-3', $resolver->linkedMeetingId(minutes: ['meeting' => ['uuid' => 'm-3']]));
		$this->assertSame('m-4', $resolver->linkedMeetingId(minutes: ['meeting' => [], 'relations' => ['meeting' => ['m-4']]]));
		$this->assertSame('m-5', $resolver->linkedMeetingId(minutes: ['relations' => ['meeting' => [''], 'Meeting' => 'm-5']]));
		$this->assertNull($resolver->linkedMeetingId(minutes: ['relations' => ['meeting' => [null]]]));
	}//end testLinkedMeetingIdShapes()
}//end class
