<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<div class="decidiq-distribution">
		<p v-if="distribution" data-testid="ballot-distribution">
			{{
				t('decidiq', 'Invited: {invited} / Voted: {voted}', {
					invited: distribution.invited,
					voted: distribution.voted,
				})
			}}
		</p>
		<NcButton
			v-if="canRemind"
			data-testid="send-reminder"
			:disabled="coolingDown"
			@click="sendReminder">
			{{ t('decidiq', 'Send reminder') }}
		</NcButton>
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import { readRequestHeaders } from '../utils/requestHeaders.js'
import { postJson } from './tabs/jsonRequests.js'

const REFRESH_MS = 5000
const PAUSE_MS = 60000

/**
 * How many members are invited to an open round and how many have voted,
 * refreshed every 5 seconds, with a button for the chair or secretary to
 * remind the members who have not voted (paused for 60 seconds after use).
 *
 * @spec openspec/specs/voting-system/spec.md
 */
export default {
	name: 'RoundDistribution',

	components: { NcButton },

	props: {
		/** UUID of the open voting round. */
		roundId: { type: String, required: true },

		/** Whether the viewer is the meeting's chair or secretary, who may send the reminder. */
		canRemind: { type: Boolean, default: false },
	},

	data() {
		return { distribution: null, coolingDown: false, timer: null, pause: null }
	},

	watch: {
		/** @spec openspec/specs/voting-system/spec.md */
		roundId() {
			this.distribution = null
			this.load()
		},
	},

	/** @spec openspec/specs/voting-system/spec.md */
	mounted() {
		this.load()
		this.timer = setInterval(this.load, REFRESH_MS)
	},

	/** @spec exclude lifecycle teardown; only clears the refresh interval started in mounted() */
	beforeUnmount() {
		clearInterval(this.timer)
		clearTimeout(this.pause)
	},

	methods: {
		/**
		 * Read the counts (invited and voted only). A failure keeps the previous counts.
		 *
		 * @spec openspec/specs/voting-system/spec.md
		 */
		async load() {
			try {
				const resp = await fetch(
					generateUrl(`/apps/decidiq/api/voting-rounds/${this.roundId}/distribution`),
					{ headers: readRequestHeaders() },
				)
				if (resp.ok) {
					this.distribution = await resp.json()
				}
			} catch {
				// Keep the last counts; the next refresh tries again.
			}
		},

		/**
		 * Remind the members who have not voted and pause the button.
		 *
		 * @spec openspec/specs/voting-system/spec.md
		 */
		async sendReminder() {
			this.coolingDown = true
			this.pause = setTimeout(() => {
				this.coolingDown = false
			}, PAUSE_MS)
			try {
				const resp = await postJson(`/apps/decidiq/api/voting-rounds/${this.roundId}/remind`)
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
	},
}
</script>
