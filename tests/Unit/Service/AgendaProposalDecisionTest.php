<?php

/**
 * Unit tests for AgendaProposalDecision: the chair accepts or rejects a proposed agenda item.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Listener\EntityPayloadReader;
use OCA\Decidiq\Service\AgendaProposalDecision;
use OCA\Decidiq\Service\InAppNoticeSender;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The chair's answer to a proposal: accept puts it after the last agenda item,
 * reject marks it rejected and tells the proposer.
 */
#[CoversClass(AgendaProposalDecision::class)]
#[UsesClass(RegisterOptions::class)]
#[UsesClass(EntityPayloadReader::class)]
class AgendaProposalDecisionTest extends TestCase {

	/**
	 * The OpenRegister object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The in-app notice sender.
	 *
	 * @var InAppNoticeSender&MockObject
	 */
	private InAppNoticeSender&MockObject $notices;

	/**
	 * The patches written: [objectId, data, rbac, multitenancy].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $writes = [];

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->notices = $this->createMock(InAppNoticeSender::class);
		$this->writes  = [];
		$this->objects->method('patchObject')->willReturnCallback(
			function (object $patch, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity {
				$this->writes[] = [$patch->objectId, $patch->data, $_rbac, $_multitenancy];
				return $this->createMock(ObjectEntity::class);
			}
		);
	}//end setUp()

	/**
	 * A stored agenda item.
	 *
	 * @param array<string, mixed> $payload The item's properties
	 * @param string|null          $owner   Its owner
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $payload, ?string $owner=null): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($payload);
		$entity->method('getOwner')->willReturn($owner);
		return $entity;
	}//end entity()

	/**
	 * The proposal ai-9 of meeting m-1 by fenna, next to two agenda items, an open proposal and a rejected one.
	 *
	 * @param string $status The proposal's status
	 *
	 * @return void
	 */
	private function proposalOnMeeting(string $status='proposed'): void {
		$proposal = $this->entity(['id' => 'ai-9', 'meeting' => 'm-1', 'title' => 'Speeltuin', 'status' => $status], 'fenna');
		$this->objects->method('find')->willReturn($proposal);
		$this->objects->method('findAll')->willReturn([
			['id' => 'ai-1', 'orderNumber' => 1],
			['id' => 'ai-2', 'orderNumber' => 2, 'status' => 'accepted'],
			['id' => 'ai-9', 'orderNumber' => 999, 'status' => $status],
			['id' => 'ai-7', 'orderNumber' => 999, 'status' => 'rejected'],
		]);
	}//end proposalOnMeeting()

	/**
	 * A proposal a member submits is stored as `proposed`; the chair can only answer what is stored.
	 *
	 * @return void
	 */
	public function testTheWaitingStatusIsTheOneMembersSubmit(): void {
		self::assertSame('proposed', AgendaProposalDecision::PROPOSED);
	}//end testTheWaitingStatusIsTheOneMembersSubmit()

	/**
	 * Accepting puts the proposal after the last agenda item, past the schema rights, and tells nobody.
	 *
	 * @return void
	 */
	public function testAnAcceptedProposalJoinsTheAgendaAfterTheLastItem(): void {
		$this->proposalOnMeeting();
		$this->notices->expects($this->never())->method('send');

		$written = (new AgendaProposalDecision(objectService: $this->objects, notices: $this->notices))->decide('m-1', 'ai-9', 'accept');

		self::assertSame(['status' => 'accepted', 'orderNumber' => 3], $written);
		self::assertSame([['ai-9', ['status' => 'accepted', 'orderNumber' => 3], false, false]], $this->writes);
	}//end testAnAcceptedProposalJoinsTheAgendaAfterTheLastItem()

	/**
	 * Rejecting marks the proposal rejected and sends the proposer the reason.
	 *
	 * @return void
	 */
	public function testARejectedProposalIsMarkedAndItsProposerIsTold(): void {
		$this->proposalOnMeeting();
		$this->notices->expects($this->once())->method('send')->with(
			'fenna',
			[
				'subject'    => 'agenda_proposal_rejected',
				'parameters' => ['title' => 'Speeltuin', 'reason' => 'Komt in de volgende vergadering'],
				'objectType' => 'agenda-item',
				'objectId'   => 'ai-9',
			]
		)->willReturn(1);

		$written = (new AgendaProposalDecision(objectService: $this->objects, notices: $this->notices))
			->decide('m-1', 'ai-9', 'reject', 'Komt in de volgende vergadering');

		self::assertSame(['status' => 'rejected'], $written);
		self::assertSame([['ai-9', ['status' => 'rejected'], false, false]], $this->writes);
	}//end testARejectedProposalIsMarkedAndItsProposerIsTold()

	/**
	 * An unknown decision, an item of another meeting and a proposal already decided are refused, and nothing is written.
	 *
	 * @return void
	 */
	public function testOnlyAWaitingProposalOfThisMeetingIsDecided(): void {
		$this->proposalOnMeeting(status: 'rejected');
		$decision = new AgendaProposalDecision(objectService: $this->objects, notices: $this->notices);
		$this->notices->expects($this->never())->method('send');

		foreach ([['m-1', 'maybe'], ['m-2', 'accept'], ['m-1', 'accept']] as [$meetingId, $answer]) {
			try {
				$decision->decide($meetingId, 'ai-9', $answer);
				self::fail('Expected a refusal for ' . $meetingId . ' / ' . $answer);
			} catch (InvalidArgumentException $e) {
				self::assertNotSame('', $e->getMessage());
			}
		}

		self::assertSame([], $this->writes);
	}//end testOnlyAWaitingProposalOfThisMeetingIsDecided()
}//end class
