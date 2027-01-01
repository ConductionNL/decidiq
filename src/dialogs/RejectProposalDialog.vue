<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Dialog: the chair rejects a proposed agenda item and says why. The reason
 goes to the proposer in the notice the guarded proposal route sends.

 @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
-->
<template>
	<CnDialog
		:name="t('decidiq', 'Reject proposal')"
		size="small"
		data-testid="reject-proposal-dialog"
		@closing="$emit('close')">
		<template #default>
			<p>
				{{
					t('decidiq', 'Reject "{title}" and tell the proposer why.', {
						title: proposal.title,
					})
				}}
			</p>
			<NcTextArea
				v-model="reason"
				:label="t('decidiq', 'Reason')"
				data-testid="reject-proposal-reason" />
		</template>
		<template #actions>
			<NcButton data-testid="reject-proposal-cancel" @click="$emit('close')">
				{{ t('decidiq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="error"
				data-testid="reject-proposal-confirm"
				@click="$emit('submit', reason.trim())">
				{{ t('decidiq', 'Reject') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { NcButton, NcTextArea } from '@nextcloud/vue'
import { CnDialog } from '@conduction/nextcloud-vue'

export default {
	name: 'RejectProposalDialog',

	components: { NcTextArea, NcButton, CnDialog },

	props: {
		/** The proposed agenda item (its `title` is shown) */
		proposal: { type: Object, required: true },
	},

	emits: ['close', 'submit'],

	data: () => ({
		// Why the chair rejects it; the proposer reads this in the notice.
		reason: '',
	}),
}
</script>
