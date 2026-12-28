<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 A member's voting history: participation and vote counts, a donut of the
 vote distribution, a table of the rounds (25 per page) and a CSV export.
 Read from GET /api/voting-behaviour/{participantId} and its /history.
 The body comes from the `body` query parameter.

 @spec openspec/specs/member-voting-behaviour-tracking/spec.md
-->
<template>
	<div class="decidiq-voting-history" data-testid="member-voting-history">
		<h2>{{ t('decidiq', 'Voting history') }}</h2>

		<CnNoteCard
			v-if="!bodyId"
			type="warning"
			:title="t('decidiq', 'No governance body chosen')">
			{{
				t(
					'decidiq',
					'Open the voting history from a governance body to see how a member voted there.',
				)
			}}
		</CnNoteCard>

		<CnNoteCard
			v-else-if="error"
			type="error"
			:title="t('decidiq', 'Could not load the voting history')">
			{{ error }}
		</CnNoteCard>

		<template v-else>
			<ul
				v-if="stats"
				class="decidiq-voting-history__stats"
				data-testid="voting-history-stats">
				<li>
					{{ t('decidiq', 'Participation') }}:
					<strong>{{ participation }}</strong>
				</li>
				<li>
					{{ t('decidiq', 'For') }}: <strong>{{ stats.votesFor }}</strong>
				</li>
				<li>
					{{ t('decidiq', 'Against') }}:
					<strong>{{ stats.votesAgainst }}</strong>
				</li>
				<li>
					{{ t('decidiq', 'Abstain') }}:
					<strong>{{ stats.votesAbstain }}</strong>
				</li>
				<li>
					{{ t('decidiq', 'Proxies given') }}:
					<strong>{{ stats.proxiesGiven }}</strong>
				</li>
				<li>
					{{ t('decidiq', 'Proxies received') }}:
					<strong>{{ stats.proxiesReceived }}</strong>
				</li>
			</ul>

			<figure
				v-if="stats"
				class="decidiq-voting-history__donut"
				data-testid="voting-history-donut">
				<svg
					viewBox="0 0 42 42"
					role="img"
					:aria-label="t('decidiq', 'Vote distribution')">
					<circle
						v-for="segment in drawnSegments"
						:key="segment.key"
						cx="21"
						cy="21"
						r="15.915"
						fill="none"
						stroke-width="6"
						:stroke="segment.color"
						:stroke-dasharray="segment.dash"
						:stroke-dashoffset="segment.offset" />
				</svg>
				<figcaption>
					<ul>
						<li v-for="segment in segments" :key="segment.key">
							<span
								class="decidiq-voting-history__swatch"
								:style="{ background: colors[segment.key] }" />
							{{ choiceLabel(segment.key) }}: {{ segment.count }} ({{
								segment.percent
							}}%)
						</li>
					</ul>
				</figcaption>
			</figure>

			<div class="decidiq-voting-history__actions">
				<NcButton
					variant="secondary"
					data-testid="voting-history-export"
					:disabled="!rows.length"
					@click="exportCsv">
					{{ t('decidiq', 'Export as CSV') }}
				</NcButton>
			</div>

			<CnDataTable
				:columns="columns"
				:rows="visibleRows"
				:loading="loading"
				rowKey="rowKey"
				:emptyText="t('decidiq', 'No recorded votes.')"
				:loadingText="t('decidiq', 'Loading the voting history…')">
				<template #column-round_date="{ value }">
					{{ dateLabel(value) }}
				</template>
				<template #column-motion_title="{ row, value }">
					<router-link
						v-if="row.motion_id"
						:to="{ path: `/motions/${row.motion_id}` }">
						{{ value }}
					</router-link>
					<span v-else>{{ value }}</span>
				</template>
				<template #column-vote_value="{ row, value }">
					{{ choiceLabel(value) }}
					<span
						v-if="row.is_proxy"
						class="decidiq-voting-history__badge"
						>{{ t('decidiq', 'Proxy') }}</span
					>
				</template>
			</CnDataTable>

			<nav
				v-if="pages > 1"
				class="decidiq-voting-history__pager"
				:aria-label="t('decidiq', 'Pages of the voting history')">
				<NcButton :disabled="page <= 1" @click="page -= 1">
					{{ t('decidiq', 'Previous') }}
				</NcButton>
				<span>{{
					t('decidiq', 'Page {page} of {pages}', { page, pages })
				}}</span>
				<NcButton :disabled="page >= pages" @click="page += 1">
					{{ t('decidiq', 'Next') }}
				</NcButton>
			</nav>
		</template>
	</div>
