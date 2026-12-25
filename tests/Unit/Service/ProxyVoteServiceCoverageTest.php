<?php

/**
 * Unit tests for ProxyVoteService: list authorisation, meeting filter and translated refusals.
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

use OCA\Decidiq\Service\AuditLogService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\ParticipantToPersonMembershipResolver;
use OCA\Decidiq\Service\ProxyVoteService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ProxyVoteService.
 */
#[CoversClass(\OCA\Decidiq\Service\ProxyVoteService::class)]
class ProxyVoteServiceCoverageTest extends TestCase {

	/**
	 * The participant resolver.
	 *
	 * @var ParticipantResolver&MockObject
	 */
	private ParticipantResolver&MockObject $participants;

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->participants = $this->createMock(ParticipantResolver::class);
		$this->objects      = $this->createMock(ObjectServiceInterface::class);
	}//end setUp()

	/**
	 * The service, optionally with a translator.
	 *
	 * @param IL10N|null $l10n The translator.
	 *
	 * @return ProxyVoteService
	 */
	private function service(?IL10N $l10n=null): ProxyVoteService {
		return new ProxyVoteService(
			logger: $this->createMock(LoggerInterface::class),
			auditLogService: $this->createMock(AuditLogService::class),
			participantResolver: $this->participants,
			objectService: $this->objects,
			participantCrosswalk: $this->createMock(ParticipantToPersonMembershipResolver::class),
			l10n: $l10n,
		);
	}//end service()

	/**
	 * Blank meeting or caller is refused; otherwise participation decides.
	 *
	 * @return void
	 */
	public function testIsAuthorizedToList(): void {
		$this->participants->expects($this->exactly(2))
			->method('isParticipant')
			->with('m1', 'alice')
			->willReturnOnConsecutiveCalls(true, false);
		$service = $this->service();

		$this->assertFalse($service->isAuthorizedToList('', 'alice'));
		$this->assertFalse($service->isAuthorizedToList('m1', ''));
		$this->assertTrue($service->isAuthorizedToList('m1', 'alice'));
		$this->assertFalse($service->isAuthorizedToList('m1', 'alice'));
	}//end testIsAuthorizedToList()

	/**
	 * Rows of another meeting, or that are no row at all, are not listed.
	 *
	 * @return void
	 */
	public function testForMeetingKeepsOnlyThisMeetingsRows(): void {
		$this->objects->method('findAll')->willReturn(
			[
				'junk',
				['id' => 'p1', 'meeting' => 'm2', 'proxyStatus' => 'active'],
				['id' => 'p2', 'meeting' => 'm1', 'proxyStatus' => 'active'],
				['id' => 'p3', 'meeting' => 'm1', 'proxyStatus' => 'revoked'],
			]
		);

		$result = $this->service()->forMeeting('m1', 'active');

		$this->assertSame(
			['success' => true, 'proxies' => [['id' => 'p2', 'meeting' => 'm1', 'proxyStatus' => 'active']], 'count' => 1],
			$result
		);
	}//end testForMeetingKeepsOnlyThisMeetingsRows()

	/**
	 * With a translator the refusal is in the reader's language.
	 *
	 * @return void
	 */
	public function testRefusalIsTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())
			->method('t')
			->with('Unknown proxy status: %s', ['bogus'])
			->willReturn('Onbekende status: bogus');

		$this->assertSame(
			['success' => false, 'proxy' => null, 'message' => 'Onbekende status: bogus'],
			$this->service($l10n)->transition('p1', 'bogus', 'alice')
		);
	}//end testRefusalIsTranslated()

}//end class
