<?php

/**
 * Unit tests for ActivityPublisherService::resolveMeetingAudience().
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
 * @spec openspec/specs/nextcloud-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ActivityPublisherService;
use OCA\Decidiq\Service\ParticipantResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A meeting's audience is its participants' accounts, deduplicated; a failing lookup is nobody.
 *
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */
#[CoversClass(\OCA\Decidiq\Service\ActivityPublisherService::class)]
class ActivityPublisherServiceCoverageTest extends TestCase {

	/**
	 * The participant resolver.
	 *
	 * @var ParticipantResolver&MockObject
	 */
	private ParticipantResolver&MockObject $resolver;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Service under test.
	 *
	 * @var ActivityPublisherService
	 */
	private ActivityPublisherService $service;

	/**
	 * Build the service over a container serving the resolver.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->resolver = $this->createMock(ParticipantResolver::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$container      = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ParticipantResolver::class)->willReturn($this->resolver);
		$this->service = new ActivityPublisherService(container: $container, logger: $this->logger);
	}//end setUp()

	/**
	 * Account first, owner as fallback; empty and duplicate ids are dropped.
	 *
	 * @return void
	 */
	public function testMeetingAudienceIsParticipantAccounts(): void {
		$this->resolver->expects(self::once())->method('resolveMeetingParticipants')->with('m-1')->willReturn(
			[
				['nextcloudUserId' => 'ann', 'owner' => 'admin'],
				['owner' => 'bob'],
				['nextcloudUserId' => ''],
				['nextcloudUserId' => 12],
				['name' => 'nobody'],
				['nextcloudUserId' => 'ann'],
			]
		);

		$this->assertSame(['ann', 'bob'], $this->service->resolveMeetingAudience('m-1'));
	}//end testMeetingAudienceIsParticipantAccounts()

	/**
	 * A failing participant lookup is logged at debug level and yields nobody.
	 *
	 * @return void
	 */
	public function testFailingLookupYieldsNobody(): void {
		$this->resolver->method('resolveMeetingParticipants')->willThrowException(new \RuntimeException('no body'));
		$this->logger->expects(self::once())->method('debug')
			->with('Decidiq: meeting audience resolution failed', ['meetingId' => 'm-1', 'error' => 'no body']);

		$this->assertSame([], $this->service->resolveMeetingAudience('m-1'));
	}//end testFailingLookupYieldsNobody()

}//end class
