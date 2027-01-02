<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Dialog: propose an agenda item for chair review; for the chair of a
 meeting in session, add one straight onto the agenda; or, for a member
 before the meeting opens, add one with title, explanation and duration
 (board DcMeeting).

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
			adds
				? t('decidiq', 'Add agenda item')
				: t('decidiq', 'Propose agenda item')
		"
		data-testid="propose-item-dialog"
		@closing="$emit('close')">
		<template #default>
			<p v-if="!adds">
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
			<NcSelect
				v-if="direct"
				v-model="itemType"
				:inputLabel="t('decidiq', 'Type')"
				:options="typeOptions"
				:clearable="false" />
			<NcTextField
				v-if="adds"
				v-model="estimatedDuration"
				type="number"
				:label="t('decidiq', 'Duration (minutes)')"
				:placeholder="t('decidiq', 'e.g. 10')" />
			<NcTextArea
				v-model="description"
				:label="
					adds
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
			<p v-if="member" data-testid="add-item-member-placement">
				{{
					t(
						'decidiq',
						'You can add items until the meeting opens. If this body reviews proposals, the item goes to the chair as proposed and joins the agenda once accepted.',
					)
				}}
			</p>
		</template>
		<template #actions>
			<NcButton v-if="adds" @click="$emit('close')">
				{{ t('decidiq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="!title"
				@click="$emit('submit', payload())">
				{{ adds ? t('decidiq', 'Add') : t('decidiq', 'Submit proposal') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton, NcSelect, NcTextArea, NcTextField } from '@nextcloud/vue'
import { positiveDuration } from '../utils/agendaProposals.js'
import { itemTypeLabel } from '../utils/statusLabels.js'

export default {
	name: 'ProposeAgendaItemDialog',

	components: { NcButton, CnDialog, NcSelect, NcTextArea, NcTextField },

	props: {
		/** The chair adds the item straight onto the agenda instead of proposing it */
		direct: { type: Boolean, default: false },
		/** A member adds the item before the meeting opens: title, explanation and duration, as on board DcMeeting */
		member: { type: Boolean, default: false },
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
		/**
		 * Whether the dialog adds an item (the chair's add or a member's) rather than proposing one.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		adds() {
			return this.direct || this.member
		},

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
		 * What the dialog submits: title and description, a positive duration for an add, and for the chair's add also the type.
		 *
		 * @return {object} The new item.
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		payload() {
			const item = { title: this.title, description: this.description }
			return (this.direct || this.member) ? { ...item, ...this.durationAndType() } : item
		},

		/**
		 * The extra fields of an add: a positive duration, and for the chair's add also the type.
		 *
		 * @return {object} The extra fields, empty when there are none.
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		durationAndType() {
			const extra = {}
			const duration = positiveDuration(this.estimatedDuration)
			if (duration !== null) {
				extra.estimatedDuration = duration
			}
			if (this.direct) {
				extra.itemType = this.itemType?.id ?? 'discussion'
			}
			return extra
		},
	},
}
</script>
