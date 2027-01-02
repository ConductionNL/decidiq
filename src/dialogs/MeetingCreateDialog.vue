<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 The New meeting dialog the Meetings page's Add button opens (`createModal`).
 It saves the meeting, and when the Recurrence panel names a frequency it
 makes the series from that meeting in the same step, so the secretary does
 not need a second visit to the meeting page (REQ-RMS-001). The standing
 agenda is the agenda template every meeting of the series starts with
 (REQ-MSR-006).

 @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001
 @spec openspec/specs/meeting-series/spec.md
-->
<template>
	<CnDialog
		:name="t('decidiq', 'New meeting')"
		size="normal"
		data-testid="meeting-create-dialog"
		@closing="$emit('close')">
		<form class="meeting-create" @submit.prevent="save">
			<NcTextField
				v-model="form.title"
				data-testid="meeting-create-title"
				:label="t('decidiq', 'Title')" />
			<NcSelect
				v-model="form.meetingType"
				data-testid="meeting-create-type"
				:inputLabel="t('decidiq', 'Meeting type')"
				:options="typeOptions"
				:reduce="(o) => o.value"
				:clearable="false" />
			<NcSelect
				v-model="form.governanceBody"
				data-testid="meeting-create-body"
				:inputLabel="t('decidiq', 'Body')"
				:options="bodyOptions"
				:reduce="(o) => o.value"
				label="label" />
			<NcTextField
				v-model="form.scheduledDate"
				type="datetime-local"
				data-testid="meeting-create-start"
				:label="t('decidiq', 'Start date')" />
			<NcTextField
				v-model="form.endDate"
				type="datetime-local"
				:label="t('decidiq', 'End date')" />
			<NcSelect
				v-model="form.meetingMode"
				:inputLabel="t('decidiq', 'Attendance mode')"
				:options="modeOptions"
				:reduce="(o) => o.value"
				:clearable="false" />
			<NcTextField v-model="form.location" :label="t('decidiq', 'Location')" />

			<fieldset class="meeting-create__recurrence" data-testid="meeting-create-recurrence">
				<legend>{{ t('decidiq', 'Recurrence') }}</legend>
				<NcSelect
					v-model="recurrence.frequency"
					data-testid="meeting-create-frequency"
					:inputLabel="t('decidiq', 'Frequency')"
					:options="frequencyOptions"
					:reduce="(o) => o.value"
					:placeholder="t('decidiq', 'Does not repeat')" />
				<template v-if="recurrence.frequency">
					<NcTextField
						v-model="recurrence.interval"
						type="number"
						min="1"
						:label="t('decidiq', 'Interval')" />
					<NcTextField
						v-model="recurrence.until"
						type="date"
						:label="t('decidiq', 'Until (inclusive)')" />
					<NcSelect
						v-model="recurrence.standingAgenda"
						data-testid="meeting-create-standing-agenda"
						:inputLabel="t('decidiq', 'Standing agenda')"
						:options="agendaOptions"
						:reduce="(o) => o.value"
						label="label"
						:placeholder="t('decidiq', 'No standing agenda')" />
				</template>
			</fieldset>

			<p v-if="error" class="meeting-create__error" role="alert">
				{{ error }}
			</p>
		</form>
		<template #actions>
			<NcButton
				variant="primary"
				data-testid="meeting-create-confirm"
				:disabled="working || !canSave"
				@click="save">
				{{ t('decidiq', 'Create meeting') }}
			</NcButton>
			<NcButton data-testid="meeting-create-cancel" @click="$emit('close')">
				{{ t('decidiq', 'Cancel') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { generateUrl as appUrl } from '@nextcloud/router'
import { NcButton, NcSelect, NcTextField } from '@nextcloud/vue'
import { ensureRelationType } from '../components/tabs/useRelationStore.js'
import {
	buildMeetingPayload,
	buildSeriesRequest,
	canCreateMeeting,
	FREQUENCIES,
	MEETING_MODES,
	MEETING_TYPES,
	saveMeetingThenSeries,
} from './meetingCreate.js'

/**
 * The form values of a new meeting.
 *
 * @return {object} Empty form values, in-person, regular type.
 */
function emptyForm() {
	return {
		title: '',
		meetingType: 'regular',
		governanceBody: null,
		scheduledDate: '',
		endDate: '',
		meetingMode: 'in-person',
		location: '',
	}
}

/**
 * The values of the Recurrence panel of a new meeting.
 *
 * @return {object} A meeting that does not repeat.
 */
function emptyRecurrence() {
	return { frequency: null, interval: '1', until: '', standingAgenda: null }
}

export default {
	name: 'MeetingCreateDialog',
	components: { CnDialog, NcButton, NcSelect, NcTextField },
	emits: ['close'],

	data() {
		return {
			working: false,
			error: '',
			// The meeting saved before a series request failed; a retry makes only the series.
			savedId: null,
			bodies: [],
			agendaTemplates: [],
			form: emptyForm(),
			recurrence: emptyRecurrence(),
		}
	},

	computed: {
		/** @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001 */
		canSave() {
			return canCreateMeeting(this.form)
		},

		/** @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001 */
		typeOptions() {
			const labels = {
				regular: this.t('decidiq', 'Regular'),
				extraordinary: this.t('decidiq', 'Extraordinary'),
				committee: this.t('decidiq', 'Committee'),
				'public hearing': this.t('decidiq', 'Public hearing'),
				general_assembly: this.t('decidiq', 'General assembly'),
				'informational-session': this.t('decidiq', 'Information session'),
			}
			return MEETING_TYPES.map((value) => ({ value, label: labels[value] }))
		},

		/** @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001 */
		modeOptions() {
			const labels = {
				'in-person': this.t('decidiq', 'In person'),
				digital: this.t('decidiq', 'Digital'),
				hybrid: this.t('decidiq', 'Hybrid'),
			}
			return MEETING_MODES.map((value) => ({ value, label: labels[value] }))
		},

		/** @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001 */
		frequencyOptions() {
			const labels = {
				daily: this.t('decidiq', 'Daily'),
				weekly: this.t('decidiq', 'Weekly'),
				monthly: this.t('decidiq', 'Monthly'),
			}
			return FREQUENCIES.map((value) => ({ value, label: labels[value] }))
		},

		/** @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001 */
		bodyOptions() {
			return this.bodies.map((b) => ({ value: b.id, label: b.name || b.title || b.id }))
		},

		/** @spec openspec/specs/meeting-series/spec.md */
		agendaOptions() {
			return this.agendaTemplates.map((t) => ({ value: t.id, label: t.name || t.id }))
		},
	},

	watch: {
		// A saved meeting only matches the form it came from: after an edit the retry saves the meeting again.
		form: {
			deep: true,
			/** @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001 */
			handler() {
				this.savedId = null
			},
		},
	},

	/** @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001 */
	async mounted() {
		try {
			const bodies = await ensureRelationType('governance-body').fetchCollection('governance-body', { _limit: 100 })
			this.bodies = bodies || []
			const templates = await ensureRelationType('agenda-template').fetchCollection('agenda-template', { _limit: 100 })
			this.agendaTemplates = templates || []
		} catch (e) {
			this.error = e?.message || ''
		}
	},

	methods: {
		/** @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001 */
		async save() {
			if (!this.canSave || this.working) return
			this.working = true
			this.error = ''
			try {
				await this.saveAndOpen()
			} catch (e) {
				this.error = e?.message || this.t('decidiq', 'The meeting could not be saved.')
			} finally {
				this.working = false
			}
		},

		/**
		 * Save the meeting and its series, then open the meeting page.
		 *
		 * @return {Promise<void>} Resolves once the page is open, or when an error is shown.
		 * @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001
		 */
		async saveAndOpen() {
			const { id, done } = await saveMeetingThenSeries({
				savedId: this.savedId,
				saveMeeting: () => this.saveMeeting(),
				request: buildSeriesRequest(this.recurrence),
				makeSeries: (meetingId, request) => this.makeSeries(meetingId, request),
			})
			this.savedId = id
			if (!id) {
				this.error = this.t('decidiq', 'The meeting could not be saved.')
				return
			}
			if (!done) return
			this.savedId = null
			this.$emit('close')
			this.$router.push({ name: 'MeetingDetail', params: { id } })
		},

		/**
		 * Save the meeting object from the form.
		 *
		 * @return {Promise<string|undefined>} The saved meeting's id.
		 * @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001
		 */
		async saveMeeting() {
			const saved = await ensureRelationType('meeting').saveObject('meeting', buildMeetingPayload(this.form))
			return saved?.id || saved?.['@self']?.id
		},

		/**
		 * Make the series from the saved meeting.
		 *
		 * @param {string} id The saved meeting's id.
		 * @param {object} request The series request.
		 * @return {Promise<boolean>} True when the series was made.
		 * @spec openspec/specs/meeting-series/spec.md
		 */
		async makeSeries(id, request) {
			const response = await fetch(appUrl(`/apps/decidiq/api/meetings/${id}/series`), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
					requesttoken: OC.requestToken,
				},
				body: JSON.stringify(request),
			})
			const payload = await response.json().catch(() => ({}))
			if (response.ok && payload?.success !== false) return true
			this.error = payload?.message || this.t('decidiq', 'Series generation failed.')
			return false
		},
	},
}
</script>

<style scoped>
.meeting-create {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline, 4px);
}

.meeting-create__recurrence {
	margin-top: calc(var(--default-grid-baseline, 4px) * 3);
	padding: calc(var(--default-grid-baseline, 4px) * 3);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.meeting-create__recurrence legend {
	padding-inline: var(--default-grid-baseline, 4px);
	font-weight: bold;
}

.meeting-create__error {
	color: var(--color-error-text);
}
</style>
