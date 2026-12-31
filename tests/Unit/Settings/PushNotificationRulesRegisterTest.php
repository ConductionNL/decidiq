<?php

/**
 * The three push notification rules decidiq declares for meetings, decisions
 * and action items, read from the merged register.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decidiq-push-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Scenarios of decidiq-push-notifications, proven against the register.
 */
class PushNotificationRulesRegisterTest extends TestCase {

	/**
	 * One notification rule of a schema in the merged register.
	 *
	 * @param string $slug The schema slug.
	 * @param string $rule The rule key.
	 *
	 * @return array<string, mixed>
	 */
	private static function rule(string $slug, string $rule): array {
		$rules = (MergedRegisterSchema::forSlug(slug: $slug)['x-openregister-notifications'] ?? []);
		self::assertArrayHasKey($rule, $rules, $slug . ' declares ' . $rule);

		return $rules[$rule];
	}//end rule()

	/**
	 * Assert the push delivery shape every rule shares: both channels, the
	 * English title and body, and one primary action opening the object.
	 *
	 * @param array<string, mixed> $rule    The rule.
	 * @param string               $subject The English subject.
	 * @param string               $message The English body.
	 * @param string               $action  The English action label.
	 *
	 * @return void
	 */
	private static function assertPushedWithAnOpenAction(array $rule, string $subject, string $message, string $action): void {
		self::assertTrue($rule['enabled']);
		self::assertSame(['nc-notification', 'web-push'], $rule['channels']);
		self::assertSame($subject, $rule['subject']['en']);
		self::assertSame($message, $rule['message']['en']);
		self::assertCount(1, $rule['actions']);
		self::assertSame($action, $rule['actions'][0]['label']['en']);
		self::assertTrue($rule['actions'][0]['primary']);
		self::assertSame(['kind' => 'object-detail'], $rule['actions'][0]['target']);
	}//end assertPushedWithAnOpenAction()

	/**
	 * Scenario "A scheduled meeting nears its start time".
	 *
	 * @return void
	 */
	public function testAScheduledMeetingNearsItsStartTime(): void {
		$rule = self::rule(slug: 'meeting', rule: 'meetingStartingSoon');

		self::assertSame('scheduled', $rule['trigger']['type']);
		self::assertPushedWithAnOpenAction(rule: $rule, subject: 'Meeting starts soon: {{title}}', message: '{{title}} is starting in Decidiq. Open it?', action: 'Open meeting');
	}//end testAScheduledMeetingNearsItsStartTime()

	/**
	 * Scenario "A draft or closed meeting does not fire the reminder": the
	 * sweep filters on scheduled and nothing else.
	 *
	 * @return void
	 */
	public function testOnlyAScheduledMeetingMatchesTheReminder(): void {
		self::assertSame(['lifecycle' => 'scheduled'], self::rule(slug: 'meeting', rule: 'meetingStartingSoon')['trigger']['filter']);
	}//end testOnlyAScheduledMeetingMatchesTheReminder()

	/**
	 * Scenario "A new action item is assigned": created trigger, sent to the assignee.
	 *
	 * @return void
	 */
	public function testANewActionItemIsAssigned(): void {
		$rule = self::rule(slug: 'action-item', rule: 'actionItemAssignedToYou');

		self::assertSame(['type' => 'created'], $rule['trigger']);
		self::assertSame([['kind' => 'field', 'field' => 'assignee']], $rule['recipients']);
		self::assertPushedWithAnOpenAction(rule: $rule, subject: 'Assigned to you: {{title}}', message: 'This action item is in Decidiq. Open it?', action: 'Open action item');
	}//end testANewActionItemIsAssigned()

	/**
	 * Scenario "A decision enters the voting state".
	 *
	 * @return void
	 */
	public function testADecisionEnteringVotingRequestsAVote(): void {
		$rule = self::rule(slug: 'decision', rule: 'voteRequested');

		self::assertSame('updated', $rule['trigger']['type']);
		self::assertPushedWithAnOpenAction(rule: $rule, subject: 'Your vote is requested: {{title}}', message: 'This decision is in Decidiq. Open it?', action: 'Open decision');
	}//end testADecisionEnteringVotingRequestsAVote()

