<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
  The ballot distribution of an open voting round: "Invited: N / Voted: M",
  read every 5 seconds, and for the chair or secretary the "Send reminder"
  button that reminds the members who have not voted. Counts only: the
  endpoint never returns a vote value or a voter.

  @spec openspec/specs/real-time-ballot-distribution/spec.md
-->
<template>
	<div class="decidiq-distribution" data-testid="ballot-distribution">
		<p v-if="distribution" data-testid="ballot-distribution-counter">
			{{
				t('decidiq', 'Invited: {invited} / Voted: {voted}', {
					invited: distribution.invited,
					voted: distribution.voted,
				})
			}}
		</p>
		<NcButton
			v-if="canRemind"
			data-testid="ballot-distribution-remind"
			:disabled="reminding || secondsLeft > 0"
			@click="sendReminder">
			{{
				secondsLeft > 0
					? t('decidiq', 'Send reminder ({seconds}s)', {
							seconds: secondsLeft,
						})
					: t('decidiq', 'Send reminder')
			}}
		</NcButton>
		<p
			v-if="showsNotice"
			class="decidiq-distribution__notice"
			data-testid="ballot-distribution-secret-notice">
			{{
				t(
					'decidiq',
					'This round is secret, so the reminder also reaches members who have already voted.',
				)
			}}
		</p>
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import {
	cooldownSecondsLeft,
	DISTRIBUTION_POLL_MS,
	distributionPath,
	readDistribution,
	REMIND_COOLDOWN_SECONDS,
	remindPath,
	showsSecretRoundNotice,
} from '../utils/ballotDistribution.js'

export default {
	name: 'VotingDistribution',

	components: { NcButton },

	props: {
		/** UUID of the open voting round. */
		roundId: {
			type: String,
			required: true,
		},

		/** Whether the reader is the meeting's chair or secretary and may send the reminder. */
		canRemind: {
			type: Boolean,
			default: false,
		},

		/** Whether the round is a secret ballot, where the reminder cannot skip members who voted. */
		secretRound: {
			type: Boolean,
			default: false,
		},
	},

	data() {
		return {
			distribution: null,
			reminding: false,
			disabledUntil: 0,
			now: Date.now(),
			pollTimer: null,
			clockTimer: null,
		}
	},

	computed: {
		/**
		 * Whether the secret-round notice is shown under the reminder button.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/real-time-ballot-distribution/spec.md
		 */
		showsNotice() {
			return showsSecretRoundNotice(this.canRemind, this.secretRound)
		},

		/**
		 * Seconds left before the reminder button is enabled again.
		 *
		 * @return {number}
		 * @spec openspec/specs/real-time-ballot-distribution/spec.md
		 */
		secondsLeft() {
			return cooldownSecondsLeft(this.disabledUntil, this.now)
		},
	},

	watch: {
		roundId: {
			/**
			 * @spec exclude Re-reads the counter when the panel switches to another round.
			 */
			handler() {
				this.distribution = null
				this.load()
			},
		},
	},

	/** @spec openspec/specs/real-time-ballot-distribution/spec.md */
	mounted() {
		this.load()
		this.pollTimer = setInterval(this.load, DISTRIBUTION_POLL_MS)
		this.clockTimer = setInterval(() => {
			this.now = Date.now()
		}, 1000)
	},

	/** @spec exclude lifecycle teardown; clears the two timers started in mounted() */
	beforeUnmount() {
		clearInterval(this.pollTimer)
		clearInterval(this.clockTimer)
	},

	methods: {
		/**
		 * Read the counter; a failure keeps the previous counts until the next poll.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/real-time-ballot-distribution/spec.md
		 */
		async load() {
			const roundId = this.roundId
			try {
				const resp = await fetch(generateUrl(distributionPath(roundId)), {
					headers: {
						Accept: 'application/json',
						requesttoken: OC.requestToken,
					},
				})
				if (resp.ok && roundId === this.roundId) {
					this.distribution = readDistribution(await resp.json())
				}
			} catch {
				// Keep the last counts; the next poll tries again.
			}
		},

		/**
		 * Ask the server to remind the members who have not voted.
		 *
		 * @return {Promise<?number>} How many members were reminded, or null when it failed.
		 * @spec openspec/specs/real-time-ballot-distribution/spec.md
		 */
		async postReminder() {
			try {
				const resp = await fetch(generateUrl(remindPath(this.roundId)), {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						requesttoken: OC.requestToken,
					},
				})
				return resp.ok ? (await resp.json()).reminded : null
			} catch {
				return null
			}
		},

		/**
		 * Remind the members who have not voted, and lock the button for a minute.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/real-time-ballot-distribution/spec.md
		 */
		async sendReminder() {
			this.reminding = true
			const reminded = await this.postReminder()
			this.reminding = false
			this.announce(reminded)
		},

		/**
		 * Tell the reader how the reminder went, and lock the button after a success.
		 *
		 * @param {?number} reminded How many members were reminded, or null when it failed.
		 * @return {void}
		 * @spec openspec/specs/real-time-ballot-distribution/spec.md
		 */
		announce(reminded) {
			if (reminded === null) {
				showError(t('decidiq', 'The reminder could not be sent.'))
				return
			}
			this.lockButton()
			showSuccess(this.sentText(reminded))
		},

		/**
		 * The toast text after a reminder went out.
		 *
		 * @param {number} reminded How many members were reminded.
		 * @return {string}
		 * @spec openspec/specs/real-time-ballot-distribution/spec.md
		 */
		sentText(reminded) {
			return n(
				'decidiq',
				'Reminder sent to {count} member',
				'Reminder sent to {count} members',
				reminded,
				{ count: reminded },
			)
		},

		/**
		 * Disable the reminder button for a minute, so members are not flooded.
		 *
		 * @return {void}
		 * @spec openspec/specs/real-time-ballot-distribution/spec.md
		 */
		lockButton() {
			this.now = Date.now()
			this.disabledUntil = this.now + REMIND_COOLDOWN_SECONDS * 1000
		},
	},
}
</script>

<style scoped>
.decidiq-distribution {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: var(--default-grid-baseline, 4px)
		calc(var(--default-grid-baseline, 4px) * 3);
}
</style>
