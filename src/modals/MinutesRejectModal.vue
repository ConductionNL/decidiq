<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Reject-with-comment dialog for the minutes approval workflow
 (minutes-ui-v1). The comment is mandatory — the server refuses a
 rejection without one; this dialog enforces the same rule client-side.

 @spec openspec/specs/resolution-minutes/spec.md
-->
<template>
	<CnDialog
		:name="t('decidiq', 'Reject minutes')"
		data-testid="minutes-reject-modal"
		@closing="$emit('close')">
		<template #default>
			<p>
				{{
					t(
						'decidiq',
						'The minutes return to draft so the secretary can rework them. A comment explaining the rejection is required.',
					)
				}}
			</p>
			<NcTextArea
				v-model="comment"
				data-testid="minutes-reject-comment"
				:label="t('decidiq', 'Rejection comment')"
				:placeholder="t('decidiq', 'e.g. Attendance list incomplete')"
				resize="vertical" />
		</template>
		<template #actions>
			<NcButton
				variant="error"
				data-testid="minutes-reject-confirm"
				:disabled="!comment.trim()"
				@click="$emit('confirm', comment.trim())">
				{{ t('decidiq', 'Reject') }}
			</NcButton>
			<NcButton @click="$emit('close')">
				{{ t('decidiq', 'Cancel') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton, NcTextArea } from '@nextcloud/vue'

export default {
	name: 'MinutesRejectModal',
	components: { NcButton, CnDialog, NcTextArea },
	data() {
		return {
			comment: '',
		}
	},
}
</script>