	/**
	 * Scenario "A non-voting lifecycle change does not request a vote": the
	 * condition matches lifecycle equals voting only.
	 *
	 * @return void
	 */
	public function testOnlyTheVotingStateRequestsAVote(): void {
		self::assertSame(
			['field' => 'lifecycle', 'operator' => 'equals', 'value' => 'voting'],
			self::rule(slug: 'decision', rule: 'voteRequested')['trigger']['condition']
		);
	}//end testOnlyTheVotingStateRequestsAVote()

	/**
	 * Scenarios "Existing meeting rules are preserved" and "Existing
	 * action-item rules are preserved": the earlier rules sit beside the new one.
	 *
	 * @return void
	 */
	public function testTheEarlierMeetingAndActionItemRulesStay(): void {
		foreach (['meeting' => ['meetingScheduled', 'meetingReminder', 'meetingStartingSoon'], 'action-item' => ['actionAssigned', 'actionOverdue', 'actionItemAssignedToYou']] as $slug => $keys) {
			$rules = MergedRegisterSchema::forSlug(slug: $slug)['x-openregister-notifications'];
			foreach ($keys as $key) {
				self::assertArrayHasKey($key, $rules, $slug . ' keeps ' . $key);
				self::assertNotSame([], $rules[$key]['trigger'], $slug . '.' . $key . ' still has its trigger');
			}
		}
	}//end testTheEarlierMeetingAndActionItemRulesStay()

	/**
	 * Scenario: Existing decision rules are preserved. voteRequested sits beside
	 * the earlier Decision rules, each still on its own trigger. The single
	 * outcomeEmitted rule has since become three outcome rules.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decidiq-push-notifications/spec.md
	 */
	public function testTheEarlierDecisionRulesStayBesideTheVoteRequest(): void {
		$rules = MergedRegisterSchema::forSlug(slug: 'decision')['x-openregister-notifications'];

		self::assertSame('created', $rules['decisionRecorded']['trigger']['type']);
		self::assertSame(['field' => 'lifecycle', 'operator' => 'equals', 'value' => 'proposed'], $rules['decisionProposed']['trigger']['condition']);
		self::assertSame(['field' => 'supersedes', 'operator' => 'changed'], $rules['decisionSuperseded']['trigger']['condition']);
		self::assertSame(['field' => 'repeals', 'operator' => 'changed'], $rules['decisionRepealed']['trigger']['condition']);
		foreach (['outcomeDecided' => 'decided', 'outcomeEnacted' => 'enacted', 'outcomeWithdrawn' => 'withdrawn'] as $key => $state) {
			self::assertSame(['field' => 'lifecycle', 'operator' => 'equals', 'value' => $state], $rules[$key]['trigger']['condition'], $key);
		}

		self::assertSame(['field' => 'lifecycle', 'operator' => 'equals', 'value' => 'voting'], $rules['voteRequested']['trigger']['condition']);
	}//end testTheEarlierDecisionRulesStayBesideTheVoteRequest()

	/**
	 * Scenario: A submitted motion is announced by decisionProposed. A motion is a
	 * Decision that moves from draft to proposed, so the rule fires on that update
	 * and tells the object's readers and the members group; there is no
	 * motionSubmitted rule that would also fire for drafts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md
	 */
	public function testDecisionProposedAnnouncesASubmittedMotion(): void {
		$rules = MergedRegisterSchema::forSlug(slug: 'decision')['x-openregister-notifications'];

		self::assertArrayNotHasKey('motionSubmitted', $rules);
		self::assertSame('updated', $rules['decisionProposed']['trigger']['type']);
		self::assertTrue($rules['decisionProposed']['enabled']);
		self::assertSame(
			[['kind' => 'object-acl', 'permission' => 'read'], ['kind' => 'groups', 'groups' => ['decidesk-members']]],
			$rules['decisionProposed']['recipients']
		);
	}//end testDecisionProposedAnnouncesASubmittedMotion()
}//end class
