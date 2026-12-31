<?php

/**
 * Unit tests for saving an expedited round and linking it to its stage.
 *
 * @category Tests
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-003-expedited-variant-b--written-round-with-an-hours-based-response-deadline
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTime;
use JsonSerializable;
use OCA\Decidiq\Service\ExpeditedRoundWriter;
use OCA\Decidiq\Service\RatificationRows;
use OCA\Decidiq\Service\UrgentRatificationService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The round opens now, closes after the given hours, and the stage switches to a vote on it.
 */
#[CoversClass(ExpeditedRoundWriter::class)]
#[UsesClass(RatificationRows::class)]
#[UsesClass(UrgentRatificationService::class)]
class ExpeditedRoundWriterTest extends TestCase {

	/**
	 * An object service that records every save and answers with the saved round's id.
	 *
	 * @return object The recording service, with its saves in the public `saves` list.
	 */
	private function recordingService(): object {
		return new class {
			/**
			 * The saved objects with the options they were saved with.
			 *
			 * @var list<array{object: array<string, mixed>, options: object}>
			 */
			public array $saves = [];

			/**
			 * Record a save and answer with a serialisable result carrying the given object plus an id.
			 *
			 * @param array<string, mixed> $object  The object to save.
			 * @param object               $options The save options.
			 *
			 * @return JsonSerializable
			 */
			public function saveObject(array $object, object $options): JsonSerializable {
				$this->saves[] = ['object' => $object, 'options' => $options];
				$saved = $object + ['id' => 'round-1'];

				return new class ($saved) implements JsonSerializable {
					/**
					 * Constructor.
					 *
					 * @param array<string, mixed> $data The saved data.
					 */
					public function __construct(private readonly array $data) {
					}//end __construct()

					/**
					 * The saved data.
					 *
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return $this->data;
					}//end jsonSerialize()
				};
			}//end saveObject()
		};
	}//end recordingService()

	/**
	 * A time factory that says it is the given moment.
	 *
	 * @param string $moment The moment, as a date text.
	 *
	 * @return ITimeFactory
	 */
	private function clockAt(string $moment): ITimeFactory {
		$clock = $this->createMock(ITimeFactory::class); // phpcs:ignore
		$clock->expects($this->atLeastOnce())->method('getDateTime')->willReturn(new DateTime($moment));

		return $clock;
	}//end clockAt()

	/**
	 * The round is an open, non-secret for-against-abstain vote whose deadline is the opening plus the hours.
	 *
	 * @return void
	 */
	public function testTheRoundOpensNowAndClosesAfterTheHours(): void {
		$service = $this->recordingService();
		$round   = (new ExpeditedRoundWriter(timeFactory: $this->clockAt(moment: '2026-12-29T10:00:00+00:00')))
			->write(objectService: $service, stage: ['id' => 'stage-9'], hours: 36);

		$saved = $service->saves[0]['object'];
		$this->assertSame(expected: 'for-against-abstain', actual: $saved['votingMethod']);
		$this->assertFalse(condition: $saved['isSecret']);
		$this->assertSame(expected: '2026-12-29T10:00:00+00:00', actual: $saved['openedAt']);
		$this->assertSame(expected: '2026-12-30T22:00:00+00:00', actual: $saved['votingDeadline']);
		$this->assertSame(expected: 'stage-9', actual: $saved['decisionStage']);
		$this->assertSame(expected: 'round-1', actual: $round['id']);
		$this->assertSame(expected: 'decidiq', actual: $service->saves[0]['options']->target->register);
		$this->assertSame(expected: 'voting-round', actual: $service->saves[0]['options']->target->schema);
	}//end testTheRoundOpensNowAndClosesAfterTheHours()

	/**
	 * The stage is saved again as a vote on the round, under its own id and without its @self block.
	 *
	 * @return void
	 */
	public function testTheStageSwitchesToAVoteOnTheRound(): void {
		$service = $this->recordingService();
		(new ExpeditedRoundWriter(timeFactory: $this->clockAt(moment: '2026-12-29T10:00:00+00:00')))
			->write(objectService: $service, stage: ['@self' => ['id' => 'stage-9'], 'title' => 'Urgent', 'method' => 'written'], hours: 4);

		$this->assertCount(expectedCount: 2, haystack: $service->saves);
		$linked = $service->saves[1]['object'];
		$this->assertArrayNotHasKey(key: '@self', array: $linked);
		$this->assertSame(expected: 'Urgent', actual: $linked['title']);
		$this->assertSame(expected: 'vote', actual: $linked['method']);
		$this->assertSame(expected: 'round-1', actual: $linked['votingRound']);
		$this->assertSame(expected: 'decidiq', actual: $service->saves[1]['options']->target->register);
		$this->assertSame(expected: 'decision-stage', actual: $service->saves[1]['options']->target->schema);
		$this->assertSame(expected: 'stage-9', actual: $service->saves[1]['options']->uuid);
		$this->assertSame(expected: 'stage-9', actual: $service->saves[0]['object']['decisionStage']);
	}//end testTheStageSwitchesToAVoteOnTheRound()
}//end class
