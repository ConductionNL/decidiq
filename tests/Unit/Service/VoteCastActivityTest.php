<?php

/**
 * Tests for the vote cast activity entry.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/voting-result-publication/spec.md
 */

// SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Activity\DecidiqProvider;
use OCA\Decidiq\Service\ActivityPublisherService;
use OCA\Decidiq\Service\VoteCastActivity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * A cast vote is an activity entry on the motion, without the value in a secret round.
 *
 * @spec openspec/specs/voting-result-publication/spec.md
 */
#[CoversClass(VoteCastActivity::class)]
#[UsesClass(DecidiqProvider::class)]
class VoteCastActivityTest extends TestCase {

	/**
	 * An open round's entry carries the value and points at the motion.
	 *
	 * @return void
	 */
	public function testAnOpenRoundEntryCarriesTheValueAndPointsAtTheMotion(): void {
		$round = ['id' => 'r-1', 'votingMethod' => 'for-against-abstain', 'isSecret' => false, 'relations' => [['schema' => 'motion', 'id' => 'mot-1']]];

		self::assertSame(
			[
				'subject'    => 'vote_cast',
				'title'      => 'for-against-abstain',
				'status'     => 'for',
				'objectType' => 'motion',
				'objectUuid' => 'mot-1',
				'segment'    => 'motions',
			],
			VoteCastActivity::entry(round: $round, vote: ['value' => 'for'])
		);
	}//end testAnOpenRoundEntryCarriesTheValueAndPointsAtTheMotion()

	/**
	 * A secret round's entry never carries the value.
	 *
	 * @return void
	 */
	public function testASecretRoundEntryHasNoValue(): void {
		$round = ['id' => 'r-2', 'isSecret' => true, 'relations' => [['schema' => 'motion', 'id' => 'mot-1']]];

		self::assertSame('', VoteCastActivity::entry(round: $round, vote: ['value' => 'against'])['status']);
	}//end testASecretRoundEntryHasNoValue()

	/**
	 * A round without a motion is the object itself.
	 *
	 * @return void
	 */
	public function testARoundWithoutAMotionIsTheObjectItself(): void {
		$entry = VoteCastActivity::entry(round: ['id' => 'r-3', 'relations' => [['schema' => 'amendment', 'id' => 'am-1']]], vote: ['value' => 'for']);

		self::assertSame(['voting-round', 'r-3', 'voting-rounds'], [$entry['objectType'], $entry['objectUuid'], $entry['segment']]);
	}//end testARoundWithoutAMotionIsTheObjectItself()

	/**
	 * The entry is handed to the activity publisher, and a publisher that fails changes nothing for the caller.
	 *
	 * @return void
	 */
	public function testThePublisherGetsTheEntryAndItsFailureIsSwallowed(): void {
		$publisher = $this->createMock(ActivityPublisherService::class);
		$published = [];
		$publisher->expects(self::once())->method('publishGovernanceEvent')->willReturnCallback(
			function (array $activity) use (&$published): int {
				$published = $activity;
				return 1;
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ActivityPublisherService::class)->willReturn($publisher);

		(new VoteCastActivity(container: $container))->publish(round: ['id' => 'r-1'], vote: ['value' => 'for']);
		self::assertSame('vote_cast', $published['subject']);

		$broken = $this->createMock(ContainerInterface::class);
		$broken->method('get')->willThrowException(new RuntimeException('no activity'));
		(new VoteCastActivity(container: $broken))->publish(round: ['id' => 'r-1'], vote: ['value' => 'for']);
		self::assertTrue(true);
	}//end testThePublisherGetsTheEntryAndItsFailureIsSwallowed()
}//end class
