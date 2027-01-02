<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 The warning a disputed voting round shows: a recount found counts that differ
 from the first count, and lists the counts that moved.

 @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-002-discrepancy-sets-votinground-result-to-disputed-and-creates-a-comparison-note
-->
<template>
	<NcNoteCard type="warning" class="decidiq-recount-banner" data-testid="recount-banner">
		<p>
			<strong>{{ t('decidiq', 'Disputed result') }}</strong>
		</p>
		<p>
			{{ t('decidiq', 'A recount found counts that differ from the first count. The chair or secretary settles the result.') }}
		</p>
		<ul v-if="rows.length > 0">
			<li v-for="row in rows" :key="row.key">
				{{ rowText(row) }}
			</li>
		</ul>
	</NcNoteCard>
</template>

<script>
import { NcNoteCard } from '@nextcloud/vue'
import { recountRows } from '../utils/recountNote.js'

/**
 * Warning banner of a disputed voting round.
 *
 * @spec openspec/specs/vote-review-and-recount/spec.md
 */
export default {
	name: 'VotingRecountBanner',

	components: { NcNoteCard },

	props: {
		/** The disputed voting round; its `recountNote` holds the comparison. */
		round: {
			type: Object,
			required: true,
		},
	},

	computed: {
		/**
		 * The counts the recount moved.
		 *
		 * @return {Array<{key: string, original: number, recount: number}>}
		 * @spec openspec/specs/vote-review-and-recount/spec.md
		 */
		rows() {
			return recountRows(this.round?.recountNote)
		},
	},

	methods: {
		/**
		 * One count as a line of the banner.
		 *
		 * @param {{key: string, original: number, recount: number}} row The count
		 * @return {string}
		 * @spec openspec/specs/vote-review-and-recount/spec.md
		 */
		rowText(row) {
			const labels = {
				For: this.t('decidiq', 'For'),
				Against: this.t('decidiq', 'Against'),
				Abstain: this.t('decidiq', 'Abstain'),
			}
			return this.t('decidiq', '{label}: {original} first count, {recount} recount', {
				label: labels[row.key],
				original: row.original,
				recount: row.recount,
			})
		},
	},
}
</script>

<style scoped>
.decidiq-recount-banner ul {
	margin: 4px 0 0 20px;
	list-style: disc;
}
</style>
