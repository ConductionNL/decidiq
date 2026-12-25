<?php

/**
 * Tests for VotingRoundSubjectResolver.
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
 * @spec openspec/specs/motion-amendment/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\VotingRoundSubjectResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The meeting of a round's motion is read from the motion's `meeting` property, as a
 * string or an expanded object, or else from its meeting relation.
 */
#[CoversClass(VotingRoundSubjectResolver::class)]
class VotingRoundSubjectResolverTest extends TestCase {

	/**
	 * An object service whose single motion has the given data.
	 *
	 * @param array<string,mixed> $motion The motion data besides its type.
	 *
	 * @return object
	 */
	private function serviceWith(array $motion): object {
		$entity = new class ($motion + ['decisionType' => 'motion']) {
			/**
			 * @param array<string,mixed> $data The motion data.
			 */
			public function __construct(private readonly array $data) {
			}

			/**
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};

		return new class ($entity) {
			/**
			 * @param object $entity The entity every find returns.
			 */
			public function __construct(private readonly object $entity) {
			}

			/**
			 * @param mixed $id      Ignored.
			 * @param mixed $options Ignored.
			 *
			 * @return object
			 */
			public function find(mixed $id, mixed $options): object {
				return $this->entity;
			}
		};
	}

	/**
	 * The meeting id of a round on motion m1 whose motion data is given.
	 *
	 * @param array<string,mixed> $motion The motion data.
	 *
	 * @return string|null
	 */
	private function meetingOf(array $motion): ?string {
		return (new VotingRoundSubjectResolver())->meetingIdOfRound(
			objectService: $this->serviceWith(motion: $motion),
			round: ['relations' => [['schema' => 'motion', 'id' => 'm1']]]
		);
	}

	/**
	 * A string meeting is the id.
	 *
	 * @return void
	 */
	public function testAStringMeetingIsTheId(): void {
		$this->assertSame(expected: 'mt-1', actual: $this->meetingOf(motion: ['meeting' => 'mt-1']));
	}

	/**
	 * An expanded meeting object gives its id, or its uuid when it has no id.
	 *
	 * @return void
	 */
	public function testAnExpandedMeetingGivesItsIdOrUuid(): void {
		$this->assertSame(expected: 'mt-2', actual: $this->meetingOf(motion: ['meeting' => ['id' => 'mt-2', 'uuid' => 'u-2']]));
		$this->assertSame(expected: 'u-3', actual: $this->meetingOf(motion: ['meeting' => ['uuid' => 'u-3']]));
	}

	/**
	 * An expanded meeting without an id falls through to the meeting relation.
	 *
	 * @return void
	 */
	public function testAMeetingWithoutAnIdFallsBackToTheRelation(): void {
		$motion = [
			'meeting'   => ['title' => 'No id'],
			'relations' => [['schema' => 'meeting', 'id' => 'mt-4']],
		];
		$this->assertSame(expected: 'mt-4', actual: $this->meetingOf(motion: $motion));
	}

	/**
	 * A motion that names no meeting at all resolves to none.
	 *
	 * @return void
	 */
	public function testAMotionWithoutAMeetingResolvesToNone(): void {
		$this->assertNull(actual: $this->meetingOf(motion: ['meeting' => '']));
	}
}
