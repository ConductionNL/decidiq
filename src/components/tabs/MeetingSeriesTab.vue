<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Sidebar tab: recurring series for a Meeting.

 Configures a recurrence pattern (frequency / interval / until /
 exceptions per meeting-series REQ-MSR-001), previews the instance
 count via the frontend mirror of MeetingSeriesService::expandPattern,
 generates the series through POST /api/meetings/{id}/series, and lists
 the existing instances of the meeting's series.

 @spec openspec/specs/meeting-management/spec.md
-->
<template>
	<div class="decidiq-tab decidiq-tab--series" data-testid="meeting-series-tab">
		<div class="decidiq-tab__header">
			<h3 class="decidiq-tab__title">
				{{ t('decidiq', 'Recurring series') }}
				<span
					v-if="!loading && instances.length > 0"
					class="decidiq-tab__count"
					>({{ instances.length }})</span
				>
			</h3>
		</div>

		<CnNoteCard v-if="error" type="error" :title="t('decidiq', 'Series error')">
			{{ error }}
		</CnNoteCard>

		<CnNoteCard
			v-if="successMessage"
			type="success"
			:title="t('decidiq', 'Series generated')">
			{{ successMessage }}
		</CnNoteCard>

		<!-- Pattern form -->
		<form
			class="series-form"
			data-testid="series-pattern-form"
			@submit.prevent="generate">
			<NcSelect
				v-model="frequency"
				:inputLabel="t('decidiq', 'Frequency')"
				:options="frequencyOptions"
				:clearable="false" />
			<NcTextField
				v-model="interval"
				type="number"
				min="1"
				:label="t('decidiq', 'Interval')"
				:placeholder="t('decidiq', 'e.g. 1')" />
			<NcTextField
				v-model="until"
				type="date"
				:label="t('decidiq', 'Until (inclusive)')" />
			<NcSelect
				v-model="standingAgenda"
				:inputLabel="t('decidiq', 'Standing agenda')"
				:options="agendaTemplateOptions"
				label="name"
				data-testid="series-standing-agenda"
				:placeholder="t('decidiq', 'No standing agenda')" />
			<NcTextField
				v-model="exceptions"
				:label="t('decidiq', 'Exception dates')"
				:placeholder="
					t(
						'decidiq',
						'Comma-separated dates, e.g. 2026-07-14, 2026-08-11',
					)
				" />

			<p
				v-if="preview.error === null"
				class="series-form__preview"
				data-testid="series-preview"
				aria-live="polite">
				{{
					n(
						'decidiq',
						'This pattern creates {n} meeting.',
						'This pattern creates {n} meetings.',
						preview.dates.length,
						{
							n: preview.dates.length,
						},
					)
				}}
				<span v-if="preview.truncated">
					{{ t('decidiq', 'The series is capped at 52 instances.') }}
				</span>
			</p>

			<NcButton
				variant="primary"
				type="submit"
				data-testid="series-generate"
				:disabled="
					generating
					|| preview.error !== null
					|| preview.dates.length === 0
				"
				:aria-label="t('decidiq', 'Generate meeting series')">
				{{
					generating
						? t('decidiq', 'Generating…')
						: t('decidiq', 'Generate series')
				}}
			</NcButton>
		</form>

		<NcButton
			v-if="meeting && meeting.seriesPattern"
			variant="secondary"
			data-testid="series-save-standing-agenda"
			:disabled="savingStandingAgenda || !agendaTemplatesLoaded || (!standingAgenda && !meeting.standingAgenda)"
			@click="saveStandingAgenda">
			{{ standingAgenda ? t('decidiq', 'Save standing agenda') : t('decidiq', 'Remove standing agenda') }}
		</NcButton>

		<!-- Existing instances -->
		<div v-if="meeting && meeting.series" class="series-instances">
			<h4>
				{{
					t('decidiq', 'Instances in series {series}', {
						series: meeting.series,
					})
				}}
			</h4>
			<CnDataTable
				:columns="columns"
				:rows="instances"
				:loading="loading"
				rowKey="id"
				:emptyText="t('decidiq', 'No other meetings in this series yet.')"
				:loadingText="t('decidiq', 'Loading series instances…')" />
		</div>
	</div>
