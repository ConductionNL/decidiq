<?php

/**
 * Unit tests for the remaining PublicationPayloadService paths.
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
 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Service\AgendaPapers;
use OCA\Decidiq\Service\PublicationConfigService;
use OCA\Decidiq\Service\PublicationPayloadService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Decidiq\Service\DecisionPublicationFacts;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Incoming documents, unknown sources, remedy clauses, meeting types, attendance shapes and
 * agenda item lookups.
 *
 *
 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
 */
#[CoversClass(\OCA\Decidiq\Service\PublicationPayloadService::class)]
#[UsesClass(DecisionPublicationFacts::class)]
class PublicationPayloadServiceCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The publication config.
	 *
	 * @var PublicationConfigService&MockObject
	 */
	private PublicationConfigService&MockObject $config;

	/**
	 * The agenda papers.
	 *
	 * @var AgendaPapers&MockObject
	 */
	private AgendaPapers&MockObject $papers;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Service under test.
	 *
	 * @var PublicationPayloadService
	 */
	private PublicationPayloadService $service;

	/**
	 * Build the service over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->config  = $this->createMock(PublicationConfigService::class);
		$this->papers  = $this->createMock(AgendaPapers::class);
		$this->papers->method('restrictedItemIds')->willReturn([]);
		$this->papers->method('publish')->willReturn(['refs' => [], 'papers' => []]);
		$this->logger = $this->createMock(LoggerInterface::class);
		$container    = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($this->objects);
		$this->service = new PublicationPayloadService(
			container: $container,
			logger: $this->logger,
			configService: $this->config,
			agendaPapers: $this->papers
		);
	}//end setUp()

	/**
	 * An incoming document from an organisation names it; from a resident it does not.
	 *
	 * @return void
	 */
	public function testIncomingDocumentPayload(): void {
		$payload = $this->service->build(
			sourceType: 'incoming-document',
			source: ['title' => 'Brief', 'category' => 'letter', 'receivedAt' => '2026-01-02', 'routingAdvice' => 'raad', 'senderType' => 'organisation', 'sender' => 'Waterschap'],
			bodyId: null,
			version: 3
		);

		$this->assertSame(
			[
				'oriType'        => 'IngekomenStuk',
				'schemaOrgType'  => 'DigitalDocument',
				'payloadVersion' => 3,
				'title'          => 'Brief',
				'category'       => 'letter',
				'receivedAt'     => '2026-01-02',
				'routing'        => 'raad',
				'sender'         => 'Waterschap',
				'documentType'   => 'incoming-document',
			],
			$payload
		);
		$resident = $this->service->build(sourceType: 'incoming-document', source: ['sender' => 'Jan Jansen'], bodyId: null);
		$this->assertSame('Inwoner', $resident['sender']);
	}//end testIncomingDocumentPayload()

	/**
	 * An unknown source type is refused.
	 *
	 * @return void
	 */
	public function testUnknownSourceTypeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown publication source type: motion');

		$this->service->build(sourceType: 'motion', source: [], bodyId: null);
	}//end testUnknownSourceTypeIsRefused()

	/**
	 * A remedy clause with neither kind nor text is left out; one with text is carried trimmed.
	 *
	 * @return void
	 */
	public function testRemedyClause(): void {
		$empty = $this->service->build(sourceType: 'decision', source: ['legalRemedyClause' => ['kind' => ' ', 'text' => '', 'termDays' => 42]], bodyId: null);
		$this->assertArrayNotHasKey('legalRemedyClause', $empty);

		$full = $this->service->build(sourceType: 'decision', source: ['legalRemedyClause' => ['text' => ' Bezwaar ', 'termDays' => '42', 'body' => ' College ']], bodyId: null);
		$this->assertSame(['kind' => '', 'termDays' => 42, 'body' => 'College', 'text' => 'Bezwaar'], $full['legalRemedyClause']);
	}//end testRemedyClause()

	/**
	 * An activity without a type carries the meeting's own type label and no audiences.
	 *
	 * @return void
	 */
	public function testActivityWithoutType(): void {
		$this->objects->expects(self::never())->method('find');

		$payload = $this->service->build(sourceType: 'activity', source: ['type' => ' ', 'meetingType' => 'Raad', 'location' => 'Zaal'], bodyId: null);

		$this->assertSame('Raad', $payload['meetingType']);
		$this->assertSame([], $payload['audiences']);
		$this->assertSame('Zaal', $payload['location']);
	}//end testActivityWithoutType()

	/**
	 * A meeting type that cannot be read is logged and ignored.
	 *
	 * @return void
	 */
	public function testActivityWithUnreadableType(): void {
		$this->objects->method('find')->willThrowException(new \RuntimeException('gone'));
		$this->logger->expects(self::once())->method('warning')
			->with('Decidiq publication: the meeting type could not be read', ['type' => 't-1', 'error' => 'gone']);

		$payload = $this->service->build(sourceType: 'activity', source: ['type' => 't-1'], bodyId: null);

		$this->assertSame('', $payload['meetingType']);
		$this->assertSame([], $payload['audiences']);
	}//end testActivityWithUnreadableType()

	/**
	 * A missing meeting type is ignored; a found one gives its name and string audiences.
	 *
	 * @return void
	 */
	public function testActivityMeetingTypeLookup(): void {
		$type = $this->createMock(ObjectEntity::class);
		$type->method('jsonSerialize')->willReturn(['name' => 'Commissie', 'audiences' => ['residents', '', 7, 'press']]);
		$this->objects->method('find')->willReturnOnConsecutiveCalls(null, $type);

		$missing = $this->service->build(sourceType: 'activity', source: ['type' => 't-1', 'meetingType' => 'fallback'], bodyId: null);
		$found   = $this->service->build(sourceType: 'activity', source: ['type' => 't-1', 'meetingType' => 'fallback'], bodyId: null);

		$this->assertSame('fallback', $missing['meetingType']);
		$this->assertSame('Commissie', $found['meetingType']);
		$this->assertSame(['residents', 'press'], $found['audiences']);
	}//end testActivityMeetingTypeLookup()

	/**
	 * Non-list attendance counts as nobody; role-holders skip non-row attendees.
	 *
	 * @return void
	 */
	public function testAttendanceShapes(): void {
		$this->config->method('getForBody')->with('body-1')->willReturn(['attendance' => 'role-holders']);

		$counts = $this->service->build(sourceType: 'minutes', source: ['attendees' => 'everyone'], bodyId: '');
		$this->assertSame(['policy' => 'counts', 'presentCount' => 0], $counts['attendance']);

		$roles = $this->service->build(
			sourceType: 'minutes',
			source: ['attendance' => ['chair', ['role' => 'chair', 'name' => 'Ann'], ['role' => 'member', 'name' => 'Bob'], ['role' => 'griffier', 'displayName' => 'Cor']]],
			bodyId: 'body-1'
		);
		$this->assertSame(['policy' => 'role-holders', 'roleHolders' => ['Ann', 'Cor']], $roles['attendance']);
	}//end testAttendanceShapes()

	/**
	 * A meeting without an id has no stored items to look up.
	 *
	 * @return void
	 */
	public function testAgendaWithoutMeetingId(): void {
		$this->objects->expects(self::never())->method('findAll');

		$payload = $this->service->build(sourceType: 'agenda', source: ['title' => 'Raad'], bodyId: null);

		$this->assertSame([], $payload['agendaItems']);
	}//end testAgendaWithoutMeetingId()

	/**
	 * A failing item lookup is logged and publishes an empty agenda.
	 *
	 * @return void
	 */
	public function testAgendaItemLookupFailure(): void {
		$this->objects->method('findAll')->willThrowException(new \RuntimeException('index down'));
		$this->logger->expects(self::once())->method('warning')
			->with('Decidiq publication: failed to resolve agenda items', ['exception' => 'index down']);

		$payload = $this->service->build(sourceType: 'agenda', source: ['@self' => ['id' => 'm-1']], bodyId: null);

		$this->assertSame([], $payload['agendaItems']);
	}//end testAgendaItemLookupFailure()

	/**
	 * Stored items are looked up by the meeting's id and published in order.
	 *
	 * @return void
	 */
	public function testAgendaItemsAreLookedUp(): void {
		$item = $this->createMock(ObjectEntity::class);
		$item->method('jsonSerialize')->willReturn(['id' => 'i-1', 'title' => 'Opening', 'orderNumber' => 1]);
		$this->objects->expects(self::once())->method('findAll')
			->with(['filters' => ['register' => 'decidiq', 'schema' => 'agenda-item', 'meeting' => 'm-1']])
			->willReturn([$item]);

		$payload = $this->service->build(sourceType: 'agenda', source: ['uuid' => 'm-1'], bodyId: null);

		$this->assertSame([['oriType' => 'AgendaPunt', 'order' => 1, 'title' => 'Opening', 'papers' => []]], $payload['agendaItems']);
	}//end testAgendaItemsAreLookedUp()

}//end class
