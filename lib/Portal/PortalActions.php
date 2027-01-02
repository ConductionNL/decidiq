<?php

/**
 * Decidiq Portal Actions
 *
 * The create actions PortalContributionProvider offers a signed-in resident on
 * the portal: a reaction, a budget proposal, motion advice, and subscribing to
 * or unsubscribing from notifications. Extracted from PortalContributionProvider
 * to keep that class's method count under the project's PHPMD threshold.
 *
 * @category Portal
 * @package  OCA\Decidiq\Portal
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-citizen-create-actions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Portal;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * The resident's portal create actions, as portaliq reads them. Pure: no I/O.
 *
 * @spec openspec/specs/portal-citizen-create-actions/spec.md
 */
final class PortalActions {

	/**
	 * The instance-local receiver of the `answerWrittenRound` endpoint action.
	 *
	 * @var string
	 */
	public const ANSWER_WRITTEN_ROUND_ENDPOINT = '/index.php/apps/decidiq/api/portal/written-rounds/answer';

	/**
	 * The fields the portal's answer page prints, with their labels.
	 *
	 * @var array<string, string>
	 */
	private const ANSWER_PAGE_LABELS = [
		'decisionTitle' => 'Decision',
		'decisionText'  => 'Proposed decision',
		'body'          => 'Body',
		'deadline'      => 'Deadline',
		'answered'      => 'Answered',
		'myAnswer'      => 'Your answer',
		'result'        => 'Result',
	];

	/**
	 * The instance-local receiver of the `readWrittenRound` endpoint action.
	 *
	 * @var string
	 */
	public const READ_WRITTEN_ROUND_ENDPOINT = '/index.php/apps/decidiq/api/portal/written-rounds/read';

	/**
	 * The three `type: create` actions on the `citizen` manifest (see
	 * {@see citizenContribution()} for the documented whitelist/stamp/
	 * parentConstraint rationale, portal-citizen-create-actions
	 * REQ-DKPCA-001/002).
	 *
	 * `castMotionAdvice` (issue #1418, REQ-CAV-002) lets a resident give
	 * voor, tegen or onthoud on a motion whose advisory vote the griffie has
	 * opened. It asks for trust level substantial (DigiD or an equivalent),
	 * because one vote per person needs a verified person; the voter id is
	 * stamped from the subject and never sent by the client. The open motion,
	 * the value and the one vote per resident are enforced server side by
	 * PortalCreateOpenParentGuardListener, whatever path the vote arrives by.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 * @spec openspec/changes/archive/2026-10-10-participation-citizen-advisory-vote-on-motions/specs/citizen-participation/spec.md#requirement-req-cav-002-a-verified-resident-gives-one-advisory-vote-while-it-is-open
	 */
	public function citizenActions(): array {
		return [
			$this->createReactionAction(),
			$this->createBudgetProposalAction(),
			$this->castMotionAdviceAction(),
			...$this->subscriptionActions(),
		];

	}//end citizenActions()

	/**
	 * React to an open consultation; the reaction starts pending moderation.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function createReactionAction(): array {
		return [
			'id' => 'createReaction',
			'type' => 'create',
			'label' => 'React to this consultation',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'consultation-reaction',
			'scopeField' => 'submitterId',
			'minTrust' => 'low',
			'fields' => PortalFieldSets::REACTION_CREATE_FIELDS,
			'defaults' => [
				'moderationStatus' => 'pending',
				'submittedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			],
			'parentConstraint' => PortalFieldSets::OPEN_CONSULTATION,
		];

	}//end createReactionAction()

	/**
	 * Submit a proposal to a budget that takes submissions.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-citizen-create-actions/spec.md
	 */
	private function createBudgetProposalAction(): array {
		return [
			'id' => 'createBudgetProposal',
			'type' => 'create',
			'label' => 'Submit a budget proposal',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'budget-proposal',
			'scopeField' => 'submitter',
			'minTrust' => 'low',
			'fields' => PortalFieldSets::BUDGET_PROPOSAL_CREATE_FIELDS,
			'defaults' => [
				'status' => 'submitted',
			],
			'parentConstraint' => PortalFieldSets::BUDGET_IN_SUBMISSION,
		];

	}//end createBudgetProposalAction()

