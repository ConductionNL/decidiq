<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Dialog: the chair rejects a proposed agenda item and says why.

 The dialog owns only the reason; the parent sends the decision on @submit.

 @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
-->
<template>
	<CnDialog
		:name="t('decidiq', 'Reject proposal')"
		data-testid="reject-proposal-dialog"
		@closing="$emit('close')">
		<template #default>
			<p>
				{{
					t('decidiq', 'The proposer is told that {title} was rejected.', {
						title,
					})
				}}
			</p>
			<NcTextArea
				v-model="reason"
				:label="t('decidiq', 'Reason')"
				:placeholder="
					t('decidiq', 'Why is this item not put on the agenda?')
				" />
		</template>
		<template #actions>
			<NcButton
				variant="error"
				data-testid="reject-proposal-confirm"
				@click="$emit('submit', reason)">
				{{ t('decidiq', 'Reject') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton, NcTextArea } from '@nextcloud/vue'

export default {
	name: 'RejectProposalDialog',

	components: { CnDialog, NcButton, NcTextArea },

	props: {
		/** Title of the proposed item, named in the note to the proposer */
		title: { type: String, default: '' },
	},

	emits: ['submit', 'close'],

	data() {
		return {
			reason: '',
		}
	},
}
</script>
