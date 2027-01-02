<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Detail widget: a decision put to a body in writing (voting-written-resolution).

 The chair, vice-chair or secretary of a body puts a decision without a
 meeting to the body; each entitled member answers here; everyone who can
 read the decision sees the progress and, after closing, the full record.
 The server decides who may open and who may answer.
-->
<template>
	<div
		class="decidiq-tab decidiq-tab--written"
		data-testid="written-resolution-tab">
		<div class="decidiq-tab__header">
			<h3 class="decidiq-tab__title">
				{{ title }}
			</h3>
			<NcButton
				v-if="canOpen"
				variant="primary"
				data-testid="written-resolution-open"
				@click="showModal = true">
				{{ t('decidiq', 'Decide in writing') }}
			</NcButton>
		</div>

		<CnNoteCard
			v-if="error"
			type="error"
			:title="t('decidiq', 'Could not load the written procedure')">
			{{ error }}
		</CnNoteCard>

		<p
			v-if="!loading && !error && !round"
			class="decidiq-tab__none"
			data-testid="written-resolution-none">
			{{
				t('decidiq', 'This decision has not been put to a body in writing.')
			}}
		</p>

		<template v-if="round">
			<p class="decidiq-tab__meta" data-testid="written-resolution-summary">
				{{
					t('decidiq', '{body} · {rule} · deadline {deadline}', {
						body: bodyName,
						rule: ruleLabel,
						deadline: formatDate(round.votingDeadline),
					})
				}}
			</p>
			<p
				v-if="votes !== null"
				class="decidiq-tab__progress"
				data-testid="written-resolution-progress">
				{{ t('decidiq', '{answered} of {total} answered', progress) }}
			</p>
			<CnNoteCard
				v-if="waiting"
				type="warning"
				data-testid="written-resolution-waiting">
				{{ t('decidiq', 'Deadline passed, waiting to close') }}
			</CnNoteCard>

			<div
				v-if="canAnswer"
				class="decidiq-tab__answers"
				role="group"
				:aria-label="t('decidiq', 'Your answer')"
				data-testid="written-resolution-answers">
				<NcButton
					v-for="answer in answers"
					:key="answer.id"
					:variant="myAnswer === answer.id ? 'primary' : 'secondary'"
					:pressed="myAnswer === answer.id"
					:disabled="saving"
					:data-testid="'written-answer-' + answer.id"
					@click="answerWith(answer.id)">
					{{ answer.label }}
				</NcButton>
			</div>
			<p v-if="answerError" class="decidiq-tab__error" role="alert">
				{{ answerError }}
			</p>

			<p
				v-if="!open"
				class="decidiq-tab__result"
				data-testid="written-resolution-result">
				<CnStatusBadge
					:label="round.result || ''"
					:colorMap="resultColors" />
				{{ reasonLabel }}
			</p>

			<CnDataTable
				:columns="columns"
				:rows="rows"
				rowKey="membership"
				:emptyText="t('decidiq', 'Nobody was asked to answer.')">
				<template #column-value="{ value }">
					<CnStatusBadge
						v-if="value"
						:label="answerLabel(value)"
						:colorMap="answerColors" />
					<span v-else>{{ t('decidiq', 'No answer') }}</span>
				</template>
				<template #column-castAt="{ value }">
					{{ value ? formatDate(value) : '' }}
				</template>
			</CnDataTable>

			<WrittenRoundLinksBlock
				v-if="round.id"
				ref="links"
				:roundId="String(round.id)"
				:names="namesByUser"
				:answerLabel="answerLabel" />
		</template>

		<WrittenResolutionModal
			v-if="showModal"
			:decisionId="String(objectId)"
			:bodies="bodies"
			@close="showModal = false"
			@saved="onOpened" />
	</div>
</template>

<script>
import { CnDataTable, CnNoteCard, CnStatusBadge } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import { NcButton } from '@nextcloud/vue'
import WrittenResolutionModal from '../../modals/WrittenResolutionModal.vue'
import WrittenRoundLinksBlock from './WrittenRoundLinksBlock.vue'
import {
	announceAnswer,
	answerWrittenRound,
	canPutInWriting,
	isOpen,
	latestWrittenRound,
	openingBodyIds,
	opensAnswerPanel,
	progressOf,
	recordRows,
	refId,
	refusalOf,
	waitsToClose,
	withStoredVote,
} from '../../utils/writtenRound.js'
import { objectIdRefresher } from './objectIdRefresher.js'
import { ensureRelationType } from './useRelationStore.js'

