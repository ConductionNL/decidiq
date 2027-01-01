<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Dialog: the chair removes an agenda item from the meeting, with confirmation.

 The dialog only asks; the parent calls the chair's guarded DELETE route and
 reports the outcome back through `setResult`, so a refusal (403, or a meeting
 that is not in session) shows in the dialog and the item stays.

 @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
-->
<template>
	<CnDeleteDialog
		ref="dialog"
		:item="item"
		nameField="title"
		:dialogTitle="t('decidiq', 'Remove agenda item')"
		data-testid="agenda-item-remove-dialog"
		@confirm="$emit('confirm', item)"
		@close="$emit('close')" />
</template>

<script>
import { CnDeleteDialog } from '@conduction/nextcloud-vue'

export default {
	name: 'AgendaItemRemoveDialog',

	components: { CnDeleteDialog },

	props: {
		/** The agenda item to remove (its `title` is shown) */
		item: { type: Object, required: true },
	},

	emits: ['confirm', 'close'],

	methods: {
		/**
		 * Show the outcome of the removal in the dialog.
		 *
		 * @param {{success?: boolean, error?: string}} result The outcome
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
		 */
		setResult(result) {
			this.$refs.dialog?.setResult(result)
		},
	},
}
</script>
