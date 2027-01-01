<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Dialog: propose an agenda item for chair review, or, for the chair of a
 meeting in session, add one straight onto the agenda.

 Extracted from AgendaBuilder per the modal-isolation rule (ADR-004):
 the dialog owns only the form state; the parent performs the actual
 proposal write on @submit. The chair's add follows board DcLiveMeeting:
 title, type, duration and an optional explanation, and a line that says
 where the item lands.

 @spec openspec/specs/agenda-management/spec.md
-->
<template>
	<CnDialog
		:name="
			direct
				? t('decidiq', 'Add agenda item')
				: t('decidiq', 'Propose agenda item')
		"
		data-testid="propose-item-dialog"
		@closing="$emit('close')">
		<template #default>
			<p v-if="!direct">
				{{
					t(
						'decidiq',
						'Fill in the agenda item details. The chair will approve or reject your proposal.',
					)
				}}
			</p>
			<NcTextField
				v-model="title"
				:label="t('decidiq', 'Title')"
				:placeholder="t('decidiq', 'Agenda item title')"
				required />
			<template v-if="direct">
				<NcSelect
					v-model="itemType"
					:inputLabel="t('decidiq', 'Type')"
					:options="typeOptions"
					:clearable="false" />
				<NcTextField
					v-model="estimatedDuration"
					type="number"
					:label="t('decidiq', 'Duration (minutes)')"
					:placeholder="t('decidiq', 'e.g. 10')" />
			</template>
			<NcTextArea
				v-model="description"
				:label="
					direct
						? t('decidiq', 'Explanation (optional)')
						: t('decidiq', 'Description')
				"
				:placeholder="t('decidiq', 'Describe the agenda item')" />
			<p v-if="direct && nextNumber > 0" data-testid="add-item-placement">
				{{
					t(
						'decidiq',
						'The item goes to the bottom as number {n} and can be taken up at once.',
						{ n: nextNumber },
					)
				}}
			</p>
		</template>
		<template #actions>
			<NcButton v-if="direct" @click="$emit('close')">
				{{ t('decidiq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="!title"
				@click="$emit('submit', payload())">
				{{ direct ? t('decidiq', 'Add') : t('decidiq', 'Submit proposal') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton, NcSelect, NcTextArea, NcTextField } from '@nextcloud/vue'
import { itemTypeLabel } from '../utils/statusLabels.js'

export default {
	name: 'ProposeAgendaItemDialog',

	components: { NcButton, CnDialog, NcSelect, NcTextArea, NcTextField },

	props: {
		/** The chair adds the item straight onto the agenda instead of proposing it */
		direct: { type: Boolean, default: false },
		/** The number the chair's new item gets at the bottom of the agenda; 0 hides the line */
		nextNumber: { type: Number, default: 0 },
	},

	emits: ['submit', 'close'],

	data() {
		return {
			title: '',
			description: '',
			itemType: { id: 'discussion', label: itemTypeLabel('discussion') },
			estimatedDuration: '',
		}
	},

	computed: {
		/** @spec openspec/specs/agenda-management/spec.md */
		typeOptions() {
			return ['informational', 'discussion', 'decision'].map((id) => ({
				id,
				label: itemTypeLabel(id),
			}))
		},
	},

	methods: {
		/**
		 * What the dialog submits: title and description, and for the chair's add also the type and a positive duration.
		 *
		 * @return {object} The new item.
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
		 */
		payload() {
			const item = { title: this.title, description: this.description }
			if (!this.direct) {
				return item
			}
			const duration = Number(this.estimatedDuration)
			item.itemType = this.itemType?.id ?? 'discussion'
			if (Number.isFinite(duration) && duration > 0) {
				item.estimatedDuration = duration
			}
			return item
		},
	},
}
</script>
