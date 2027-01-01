<?php

/**
 * The id a signed-in user votes under: their row in the round's meeting first.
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

use OCA\Decidiq\Service\ParticipantUuidLookup;
use OCA\Decidiq\Service\VoteCastingService;
use OCA\Decidiq\Service\VotingRoundCloser;
use OCA\Decidiq\Service\VotingRoundOpener;
use OCA\Decidiq\Service\VotingRoundProjection;
use OCA\Decidiq\Service\VotingRoundResults;
use OCA\Decidiq\Service\VotingService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A member of a memberships-only body is found in the round's meeting.
 */
#[CoversClass(VotingService::class)]
class VotingServiceCasterTest extends TestCase {

	/**
	 * A voting service whose meeting lookup and participant lookup give the ids.
	 *
	 * @param string|null $inMeeting   What the round's meeting gives.
	 * @param string|null $participant What the participant lookup gives.
	 *
	 * @return VotingService
	 */
	private function service(?string $inMeeting, ?string $participant): VotingService {
		$caster = $this->createStub(VoteCastingService::class);
		$caster->method('casterOf')->willReturn($inMeeting);
		$lookup = $this->createStub(ParticipantUuidLookup::class);
		$lookup->method('forNextcloudUser')->willReturn($participant);

		return new VotingService(
			opener: $this->createStub(VotingRoundOpener::class),
			caster: $caster,
			closer: $this->createStub(VotingRoundCloser::class),
			results: $this->createStub(VotingRoundResults::class),
			projection: $this->createStub(VotingRoundProjection::class),
			participants: $lookup,
		);
	}//end service()

	/**
	 * The row in the round's meeting wins, so a member with only a membership gets one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#scenario-a-member-of-a-memberships-only-body-votes-in-a-meeting-round
	 */
	public function testTheRowInTheRoundsMeetingWins(): void {
		$this->assertSame('membership-bob', $this->service(inMeeting: 'membership-bob', participant: null)->resolveParticipantUuid(nextcloudUid: 'bob', roundId: 'r-1'));
		$this->assertSame('participant-ann-body-2', $this->service(inMeeting: 'participant-ann-body-2', participant: 'participant-ann-body-1')->resolveParticipantUuid(nextcloudUid: 'ann', roundId: 'r-1'));
	}//end testTheRowInTheRoundsMeetingWins()

	/**
	 * Without a row in the meeting the participant lookup answers, as before.
	 *
	 * @return void
	 */
	public function testWithoutARowInTheMeetingTheParticipantLookupAnswers(): void {
		$this->assertSame('participant-ann', $this->service(inMeeting: null, participant: 'participant-ann')->resolveParticipantUuid(nextcloudUid: 'ann', roundId: 'r-1'));
		$this->assertNull($this->service(inMeeting: null, participant: null)->resolveParticipantUuid(nextcloudUid: 'carol', roundId: 'r-1'));
	}//end testWithoutARowInTheMeetingTheParticipantLookupAnswers()

	/**
	 * Without a round only the participant lookup answers, as it did before.
	 *
	 * @return void
	 */
	public function testWithoutARoundOnlyTheParticipantLookupAnswers(): void {
		$this->assertSame('participant-ann', $this->service(inMeeting: 'membership-ann', participant: 'participant-ann')->resolveParticipantUuid(nextcloudUid: 'ann'));
	}//end testWithoutARoundOnlyTheParticipantLookupAnswers()

}//end class
