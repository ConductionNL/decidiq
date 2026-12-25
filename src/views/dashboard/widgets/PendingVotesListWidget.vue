<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->

<!--
 PendingVotesListWidget — voting-rounds awaiting the current user's vote
 (REQ-012).

 Resolves the current user to their participant record, computes the
 set-difference of open voting-rounds minus the rounds the participant has
 already voted in, and lists each with a deadline countdown. Entries with less
 than 24 hours remaining get a red urgency indicator. A user with no
 participant record — or who has voted in everything — sees the "No pending
 votes" empty state with a checkmark (Decision 4). Clicking a row navigates to
 the voting interface for that round's motion.
-->
<template>
	<div class="dashboard-list-widget" data-testid="pending-votes-list">
		<NcLoadingIcon v-if="loading" :size="32" />

		<NcEmptyContent
			v-else-if="rows.length === 0"
			:name="t('decidiq', 'No pending votes')"
			data-testid="pending-votes-list-empty">
			<template #icon>
				<CheckCircleOutline :size="32" />
			</template>
		</NcEmptyContent>

		<ul v-else class="dashboard-list-widget__list">
			<li v-for="round in rows" :key="round.id">
				<div
					:class="{ 'dashboard-list-widget__row--urgent': round._urgent }"
					:data-testid="`pending-vote-row-${round.id}`"
					class="dashboard-list-widget__row"
					role="button"
					tabindex="0"
					@click="openVote(round)"
					@keydown.enter.prevent="openVote(round)"
					@keydown.space.prevent="openVote(round)">
					<div class="dashboard-list-widget__main">
						<span class="dashboard-list-widget__title">{{
							voteTitle(round)
						}}</span>
						<span class="dashboard-list-widget__meta">{{
							countdownLabel(round)
						}}</span>
					</div>
					<div class="dashboard-list-widget__aside">
						<span
							v-if="round._urgent"
							class="dashboard-list-widget__badge dashboard-list-widget__badge--urgent">
							{{ t('decidiq', 'Urgent') }}
						</span>
						<NcButton variant="primary" @click.stop="openVote(round)">
							{{ t('decidiq', 'Vote now') }}
						</NcButton>
					</div>
				</div>
			</li>
		</ul>
	</div>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { NcButton, NcEmptyContent, NcLoadingIcon } from '@nextcloud/vue'
import CheckCircleOutline from 'vue-material-design-icons/CheckCircleOutline.vue'
import { getPendingVotingRounds } from '../../../services/dashboardData.js'
import { useObjectStore } from '../../../store/store.js'
import dashboardRefreshMixin from './dashboardRefreshMixin.js'
import { countdownBucket, isUrgent } from './widgetLogic.js'