</template>

<script>
import { CnDataTable, CnNoteCard } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcSelect, NcTextField } from '@nextcloud/vue'
import { expandRecurrence } from '../../services/agendaRules.js'
import { seriesMembers } from '../../utils/seriesIdentity.js'
import { objectIdRefresher } from './objectIdRefresher.js'
import { ensureRelationType } from './useRelationStore.js'

/**
 * The id of a related object, whether the field holds the id or the object.
 *
 * @param {string|object|null|undefined} ref The field's value.
 * @return {string} The id, or '' when the field is empty.
 */
function idOf(ref) {
	if (!ref) return ''
	return typeof ref === 'object' ? ref.id || ref['@self']?.id || '' : ref
}

/**
 * The standing-agenda part of the tab's state.
 *
 * @return {object} The agenda templates, the chosen one and the saving flag.
 */
function standingAgendaState() {
	return { agendaTemplates: [], agendaTemplatesLoaded: false, standingAgenda: null, savingStandingAgenda: false }
}

export default {
	name: 'MeetingSeriesTab',
	components: { CnDataTable, CnNoteCard, NcButton, NcSelect, NcTextField },
	mixins: [objectIdRefresher],

	data() {
		return {
			loading: false,
			generating: false,
			error: '',
			successMessage: '',
			meeting: null,
			instances: [],
			frequency: 'monthly',
			interval: '1',
			until: '',
			exceptions: '',
			...standingAgendaState(),
		}
	},

	computed: {
		/** @spec openspec/specs/meeting-management/spec.md */
		frequencyOptions() {
			return ['daily', 'weekly', 'monthly']
		},

		/** @spec openspec/specs/meeting-series/spec.md */
		agendaTemplateOptions() {
			return this.agendaTemplates.map((tpl) => ({
				id: tpl.id,
				name: tpl.name || tpl.id,
			}))
		},

		/** @spec openspec/specs/meeting-management/spec.md */
		columns() {
			return [
				{
					key: 'scheduledDate',
					label: this.t('decidiq', 'Scheduled date'),
				},
				{ key: 'title', label: this.t('decidiq', 'Title') },
				{ key: 'lifecycle', label: this.t('decidiq', 'Lifecycle') },
			]
		},

		/** @spec openspec/specs/meeting-management/spec.md */
		pattern() {
			return {
				frequency: this.frequency,
				interval: Number(this.interval) || 1,
				until: this.until,
				exceptions: this.exceptions
					.split(',')
					.map((d) => d.trim())
					.filter((d) => d !== ''),
			}
		},

		/** @spec openspec/specs/meeting-management/spec.md */
		preview() {
			if (!this.meeting || !this.meeting.scheduledDate) {
				return { dates: [], truncated: false, error: 'date' }
			}
			return expandRecurrence(this.meeting.scheduledDate, this.pattern)
		},
	},

	methods: {
		/** @spec openspec/specs/meeting-management/spec.md */
		async refresh() {
			if (!this.objectId) return
			this.loading = true
			this.error = ''
			try {
				const store = ensureRelationType('meeting')
				this.meeting = await store.fetchObject('meeting', this.objectId)
				await this.loadAgendaTemplatesOrReport()
				await this.loadInstances()
			} catch (e) {
				this.error = e?.message || this.t('decidiq', 'Failed to load the meeting.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * The agenda template the meeting's type names, offered when the series has none yet.
		 *
		 * @return {Promise<string>} The template id, or '' when the type names none.
		 * @spec openspec/specs/meeting-series/spec.md
		 */
		async typeDefaultTemplate() {
			const typeId = idOf(this.meeting?.type)
			if (!typeId) return ''
			const type = await ensureRelationType('meeting-type').fetchObject('meeting-type', typeId)
			return idOf(type?.defaultAgendaTemplate)
		},

		/**
		 * Load the agenda templates without letting a failure hide the series' meetings.
		 *
		 * @spec openspec/specs/meeting-series/spec.md
		 */
		async loadAgendaTemplatesOrReport() {
			this.agendaTemplatesLoaded = false
			try {
				await this.loadAgendaTemplates()
				this.agendaTemplatesLoaded = true
			} catch {
				this.agendaTemplates = []
				this.standingAgenda = null
				this.error = this.t('decidiq', 'The agenda templates could not be loaded.')
			}
		},

		/** @spec openspec/specs/meeting-series/spec.md */
		async loadAgendaTemplates() {
			const store = ensureRelationType('agenda-template')
			const rows = await store.fetchCollection('agenda-template', { _limit: 100 })
			this.agendaTemplates = rows || []
			const named = this.meeting?.standingAgenda || (await this.typeDefaultTemplate())
			this.standingAgenda =
				this.agendaTemplateOptions.find((tpl) => tpl.id === named) || null
		},

		/**
		 * Send a request to the meeting's series route.
		 *
		 * @param {string} method The HTTP method.
		 * @param {object} body The JSON body.
		 * @return {Promise<object>} The answer's payload.
		 * @throws {Error} When the route refuses the request; its message is the route's, or empty.
		 * @spec openspec/specs/meeting-series/spec.md
		 */
		async sendSeries(method, body) {
			const url = generateUrl(`/apps/decidiq/api/meetings/${this.objectId}/series`)
			const headers = { 'Content-Type': 'application/json', Accept: 'application/json', requesttoken: OC.requestToken }
			const response = await fetch(url, { method, headers, body: JSON.stringify(body) })
			const payload = await response.json()
			if (!response.ok || payload?.success === false) throw new Error(payload?.message || '')
			return payload
		},

		/** @spec openspec/specs/meeting-series/spec.md */
		async saveStandingAgenda() {
			this.savingStandingAgenda = true
			this.error = ''
			this.successMessage = ''
			try {
				const id = this.standingAgenda?.id || ''
				const payload = await this.sendSeries('PUT', id ? { standingAgenda: id } : { clearStandingAgenda: true })
				this.meeting = { ...this.meeting, standingAgenda: id }
				this.successMessage = payload.message
			} catch (e) {
				this.error = e?.message || this.t('decidiq', 'The standing agenda was not saved.')
			} finally {
				this.savingStandingAgenda = false
			}
		},

		/** @spec openspec/specs/meeting-management/spec.md */
		async loadInstances() {
			if (!this.meeting?.series) {
				this.instances = []
				return
			}
			const store = ensureRelationType('meeting')
			const rows = await store.fetchCollection('meeting', {
				series: this.meeting.series,
				_limit: 100,
			})
			this.instances = seriesMembers(rows, this.meeting)
				.sort((a, b) =>
					String(a.scheduledDate || '').localeCompare(
						String(b.scheduledDate || ''),
					),
				)
		},

		/** @spec openspec/specs/meeting-management/spec.md */
		async generate() {
			const failure = this.t('decidiq', 'Series generation failed.')
			this.generating = true
			this.error = ''
			this.successMessage = ''
			try {
				const body = { pattern: this.pattern, standingAgenda: this.standingAgenda?.id || '' }
				this.successMessage = (await this.sendSeries('POST', body)).message
				await this.refresh()
			} catch (e) {
				this.error = e?.message || failure
			} finally {
				this.generating = false
			}
		},
	},
}
</script>

<style scoped src="./relationTab.css"></style>

<style scoped>
.series-form {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
}

.series-form__preview {
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.series-instances h4 {
	margin: var(--default-grid-baseline) 0;
}
</style>