</template>

<script>
import { CnDataTable, CnNoteCard } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import {
	donutSegments,
	historyUrl,
	pageCount,
	pageOf,
	participationLine,
	statsUrl,
} from '../../utils/votingHistory.js'

const CIRCUMFERENCE = 100

export default {
	name: 'MemberVotingHistory',
	components: { CnDataTable, CnNoteCard, NcButton },

	data() {
		return {
			loading: false,
			error: '',
			stats: null,
			rows: [],
			page: 1,
			colors: {
				for: 'var(--color-success)',
				against: 'var(--color-error)',
				abstain: 'var(--color-text-maxcontrast)',
			},
		}
	},

	computed: {
		participantId() {
			return String(this.$route?.params?.id || '')
		},

		bodyId() {
			return String(this.$route?.query?.body || '')
		},

		participation() {
			return participationLine(this.stats)
		},

		segments() {
			return donutSegments(this.stats)
		},

		/** The donut's arcs, each starting where the one before ends. */
		drawnSegments() {
			let offset = 25
			return this.segments.map((segment) => {
				const length = (segment.percent / 100) * CIRCUMFERENCE
				const drawn = {
					key: segment.key,
					color: this.colors[segment.key],
					dash: `${length} ${CIRCUMFERENCE - length}`,
					offset,
				}
				offset -= length
				return drawn
			})
		},

		pages() {
			return pageCount(this.rows.length)
		},

		visibleRows() {
			return pageOf(this.rows, this.page)
		},

		columns() {
			return [
				{ key: 'round_date', label: this.t('decidiq', 'Date') },
				{ key: 'motion_title', label: this.t('decidiq', 'Motion') },
				{ key: 'vote_value', label: this.t('decidiq', 'Vote') },
			]
		},
	},

	watch: {
		participantId: 'load',
		bodyId: 'load',
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Load the member's statistics and rounds.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
		 */
		async load() {
			if (!this.participantId || !this.bodyId) return
			this.loading = true
			this.error = ''
			this.page = 1
			try {
				const headers = { requesttoken: window.OC?.requestToken }
				const [stats, history] = await Promise.all([
					fetch(generateUrl(statsUrl(this.participantId, this.bodyId)), {
						headers,
					}),
					fetch(generateUrl(historyUrl(this.participantId, this.bodyId)), {
						headers,
					}),
				])
				if (!stats.ok || !history.ok) {
					throw new Error(
						this.t('decidiq', 'The voting history could not be read.'),
					)
				}
				this.stats = await stats.json()
				const body = await history.json()
				this.rows = (body.results || []).map((row, index) => ({
					...row,
					rowKey: `${row.motion_id}-${index}`,
				}))
			} catch (e) {
				this.error =
					e?.message
					|| this.t('decidiq', 'The voting history could not be read.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Download the member's rounds as a CSV file.
		 *
		 * @return {void}
		 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
		 */
		exportCsv() {
			window.location.assign(
				generateUrl(historyUrl(this.participantId, this.bodyId, 'csv')),
			)
		},

		/**
		 * A date as the user's short date.
		 *
		 * @param {?string} value An ISO date-time
		 * @return {string}
		 */
		dateLabel(value) {
			const date = new Date(value)
			return value && !Number.isNaN(date.getTime())
				? date.toLocaleDateString()
				: ''
		},

		/**
		 * A vote in words.
		 *
		 * @param {string} value for, against or abstain
		 * @return {string}
		 */
		choiceLabel(value) {
			const labels = {
				for: this.t('decidiq', 'For'),
				against: this.t('decidiq', 'Against'),
				abstain: this.t('decidiq', 'Abstain'),
			}
			return labels[value] || value
		},
	},
}
</script>

<style scoped>
.decidiq-voting-history {
	padding: 16px;
}

.decidiq-voting-history__stats {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 24px;
	list-style: none;
	padding: 0;
}

.decidiq-voting-history__donut {
	display: flex;
	align-items: center;
	gap: 24px;
	margin: 16px 0;
}

.decidiq-voting-history__donut svg {
	width: 160px;
	height: 160px;
}

.decidiq-voting-history__swatch {
	display: inline-block;
	width: 12px;
	height: 12px;
	border-radius: 50%;
	margin-inline-end: 6px;
}

.decidiq-voting-history__badge {
	margin-inline-start: 8px;
	padding: 2px 8px;
	border-radius: var(--border-radius-pill);
	background: var(--color-background-dark);
}

.decidiq-voting-history__pager {
	display: flex;
	align-items: center;
	gap: 16px;
	margin-top: 16px;
}
</style>
