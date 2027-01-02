<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 The participation of a voting round in the voting round list (REQ-RBD-004):
 "18 / 30" for an open round, read live from the distribution endpoint, and
 "30 / 30 (closed)" for a closed round, read from its stored counts. It shows
 counts only, never a ballot or who voted.

 @spec openspec/specs/real-time-ballot-distribution/spec.md
-->
<template>
	<span v-if="text" data-testid="voting-round-participation">{{ text }}</span>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import {
	distributionPath,
	participationOf,
	readDistribution,
} from '../../utils/ballotDistribution.js'

export default {
	name: 'VotingParticipationCell',

	props: {
		/** The voting round object of the row. */
		row: { type: Object, default: null },
	},

	data() {
		return { distribution: null }
	},

	computed: {
		/**
		 * The cell text, empty while an open round's counts are not read.
		 *
		 * @return {string}
		 * @spec openspec/specs/real-time-ballot-distribution/spec.md
		 */
		text() {
			const part = participationOf(this.row, this.distribution)
			if (!part) {
				return ''
			}
			const counts = part.voted + ' / ' + part.invited
			if (!part.closed) {
				return counts
			}
			return counts + ' (' + this.t('decidiq', 'Closed').toLocaleLowerCase() + ')'
		},
	},

	watch: {
		row: {
			immediate: true,
			/** @spec openspec/specs/real-time-ballot-distribution/spec.md */
			handler() {
				this.load()
			},
		},
	},

	methods: {
		/**
		 * Read the live counts of an open round; a failure leaves the cell empty.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/real-time-ballot-distribution/spec.md
		 */
		async load() {
			const row = this.row
			this.distribution = null
			const id = row?.id ?? row?.['@self']?.id
			if (!row || row.closedAt || !id) {
				return
			}
			try {
				const resp = await fetch(generateUrl(distributionPath(id)), {
					headers: {
						Accept: 'application/json',
						requesttoken: OC.requestToken,
					},
				})
				if (!resp.ok) {
					return
				}
				const counts = readDistribution(await resp.json())
				if (row === this.row) {
					this.distribution = counts
				}
			} catch {
				this.distribution = null
			}
		},
	},
}
</script>
