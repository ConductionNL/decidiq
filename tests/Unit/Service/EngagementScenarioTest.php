<?php

/**
 * Engagement capture and score: a recorded speech becomes an engagement
 * record in OpenRegister, carrying a score the app computed itself.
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

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\EngagementService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Scenario tests for governance-analytics-via-analytics-leaf.
 */
class EngagementScenarioTest extends TestCase {

	/**
	 * The score is a formula of the app: ten minutes of speech, two speeches,
	 * a question and a topic.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-analytics-via-analytics-leaf/spec.md#requirement-req-an-leaf-002-generic-aggregations-move-governance-specific-calculations-stay-in-app
	 */
	public function testTheScoreIsComputedInTheApp(): void {
		$service = new EngagementService(new NullLogger(), $this->createStub(ObjectServiceInterface::class));

		$score = $service->calculateScore([
			'speakingDuration' => 600,
			'speeches'         => [[], []],
			'questionsRaised'  => [[]],
			'topicsSuggested'  => [[]],
		]);

		// 10 minutes x 2 + 2 speeches x 5 + 1 question x 4 + 1 topic x 6.
		self::assertSame(expected: 40, actual: $score);
		self::assertSame(expected: 0, actual: $service->calculateScore([]));
		self::assertSame(expected: 100, actual: $service->calculateScore(['speakingDuration' => 36000]));

	}//end testTheScoreIsComputedInTheApp()

	/**
	 * A recorded speech creates the engagement record in OpenRegister, with
	 * the speech, its seconds and the score the formula gives.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-analytics-via-analytics-leaf/spec.md#requirement-req-an-leaf-003-metric-capture-is-unaffected
	 */
	public function testASpeechCreatesTheEngagementRecord(): void {
		$saved   = null;
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([]);
		$objects->method('saveObject')->willReturnCallback(
			static function (mixed ...$arguments) use (&$saved): ObjectEntityInterface {
				$saved  = $arguments['object'] ?? $arguments[0];
				$entity = self::createStub(ObjectEntityInterface::class);
				$entity->method('getObject')->willReturn($saved);
				return $entity;
			}
		);

		$service = new EngagementService(new NullLogger(), $objects);
		$record  = $service->captureEngagement('meeting-1', 'participant-1', 'speech', ['duration' => 120]);

		self::assertSame(expected: 'meeting-1', actual: $saved['meeting']);
		self::assertSame(expected: 'participant-1', actual: $saved['participant']);
		self::assertSame(expected: [['duration' => 120]], actual: $saved['speeches']);
		self::assertSame(expected: 120, actual: $saved['speakingDuration']);
		self::assertSame(expected: 9, actual: $saved['engagementScore']);
		self::assertSame(expected: $saved, actual: $record);

	}//end testASpeechCreatesTheEngagementRecord()
}//end class
