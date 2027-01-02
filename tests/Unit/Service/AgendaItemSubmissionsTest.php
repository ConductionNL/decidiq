<?php

/**
 * Agenda Item Submissions Test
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

use DateTimeImmutable;
use OCA\Decidiq\Service\AgendaItemDuration;
use OCA\Decidiq\Service\AgendaItemSubmissions;
use OCA\Decidiq\Service\AgendaSubmissionRequest;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\WrittenRoundStore;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A member adds and withdraws agenda items only while the meeting has not opened.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
#[CoversClass(AgendaItemSubmissions::class)]
#[CoversClass(AgendaSubmissionRequest::class)]
#[CoversClass(AgendaItemDuration::class)]
#[UsesClass(WrittenRoundStore::class)]
class AgendaItemSubmissionsTest extends TestCase {

	/**
	 * The objects in the fake store, by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $objects = [];

	/**
	 * The objects saved, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The ids deleted.
	 *
	 * @var list<string>
	 */
	private array $deleted = [];

	/**
	 * Today, Monday 4 January 2027.
	 *
	 * @var DateTimeImmutable
	 */
	private DateTimeImmutable $today;

	/**
	 * A council with a scheduled meeting, two agenda items, an active member and a former member.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->today   = new DateTimeImmutable('2027-01-04');
		$this->objects = [
			'meeting-1' => ['id' => 'meeting-1', '@schema' => 'meeting', 'lifecycle' => 'scheduled'],
			'meeting-3' => ['id' => 'meeting-3', '@schema' => 'meeting', 'lifecycle' => 'scheduled', 'governanceBody' => ['id' => 'body-1']],
			'item-1' => ['id' => 'item-1', '@schema' => 'agenda-item', 'meeting' => 'meeting-1', 'orderNumber' => 1, 'submitter' => 'anna'],
			'item-2' => ['id' => 'item-2', '@schema' => 'agenda-item', 'meeting' => 'meeting-1', 'orderNumber' => 2, 'submitter' => 'piet'],
			'item-3' => ['id' => 'item-3', '@schema' => 'agenda-item', 'meeting' => 'meeting-1', 'orderNumber' => 3, 'submitter' => 'anna'],
			'proposal-1' => ['id' => 'proposal-1', '@schema' => 'agenda-item', 'meeting' => 'meeting-1', 'orderNumber' => 999, 'status' => 'proposed', 'submitter' => 'piet'],
			'person-anna' => ['id' => 'person-anna', '@schema' => 'person', 'nextcloudUserId' => 'anna'],
			'person-kees' => ['id' => 'person-kees', '@schema' => 'person', 'nextcloudUserId' => 'kees'],
			'membership-anna' => ['id' => 'membership-anna', '@schema' => 'membership', 'governanceBody' => 'body-1', 'person' => 'person-anna', 'role' => 'member', 'startDate' => '2026-01-01'],
			'membership-kees' => ['id' => 'membership-kees', '@schema' => 'membership', 'governanceBody' => 'body-1', 'person' => 'person-kees', 'role' => 'member', 'endDate' => '2026-12-31'],
		];
		$this->saved   = [];
		$this->deleted = [];
	}//end setUp()

	/**
	 * With `agendaSubmission` direct, the item joins the agenda after the last item, with the member as submitter.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#scenario-req-bld-008-s1-a-member-adds-an-item-directly
	 */
	public function testAMemberAddsAnItemDirectly(): void {
		$this->objects['config-1'] = ['id' => 'config-1', '@schema' => 'body-governance-configuration', 'governanceBody' => 'body-1', 'agendaSubmission' => 'direct'];

		$result = $this->service()->add(request: new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: 'anna', today: $this->today), input: ['title' => ' Office lease renewal ', 'submitter' => 'piet', 'status' => 'accepted']);

		self::assertSame(Http::STATUS_CREATED, $result['status']);
		self::assertCount(1, $this->saved);
		self::assertSame('Office lease renewal', $this->saved[0]['title']);
		self::assertSame(4, $this->saved[0]['orderNumber']);
		self::assertSame('anna', $this->saved[0]['submitter']);
		self::assertSame('meeting-1', $this->saved[0]['meeting']);
		self::assertArrayNotHasKey('status', $this->saved[0]);
	}//end testAMemberAddsAnItemDirectly()

	/**
	 * Without a configuration the body reviews proposals: the item is stored as proposed, off the agenda.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#scenario-req-bld-008-s2-a-body-that-reviews-proposals-keeps-the-review
	 */
	public function testABodyThatReviewsProposalsKeepsTheReview(): void {
		$result = $this->service()->add(request: new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: 'anna', today: $this->today), input: ['title' => 'Parking policy']);

		self::assertSame(Http::STATUS_CREATED, $result['status']);
		self::assertSame('proposed', $this->saved[0]['status']);
		self::assertSame(AgendaItemSubmissions::OFF_AGENDA_ORDER, $this->saved[0]['orderNumber']);
		self::assertSame('discussion', $this->saved[0]['itemType']);
	}//end testABodyThatReviewsProposalsKeepsTheReview()

	/**
	 * A positive duration is kept in whole minutes; none, zero, a negative number or text leaves it out.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function testAPositiveDurationIsKept(): void {
		$request = new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: 'anna', today: $this->today);
		$this->service()->add(request: $request, input: ['title' => 'Home working allowance', 'estimatedDuration' => '15']);
		$this->service()->add(request: $request, input: ['title' => 'Rounded', 'estimatedDuration' => 7.5]);
		foreach ([0, -5, 'soon', null] as $duration) {
			$this->service()->add(request: $request, input: ['title' => 'No duration', 'estimatedDuration' => $duration]);
		}

		self::assertSame(15, $this->saved[0]['estimatedDuration']);
		self::assertSame(8, $this->saved[1]['estimatedDuration']);
		foreach (array_slice($this->saved, 2) as $item) {
			self::assertArrayNotHasKey('estimatedDuration', $item);
		}
	}//end testAPositiveDurationIsKept()

	/**
	 * An item type the schema lists is kept; any other is refused with 400 before anything is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function testOnlyAListedItemTypeIsAccepted(): void {
		$request = new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: 'anna', today: $this->today);

		$result = $this->service()->add(request: $request, input: ['title' => 'Budget', 'itemType' => 'decision']);
		self::assertSame(Http::STATUS_CREATED, $result['status']);
		self::assertSame('decision', $this->saved[0]['itemType']);

		$refused = $this->service()->add(request: $request, input: ['title' => 'Budget', 'itemType' => 'anything']);
		self::assertSame(Http::STATUS_BAD_REQUEST, $refused['status']);
		self::assertCount(1, $this->saved);
	}//end testOnlyAListedItemTypeIsAccepted()

	/**
	 * Once the chair opened the meeting, adding is refused with the cut-off message and nothing is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#scenario-req-bld-008-s3-adding-closes-when-the-meeting-opens
	 */
	public function testAddingClosesWhenTheMeetingOpens(): void {
		foreach (['opened', 'paused', 'adjourned', 'closed', 'cancelled'] as $lifecycle) {
			$this->objects['meeting-1']['lifecycle'] = $lifecycle;

			$result = $this->service()->add(request: new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: 'anna', today: $this->today), input: ['title' => 'Late item']);

			self::assertSame(Http::STATUS_FORBIDDEN, $result['status'], $lifecycle);
			self::assertSame(AgendaItemSubmissions::STARTED_MESSAGE, $result['body']['message'], $lifecycle);
		}

		self::assertSame([], $this->saved);
	}//end testAddingClosesWhenTheMeetingOpens()

	/**
	 * The body is read from the meeting itself when it names one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function testTheBodyComesFromTheMeeting(): void {
		self::assertSame(Http::STATUS_CREATED, $this->service()->add(request: new AgendaSubmissionRequest(meetingId: 'meeting-3', userId: 'anna', today: $this->today), input: ['title' => 'Budget'])['status']);
		self::assertSame(Http::STATUS_FORBIDDEN, $this->service()->add(request: new AgendaSubmissionRequest(meetingId: 'meeting-3', userId: 'outsider', today: $this->today), input: ['title' => 'Budget'])['status']);
	}//end testTheBodyComesFromTheMeeting()

	/**
	 * A draft meeting is still open to members.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function testADraftMeetingIsOpenToMembers(): void {
		$this->objects['meeting-1']['lifecycle'] = 'draft';

		self::assertSame(Http::STATUS_CREATED, $this->service()->add(request: new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: 'anna', today: $this->today), input: ['title' => 'Early item'])['status']);
	}//end testADraftMeetingIsOpenToMembers()

	/**
	 * A user without a membership, and one whose membership ended, are refused and nothing is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#scenario-req-bld-008-s4-someone-outside-the-body
	 */
	public function testSomeoneOutsideTheBodyIsRefused(): void {
		foreach (['outsider', 'kees'] as $userId) {
			$result = $this->service()->add(request: new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: $userId, today: $this->today), input: ['title' => 'Not mine to add']);

			self::assertSame(Http::STATUS_FORBIDDEN, $result['status'], $userId);
		}

		self::assertSame([], $this->saved);
	}//end testSomeoneOutsideTheBodyIsRefused()

	/**
	 * An item without a title is refused before anything else.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function testAnItemNeedsATitle(): void {
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->service()->add(request: new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: 'anna', today: $this->today), input: ['title' => '  '])['status']);
		self::assertSame(Http::STATUS_NOT_FOUND, $this->service()->add(request: new AgendaSubmissionRequest(meetingId: 'missing', userId: 'anna', today: $this->today), input: ['title' => 'x'])['status']);
		self::assertSame([], $this->saved);
	}//end testAnItemNeedsATitle()

	/**
	 * A member withdraws their own item; the remaining agenda items are renumbered and the proposal is left alone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#scenario-req-bld-008-s5-a-member-withdraws-their-own-item-before-the-meeting
	 */
	public function testAMemberWithdrawsTheirOwnItem(): void {
		$result = $this->service()->withdraw(request: new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: 'anna', today: $this->today), itemId: 'item-1');

		self::assertSame(Http::STATUS_OK, $result['status']);
		self::assertSame(['item-1'], $this->deleted);
		self::assertSame([['item-2', 1], ['item-3', 2]], array_map(static fn (array $item): array => [$item['id'], $item['orderNumber']], $this->saved));
	}//end testAMemberWithdrawsTheirOwnItem()

	/**
	 * Someone else's item, and any item once the meeting opened, cannot be withdrawn.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#scenario-req-bld-008-s5-a-member-withdraws-their-own-item-before-the-meeting
	 */
	public function testOnlyTheSubmitterWithdrawsBeforeTheMeetingOpens(): void {
		self::assertSame(Http::STATUS_FORBIDDEN, $this->service()->withdraw(request: new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: 'anna', today: $this->today), itemId: 'item-2')['status']);
		self::assertSame(Http::STATUS_NOT_FOUND, $this->service()->withdraw(request: new AgendaSubmissionRequest(meetingId: 'meeting-2', userId: 'anna', today: $this->today), itemId: 'item-1')['status']);

		$this->objects['meeting-1']['lifecycle'] = 'opened';
		$result = $this->service()->withdraw(request: new AgendaSubmissionRequest(meetingId: 'meeting-1', userId: 'anna', today: $this->today), itemId: 'item-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $result['status']);
		self::assertSame(AgendaItemSubmissions::STARTED_MESSAGE, $result['body']['message']);
		self::assertSame([], $this->deleted);
		self::assertSame([], $this->saved);
	}//end testOnlyTheSubmitterWithdrawsBeforeTheMeetingOpens()

	/**
	 * A membership is active from its start date through its end date; open ends are unbounded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/person-and-membership/spec.md#scenario-membership-active-window-validity
	 */
	public function testTheActiveWindowOfAMembership(): void {
		self::assertTrue(AgendaItemSubmissions::isActiveOn(membership: [], day: '2027-01-04'));
		self::assertTrue(AgendaItemSubmissions::isActiveOn(membership: ['startDate' => '2027-01-04T00:00:00+00:00', 'endDate' => '2027-01-04'], day: '2027-01-04'));
		self::assertFalse(AgendaItemSubmissions::isActiveOn(membership: ['startDate' => '2027-01-05'], day: '2027-01-04'));
		self::assertFalse(AgendaItemSubmissions::isActiveOn(membership: ['endDate' => '2027-01-03'], day: '2027-01-04'));
	}//end testTheActiveWindowOfAMembership()

	/**
	 * The service over the fake store.
	 *
	 * @return AgendaItemSubmissions
	 */
	private function service(): AgendaItemSubmissions {
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(fn (int|string $id): ?ObjectEntityInterface => isset($this->objects[(string)$id]) === true ? $this->entity(data: $this->objects[(string)$id]) : null);
		// Like OpenRegister, answer a results envelope and leave the property filters to the caller.
		$objects->method('findAll')->willReturnCallback(fn (array $config): array => ['results' => $this->ofSchema(schema: $config['filters']['schema']), 'total' => 0]);
		$objects->method('saveObject')->willReturnCallback(function (array $object): ObjectEntityInterface {
			$this->saved[] = $object;

			return $this->entity(data: $object + ['id' => 'new-' . count($this->saved)]);
		});
		$objects->method('deleteObject')->willReturnCallback(function (ObjectDeletion $deletion): bool {
			$this->deleted[] = $deletion->uuid;
			unset($this->objects[$deletion->uuid]);

			return true;
		});

		$resolver = $this->createStub(ParticipantResolver::class);
		$resolver->method('resolveGovernanceBodyId')->willReturnCallback(static fn (string $meetingId): ?string => $meetingId === 'meeting-1' ? 'body-1' : null);

		return new AgendaItemSubmissions(objectService: $objects, participantResolver: $resolver, store: new WrittenRoundStore(objectService: $objects));
	}//end service()

	/**
	 * The stored objects of a schema, as entities.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return list<ObjectEntityInterface>
	 */
	private function ofSchema(string $schema): array {
		$rows = [];
		foreach ($this->objects as $object) {
			if ($object['@schema'] === $schema) {
				$rows[] = $this->entity(data: $object);
			}
		}

		return $rows;
	}//end ofSchema()

	/**
	 * An entity that serialises to the data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createStub(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);

		return $entity;
	}//end entity()
}//end class
