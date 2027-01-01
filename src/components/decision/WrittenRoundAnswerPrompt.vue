<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 The decision's Overview tells a member of an open written round to answer,
 with a button that opens the answer buttons on "Route and voting". It shows
 nothing for anyone the round was not put to, and nothing without an open round.
-->
<template>
	<div
		v-if="state && state.open && state.inElectorate"
		class="decidiq-answer-prompt"
		data-testid="written-answer-prompt">
		<p class="decidiq-answer-prompt__text">
			{{
				state.answered
					? t('decidiq', 'You answered this written round. You can change your answer until it closes.')
					: t('decidiq', 'This decision is being decided in writing and waits for your answer.')
			}}
		</p>
		<NcButton
			:variant="state.answered ? 'secondary' : 'primary'"
			data-testid="written-answer-prompt-open"
			@click="openAnswerPanel">
			{{
				state.answered
					? t('decidiq', 'Change your answer')
					: t('decidiq', 'Answer the written round')
			}}
		</NcButton>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import { fetchOwnAnswer, goToAnswerPanel } from '../../utils/writtenRound.js'

export default {
	name: 'WrittenRoundAnswerPrompt',
	components: { NcButton },

	props: {
		/** The bound decision's id. */
		objectId: { type: [String, Number], default: '' },
		/** The loaded decision, or null while it is still being fetched. */
		objectData: { type: Object, default: null },
	},

	data() {
		return { state: null }
	},

	computed: {
		/**
		 * The decision and whether a written round is open on it, as one key to watch.
		 *
		 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else
		 */
		watchKey() {
			return `${this.objectId}|${this.objectData?.writtenRoundState || ''}`
		},
	},

	watch: {
		watchKey: { immediate: true, handler: 'load' },
	},

	methods: {
		/**
		 * Read the member's own state when the decision has an open written round.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else
		 */
		async load() {
			if (!this.objectId || this.objectData?.writtenRoundState !== 'open') {
				this.state = null
				return
			}
			this.state = await fetchOwnAnswer(String(this.objectId))
		},

		/**
		 * Switch to the tab with the answer buttons.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
		 */
		openAnswerPanel() {
			return goToAnswerPanel(this.$router, this.$route)
		},
	},
}
</script>

<style scoped>
.decidiq-answer-prompt {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
}

.decidiq-answer-prompt__text {
	margin: 0;
}
</style>
