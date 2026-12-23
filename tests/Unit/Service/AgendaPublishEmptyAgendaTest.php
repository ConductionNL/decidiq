<?php

/**
 * Test Suite for publishing an agenda that has no items
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @spec openspec/specs/agenda-publication/spec.md
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Service\AgendaNotices;
use OCA\Decidiq\Service\AgendaService;
use OCA\Decidiq\Service\NotificationPreferenceService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\PublicationEventRecorder;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An agenda without a single item is not published.
 */
#[UsesClass(RegisterOptions::class)]
class AgendaPublishEmptyAgendaTest extends TestCase {

	/**
	 * Mock OpenRegister object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Mock publication event recorder.
	 *
	 * @var PublicationEventRecorder&MockObject
	 */
	private PublicationEventRecorder&MockObject $eventRecorder;

	/**
	 * Build a service whose meeting has the given agenda items.
	 *
	 * @param array<int, array<string, mixed>> $items The meeting's agenda items.
	 *
	 * @return AgendaService
	 */
	private function serviceWithItems(array $items): AgendaService {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$meeting             = $this->createMock(ObjectEntityInterface::class);
		$meeting->method('getObject')->willReturn(['title' => 'Raadsvergadering', 'governanceBody' => 'body-1', 'lifecycle' => 'scheduled']);
		$this->objectService->method('find')->willReturn($meeting);
		$this->objectService->method('findAll')->willReturnCallback(
			static fn (array $config): array => (($config['filters']['schema'] ?? '') === 'agenda-item') ? $items : []
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$l10nFactory = $this->createMock(IFactory::class);
		$l10nFactory->method('get')->willReturn($l10n);

		$this->eventRecorder = $this->createMock(PublicationEventRecorder::class);

		return new AgendaService(
			objectService: $this->objectService,
			notices: new AgendaNotices(
				preferences: $this->createMock(NotificationPreferenceService::class),
				l10nFactory: $l10nFactory,
				logger: $this->createMock(LoggerInterface::class)
			),
			logger: $this->createMock(LoggerInterface::class),
			participantResolver: $this->createMock(ParticipantResolver::class),
			eventRecorder: $this->eventRecorder
		);
	}//end serviceWithItems()

	/**
	 * A scheduled meeting with no agenda items is refused, and nothing is saved or announced.
	 *
	 * @return void
	 */
	public function testAMeetingWithoutAgendaItemsIsNotPublished(): void {
		$service = $this->serviceWithItems(items: []);
		$this->objectService->expects(self::never())->method('saveObject');
		$this->eventRecorder->expects(self::never())->method(self::anything());

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Cannot publish agenda: no agenda items exist for this meeting.');

		$service->publishAgenda(meetingId: 'meeting-1');
	}//end testAMeetingWithoutAgendaItemsIsNotPublished()

	/**
	 * The same meeting with one agenda item is published: the refusal is about the empty agenda only.
	 *
	 * @return void
	 */
	public function testOneAgendaItemIsEnoughToPublish(): void {
		$service = $this->serviceWithItems(items: [['id' => 'item-1', 'title' => 'Begroting']]);
		$this->objectService->expects(self::atLeastOnce())->method('saveObject');

		$service->publishAgenda(meetingId: 'meeting-1');
	}//end testOneAgendaItemIsEnoughToPublish()
}//end class