export default {
	name: 'WrittenResolutionTab',
	components: {
		CnDataTable,
		CnNoteCard,
		CnStatusBadge,
		NcButton,
		WrittenResolutionModal,
		WrittenRoundLinksBlock,
	},

	mixins: [objectIdRefresher],

	data() {
		return {
			loading: false,
			saving: false,
			error: '',
			answerError: '',
			decision: null,
			round: null,
			// Null until the round's answers are read, so the tally never shows "0 of N" first.
			votes: null,
			names: {},
			bodyName: '',
			bodies: [],
			showModal: false,
		}
	},

	computed: {
		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure */
		title() {
			if (this.round && !this.open)
				return this.t('decidiq', 'Decided in writing')
			return this.t('decidiq', 'Written resolution')
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure */
		open() {
			return isOpen(this.round)
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure */
		waiting() {
			return waitsToClose(this.round, new Date())
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure */
		rows() {
			return this.round
				? recordRows(this.round, this.votes || [], this.names)
				: []
		},

		/** @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal */
		namesByUser() {
			const byUser = {}
			for (const member of this.round?.electorate || []) {
				if (member.userId && this.names[member.person])
					byUser[member.userId] = this.names[member.person]
			}
			return byUser
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page */
		progress() {
			return progressOf(this.rows)
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page */
		uid() {
			return getCurrentUser()?.uid || ''
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page */
		canAnswer() {
			return (
				this.open && (this.round.electorateUserIds || []).includes(this.uid)
			)
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page */
		myAnswer() {
			return this.rows.find((row) => row.userId === this.uid)?.value || null
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing */
		canOpen() {
			return (
				this.bodies.length > 0
				&& canPutInWriting(this.decision, this.uid)
				&& !this.open
			)
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page */
		answers() {
			return [
				{ id: 'for', label: this.t('decidiq', 'For') },
				{ id: 'against', label: this.t('decidiq', 'Against') },
				{ id: 'abstain', label: this.t('decidiq', 'Abstain') },
				{
					id: 'objection',
					label: this.t('decidiq', 'Discuss this in a meeting'),
				},
			]
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure */
		columns() {
			return [
				{ key: 'name', label: this.t('decidiq', 'Member') },
				{ key: 'value', label: this.t('decidiq', 'Answer') },
				{ key: 'castAt', label: this.t('decidiq', 'Answered at') },
			]
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure */
		ruleLabel() {
			if (this.round?.writtenRule === 'threshold') {
				return this.t('decidiq', 'threshold {threshold} of the whole body', {
					threshold: this.round.voteThreshold || 'simple-majority',
				})
			}
			return this.t('decidiq', 'unanimous')
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure */
		reasonLabel() {
			return (
				{
					'all-answered': this.t('decidiq', 'All answered'),
					'outcome-settled': this.t(
						'decidiq',
						'The outcome could no longer change',
					),

					objection: this.t(
						'decidiq',
						'A member asked to discuss it in a meeting',
					),

					deadline: this.t('decidiq', 'The deadline passed'),
				}[this.round?.closedReason] || ''
			)
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure */
		answerColors() {
			return {
				[this.answerLabel('for')]: 'success',
				[this.answerLabel('against')]: 'error',
				[this.answerLabel('objection')]: 'warning',
			}
		},

		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure */
		resultColors() {
			return { adopted: 'success', rejected: 'error' }
		},
	},

	methods: {
		/** @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure */
		async refresh() {
			if (!this.objectId) return
			this.loading = true
			this.error = ''
			try {
				this.decision = await ensureRelationType('decision').fetchObject(
					'decision',
					this.objectId,
				)
				await Promise.all([this.loadRound(), this.loadBodies()])
			} catch (e) {
				this.error =
					e?.message
					|| this.t('decidiq', 'Failed to load the written procedure.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * The decision's latest written round, its votes, member names and body.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure
		 */
		async loadRound() {
			const rounds = await ensureRelationType('voting-round').fetchCollection(
				'voting-round',
				{
					decision: String(this.objectId),
					_limit: 20,
				},
			)
			this.round = latestWrittenRound(rounds)
			if (!this.round) return
			const [votes] = await Promise.all([this.fetchVotes(), this.loadNames()])
			this.votes = Array.isArray(votes) ? votes : []
			this.openAnswerPanel()
		},

		/**
		 * The votes cast in the current round.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure
		 */
		fetchVotes() {
			return ensureRelationType('vote').fetchCollection('vote', {
				votingRound: this.round.id,
				_limit: 500,
			})
		},

		/**
		 * Bring the answer buttons into view when the page was opened through a member's in-app link.
		 *
		 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
		 */
		openAnswerPanel() {
			if (!opensAnswerPanel(this.$route) || !this.canAnswer) return
			this.$nextTick(() => {
				const panel = this.$el?.querySelector?.(
					'[data-testid="written-resolution-answers"]',
				)
				if (!panel) return
				panel.scrollIntoView?.({ block: 'center' })
				panel.querySelector('button')?.focus()
			})
		},

		/**
		 * The names of the electorate and the body.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure
		 */
		async loadNames() {
			const personStore = ensureRelationType('person')
			const names = {}
			for (const member of this.round.electorate || []) {
				if (!member.person || names[member.person]) continue
				const person = await personStore
					.fetchObject('person', member.person)
					.catch(() => null)
				if (person?.name) names[member.person] = person.name
			}
			this.names = names
			const body = await ensureRelationType('governance-body')
				.fetchObject('governance-body', refId(this.round.governanceBody))
				.catch(() => null)
			this.bodyName = body?.name || refId(this.round.governanceBody)
		},

		/**
		 * The bodies the signed-in user presides over, or may open a round for as a member, for the open button.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
		 */
		async loadBodies() {
			this.bodies = []
			if (!this.uid || !canPutInWriting(this.decision, this.uid)) return
			const persons = await ensureRelationType('person').fetchCollection(
				'person',
				{ nextcloudUserId: this.uid, _limit: 5 },
			)
			const person = (persons || []).find(
				(p) => p.nextcloudUserId === this.uid,
			)
			if (!person) return
			const memberships = await ensureRelationType(
				'membership',
			).fetchCollection('membership', { person: person.id, _limit: 100 })
			const today = new Date().toISOString().slice(0, 10)
			const bodyStore = ensureRelationType('governance-body')
			const configurationStore = ensureRelationType(
				'body-governance-configuration',
			)
			const openers = {}
			for (const id of new Set(
				memberships.map((m) => refId(m.governanceBody)).filter(Boolean),
			)) {
				const configurations = await configurationStore
					.fetchCollection('body-governance-configuration', {
						governanceBody: id,
						_limit: 5,
					})
					.catch(() => [])
				openers[id] = (configurations || []).some(
					(c) => c?.writtenRoundOpeners === 'members',
				)
					? 'members'
					: 'presiding'
			}
			const bodies = []
			for (const id of openingBodyIds(memberships, { today, openers })) {
				const body = await bodyStore
					.fetchObject('governance-body', id)
					.catch(() => null)
				bodies.push({ id, label: body?.name || id })
			}
			this.bodies = bodies
		},

		/**
		 * Answer as the signed-in member; the server refuses anyone outside the electorate.
		 * A saved answer refreshes the page, so the "What now?" card ticks it.
		 *
		 * @param {string} value The answer.
		 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page
		 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#scenario-req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
		 */
		async answerWith(value) {
			this.saving = true
			this.answerError = ''
			try {
				const stored = await answerWrittenRound(this.round.id, value)
				announceAnswer()
				await this.refresh()
				this.applyStored(stored)
			} catch (e) {
				this.answerError = refusalOf(
					e,
					this.t('decidiq', 'Your answer could not be saved.'),
				)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Show a stored answer at once: the vote and the settled round the server
		 * answered with, and the answer links again for whoever sees them.
		 *
		 * @param {{vote?: object, round?: object}|null} stored The cast response.
		 * @spec openspec/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page
		 */
		applyStored(stored) {
			if (stored?.vote) this.votes = withStoredVote(this.votes, stored.vote)
			if (stored?.round && this.round && refId(stored.round.id) === refId(this.round.id)) {
				this.round = { ...this.round, ...stored.round }
			}
			this.$refs.links?.load()
		},

		/**
		 * After the round opened: close the modal and read it back.
		 *
		 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
		 */
		async onOpened() {
			this.showModal = false
			await this.refresh()
		},

		/**
		 * The label of an answer value.
		 *
		 * @param {string} value The value.
		 * @return {string} The label.
		 */
		answerLabel(value) {
			return this.answers.find((answer) => answer.id === value)?.label || value
		},

		/**
		 * A date-time for reading.
		 *
		 * @param {string} value An ISO date-time.
		 * @return {string} The local date and time.
		 */
		formatDate(value) {
			const date = new Date(value)
			return Number.isNaN(date.getTime())
				? String(value || '')
				: date.toLocaleString()
		},
	},
}
</script>

<style scoped src="./relationTab.css"></style>

<style scoped>
.decidiq-tab__none,
.decidiq-tab__meta,
.decidiq-tab__progress {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.decidiq-tab__answers {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline);
}

.decidiq-tab__result {
	display: flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
	margin: 0;
}

.decidiq-tab__error {
	color: var(--color-error-text);
}
</style>