export default {
	name: 'PendingVotesListWidget',

	components: { NcButton, NcEmptyContent, NcLoadingIcon, CheckCircleOutline },

	mixins: [dashboardRefreshMixin],

	data() {
		return {
			/** Open voting-rounds awaiting this participant's vote. */
			pending: [],
			/** Decision titles by id, for rounds that point at their decision by id. */
			decisionTitles: {},
		}
	},

	computed: {
		/**
		 * Pending rounds tagged with a `_urgent` flag (deadline < 24h).
		 *
		 * @return {Array<object>} Decorated pending rounds.
		 *
		 * @spec openspec/specs/dashboard/spec.md#requirement-pending-votes-list-widget
		 */
		rows() {
			const now = Date.now()
			return this.pending.map((r) => ({
				...r,
				_urgent: isUrgent(this.deadlineOf(r), now),
			}))
		},
	},

	methods: {
		/**
		 * Fetch participants + open rounds + the user's votes and compute the
		 * pending set-difference. Called on mount and on dashboard refresh.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/dashboard/spec.md#requirement-my-pending-votes-widget
		 */
		async load() {
			this.loading = true
			this.error = null
			try {
				this.pending = await getPendingVotingRounds(getCurrentUser()?.uid)
				await this.loadDecisionTitles()
			} catch (e) {
				console.error('[decidiq] PendingVotesListWidget load failed', e)
				this.error = e
				this.pending = []
			} finally {
				this.loading = false
			}
		},

		/**
		 * Resolve the title to show for a pending round (its motion title,
		 * falling back to the round's own title).
		 *
		 * @param {object} round The voting-round object.
		 * @return {string} A display title.
		 *
		 * @spec openspec/specs/dashboard/spec.md#requirement-my-pending-votes-widget
		 */
		voteTitle(round) {
			const motion = round.motion ?? round.decision
			if (motion && typeof motion === 'object' && motion.title) {
				return motion.title
			}
			if (typeof motion === 'string' && this.decisionTitles[motion]) {
				return this.decisionTitles[motion]
			}
			return round.title || round.name || t('decidiq', 'Voting round')
		},

		/**
		 * Read the title of every decision the pending rounds point at by id,
		 * one read per decision. A decision that cannot be read keeps no title.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/dashboard/spec.md#requirement-pending-votes-list-widget
		 */
		async loadDecisionTitles() {
			const ids = [
				...new Set(
					this.pending
						.map((r) => r.motion ?? r.decision)
						.filter(
							(d) =>
								typeof d === 'string'
								&& d !== ''
								&& !(d in this.decisionTitles),
						),
				),
			]
			if (ids.length === 0) {
				return
			}
			const store = useObjectStore()
			const found = await Promise.all(
				ids.map((id) =>
					store
						.fetchObject('decision', id)
						.then((decision) => [id, decision?.title || ''])
						.catch(() => [id, '']),
				),
			)
			this.decisionTitles = {
				...this.decisionTitles,
				...Object.fromEntries(found),
			}
		},

		/**
		 * A round's deadline: the VotingRound schema calls it votingDeadline.
		 *
		 * @param {object} round The voting round.
		 * @return {string|undefined} The deadline.
		 *
		 * @spec openspec/specs/dashboard/spec.md#requirement-pending-votes-list-widget
		 */
		deadlineOf(round) {
			return round.votingDeadline ?? round.deadline
		},

		/**
		 * Map a round's deadline to a translated countdown label.
		 *
		 * @param {object} round The voting-round object.
		 * @return {string} A human countdown label.
		 *
		 * @spec openspec/specs/dashboard/spec.md#requirement-my-pending-votes-widget
		 */
		countdownLabel(round) {
			const deadline = this.deadlineOf(round)
			const { key } = countdownBucket(deadline, Date.now())
			if (key === 'overdue' || key === 'today') {
				return t('decidiq', 'Less than 24 hours remaining')
			}
			if (key === 'tomorrow') {
				return t('decidiq', 'tomorrow')
			}
			if (key === 'unknown') {
				return ''
			}
			return new Date(deadline).toLocaleDateString()
		},

		/**
		 * Navigate to the voting interface for a round's motion.
		 *
		 * @param {object} round The clicked voting-round.
		 * @return {void}
		 *
		 * @spec openspec/specs/dashboard/spec.md#requirement-pending-votes-list-widget
		 */
		openVote(round) {
			const motion = round.motion ?? round.decision
			const motionId =
				motion && typeof motion === 'object' ? motion.id : motion
			if (motionId) {
				this.$router.push({
					name: 'MotionDetail',
					params: { id: String(motionId) },
				})
			}
		},
	},
}
</script>

<style scoped src="./dashboardListWidget.css"></style>

<style scoped>
.dashboard-list-widget__row--urgent {
	border-inline-start: 3px solid var(--color-error, #c93030);
}

.dashboard-list-widget__main {
	display: flex;
	flex-direction: column;
	min-width: 0;
}

.dashboard-list-widget__aside {
	display: flex;
	align-items: center;
	gap: 8px;
}

.dashboard-list-widget__title {
	font-weight: 600;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.dashboard-list-widget__meta {
	font-size: 0.85em;
	color: var(--color-text-maxcontrast, #767676);
}

.dashboard-list-widget__badge {
	display: inline-block;
	padding: 1px 8px;
	border-radius: 12px;
	font-size: 0.8em;
}

.dashboard-list-widget__badge--urgent {
	background: var(--color-error, #c93030);
	color: var(--color-primary-text, #fff);
}
</style>