	/**
	 * Give one advisory vote on a motion open for advice; asks for a
	 * verified person (trust level substantial).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-10-10-participation-citizen-advisory-vote-on-motions/specs/citizen-participation/spec.md#requirement-req-cav-002-a-verified-resident-gives-one-advisory-vote-while-it-is-open
	 */
	private function castMotionAdviceAction(): array {
		return [
			'id' => 'castMotionAdvice',
			'type' => 'create',
			'label' => 'Give your advice on this motion',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'citizen-vote',
			'scopeField' => 'voterId',
			'minTrust' => 'substantial',
			'fields' => PortalFieldSets::ADVICE_CREATE_FIELDS,
			'defaults' => [
				'weight' => 1,
				'isProxy' => false,
				'castAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			],
			'parentConstraint' => PortalFieldSets::MOTION_OPEN_FOR_ADVICE,
		];

	}//end castMotionAdviceAction()

	/**
	 * Subscribe to agendas, papers, decisions and minutes per body, and stop again (REQ-PSD-001).
	 *
	 * The portal stamps subscriberRef from the signed-in subject; the client
	 * sends only the bodies, the kinds and how often. Stopping sets `active`
	 * to false and nothing else.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-001-anyone-can-subscribe-per-body-and-kind-and-choose-how-often
	 */
	private function subscriptionActions(): array {
		return [
			$this->subscribeAction(),
			$this->unsubscribeAction(),
		];

	}//end subscriptionActions()

	/**
	 * Follow bodies and kinds of publication; the subscription starts active.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-001-anyone-can-subscribe-per-body-and-kind-and-choose-how-often
	 */
	private function subscribeAction(): array {
		return [
			'id' => 'subscribeToPublications',
			'type' => 'create',
			'label' => 'Follow agendas and decisions',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'publication-subscription',
			'scopeField' => 'subscriberRef',
			'minTrust' => 'low',
			'fields' => PortalFieldSets::SUBSCRIBE_FIELDS,
			'defaults' => [
				'active' => true,
			],
		];

	}//end subscribeAction()

	/**
	 * Stop following: sets `active` to false and nothing else.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-001-anyone-can-subscribe-per-body-and-kind-and-choose-how-often
	 */
	private function unsubscribeAction(): array {
		return [
			'id' => 'unsubscribeFromPublications',
			'type' => 'update',
			'label' => 'Stop following',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'publication-subscription',
			'scopeField' => 'subscriberRef',
			'minTrust' => 'low',
			'fields' => ['active'],
			'set' => ['active' => false],
		];

	}//end unsubscribeAction()

	/**
	 * The member actions for a subject: `answerWrittenRound` for a session signed
	 * in with the member's own Nextcloud account, none for anyone else.
	 *
	 * @param array<string, mixed> $subject The resolved portal subject.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/portal-contribution/spec.md#requirement-declared-actions-only-and-one-member-action-for-written-rounds-req-dkport-006
	 */
	public function memberActions(array $subject): array {
		if (($subject['provider'] ?? '') !== 'nextcloud' || ($subject['subjectRef'] ?? '') === '') {
			return [];
		}

		return [$this->readWrittenRoundAction(), $this->answerWrittenRoundAction()];
	}//end memberActions()

	/**
	 * The member action: read the written round a member's own answer link is for.
	 *
	 * Same scope and token check as `answerWrittenRound`; it stores nothing and
	 * projects no other member's answer.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/portal-contribution/spec.md#requirement-a-member-answers-a-written-round-through-the-portal-req-dkport-007
	 */
	public function readWrittenRoundAction(): array {
		return [
			'id' => 'readWrittenRound',
			'label' => 'Read the written round',
			'endpoint' => self::READ_WRITTEN_ROUND_ENDPOINT,
			'method' => 'POST',
			'scopeClaim' => 'session.nextcloudUser',
			'minTrust' => 'low',
			'fields' => ['roundId', 'token'],
		];
	}//end readWrittenRoundAction()

	/**
	 * The member action: answer a written round through one's own answer link.
	 *
	 * Offered only to a session signed in with the member's own Nextcloud
	 * account. Portaliq resolves `session.nextcloudUser` from that session and
	 * signs it into the forward as the `nextcloudUser` claim, so the account
	 * never comes from the client; decidiq checks the token against it.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/portal-contribution/spec.md#requirement-declared-actions-only-and-one-member-action-for-written-rounds-req-dkport-006
	 */
	public function answerWrittenRoundAction(): array {
		return [
			'id' => 'answerWrittenRound',
			'label' => 'Answer the written round',
			'endpoint' => self::ANSWER_WRITTEN_ROUND_ENDPOINT,
			'method' => 'POST',
			'scopeClaim' => 'session.nextcloudUser',
			'minTrust' => 'low',
			'fields' => ['roundId', 'token', 'value'],
			'fieldConfigs' => ['value' => $this->answerValueConfig()],
			'answerLink' => $this->answerLinkDeclaration(),
		];
	}//end answerWrittenRoundAction()

	/**
	 * The answer field: its four options and their labels.
	 *
	 * @return array<string, mixed>
	 */
	private function answerValueConfig(): array {
		return [
			'label' => 'Your answer',
			'required' => true,
			'options' => ['for', 'against', 'abstain', 'objection'],
			'optionLabels' => ['for' => 'Confirm', 'against' => 'Refuse', 'abstain' => 'Abstain', 'objection' => 'Ask for a meeting'],
		];
	}//end answerValueConfig()

	/**
	 * The portal answer link: the path of the mailed link, its values, the read action and the fields the page prints.
	 *
	 * @return array<string, mixed>
	 */
	private function answerLinkDeclaration(): array {
		$show = [];
		foreach (self::ANSWER_PAGE_LABELS as $field => $label) {
			$show[] = ['field' => $field, 'label' => $label];
		}

		return ['path' => 'written-answer', 'params' => ['roundId', 'token'], 'read' => 'readWrittenRound', 'show' => $show];
	}//end answerLinkDeclaration()
}//end class
