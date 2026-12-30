<?php

/**
 * Unit tests for MeetingRuleSource: the meeting facts the voting rules read.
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

use OCA\Decidiq\Service\MeetingRuleSource;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for MeetingRuleSource.
 */
#[CoversClass(\OCA\Decidiq\Service\MeetingRuleSource::class)]
#[UsesClass(\OCA\Decidiq\Service\MeetingAttendanceReader::class)]
#[UsesClass(\OCA\Decidiq\Service\BodyQuorum::class)]
#[UsesClass(\OCA\Decidiq\Service\SubstitutionResolver::class)]
#[UsesClass(\OCA\Decidiq\Service\MeetingScopedRecords::class)]
class MeetingRuleSourceTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The participant resolver.
	 *
	 * @var ParticipantResolver&MockObject
	 */
	private ParticipantResolver&MockObject $participants;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects      = $this->createMock(ObjectServiceInterface::class);
		$this->participants = $this->createMock(ParticipantResolver::class);
	}//end setUp()

	/**
	 * The source under test.
	 *
	 * @return MeetingRuleSource
	 */
	private function source(): MeetingRuleSource {
		return new MeetingRuleSource(objectService: $this->objects, participantResolver: $this->participants);
	}//end source()

	/**
	 * An entity serialising to the given data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $data): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * Find answers by schema through the given callback.
	 *
	 * @param \Closure $bySchema (id, schema) => entity|null, may throw.
	 *
	 * @return void
	 */
	private function findBySchema(\Closure $bySchema): void {
		$this->objects->method('find')->willReturnCallback(
			static fn (string $id, $options) => $bySchema($id, (string)$options->schema)
		);
	}//end findBySchema()

	/**
	 * A meeting that does not exist has no quorum.
	 *
	 * @return void
	 */
	public function testQuorumIsNotMetForAMissingMeeting(): void {
		$this->objects->method('find')->willReturn(null);
		$this->participants->expects($this->never())->method('resolveMeetingParticipants');

		$this->assertFalse($this->source()->quorumMet('m404'));
	}//end testQuorumIsNotMetForAMissingMeeting()

	/**
	 * An unreadable or missing body is read as no body, never an error.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrMissingBodyIsNoBody(): void {
		$bodyReads = 0;
		$this->findBySchema(
			function (string $id, string $schema) use (&$bodyReads) {
				if ($schema === 'governance-body') {
					$bodyReads++;
					if ($bodyReads === 1) {
						throw new RuntimeException('store down');
					}

					return null;
				}

				return $this->entity(['id' => $id]);
			}
		);
		$this->objects->method('findAll')->willReturn([]);
		$this->participants->method('resolveGovernanceBodyId')->with('m1')->willReturn('body-1');
		$this->participants->method('resolveMeetingParticipants')->willReturn([]);

		// Without a body there is no quorum rule, so the quorum is met.
		$this->assertTrue($this->source()->quorumMet('m1'));
		$this->assertTrue($this->source()->quorumMet('m1'));
		$this->assertSame(2, $bodyReads);
	}//end testAnUnreadableOrMissingBodyIsNoBody()

	/**
	 * A blank meeting has no body; a failing resolver is no body either.
	 *
	 * @return void
	 */
	public function testBodyIdOf(): void {
		$this->participants->expects($this->exactly(2))
			->method('resolveGovernanceBodyId')
			->willReturnOnConsecutiveCalls('body-1', $this->throwException(new RuntimeException('x')));

		$this->assertNull($this->source()->bodyIdOf(''));
		$this->assertSame('body-1', $this->source()->bodyIdOf('m1'));
		$this->assertNull($this->source()->bodyIdOf('m1'));
	}//end testBodyIdOf()

	/**
	 * A round's electorate is its presets, else the body's current members;
	 * an unreadable body counts nobody (REQ-MSM-003).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/motion-status-management/spec.md#requirement-req-msm-003-majority-rule-is-configurable-per-governancebody
	 */
	public function testEligibleVoters(): void {
		$this->participants->expects($this->exactly(2))
			->method('resolveMeetingParticipants')
			->willReturnOnConsecutiveCalls(
				[['id' => 'p1'], ['id' => 'p2', 'leftAt' => null], ['id' => 'p3', 'leftAt' => '2026-01-01T00:00:00+00:00'], 'not-a-row'],
				$this->throwException(new RuntimeException('x'))
			);

		$absolute = ['rules' => ['voteThreshold' => 'absolute-majority'], 'presets' => ['eligible' => [], 'excluded' => []]];

		$this->assertSame(0, $this->source()->eligibleVoters('m1', ['rules' => ['voteThreshold' => 'simple-majority'], 'presets' => ['eligible' => ['a']]]));
		$this->assertSame(3, $this->source()->eligibleVoters('m1', ['presets' => ['eligible' => ['a', 'b', 'c']]] + $absolute));
		$this->assertSame(2, $this->source()->eligibleVoters('m1', $absolute));
		$this->assertSame(0, $this->source()->eligibleVoters('m1', $absolute));
	}//end testEligibleVoters()

	/**
	 * A round without presets counts the body's current members without the ones
	 * recused on its matter: Anna is recused on M-12, so two of three remain (REQ-COIR-002).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
	 */
	public function testARoundWithoutPresetsLeavesOutARecusedMember(): void {
		$this->participants->method('resolveMeetingParticipants')->willReturn(
			[['id' => 'P-anna'], ['id' => 'P-bert'], ['@self' => ['id' => 'P-cora']], ['id' => 'P-gone', 'leftAt' => '2026-01-01T00:00:00+00:00']]
		);
		$asked = [];
		$recusedAmong = static function (array $ids) use (&$asked): array {
			$asked = $ids;
			// P-gone left the body and is not counted, so naming it changes nothing.
			return ['P-anna', 'P-anna', 'P-gone'];
		};

		$absolute = ['rules' => ['voteThreshold' => 'absolute-majority'], 'presets' => ['eligible' => [], 'excluded' => []]];

		$this->assertSame(2, $this->source()->eligibleVoters('m1', $absolute, $recusedAmong));
		$this->assertSame(['P-anna', 'P-bert', 'P-cora'], $asked);
		$this->assertSame(3, $this->source()->eligibleVoters('m1', $absolute, static fn (array $ids): array => []));
	}//end testARoundWithoutPresetsLeavesOutARecusedMember()

	/**
	 * Presets, another threshold or no members: the recusal lookup is not asked,
	 * and a lookup that cannot read the declarations stops the count.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
	 */
	public function testTheRecusalLookupIsAskedOnlyForTheMemberFallback(): void {
		$this->participants->method('resolveMeetingParticipants')
			->willReturnOnConsecutiveCalls([], [['id' => 'P-anna']]);
		$never = function (array $ids): array {
			$this->fail('The recusal lookup should not be asked.');
		};

		$absolute = ['rules' => ['voteThreshold' => 'absolute-majority'], 'presets' => ['eligible' => [], 'excluded' => []]];

		$this->assertSame(0, $this->source()->eligibleVoters('m1', ['rules' => ['voteThreshold' => 'simple-majority']], $never));
		$this->assertSame(1, $this->source()->eligibleVoters('m1', ['presets' => ['eligible' => ['P-bert']]] + $absolute, $never));
		$this->assertSame(0, $this->source()->eligibleVoters('m1', $absolute, $never));

		$this->expectException(RuntimeException::class);
		$this->source()->eligibleVoters('m1', $absolute, static fn (array $ids): array => throw new RuntimeException('unavailable'));
	}//end testTheRecusalLookupIsAskedOnlyForTheMemberFallback()

	/**
	 * A meeting type stored as an object reference is followed to its threshold.
	 *
	 * @return void
	 */
	public function testMeetingTypeThresholdFollowsAnObjectReference(): void {
		$this->findBySchema(
			fn (string $id, string $schema) => match ($schema) {
				'meeting' => $this->entity(['type' => ['id' => 'type-1']]),
				'meeting-type' => ($id === 'type-1') ? $this->entity(['defaultVoteThreshold' => 'two-thirds']) : null,
			}
		);

		$this->assertSame('two-thirds', $this->source()->meetingTypeThreshold('m1'));
	}//end testMeetingTypeThresholdFollowsAnObjectReference()

	/**
	 * A failing read or a type without a threshold has none.
	 *
	 * @return void
	 */
	public function testMeetingTypeThresholdAbsent(): void {
		$calls = 0;
		$this->findBySchema(
			function (string $id, string $schema) use (&$calls) {
				$calls++;
				if ($calls === 1) {
					throw new RuntimeException('store down');
				}

				return match ($schema) {
					'meeting' => $this->entity(['type' => 'type-1']),
					'meeting-type' => $this->entity(['defaultVoteThreshold' => '']),
				};
			}
		);

		$this->assertNull($this->source()->meetingTypeThreshold('m1'));
		$this->assertNull($this->source()->meetingTypeThreshold('m1'));
		$this->assertSame(3, $calls);
	}//end testMeetingTypeThresholdAbsent()

}//end class
