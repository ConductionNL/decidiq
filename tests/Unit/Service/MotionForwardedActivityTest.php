<?php

/**
 * Tests for MotionForwardedActivity.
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

use OCA\Decidiq\Activity\DecidiqProvider;
use OCA\Decidiq\Service\ActivityPublisherService;
use OCA\Decidiq\Service\GovernanceBodyNames;
use OCA\Decidiq\Service\MotionForwardedActivity;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * A forward logs "Motie ... doorgestuurd naar [body name]".
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-chair-successfully-forwards-a-motion
 */
#[CoversClass(MotionForwardedActivity::class)]
#[UsesClass(GovernanceBodyNames::class)]
class MotionForwardedActivityTest extends TestCase {

	/**
	 * The activity under test over a publisher double and one named body.
	 *
	 * @param ActivityPublisherService $publisher The publisher double.
	 *
	 * @return MotionForwardedActivity
	 */
	private function activity(ActivityPublisherService $publisher): MotionForwardedActivity {
		$body = $this->getMockBuilder(ObjectEntity::class)->disableOriginalConstructor()->onlyMethods(['getObject'])->getMock();
		$body->method('getObject')->willReturn(['name' => 'Commissie Wonen']);
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('find')->willReturnCallback(static fn (int|string $id): ?ObjectEntity => ($id === 'body-2') ? $body : null);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ActivityPublisherService::class)->willReturn($publisher);

		return new MotionForwardedActivity(container: $container, objectService: $objectService);

	}//end activity()

	/**
	 * The entry names the target body and links to the forwarded motion.
	 *
	 * @return void
	 */
	public function testNamesTheTargetBody(): void {
		$publisher = $this->createMock(ActivityPublisherService::class);
		$publisher->expects($this->once())->method('publishGovernanceEvent')->with(
			[
				'subject'    => DecidiqProvider::SUBJECT_MOTION_FORWARDED,
				'title'      => 'Motie Woonvisie',
				'status'     => 'Commissie Wonen',
				'objectType' => 'decision',
				'objectUuid' => 'm-2',
				'segment'    => 'motions',
			]
		)->willReturn(1);

		$this->activity($publisher)->publish(notice: ['actorId' => 'noor', 'forwardedMotionId' => 'm-2', 'targetBodyId' => 'body-2', 'title' => 'Motie Woonvisie']);

	}//end testNamesTheTargetBody()

	/**
	 * A body without a readable name is named by its id, and a failing feed is swallowed.
	 *
	 * @return void
	 */
	public function testFallsBackToTheIdAndSurvivesAFailingFeed(): void {
		$publisher = $this->createMock(ActivityPublisherService::class);
		$publisher->expects($this->once())->method('publishGovernanceEvent')
			->with($this->callback(static fn (array $entry): bool => $entry['status'] === 'body-9'))
			->willThrowException(new RuntimeException('feed down'));

		$this->activity($publisher)->publish(notice: ['forwardedMotionId' => 'm-2', 'targetBodyId' => 'body-9', 'title' => 'Motie']);
		$this->addToAssertionCount(1);

	}//end testFallsBackToTheIdAndSurvivesAFailingFeed()
}//end class
