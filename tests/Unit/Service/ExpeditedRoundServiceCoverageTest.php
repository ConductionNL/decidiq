<?php

/**
 * Edge-case tests for ExpeditedRoundService.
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
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTime;
use OCA\Decidiq\Kernel\Contracts\ParticipantResolverInterface;
use OCA\Decidiq\Kernel\Contracts\ProcessTemplateServiceInterface;
use OCA\Decidiq\Lifecycle\UrgencyTriggerGuard;
use OCA\Decidiq\Service\DecisionContextResolver;
use OCA\Decidiq\Service\ExpeditedRoundService;
use OCA\Decidiq\Service\ExpeditedRoundWriter;
use OCA\Decidiq\Tests\Unit\Support\UrgentProcedureStore;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * OpenRegister missing, and stages answered in a results envelope.
 */
#[CoversClass(\OCA\Decidiq\Service\ExpeditedRoundService::class)]
#[UsesClass(\OCA\Decidiq\Service\ExpeditedRoundWriter::class)]
#[UsesClass(\OCA\Decidiq\Lifecycle\UrgencyTriggerGuard::class)]
#[UsesClass(\OCA\Decidiq\Service\DecisionContextResolver::class)]
#[UsesClass(\OCA\Decidiq\Service\UrgentRatificationService::class)]
#[UsesClass(\OCA\Decidiq\Service\RatificationRows::class)]
class ExpeditedRoundServiceCoverageTest extends TestCase {

	/**
	 * The service over a container answering the given object service, or throwing.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return ExpeditedRoundService
	 */
	private function service(ContainerInterface $container): ExpeditedRoundService {
		$templates = $this->createMock(ProcessTemplateServiceInterface::class);
		$templates->method('resolveUrgencyPolicyForBody')->willReturn(
			['allowedTriggerRoles' => ['chair'], 'ratificationRequired' => false, 'responseDeadlineHours' => ['min' => 4, 'max' => 72]]
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-06-10T18:40:00+02:00'));

		return new ExpeditedRoundService(
			container: $container,
			context: new DecisionContextResolver(logger: new NullLogger()),
			templates: $templates,
			guard: new UrgencyTriggerGuard(participants: $this->createMock(ParticipantResolverInterface::class)),
			writer: new ExpeditedRoundWriter(timeFactory: $time),
			logger: new NullLogger(),
		);
	}//end service()

	/**
	 * Without OpenRegister the round cannot be opened: 503.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheRoundAnswers503(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no such service'));

		$this->assertSame(
			['status' => 503, 'data' => ['message' => 'OpenRegister is not available.']],
			$this->service(container: $container)->open(decisionId: 'dec-2', userId: 'ceo', hours: 24)
		);
	}//end testWithoutOpenRegisterTheRoundAnswers503()

	/**
	 * Stages answered as a results envelope are still found.
	 *
	 * @return void
	 */
	public function testStagesInAResultsEnvelopeAreFound(): void {
		$store = new class extends UrgentProcedureStore {
			/**
			 * Answer a list wrapped in a results envelope.
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<string, mixed>
			 */
			public function findAll(array $config = []): array {
				return ['results' => parent::findAll($config)];
			}
		};
		$store->put(schema: 'decision', object: ['id' => 'dec-2', 'isUrgent' => true, 'meeting' => 'meet-rvb']);
		$store->put(schema: 'meeting', object: ['id' => 'meet-rvb', 'governanceBody' => 'body-rvb', 'chair' => 'part-ceo']);
		$store->put(schema: 'participant', object: ['id' => 'part-ceo', 'nextcloudUserId' => 'ceo']);
		$store->put(schema: 'decision-stage', object: ['id' => 'stage-rvb', 'decision' => 'dec-2', 'sequence' => 2, 'stageType' => 'decisive', 'status' => 'active']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);

		$result = $this->service(container: $container)->open(decisionId: 'dec-2', userId: 'ceo', hours: 24);

		$this->assertSame(201, $result['status']);
		$this->assertSame('stage-rvb', $store->saves[0][2]['decisionStage']);
	}//end testStagesInAResultsEnvelopeAreFound()
}//end class
