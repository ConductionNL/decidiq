<?php

/**
 * Unit tests for the member action `answerWrittenRound` on the portal contribution.
 *
 * @spec openspec/changes/written-round-answer-links/specs/portal-contribution/spec.md#requirement-declared-actions-only-and-one-member-action-for-written-rounds-req-dkport-006
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Portal;

use OCA\Decidiq\Portal\PortalActions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PortalActions::class)]
class PortalMemberActionsTest extends TestCase {

	/**
	 * A member signed in with their own Nextcloud account gets `answerWrittenRound`, scoped by that account.
	 *
	 * @return void
	 */
	public function testANextcloudSessionGetsTheAnswerAction(): void {
		$actions = (new PortalActions())->memberActions(subject: ['subjectRef' => 'janneke', 'provider' => 'nextcloud', 'audience' => 'citizen']);

		$this->assertSame(expected: ['readWrittenRound', 'answerWrittenRound'], actual: array_column($actions, 'id'));
		$this->assertSame(expected: 'session.nextcloudUser', actual: $actions[1]['scopeClaim']);
		$this->assertSame(expected: PortalActions::ANSWER_WRITTEN_ROUND_ENDPOINT, actual: $actions[1]['endpoint']);
		$this->assertSame(expected: ['roundId', 'token', 'value'], actual: $actions[1]['fields']);
		$this->assertSame(expected: 'session.nextcloudUser', actual: $actions[0]['scopeClaim']);
		$this->assertSame(expected: PortalActions::READ_WRITTEN_ROUND_ENDPOINT, actual: $actions[0]['endpoint']);
		$this->assertSame(expected: ['roundId', 'token'], actual: $actions[0]['fields']);
	}//end testANextcloudSessionGetsTheAnswerAction()

	/**
	 * Any other way in, or a subject without a reference, gets no member action.
	 *
	 * @return void
	 */
	public function testOtherSessionsGetNoMemberAction(): void {
		$actions = new PortalActions();

		$this->assertSame(expected: [], actual: $actions->memberActions(subject: ['subjectRef' => 'digid-1', 'provider' => 'digid']));
		$this->assertSame(expected: [], actual: $actions->memberActions(subject: ['subjectRef' => 'r1']));
		$this->assertSame(expected: [], actual: $actions->memberActions(subject: ['provider' => 'nextcloud']));
	}//end testOtherSessionsGetNoMemberAction()

	/**
	 * The member's account never comes from the client: the action declares no field for it.
	 *
	 * @return void
	 */
	public function testTheActionTakesNoAccountFromTheClient(): void {
		foreach ([(new PortalActions())->answerWrittenRoundAction(), (new PortalActions())->readWrittenRoundAction()] as $action) {
			$this->assertNotContains(needle: 'nextcloudUser', haystack: $action['fields']);
			$this->assertNotContains(needle: 'userId', haystack: $action['fields']);
		}
	}//end testTheActionTakesNoAccountFromTheClient()
}//end class
