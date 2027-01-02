<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 VotingRoundPanel component — embedded in MotionDetail and AmendmentDetail.
 Shows the current open voting round, vote casting, live tally, proxy controls, and results.
 @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6
-->
<template>
	<CnDetailCard :title="t('decidiq', 'Voting round')">
		<!-- Loading state -->
		<p v-if="loading" class="decidiq-empty">
			{{ t('decidiq', 'Loading…') }}
		</p>

		<!-- No round yet — chair can open one -->
		<!-- @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.3 -->
		<template v-else-if="!currentRound">
			<p class="decidiq-empty">
				{{ t('decidiq', 'No active voting round.') }}
			</p>
			<NcButton
				v-if="motionLifecycle === 'deliberating' && permissions.canOpen"
				variant="primary"
				:disabled="!meetingId"
				:title="
					!meetingId
						? t(
								'decidiq',
								'No meeting linked, the voting round cannot be opened',
							)
						: undefined
				"
				@click="showOpenRoundDialog = true">
				{{ t('decidiq', 'Open voting round') }}
			</NcButton>

			<!-- Open round dialog -->
			<div
				v-if="showOpenRoundDialog"
				class="decidiq-dialog"
				role="dialog"
				:aria-label="t('decidiq', 'Open voting round')">
				<h3>{{ t('decidiq', 'Open voting round') }}</h3>
				<label for="votingMethod">{{ t('decidiq', 'Voting method') }}</label>
				<!-- Only the methods the meeting's body allows (bod-14) -->
				<!-- @spec openspec/changes/archive/2026-11-20-capability-rows-get-requirements/specs/meeting-management/spec.md#requirement-a-body-limits-which-voting-methods-its-meetings-may-use -->
				<select id="votingMethod" v-model="newRound.votingMethod">
					<option
						v-for="method in allowedMethods"
						:key="method"
						:value="method">
						{{ methodLabels[method] }}
					</option>
				</select>
				<!-- Options of a ranked round (REQ-PRF-001, issue #1419) -->
				<!-- @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice -->
				<fieldset
					v-if="newRound.votingMethod === 'ranked-choice'"
					class="decidiq-ranked-options"
					data-testid="ranked-options-editor">
					<legend>{{ t('decidiq', 'Options to rank') }}</legend>
					<div
						v-for="(option, index) in newRound.options"
						:key="index"
						class="decidiq-ranked-options__row">
						<NcTextField
							v-model="option.label"
							:label="
								t('decidiq', 'Option {number}', {
									number: index + 1,
								})
							"
							:data-testid="`ranked-option-${index}`" />
						<NcSelect
							:modelValue="personPickFor(option)"
							:options="personOptions"
							:loading="loadingPeople"
							:inputLabel="
								t(
									'decidiq',
									'Person for option {number} (optional)',
									{
										number: index + 1,
									},
								)
							"
							:data-testid="`ranked-option-person-${index}`"
							@update:modelValue="
								(pick) =>
									newRound.options.splice(
										index,
										1,
										pickPerson(option, pick),
									)
							" />
						<NcButton
							variant="tertiary"
							:aria-label="
								t('decidiq', 'Remove option {number}', {
									number: index + 1,
								})
							"
							:disabled="newRound.options.length <= 2"
							@click="newRound.options.splice(index, 1)">
							{{ t('decidiq', 'Remove') }}
						</NcButton>
					</div>
					<NcButton
						variant="secondary"
						data-testid="ranked-option-add"
						:disabled="newRound.options.length >= 20"
						@click="newRound.options.push({ label: '' })">
						{{ t('decidiq', 'Add option') }}
					</NcButton>
				</fieldset>
				<label>
					<input v-model="newRound.isSecret" type="checkbox" />
					{{ t('decidiq', 'Secret ballot') }}
				</label>
				<!-- Configurable voting rules (voting-system spec) -->
				<!-- @spec openspec/specs/voting-system/spec.md -->
				<label for="voteThreshold">{{
					t('decidiq', 'Vote threshold')
				}}</label>
				<select
					id="voteThreshold"
					v-model="newRound.voteThreshold"
					data-testid="vote-threshold-select">
					<option value="">
						{{ t('decidiq', "The body's rule") }}
					</option>
					<option
						v-for="value in voteThresholdOptions"
						:key="value"
						:value="value">
						{{ labels.voteThreshold[value] }}
					</option>
				</select>
				<label for="abstentionHandling">{{
					t('decidiq', 'Abstention handling')
				}}</label>
				<select
					id="abstentionHandling"
					v-model="newRound.abstentionHandling"
					data-testid="abstention-handling-select">
					<option value="">
						{{ t('decidiq', "The body's rule") }}
					</option>
					<option
						v-for="value in abstentionModeOptions"
						:key="value"
						:value="value">
						{{ labels.abstentionHandling[value] }}
					</option>
				</select>
				<label for="tieBreakRule">{{
					t('decidiq', 'Tie-break rule')
				}}</label>
				<select
					id="tieBreakRule"
					v-model="newRound.tieBreakRule"
					data-testid="tie-break-rule-select">
					<option value="">
						{{ t('decidiq', "The body's rule") }}
					</option>
					<option
						v-for="value in openTieBreakRuleOptions"
						:key="value"
						:value="value">
						{{ labels.tieBreakRule[value] }}
					</option>
				</select>
				<p v-if="revoteOfRoundId" class="decidiq-revote-notice">
					{{
						t(
							'decidiq',
							'This round is the single permitted revote of the tied round.',
						)
					}}
				</p>
				<!-- Who may vote (REQ-VGP-002): the body, or one of its voting groups -->
				<label for="votingGroup">{{ t('decidiq', 'Who may vote') }}</label>
				<select
					id="votingGroup"
					v-model="newRound.votingGroup"
					data-testid="voting-group-choice">
					<option value="">
						{{ t('decidiq', 'All members of the body') }}
					</option>
					<option
						v-for="group in votingGroupChoices"
						:key="group.id"
						:value="group.id">
						{{ group.name }} ({{ group.memberCount }})
					</option>
				</select>
				<label for="closedAt">{{
					t('decidiq', 'Closing time (optional)')
				}}</label>
				<input
					id="closedAt"
					v-model="newRound.closedAt"
					type="datetime-local" />
				<p v-if="openRoundError" class="decidiq-error" role="alert">
					{{ openRoundError }}
				</p>
				<div class="decidiq-dialog-actions">
					<NcButton
						variant="primary"
						:disabled="openingRound"
						@click="openRound">
						{{ t('decidiq', 'Open') }}
					</NcButton>
					<NcButton @click="showOpenRoundDialog = false">
						{{ t('decidiq', 'Cancel') }}
					</NcButton>
				</div>
			</div>
		</template>

		<!-- Active or closed round -->
		<template v-else>
			<!-- The chair shows the round on the public projector page (REQ-LVP-005) -->
			<NcButton
				v-if="
					isRoundOpen
					&& roundId
					&& permissions.canClose
					&& !projectionShown
					&& currentRound.projectionPublished !== true
				"
				variant="tertiary"
				data-testid="show-on-projector"
				@click="showOnProjector">
				{{ t('decidiq', 'Show on projector') }}
			</NcButton>
			<!-- Copy the public projector link while the round is open (REQ-LVP-001) -->
			<NcButton
				v-if="isRoundOpen && roundId && permissions.canClose"
				variant="tertiary"
				data-testid="copy-projection-link"
				@click="copyProjectionLink">
				{{ t('decidiq', 'Copy projection link') }}
			</NcButton>
			<!-- Who the chosen voting group left out (REQ-VGP-005) -->
			<p
				v-if="leftOutNames.length > 0"
				class="decidiq-notice"
				role="status"
				data-testid="voting-group-left-out">
				{{
					t(
						'decidiq',
						'Left out because they are no longer active members: {names}',
						{ names: leftOutNames.join(', ') },
					)
				}}
			</p>
			<!-- Show-of-hands entry (chair/secretary when round is open) -->
			<!-- @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.6 -->
			<div
				v-if="isRoundOpen && currentRound.votingMethod === 'show-of-hands'"
				class="decidiq-show-of-hands">
				<h4>{{ t('decidiq', 'Save show-of-hands result') }}</h4>
				<label for="showFor">{{ t('decidiq', 'For') }}</label>
				<input
					id="showFor"
					v-model.number="showOfHands.for"
					type="number"
					min="0"
					:aria-label="t('decidiq', 'Votes for')" />
				<label for="showAgainst">{{ t('decidiq', 'Against') }}</label>
				<input
					id="showAgainst"
					v-model.number="showOfHands.against"
					type="number"
					min="0"
					:aria-label="t('decidiq', 'Votes against')" />
				<label for="showAbstain">{{ t('decidiq', 'Abstain') }}</label>
				<input
					id="showAbstain"
					v-model.number="showOfHands.abstain"
					type="number"
					min="0"
					:aria-label="t('decidiq', 'Abstentions')" />
				<NcButton variant="primary" @click="saveShowOfHands">
					{{ t('decidiq', 'Save result') }}
				</NcButton>
				<!-- The server's refusal (counts above the attendance, #302) is shown, never swallowed. -->
				<p
					v-if="showOfHandsError"
					class="decidiq-error"
					role="alert"
					data-testid="show-of-hands-error">
					{{ showOfHandsError }}
				</p>
			</div>

			<!-- Vote casting buttons -->
			<!-- @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.1 -->
			<!-- Ranked ballot (REQ-PRF-002, issue #1419) -->
			<!-- @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-002-members-rank-candidates-in-order-of-preference-when-voting -->
			<!-- Proxy holder: cast the vote they were given (vot-10, #1377) -->
			<!-- @spec openspec/specs/voting-system/spec.md -->
			<div
				v-if="
					isRoundOpen
					&& heldProxies.length > 0
					&& currentRound.votingMethod !== 'show-of-hands'
				"
				class="decidiq-proxy-target">
				<label for="decidiqCastingFor">{{
					t('decidiq', 'Vote on behalf of')
				}}</label>
				<select id="decidiqCastingFor" v-model="castingFor">
					<option value="">
						{{ t('decidiq', 'Myself') }}
					</option>
					<option
						v-for="proxy in heldProxies"
						:key="proxy.participantId"
						:value="proxy.participantId">
						{{ proxy.displayName }}
					</option>
				</select>
			</div>

			<template v-if="isRoundOpen && isRankedRound && !targetVoted">
				<RankedBallot
					:options="currentRound.options || []"
					:busy="castingRanking"
					@submit="castRanking" />
				<p v-if="castVoteError" class="decidiq-error" role="alert">
					{{ castVoteError }}
				</p>
			</template>

			<div
				v-if="
					isRoundOpen
					&& currentRound.votingMethod !== 'show-of-hands'
					&& !isRollCallRound
					&& !isRankedRound
					&& (!targetVoted || !castingFor)
				"
				class="decidiq-vote-buttons">
				<!-- Proxy notice -->
				<p v-if="castingFor" class="decidiq-proxy-notice">
					{{
						t('decidiq', 'You are voting on behalf of: {name}', {
							name: castingForName,
						})
					}}
				</p>
				<!-- The member's own vote stays open to change until the round closes (REQ-VCT-001); the chosen option is marked in text and aria-pressed, never by colour alone (REQ-VCT-005). -->
				<!-- @spec openspec/specs/vote-casting/spec.md#requirement-req-vct-005-wcag-aa-vote-casting-interface -->
				<NcButton
					v-for="choice in voteChoices"
					:key="choice.value"
					:variant="choice.variant"
					class="decidiq-vote-btn"
					:aria-label="choice.ariaLabel"
					:aria-pressed="
						!castingFor && ownVote === choice.value ? 'true' : 'false'
					"
					:data-testid="`vote-${choice.value}`"
					@click="castVote(choice.value)">
					{{
						!castingFor && ownVote === choice.value
							? `✓ ${choice.label}`
							: choice.label
					}}
				</NcButton>
				<p v-if="castVoteError" class="decidiq-error" role="alert">
					{{ castVoteError }}
				</p>
			</div>

			<!-- A roll call: members do not cast, the chair or secretary records each choice by name -->
			<!-- @spec openspec/changes/archive/2026-11-24-voting-named-paper-vote-entry/specs/vote-casting/spec.md#requirement-req-npv-001-a-chair-opens-a-roll-call-round-whose-votes-are-recorded-by-name -->
			<p
				v-if="isRoundOpen && isRollCallRound"
				class="decidiq-roll-call-notice"
				role="status"
				data-testid="roll-call-notice">
				{{
					t(
						'decidiq',
						'A roll call is in progress. The chair or the secretary records each vote by name.',
					)
				}}
			</p>
			<NcButton
				v-if="isRoundOpen && isRollCallRound && permissions.canEnterTally"
				variant="primary"
				data-testid="recorded-votes-open"
				@click="showRecordedVotes = true">
				{{ t('decidiq', 'Record votes by name') }}
			</NcButton>
			<RecordedVotesModal
				v-if="showRecordedVotes"
				:roundId="roundId"
				:participants="participants"
				@recorded="fetchCurrentRound"
				@close="showRecordedVotes = false" />

			<!-- Vote confirmation message -->
			<p v-if="voteCast" class="decidiq-vote-confirmed" role="status">
				{{ t('decidiq', 'Your vote has been recorded.') }}
				<span v-if="ownVoteLabel" data-testid="own-vote">
					{{
						t('decidiq', 'Your vote: {choice}', { choice: ownVoteLabel })
					}}
				</span>
			</p>
			<p
				v-for="name in proxyVotesCastNames"
				:key="name"
				class="decidiq-vote-confirmed"
				role="status">
				{{
					t(
						'decidiq',
						'Your vote on behalf of {name} has been recorded.',
						{ name },
					)
				}}
			</p>

			<!-- Live tally (chair/secretary see full tally; members see only total count) -->
			<!-- @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.2 -->
			<div v-if="isRoundOpen" class="decidiq-tally">
				<p>
					{{
						t('decidiq', 'Cast: {cast} / {total}', {
							cast: tallyTotal,
							total: eligibleVoters,
						})
					}}
				</p>
				<p v-if="distribution" data-testid="ballot-distribution">
					{{
						t('decidiq', 'Invited: {invited} / Voted: {voted}', {
							invited: distribution.invited,
							voted: distribution.voted,
						})
					}}
				</p>
				<NcButton
					v-if="isChairOrSecretary"
					data-testid="send-reminder"
					:disabled="reminderCoolingDown"
					@click="sendReminder">
					{{ t('decidiq', 'Send reminder') }}
				</NcButton>
				<template v-if="isChairOrSecretary && !isRankedRound">
					<p>
						{{
							t(
								'decidiq',
								'For: {for}, against: {against}, abstain: {abstain}',
								{
									for: openSplit.votesFor,
									against: openSplit.votesAgainst,
									abstain: openSplit.votesAbstain,
								},
							)
						}}
					</p>
				</template>
				<!-- Active voting rules + computed base (voting-system spec) -->
				<!-- @spec openspec/specs/voting-system/spec.md -->
				<p class="decidiq-rules" data-testid="active-voting-rules">
					{{ activeRulesSummary }}
				</p>
			</div>

			<!-- Proxy management — proxy grant/revoke is enforced by the backend -->
			<!-- @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-7 -->
			<div class="decidiq-proxy">
				<NcButton
					v-if="!activeProxy"
					variant="secondary"
					@click="showProxyDialog = true">
					{{ t('decidiq', 'Grant proxy') }}
				</NcButton>
				<NcButton v-if="activeProxy" variant="error" @click="revokeProxy">
					{{ t('decidiq', 'Revoke proxy') }}
				</NcButton>
				<div
					v-if="showProxyDialog"
					class="decidiq-dialog"
					role="dialog"
					:aria-label="t('decidiq', 'Grant proxy')">
					<h4>{{ t('decidiq', 'Grant proxy to') }}</h4>
					<!--
						A placeholder is not a label: it is not exposed as the
						input's accessible name, and it disappears the moment the
						user types, so the field loses its only description
						exactly when a screen-reader user is filling it in (WCAG
						3.3.2 Labels or Instructions, 4.1.2 Name Role Value).
						NcTextField carries a real <label for> association, which
						is why it is used here rather than an aria-label bolted
						onto a raw <input> — it is also the idiom the rest of
						this repo already uses.
					-->
					<NcTextField
						v-model="proxyToId"
						:label="t('decidiq', 'Participant UUID')"
						:placeholder="t('decidiq', 'Participant UUID')" />
					<div class="decidiq-dialog-actions">
						<NcButton variant="primary" @click="grantProxy">
							{{ t('decidiq', 'Grant') }}
						</NcButton>
						<NcButton @click="showProxyDialog = false">
							{{ t('decidiq', 'Cancel') }}
						</NcButton>
					</div>
					<p v-if="proxyError" class="decidiq-error" role="alert">
						{{ proxyError }}
					</p>
				</div>
			</div>

			<!-- A named vote taken on paper, entered by the chair or the secretary (board DcEnterVotes). -->
			<NcButton
				v-if="isRoundOpen && isChairOrSecretary && canEnterPaperVotes"
				data-testid="record-votes-open"
				@click="showRecordVotes = true">
				{{ t('decidiq', 'Enter paper votes') }}
			</NcButton>
			<RecordVotesDialog
				v-if="showRecordVotes"
				:roundId="roundId"
				:participants="participants"
				@recorded="fetchCurrentRound"
				@close="showRecordVotes = false" />

			<!-- Close round button (chair/secretary) -->
			<!-- @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.4 -->
			<NcButton
				v-if="isRoundOpen && isChairOrSecretary"
				variant="error"
				@click="confirmCloseRound = true">
				{{ t('decidiq', 'Close voting round') }}
			</NcButton>
			<div v-if="confirmCloseRound" class="decidiq-dialog" role="dialog">
				<p>
					{{
						n(
							'decidiq',
							'Close voting round? {notVoted} of {total} members has not voted yet.',
							'Close voting round? {notVoted} of {total} members have not voted yet.',
							participantCount - tallyTotal,
							{
								notVoted: participantCount - tallyTotal,
								total: participantCount,
							},
						)
					}}
				</p>
				<div class="decidiq-dialog-actions">
					<NcButton variant="error" @click="closeRound">
						{{ t('decidiq', 'Close') }}
					</NcButton>
					<NcButton @click="confirmCloseRound = false">
						{{ t('decidiq', 'Cancel') }}
					</NcButton>
				</div>
			</div>

			<!-- Result display (closed rounds) -->
			<!-- @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.5 -->
			<div v-if="!isRoundOpen && currentRound.result" class="decidiq-result">
				<p>
					<strong>{{ t('decidiq', 'Result:') }}</strong>
					<CnStatusBadge
						:label="resultLabel"
						:colorKey="currentRound.result"
						:colorMap="{ adopted: 'success', rejected: 'error' }" />
				</p>
				<!-- @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-004-ranked-results-are-displayed-as-a-ranking-table -->
				<RankedResultsCard v-if="isRankedRound" :round="currentRound" />
				<p v-else>
					{{
						t(
							'decidiq',
							'For: {for}, against: {against}, abstain: {abstain}',
							{
								for: currentRound.votesFor || 0,
								against: currentRound.votesAgainst || 0,
								abstain: currentRound.votesAbstain || 0,
							},
						)
					}}
				</p>
				<!-- Active rules + computed base shown with the result (voting-system spec) -->
				<!-- @spec openspec/specs/voting-system/spec.md -->
				<p class="decidiq-rules" data-testid="result-voting-rules">
					{{ activeRulesSummary }}
				</p>
				<p
					v-if="currentRound.chairCastingVote"
					class="decidiq-rules"
					data-testid="chair-casting-recorded">
					{{
						t(
							'decidiq',
							"Tie resolved by the chair's casting vote: {value}",
							{ value: currentRound.chairCastingVote },
						)
					}}
				</p>

				<!-- Tied round: chair casting vote (tieBreakRule = chair-decides) -->
				<!-- @spec openspec/specs/voting-system/spec.md -->
				<div
					v-if="
						currentRound.result === 'tied'
						&& activeRules.tieBreakRule === 'chair-decides'
						&& permissions.canCastChairVote
					"
					class="decidiq-chair-casting"
					data-testid="chair-casting-controls">
					<p>
						{{
							t(
								'decidiq',
								'The vote is tied. As chair you must resolve it with a casting vote.',
							)
						}}
					</p>
					<NcButton variant="primary" @click="castChairVote('for')">
						{{ t('decidiq', 'Casting vote: for') }}
					</NcButton>
					<NcButton variant="error" @click="castChairVote('against')">
						{{ t('decidiq', 'Casting vote: against') }}
					</NcButton>
					<p v-if="chairCastingError" class="decidiq-error" role="alert">
						{{ chairCastingError }}
					</p>
				</div>

				<!-- Tied round: single permitted revote (tieBreakRule = revote) -->
				<!-- @spec openspec/specs/voting-system/spec.md -->
				<div
					v-if="
						currentRound.result === 'tied'
						&& activeRules.tieBreakRule === 'revote'
						&& isChairOrSecretary
					"
					class="decidiq-revote"
					data-testid="revote-controls">
					<p>
						{{
							t(
								'decidiq',
								'The vote is tied. The round may be reopened once for a revote.',
							)
						}}
					</p>
					<NcButton variant="primary" @click="startRevote">
						{{ t('decidiq', 'Reopen round (revote)') }}
					</NcButton>
				</div>

				<NcButton
					v-if="isChairOrSecretary"
					variant="secondary"
					@click="publishToOri">
					{{ t('decidiq', 'Publish to ORI') }}
				</NcButton>
				<p v-if="oriStatus" class="decidiq-ori-status">
					{{ oriStatusLabel }}
				</p>
			</div>

			<!-- Revote open dialog (reuses the rule selectors with the tied round's rules prefilled) -->
			<div
				v-if="showOpenRoundDialog && revoteOfRoundId"
				class="decidiq-dialog"
				role="dialog"
				:aria-label="t('decidiq', 'Reopen round (revote)')">
				<h3>{{ t('decidiq', 'Reopen round (revote)') }}</h3>
				<p>
					{{
						t(
							'decidiq',
							'This round is the single permitted revote of the tied round.',
						)
					}}
				</p>
				<p v-if="openRoundError" class="decidiq-error" role="alert">
					{{ openRoundError }}
				</p>
				<div class="decidiq-dialog-actions">
					<NcButton
						variant="primary"
						:disabled="openingRound"
						@click="openRound">
						{{ t('decidiq', 'Open') }}
					</NcButton>
					<NcButton @click="cancelRevote">
						{{ t('decidiq', 'Cancel') }}
					</NcButton>
				</div>
			</div>
		</template>
	</CnDetailCard>
</template>

<script>
import { CnDetailCard, CnStatusBadge } from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcSelect, NcTextField } from '@nextcloud/vue'
import RecordVotesDialog from '../dialogs/RecordVotesDialog.vue'
import RecordedVotesModal from '../modals/RecordedVotesModal.vue'
import RankedBallot from './RankedBallot.vue'
import RankedResultsCard from './RankedResultsCard.vue'
import { useObjectStore } from '../store/store.js'
import { eligibleCount } from '../utils/conflicts.js'
import { isRollCall } from '../utils/namedVotes.js'
import { matching, relationFilterFor } from '../utils/objectRelations.js'
import {
	nextCastTarget,
	NO_PROXIES,
	proxiesPath,
	proxyCastFields,
	readProxies,
} from '../utils/proxyVoting.js'
import { pickPerson, rankedOptionsFrom } from '../utils/rankedBallot.js'
import {
	excludedMemberNames,
	meetingBodyId,
	votingGroupChoices,
} from '../utils/votingGroups.js'
import {
	allowedVotingMethods,
	startingVotingMethod,
	VOTING_METHODS,
} from '../utils/votingMethods.js'
import {
	chosenRules,
	NO_VOTING_PERMISSIONS,
	readVotingPermissions,
	votingPermissionsPath,
	votingRoundBody,
} from '../utils/votingPermissions.js'
import {
	ABSTENTION_MODES,
	effectiveRules,
	ruleLabels,
	thresholdBase,
	TIE_BREAK_RULES,
	VOTE_THRESHOLDS,
} from '../utils/votingRules.js'
import { ensureRelationType } from './tabs/useRelationStore.js'

/**
 * The fetch options of a JSON read. A read carries the request token too:
 * Nextcloud answers a cookie-signed request without it with 412 on every
 * route that does not opt out of the CSRF check, which hid the chair's open
 * control (the panel fails closed).
 *
 * @return {object} The fetch options.
 */
function readRequest() {
	return {
		headers: {
			Accept: 'application/json',
			requesttoken: OC.requestToken,
		},
	}
}

/**
 * The fetch options of a JSON write to the voting round API.
 *
 * @param {string} method POST or DELETE.
 * @param {object} [body] The request body; none when left out.
 * @return {object} The fetch options.
 */
function jsonRequest(method, body) {
	const init = {
		method,
		headers: {
			'Content-Type': 'application/json',
			requesttoken: OC.requestToken,
		},
	}
	if (body !== undefined) init.body = JSON.stringify(body)
	return init
}

export default {
	name: 'VotingRoundPanel',
	components: {
		CnDetailCard,
		CnStatusBadge,
		NcButton,
		NcSelect,
		NcTextField,
		RankedBallot,
		RankedResultsCard,
		RecordVotesDialog,
		RecordedVotesModal,
	},

	props: {
		// The subject's id: a motion, or an amendment when subjectType is
		// 'amendment' (the server names it motionId for both).
		motionId: { type: String, required: true },
		motionLifecycle: { type: String, default: '' },
		meetingId: { type: String, default: '' },
		/** The agenda item the motion is tabled under: its recusals count too (bod-10) */
		agendaItemId: { type: String, default: '' },
		subjectType: {
			type: String,
			default: 'motion',
			validator: (value) => ['motion', 'amendment'].includes(value),
		},
	},

	/** @spec exclude setup() only wires the shared object + settings store refs; no domain logic */
	setup() {
		const objectStore = useObjectStore()
		return { objectStore }
	},

	data() {
		return {
			loading: false,
			// True once the chair showed this round on the projector page.
			projectionShown: false,
			currentRound: null,
			voteCast: false,
			// The value of the member's own last cast in this round ('' until cast).
			ownVote: '',
			showOfHandsError: null,
			castVoteError: null,
			showOpenRoundDialog: false,
			openingRound: false,
			openRoundError: null,
			confirmCloseRound: false,
			showProxyDialog: false,
			proxyToId: '',
			proxyError: null,
			activeProxy: null,
			// Proxies the user holds on this round, and who the next vote is
			// for: '' is the user's own vote, else a delegator UUID (#1377).
			heldProxies: [],
			castingFor: '',
			proxyVotesCast: [],
			oriStatus: null,
			showOfHands: { for: 0, against: 0, abstain: 0 },
			// Every method until the meeting's body says otherwise (bod-14).
			allowedMethods: [...VOTING_METHODS],
			newRound: {
				votingMethod: 'for-against-abstain',
				isSecret: false,
				closedAt: '',
				// Empty means "the body's rule": the server fills it from the
				// meeting's governance body (meeting-rules-from-body-and-type).
				voteThreshold: '',
				abstentionHandling: '',
				tieBreakRule: '',
				options: [{ label: '' }, { label: '' }],
				// Empty means every member of the body may vote (REQ-VGP-002).
				votingGroup: '',
			},

			// The meeting body's active voting groups, for the open-round dialog.
			votingGroupChoices: [],
			// The members the chosen group left out when the round opened (REQ-VGP-005).
			leftOutNames: [],

			personOptions: [],
			loadingPeople: false,

			revoteOfRoundId: null,
			castingRanking: false,
			chairCastingError: null,
			pollInterval: null,
			// The server's running count of the open round (vot-14): the
			// round's own counts are written only on close.
			liveTally: null,
			// Invited and voted counts of the open round, and the end of the 60 second reminder pause.
			distribution: null,
			reminderCoolingDown: false,
			participantCount: 0,
			participants: [],
			showRecordVotes: false,
			showRecordedVotes: false,
			declarations: [],
			// The server's answer on which controls this user may use
			// (REQ-VCR-002); every control hidden until it arrives.
			permissions: { ...NO_VOTING_PERMISSIONS },
		}
	},

	computed: {
		/**
		 * The closed round's result in words. CnStatusBadge shows its `label`;
		 * the `status` it was given is no prop of it, so the result line read
		 * "Result:" with nothing after it.
		 *
		 * @return {string}
		 * @spec openspec/specs/voting-round-management/spec.md
		 */
		resultLabel() {
			const labels = {
				adopted: this.t('decidiq', 'Adopted'),
				rejected: this.t('decidiq', 'Rejected'),
				tied: this.t('decidiq', 'Tied'),
				invalid: this.t('decidiq', 'Invalid'),
			}
			const result = this.currentRound?.result || ''
			return labels[result] || result
		},

		/**
		 * The three options of a for-against-abstain ballot.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/vote-casting/spec.md#requirement-req-vct-001-participant-casts-a-vote-in-an-open-votinground
		 */
		voteChoices() {
			return [
				{
					value: 'for',
					variant: 'primary',
					label: this.t('decidiq', 'For'),
					ariaLabel: this.t('decidiq', 'Vote for'),
				},
				{
					value: 'against',
					variant: 'error',
					label: this.t('decidiq', 'Against'),
					ariaLabel: this.t('decidiq', 'Vote against'),
				},
				{
					value: 'abstain',
					variant: 'secondary',
					label: this.t('decidiq', 'Abstain'),
					ariaLabel: this.t('decidiq', 'Abstain'),
				},
			]
		},

		/**
		 * @return {string} The label of the member's own vote, '' before a cast.
		 * @spec openspec/specs/vote-casting/spec.md#requirement-req-vct-005-wcag-aa-vote-casting-interface
		 */
		ownVoteLabel() {
			const choice = this.voteChoices.find((c) => c.value === this.ownVote)
			return choice ? choice.label : ''
		},

		/**
		 * Whether the vote the user is about to cast was already cast.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/voting-system/spec.md
		 */
		targetVoted() {
			if (this.castingFor) {
				return this.proxyVotesCast.includes(this.castingFor)
			}
			return this.voteCast
		},

		/**
		 * @return {string} Display name of the delegator voted for.
		 * @spec openspec/specs/voting-system/spec.md
		 */
		castingForName() {
			return this.delegatorName(this.castingFor)
		},

		/**
		 * @return {Array<string>} Names of the delegators already voted for.
		 * @spec openspec/specs/voting-system/spec.md
		 */
		proxyVotesCastNames() {
			return this.proxyVotesCast.map((id) => this.delegatorName(id))
		},

		/**
		 * The name of each voting method, as the panel lists it.
		 *
		 * @return {Record<string, string>}
		 * @spec openspec/changes/archive/2026-11-20-capability-rows-get-requirements/specs/meeting-management/spec.md#requirement-a-body-limits-which-voting-methods-its-meetings-may-use
		 */
		methodLabels() {
			return {
				'for-against-abstain': this.t('decidiq', 'For / Against / Abstain'),
				'show-of-hands': this.t('decidiq', 'Show of hands'),
				weighted: this.t('decidiq', 'Weighted vote'),
				'roll-call': this.t('decidiq', 'Roll call, recorded by name'),
				'ranked-choice': this.t(
					'decidiq',
					'Ranked preference (Borda count)',
				),
			}
		},

		/**
		 * The members who may vote: participants minus those recused on the
		 * motion or its agenda item (bod-10).
		 *
		 * @return {number}
		 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
		 */
		eligibleVoters() {
			return eligibleCount(this.participantCount, this.declarations, [
				this.motionId,
				this.agendaItemId,
			])
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.1 */
		roundId() {
			if (!this.currentRound) return null
			return this.currentRound.id || this.currentRound.uuid || null
		},

		/**
		 * Whether a paper vote can be entered: a named for/against/abstain
		 * round, not a show of hands, a ranked or a secret one.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-24-voting-named-paper-vote-entry/specs/vote-casting/spec.md#requirement-req-npv-001-a-chair-opens-a-roll-call-round-whose-votes-are-recorded-by-name
		 */
		canEnterPaperVotes() {
			const round = this.currentRound || {}
			return (
				round.votingMethod !== 'show-of-hands'
				&& !isRollCall(round)
				&& !this.isRankedRound
				&& round.isSecret !== true
			)
		},

		/**
		 * Whether the current round is a roll call, whose votes the chair or
		 * the secretary records by name.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-24-voting-named-paper-vote-entry/specs/vote-casting/spec.md#requirement-req-npv-001-a-chair-opens-a-roll-call-round-whose-votes-are-recorded-by-name
		 */
		isRollCallRound() {
			return isRollCall(this.currentRound)
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.1 */
		isRoundOpen() {
			if (!this.currentRound) return false
			if (!this.currentRound.openedAt) return false
			const closedAt = this.currentRound.closedAt
			if (closedAt && new Date(closedAt) <= new Date()) return false
			return true
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.2 */
		tallyTotal() {
			if (!this.currentRound) return 0
			if (this.currentLiveTally) return this.currentLiveTally.cast || 0
			return (
				(this.currentRound.votesFor || 0)
				+ (this.currentRound.votesAgainst || 0)
				+ (this.currentRound.votesAbstain || 0)
			)
		},

		/**
		 * The live tally, when it belongs to the displayed open round.
		 *
		 * @return {object|null} The server's running count, or null
		 * @spec openspec/specs/voting-system/spec.md
		 */
		currentLiveTally() {
			if (!this.isRoundOpen || !this.liveTally) return null
			// A show-of-hands round has no vote objects to count: its split is the
			// totals the chair saved on the round itself (REQ-VCT-003).
			if (this.currentRound?.votingMethod === 'show-of-hands') return null
			return this.liveTally.roundId === this.roundId ? this.liveTally : null
		},

		/**
		 * The for / against / abstain split shown while the round is open. The
		 * server returns it to the chair and secretary only.
		 *
		 * @return {{votesFor: number, votesAgainst: number, votesAbstain: number}}
		 * @spec openspec/specs/voting-system/spec.md
		 */
		openSplit() {
			const source = this.currentLiveTally || this.currentRound || {}
			return {
				votesFor: source.votesFor || 0,
				votesAgainst: source.votesAgainst || 0,
				votesAbstain: source.votesAbstain || 0,
			}
		},

		/**
		 * Chair or secretary of this round's meeting, as the server answers it.
		 *
		 * @return {boolean} True when the close, split, revote and publish controls show.
		 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vcr-001-the-meetings-chair-and-secretary-see-the-voting-controls
		 */
		isChairOrSecretary() {
			return this.permissions.canClose
		},

		/** Rule enum option lists for the open-round dialog. @spec openspec/specs/voting-system/spec.md */
		voteThresholdOptions() {
			return VOTE_THRESHOLDS
		},

		/** @spec openspec/specs/voting-system/spec.md */
		abstentionModeOptions() {
			return ABSTENTION_MODES
		},

		/** @spec openspec/specs/voting-system/spec.md */
		tieBreakRuleOptions() {
			return TIE_BREAK_RULES
		},

		/**
		 * Tie-break rules the open dialog offers: a ranked round cannot use
		 * chair-decides, because a casting vote cannot name an option.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice
		 * @return {Array<string>} The rules
		 */
		openTieBreakRuleOptions() {
			if (this.newRound.votingMethod !== 'ranked-choice') {
				return TIE_BREAK_RULES
			}
			return TIE_BREAK_RULES.filter((rule) => rule !== 'chair-decides')
		},

		/**
		 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-002-members-rank-candidates-in-order-of-preference-when-voting
		 * @return {boolean} Whether the displayed round is a ranked preference round
		 */
		isRankedRound() {
			return (
				this.currentRound?.votingMethod === 'ranked-choice'
				&& (this.currentRound?.options || []).length > 0
			)
		},

		/** Translated labels per rule enum value. @spec openspec/specs/voting-system/spec.md */
		labels() {
			return ruleLabels((text) => this.t('decidiq', text))
		},

		/** Effective rules of the displayed round (defaults applied). @spec openspec/specs/voting-system/spec.md */
		activeRules() {
			return effectiveRules(this.currentRound || {})
		},

		/** Computed calculation base of the displayed round. @spec openspec/specs/voting-system/spec.md */
		computedBase() {
			return thresholdBase(this.currentRound || {})
		},

		/** One-line summary of active rules + computed base. @spec openspec/specs/voting-system/spec.md */
		activeRulesSummary() {
			const rules = this.activeRules
			return this.t(
				'decidiq',
				'Rules: {threshold} · {abstentions} · {tieBreak} · base: {base}',
				{
					threshold: this.labels.voteThreshold[rules.voteThreshold],
					abstentions:
						this.labels.abstentionHandling[rules.abstentionHandling],
					tieBreak: this.labels.tieBreakRule[rules.tieBreakRule],
					base: this.computedBase,
				},
			)
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.5 */
		oriStatusLabel() {
			const labels = {
				published: this.t('decidiq', 'Published to ORI'),
				pending: this.t('decidiq', 'Publication pending'),
				not_configured: this.t('decidiq', 'ORI not configured'),
			}
			return labels[this.oriStatus] || this.oriStatus
		},
	},

	watch: {
		/**
		 * A different round has different proxies and no votes cast yet.
		 *
		 * @spec openspec/specs/voting-system/spec.md
		 */
		roundId() {
			this.proxyVotesCast = []
			this.castingFor = ''
			this.loadProxies()
		},

		/**
		 * Load the voting groups when the open-round dialog opens for a fresh round.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-groups-chosen-when-a-round-opens/specs/voting-group-presets/spec.md#requirement-req-vgp-002-chair-can-select-a-voting-group-preset-when-opening-a-votinground
		 * @param {boolean} open Whether the dialog is open.
		 */
		showOpenRoundDialog(open) {
			if (open && !this.revoteOfRoundId) {
				this.loadVotingGroups()
			}
		},

		/** @spec openspec/specs/voting-round-management/spec.md#requirement-req-vcr-001-the-meetings-chair-and-secretary-see-the-voting-controls */
		meetingId() {
			this.loadPermissions()
		},

		/**
		 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice
		 * @param {string} method The picked voting method
		 */
		'newRound.votingMethod': function (method) {
			if (
				method === 'ranked-choice'
				&& this.newRound.tieBreakRule === 'chair-decides'
			) {
				this.newRound.tieBreakRule = 'rejected'
			}
			if (method === 'ranked-choice') {
				this.loadPeople()
			}
		},
	},

	/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.2 */
	async mounted() {
		this.loadPermissions()
		this.loadAllowedMethods()
		await this.fetchCurrentRound()
		// Poll every 5 seconds when round is open.
		this.pollInterval = setInterval(async () => {
			if (this.isRoundOpen) {
				await this.fetchCurrentRound()
				await this.loadProxies()
			}
		}, 5000)
	},

	/** @spec exclude lifecycle teardown; only clears the polling interval started in mounted() */
	beforeUnmount() {
		if (this.pollInterval) {
			clearInterval(this.pollInterval)
		}
	},

	methods: {
		/**
		 * Show the open round on the public projector page.
		 *
		 * @spec openspec/specs/live-voting-projection/spec.md
		 * @return {Promise<void>}
		 */
		async showOnProjector() {
			try {
				const resp = await fetch(
					this.roundEndpoint('projection'),
					jsonRequest('POST'),
				)
				if (!resp.ok) {
					throw new Error('refused')
				}
				this.projectionShown = true
				showSuccess(
					t('decidiq', 'The vote is now shown on the projector page'),
				)
			} catch {
				showError(
					t(
						'decidiq',
						'The vote could not be shown on the projector page',
					),
				)
			}
		},

		/**
		 * Copy the public projector URL of the open round to the clipboard.
		 *
		 * @return {Promise<void>}
		 */
		async copyProjectionLink() {
			const url =
				window.location.origin
				+ generateUrl('/apps/decidiq/projection/{id}', { id: this.roundId })
			try {
				await navigator.clipboard.writeText(url)
				showSuccess(t('decidiq', 'Link copied'))
			} catch {
				showError(t('decidiq', 'The link could not be copied'))
			}
		},

		/**
		 * The methods the meeting's body allows (bod-14). Without a meeting,
		 * or when the body cannot be read, every method stays on offer: the
		 * server refuses a method the body does not allow either way.
		 *
		 * @spec openspec/changes/archive/2026-11-20-capability-rows-get-requirements/specs/meeting-management/spec.md#requirement-a-body-limits-which-voting-methods-its-meetings-may-use
		 */
		async loadAllowedMethods() {
			if (!this.meetingId) {
				return
			}
			try {
				const meeting = await this.objectStore.fetchObject(
					'meeting',
					this.meetingId,
				)
				const bodyId = meetingBodyId(meeting)
				if (!bodyId) {
					return
				}
				const body = await ensureRelationType('governance-body').fetchObject(
					'governance-body',
					bodyId,
				)
				this.allowedMethods = allowedVotingMethods(body)
				this.newRound.votingMethod = startingVotingMethod(
					this.newRound.votingMethod,
					this.allowedMethods,
				)
			} catch {
				this.allowedMethods = [...VOTING_METHODS]
			}
		},

		/**
		 * Ask the server once per meeting which voting controls this user may
		 * use. Fail closed: an error leaves every control hidden.
		 *
		 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vcr-002-the-server-says-which-voting-controls-a-user-may-use-in-a-meeting
		 */
		async loadPermissions() {
			try {
				const resp = await fetch(
					OC.generateUrl(votingPermissionsPath(this.meetingId)),
					readRequest(),
				)
				this.permissions = resp.ok
					? readVotingPermissions(await resp.json())
					: { ...NO_VOTING_PERMISSIONS }
			} catch {
				this.permissions = { ...NO_VOTING_PERMISSIONS }
			}
		},

		/**
		 * Read the running count of the open round from the server: the round
		 * object's counts stay zero until it is closed (vot-14). The server
		 * answers the cast count to everyone and the split to the chair and
		 * secretary only. A failure keeps the previous count.
		 *
		 * @spec openspec/specs/voting-system/spec.md
		 */
		async loadLiveTally() {
			if (!this.isRoundOpen) {
				this.liveTally = null
				return
			}
			const roundId = this.roundId
			try {
				const resp = await fetch(
					generateUrl(
						`/apps/decidiq/api/voting-rounds/${roundId}/live-tally`,
					),
					readRequest(),
				)
				if (resp.ok) {
					this.liveTally = { ...(await resp.json()), roundId }
				}
			} catch {
				// Keep the last count; the next poll tries again.
			}
		},

		/**
		 * Read how many members are invited to the open round and how many have
		 * voted (counts only). A failure keeps the previous counts.
		 *
		 * @spec openspec/specs/voting-system/spec.md
		 */
		async loadDistribution() {
			if (!this.isRoundOpen) {
				this.distribution = null
				return
			}
			try {
				const resp = await fetch(
					generateUrl(`/apps/decidiq/api/voting-rounds/${this.roundId}/distribution`),
					readRequest(),
				)
				if (resp.ok) {
					this.distribution = await resp.json()
				}
			} catch {
				// Keep the last counts; the next poll tries again.
			}
		},

		/**
		 * Remind the members who have not voted, and pause the button for 60 seconds.
		 *
		 * @spec openspec/specs/voting-system/spec.md
		 */
		async sendReminder() {
			this.reminderCoolingDown = true
			setTimeout(() => {
				this.reminderCoolingDown = false
			}, 60000)
			try {
				const resp = await fetch(
					generateUrl(`/apps/decidiq/api/voting-rounds/${this.roundId}/remind`),
					jsonRequest('POST'),
				)
				if (!resp.ok) {
					showError(this.t('decidiq', 'The reminder could not be sent.'))
					return
				}
				const { sent } = await resp.json()
				showSuccess(this.n('decidiq', 'Reminder sent to {count} member', 'Reminder sent to {count} members', sent, { count: sent }))
			} catch {
				showError(this.t('decidiq', 'The reminder could not be sent.'))
			}
		},

		/**
		 * Load the declarations on the motion and its agenda item; a failure
		 * leaves the count at all participants.
		 *
		 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
		 */
		async loadDeclarations() {
			try {
				const store = ensureRelationType('conflict-of-interest')
				const ids = [this.motionId, this.agendaItemId].filter(Boolean)
				const lists = await Promise.all(
					ids.map((id) =>
						store.fetchCollection('conflict-of-interest', {
							agendaItem: id,
							_limit: 100,
						}),
					),
				)
				this.declarations = lists.flat().filter(Boolean)
			} catch {
				this.declarations = []
			}
		},

		/**
		 * Ask the server which proxies the user holds and has given on the
		 * round. An error leaves nothing held, so no on-behalf vote is offered.
		 *
		 * @spec openspec/specs/voting-system/spec.md
		 */
		async loadProxies() {
			let proxies = { ...NO_PROXIES }
			if (this.roundId) {
				try {
					const resp = await fetch(
						generateUrl(proxiesPath(this.roundId)),
						readRequest(),
					)
					if (resp.ok) {
						proxies = readProxies(await resp.json())
					}
				} catch {
					// Nothing held.
				}
			}
			this.heldProxies = proxies.held
			this.activeProxy = proxies.granted
			if (
				this.castingFor
				&& !this.heldProxies.some((p) => p.participantId === this.castingFor)
			) {
				this.castingFor = ''
			}
		},

		/**
		 * @param {string} participantId A delegator UUID.
		 * @return {string} Their display name, or the UUID.
		 * @spec openspec/specs/voting-system/spec.md
		 */
		delegatorName(participantId) {
			const proxy = this.heldProxies.find(
				(p) => p.participantId === participantId,
			)
			return proxy ? proxy.displayName : participantId
		},

		/**
		 * Record a successful cast and move on to the next vote the user may
		 * cast: their own, then each proxy not yet used.
		 *
		 * @spec openspec/specs/voting-system/spec.md
		 */
		recordCast() {
			if (this.castingFor) {
				this.proxyVotesCast = [...this.proxyVotesCast, this.castingFor]
			} else {
				this.voteCast = true
			}
			this.castingFor = nextCastTarget(
				this.voteCast,
				this.heldProxies,
				this.proxyVotesCast,
			)
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.1 */
		async fetchCurrentRound() {
			this.loading = true
			try {
				// FILTER DIALECT — do not "restore" the `relations.motion` key
				// this replaced. It scoped NOTHING: it is not `@self`, not
				// `_`-prefixed and not a reserved context param, and its value
				// was empty besides (the tab never received an objectId), so
				// `buildQueryString` dropped it and the request went out as a
				// bare `GET …/objects/decidiq/voting-round`. The collection came
				// back UNSCOPED — every voting round on the instance, on a
				// healthy HTTP 200 — and the heuristic below then displayed, and
				// `castVote` posted to, whichever round happened to be open
				// first. That is another motion's round on any instance holding
				// more than one; it merely looked right for as long as every
				// round in the database was closed except the one the test had
				// just written. See src/utils/objectRelations.js for the filter
				// dialect and the shapes `matching()` has to read.
				//
				// `matching()` is the load-bearing half: `_relations_contains`
				// is a server-side narrowing that a given OpenRegister version
				// may or may not honour, and a filter it does not honour is
				// silently ignored rather than refused.
				const [rounds, participants] = await Promise.all([
					this.objectStore.fetchCollection('voting-round', {
						...relationFilterFor(this.motionId),
						_limit: 100,
					}),
					this.meetingParticipants(),
				])
				const roundList = matching(rounds, this.motionId)
				// Show most recent open round, then most recent closed.
				const open = roundList.find((r) => r.openedAt && !r.closedAt)
				const recent = roundList
					.slice()
					.sort(
						(a, b) =>
							new Date(b.openedAt || 0) - new Date(a.openedAt || 0),
					)[0]
				this.currentRound = open || recent || null
				this.participantCount = participants?.length ?? 0
				this.participants = (participants || []).map((member) => ({
					id: member.id || member.uuid,
					displayName: member.displayName || '',
					party: member.party || '',
					leftAt: member.leftAt || '',
				}))
				await Promise.all([this.loadDeclarations(), this.loadLiveTally(), this.loadDistribution()])
			} catch {
				this.currentRound = null
			} finally {
				this.loading = false
			}
		},

		/**
		 * The URL of one action on the current round.
		 *
		 * @param {string} action cast, close, tally, proxy or publish.
		 * @return {string} The URL.
		 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.3
		 */
		roundEndpoint(action) {
			return OC.generateUrl(
				`/apps/decidiq/api/voting-rounds/${this.roundId}/${action}`,
			)
		},

		/**
		 * @param value
		 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.1
		 */
		async castVote(value) {
			this.castVoteError = null
			const own = !this.castingFor
			try {
				const resp = await fetch(
					this.roundEndpoint('cast'),
					jsonRequest('POST', {
						participantId: OC.currentUser,
						value,
						...proxyCastFields(this.castingFor),
					}),
				)
				if (own && resp.ok) {
					this.ownVote = value
				}
				await this.afterCast(resp)
			} catch {
				this.castVoteError = this.t('decidiq', 'Failed to cast vote')
			}
		},

		/**
		 * Settle a cast: on success mark the vote cast and reload the round,
		 * else show the server's reason.
		 *
		 * @param {Response} resp The cast response.
		 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.3
		 */
		async afterCast(resp) {
			if (resp.ok) {
				this.recordCast()
				await this.fetchCurrentRound()
				return
			}
			const data = await resp.json()
			this.castVoteError =
				data.message || this.t('decidiq', 'Failed to cast vote')
		},

		/**
		 * The participants of the meeting: the members of its governance body,
		 * as the server counts them when a list is recorded by name.
		 *
		 * Participant carries no meeting property, so a meeting filter on it
		 * matches nothing and the list came back empty on a healthy 200: the
		 * entry sheet listed nobody and the not-voted count read zero. The body
		 * is the link the server resolves (ParticipantResolver), so read that,
		 * narrow by its property and keep only rows that reference the body.
		 *
		 * @return {Promise<Array<object>|null>} The participants, or null without a meeting.
		 * @spec openspec/changes/archive/2026-11-24-voting-named-paper-vote-entry/specs/vote-casting/spec.md#requirement-req-npv-001-a-chair-opens-a-roll-call-round-whose-votes-are-recorded-by-name
		 */
		async meetingParticipants() {
			if (!this.meetingId) {
				return null
			}
			const resp = await fetch(
				generateUrl('/apps/openregister/api/objects/decidiq/meeting/{id}', {
					id: this.meetingId,
				}),
				readRequest(),
			)
			const bodyId = meetingBodyId(resp.ok ? await resp.json() : null)
			if (!bodyId) {
				return []
			}
			const participants = await this.objectStore.fetchCollection(
				'participant',
				{
					governanceBody: bodyId,
					_limit: 500,
				},
			)
			// A participant names its body the way a meeting does.
			return (participants || []).filter(
				(participant) => meetingBodyId(participant) === bodyId,
			)
		},

		/**
		 * The active voting groups of the meeting's body, as choices for who may vote.
		 * Nothing to choose from when the meeting or its body cannot be read:
		 * the round then opens for every member of the body, as before.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-groups-chosen-when-a-round-opens/specs/voting-group-presets/spec.md#requirement-req-vgp-002-chair-can-select-a-voting-group-preset-when-opening-a-votinground
		 * @return {Promise<void>}
		 */
		async loadVotingGroups() {
			this.votingGroupChoices = []
			if (!this.meetingId) {
				return
			}
			try {
				const read = async (url) => {
					const resp = await fetch(url, readRequest())
					return resp.ok ? resp.json() : null
				}
				const bodyId = meetingBodyId(
					await read(
						generateUrl(
							'/apps/openregister/api/objects/decidiq/meeting/{id}',
							{ id: this.meetingId },
						),
					),
				)
				if (!bodyId) {
					return
				}
				const groups = await read(
					generateUrl(
						'/apps/openregister/api/objects/decidiq/voting-group',
					) + '?_limit=100',
				)
				this.votingGroupChoices = votingGroupChoices(groups?.results, bodyId)
			} catch {
				this.votingGroupChoices = []
			}
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.3 */
		async openRound() {
			this.openingRound = true
			this.openRoundError = null
			try {
				const resp = await fetch(
					OC.generateUrl('/apps/decidiq/api/voting-rounds'),
					jsonRequest('POST', {
						...votingRoundBody({
							subjectId: this.motionId,
							subjectType: this.subjectType,
							meetingId: this.meetingId,
						}),
						votingMethod: this.newRound.votingMethod,
						isSecret: this.newRound.isSecret,
						closedAt: this.newRound.closedAt || null,
						...chosenRules(this.newRound),
						revoteOfRound: this.revoteOfRoundId || null,
						options: this.rankedOptions(),
						votingGroup: this.revoteOfRoundId
							? null
							: this.newRound.votingGroup || null,
					}),
				)
				if (resp.ok) {
					this.leftOutNames = excludedMemberNames(
						await resp.json().catch(() => null),
					)
					this.showOpenRoundDialog = false
					this.revoteOfRoundId = null
					this.voteCast = false
					this.ownVote = ''
					await this.fetchCurrentRound()
				} else {
					const data = await resp.json()
					this.openRoundError =
						data.message
						|| this.t('decidiq', 'Failed to open voting round')
				}
			} catch {
				this.openRoundError = this.t(
					'decidiq',
					'Failed to open voting round',
				)
			} finally {
				this.openingRound = false
			}
		},

		/**
		 * The options of a ranked round as the server stores them: a key made
		 * from each label (unique within the round), the label and the picked
		 * Person, if any. Empty for every other method, which takes no options.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice
		 * @return {Array<{key: string, label: string, person?: string}>} The options
		 */
		rankedOptions() {
			if (this.newRound.votingMethod !== 'ranked-choice') {
				return []
			}
			return rankedOptionsFrom(this.newRound.options)
		},

		/**
		 * The People a chair can pick as ranked options, loaded once when the
		 * ranked method is first picked. A failed load leaves the picker empty;
		 * typed labels still work.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice
		 */
		async loadPeople() {
			if (this.personOptions.length > 0 || this.loadingPeople) {
				return
			}
			this.loadingPeople = true
			try {
				const people = await this.objectStore.fetchCollection('person', {
					_limit: 500,
				})
				this.personOptions = (Array.isArray(people) ? people : [])
					.filter(
						(person) =>
							person && (person.id || person.uuid) && person.name,
					)
					.map((person) => ({
						id: person.id || person.uuid,
						label: person.name,
					}))
					.sort((a, b) => a.label.localeCompare(b.label))
			} catch {
				this.personOptions = []
			} finally {
				this.loadingPeople = false
			}
		},

		/**
		 * The picker's value for an editor row.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice
		 * @param {{person?: string}} option The editor row
		 * @return {object|null} The picked person option
		 */
		personPickFor(option) {
			const id = String(option?.person || '')
			return id === ''
				? null
				: this.personOptions.find((person) => person.id === id) || {
						id,
						label: option.label || id,
					}
		},

		pickPerson,

		/**
		 * Cast a ranked ballot.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-002-members-rank-candidates-in-order-of-preference-when-voting
		 * @param {Array<string>} ranking The option keys, first preference first
		 */
		async castRanking(ranking) {
			this.castVoteError = null
			this.castingRanking = true
			try {
				const resp = await fetch(
					generateUrl(
						`/apps/decidiq/api/voting-rounds/${this.roundId}/cast`,
					),
					jsonRequest('POST', {
						ranking,
						...proxyCastFields(this.castingFor),
					}),
				)
				await this.afterCast(resp)
			} catch {
				this.castVoteError = this.t('decidiq', 'Failed to cast vote')
			} finally {
				this.castingRanking = false
			}
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.4 */
		async closeRound() {
			this.confirmCloseRound = false
			try {
				const resp = await fetch(
					this.roundEndpoint('close'),
					jsonRequest('POST'),
				)
				if (resp.ok) {
					this.showOfHandsError = null
					await this.fetchCurrentRound()
					return
				}
				const data = await resp.json().catch(() => ({}))
				this.showOfHandsError =
					data.message || this.t('decidiq', 'Saving failed.')
			} catch {
				this.showOfHandsError = this.t('decidiq', 'Saving failed.')
			}
		},

		/**
		 * Chair's casting vote resolving a tie under tieBreakRule chair-decides:
		 * re-runs close with the explicit chairCasting value (chair-only, backend-guarded).
		 *
		 * @spec openspec/specs/voting-system/spec.md
		 * @param {string} value 'for' or 'against'
		 */
		async castChairVote(value) {
			this.chairCastingError = null
			try {
				const resp = await fetch(
					this.roundEndpoint('close'),
					jsonRequest('POST', { chairCasting: value }),
				)
				if (resp.ok) {
					await this.fetchCurrentRound()
				} else {
					const data = await resp.json()
					this.chairCastingError =
						data.message || this.t('decidiq', 'Casting vote failed')
				}
			} catch {
				this.chairCastingError = this.t('decidiq', 'Casting vote failed')
			}
		},

		/**
		 * Start the single permitted revote of a tied round: prefill the open
		 * dialog with the tied round's rules and link the new round via revoteOfRound.
		 *
		 * @spec openspec/specs/voting-system/spec.md
		 */
		startRevote() {
			const rules = this.activeRules
			this.newRound = {
				votingMethod:
					this.currentRound?.votingMethod || 'for-against-abstain',

				isSecret: this.currentRound?.isSecret === true,
				closedAt: '',
				voteThreshold: rules.voteThreshold,
				abstentionHandling: rules.abstentionHandling,
				tieBreakRule: rules.tieBreakRule,
				// The server offers a ranked revote the tied options only.
				options: (this.currentRound?.options || []).map((option) => ({
					label: option.label,
				})),
			}
			this.revoteOfRoundId = this.roundId
			this.openRoundError = null
			this.showOpenRoundDialog = true
		},

		/** @spec openspec/specs/voting-system/spec.md */
		cancelRevote() {
			this.showOpenRoundDialog = false
			this.revoteOfRoundId = null
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.6 */
		async saveShowOfHands() {
			try {
				const resp = await fetch(
					this.roundEndpoint('tally'),
					jsonRequest('POST', {
						votesFor: this.showOfHands.for,
						votesAgainst: this.showOfHands.against,
						votesAbstain: this.showOfHands.abstain,
					}),
				)
				if (resp.ok) {
					this.showOfHandsError = null
					await this.fetchCurrentRound()
					return
				}
				const data = await resp.json().catch(() => ({}))
				this.showOfHandsError =
					data.message || this.t('decidiq', 'Saving failed.')
			} catch {
				this.showOfHandsError = this.t('decidiq', 'Saving failed.')
			}
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-7.1 */
		async grantProxy() {
			this.proxyError = null
			try {
				const resp = await fetch(
					this.roundEndpoint('proxy'),
					jsonRequest('POST', {
						fromParticipantId: OC.currentUser,
						toParticipantId: this.proxyToId,
					}),
				)
				if (resp.ok) {
					this.showProxyDialog = false
					await this.loadProxies()
				} else {
					// e.g. the receiver already holds the maximum number of proxies
					const data = await resp.json().catch(() => ({}))
					this.proxyError =
						data.message || this.t('decidiq', 'Failed to grant proxy')
				}
			} catch {
				this.proxyError = this.t('decidiq', 'Failed to grant proxy')
			}
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-7.2 */
		async revokeProxy() {
			try {
				const resp = await fetch(
					this.roundEndpoint('proxy'),
					jsonRequest('DELETE', { fromParticipantId: OC.currentUser }),
				)
				if (resp.ok) {
					await this.loadProxies()
				}
			} catch {
				// ignore
			}
		},

		/** @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-6.5 */
		async publishToOri() {
			try {
				const resp = await fetch(
					this.roundEndpoint('publish'),
					jsonRequest('POST'),
				)
				if (resp.ok) {
					const data = await resp.json()
					this.oriStatus = data.status
				}
			} catch {
				// ignore
			}
		},
	},
}
</script>

<style scoped>
.decidiq-empty {
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.decidiq-vote-buttons {
	display: flex;
	gap: var(--default-grid-baseline);
	flex-wrap: wrap;
	align-items: center;
	margin: var(--default-grid-baseline) 0;
}

.decidiq-vote-btn {
	min-width: 100px;
}

.decidiq-vote-confirmed {
	color: var(--color-success);
	font-weight: bold;
}

.decidiq-tally {
	background: var(--color-background-dark);
	padding: var(--default-grid-baseline);
	border-radius: var(--border-radius);
	margin: var(--default-grid-baseline) 0;
}

.decidiq-result {
	background: var(--color-background-dark);
	padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2);
	border-radius: var(--border-radius);
	margin: var(--default-grid-baseline) 0;
}

.decidiq-proxy-notice {
	background: var(--color-primary-element-light);
	padding: calc(var(--default-grid-baseline) / 2) var(--default-grid-baseline);
	border-radius: var(--border-radius);
	color: var(--color-primary-text);
	width: 100%;
}

.decidiq-proxy-target {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: var(--default-grid-baseline);
	margin-block-end: var(--default-grid-baseline);
}

.decidiq-proxy {
	margin: var(--default-grid-baseline) 0;
}

.decidiq-dialog {
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: calc(var(--default-grid-baseline) * 2);
	margin: var(--default-grid-baseline) 0;
}

.decidiq-dialog label {
	display: block;
	margin: var(--default-grid-baseline) 0 calc(var(--default-grid-baseline) / 2);
}

.decidiq-dialog select,
.decidiq-dialog input[type='datetime-local'],
.decidiq-dialog input[type='text'],
.decidiq-dialog input[type='number'] {
	width: 100%;
	max-width: 300px;
}

.decidiq-dialog-actions {
	display: flex;
	gap: var(--default-grid-baseline);
	margin-top: var(--default-grid-baseline);
}

.decidiq-error {
	color: var(--color-error);
	margin: var(--default-grid-baseline) 0 0;
}

.decidiq-notice {
	margin: 0 0 var(--default-grid-baseline);
	padding: calc(2 * var(--default-grid-baseline));
	border-radius: var(--border-radius);
	background: var(--color-warning-element-light, var(--color-background-dark));
	color: var(--color-main-text);
}

.decidiq-ori-status {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.decidiq-roll-call-notice {
	color: var(--color-text-maxcontrast);
}

.decidiq-show-of-hands {
	margin: var(--default-grid-baseline) 0;
}

.decidiq-show-of-hands label {
	display: inline-block;
	width: 100px;
}

.decidiq-show-of-hands input {
	width: 80px;
	margin-bottom: var(--default-grid-baseline);
}

.decidiq-rules {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin: calc(var(--default-grid-baseline) / 2) 0 0;
}

.decidiq-chair-casting,
.decidiq-revote {
	border-top: 1px solid var(--color-border);
	margin-top: var(--default-grid-baseline);
	padding-top: var(--default-grid-baseline);
	display: flex;
	gap: var(--default-grid-baseline);
	flex-wrap: wrap;
	align-items: center;
}

.decidiq-revote-notice {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}
</style>
