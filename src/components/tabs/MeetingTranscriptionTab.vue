<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Meeting transcription panel (meeting-transcription-ai-minutes).

 On the meeting detail view: pick a transcription source (uploaded meeting-folder
 file or discovered Talk recording), confirm consent, request transcription,
 watch the status lifecycle, browse the transcript grouped per agenda item, and
 — when an AI provider is available — generate draft minutes with a provenance
 banner and per-section accept/edit/discard markers plus unverified-suggestion
 flags. Provider absence is shown as an explanation, never an error.

 @spec openspec/specs/meeting-transcription/spec.md
-->
<template>
	<div
		class="decidiq-tab decidiq-tab--transcription"
		data-testid="meeting-transcription-tab">
		<div class="decidiq-tab__header">
			<h3 class="decidiq-tab__title">
				{{ t('decidiq', 'Transcription') }}
			</h3>
		</div>

		<CnNoteCard
			v-if="error"
			type="error"
			:title="t('decidiq', 'Transcription error')">
			{{ error }}
		</CnNoteCard>

		<!-- Provider-unavailable messaging (first-class state, not an error). -->
		<CnNoteCard
			v-if="loaded && !providerAvailable"
			type="warning"
			data-testid="transcription-unavailable"
			:title="t('decidiq', 'Transcription unavailable')">
			{{
				t(
					'decidiq',
					'No speech-to-text provider is installed on this instance. You can still attach a recording and record consent; transcription becomes available once a provider (e.g. a local Whisper app) is installed.',
				)
			}}
		</CnNoteCard>

		<!-- Attach a source. -->
		<section class="decidiq-transcription__attach">
			<label
				class="decidiq-transcription__label"
				for="transcription-source-select">
				{{ t('decidiq', 'Recording source') }}
			</label>
			<!--
				@nextcloud/vue v9 renamed the NcSelect model to
				`modelValue` / `update:modelValue` and DELETED the v8 pair:
				there is no `value` prop left to bind and the deprecated
				`input` event is no longer emitted. The v8 form still renders a
				working-looking combobox that opens, filters and highlights an
				option — it simply never tells the parent what was picked, so
				`selectedSource` stayed null and "Attach recording" stayed
				disabled forever.
			-->
			<NcSelect
				inputId="transcription-source-select"
				data-testid="transcription-source-select"
				:inputLabel="t('decidiq', 'Recording source')"
				:options="sourceOptions"
				:modelValue="selectedSource"
				label="label"
				@update:modelValue="onSelectSource" />
			<p
				v-if="loaded && sourceOptions.length === 0"
				class="decidiq-transcription__hint">
				{{
					t(
						'decidiq',
						"No audio files found in this meeting's folder. Upload a recording to the meeting folder, then refresh.",
					)
				}}
			</p>
			<NcButton
				variant="primary"
				data-testid="transcription-attach"
				:disabled="!selectedSource"
				@click="openConsent">
				{{ t('decidiq', 'Attach recording') }}
			</NcButton>
		</section>

		<!-- Existing transcript + lifecycle. -->
		<section
			v-if="transcript"
			class="decidiq-transcription__status"
			data-testid="transcription-status">
			<CnStatusBadge :label="statusLabel" :colorMap="statusColors" />
			<p
				v-if="transcript.status === 'failed' && transcript.failureReason"
				class="decidiq-transcription__hint">
				{{ t('decidiq', 'Reason:') }} {{ transcript.failureReason }}
			</p>
			<NcButton
				v-if="canTranscribe"
				variant="secondary"
				data-testid="transcription-transcribe"
				:disabled="working"
				@click="transcribe">
				{{
					transcript.status === 'failed'
						? t('decidiq', 'Retry transcription')
						: t('decidiq', 'Transcribe')
				}}
			</NcButton>
			<NcButton
				v-if="transcript.status === 'done'"
				variant="tertiary"
				data-testid="transcription-realign"
				:disabled="working"
				@click="realign">
				{{ t('decidiq', 'Re-align to agenda') }}
			</NcButton>
		</section>

		<!-- Transcript grouped per agenda item. -->
		<section
			v-if="transcript && transcript.status === 'done'"
			class="decidiq-transcription__transcript"
			data-testid="transcript-view">
			<video
				v-if="recordingIsVideo"
				ref="player"
				class="decidiq-transcription__player"
				data-testid="transcript-player"
				controls
				preload="metadata"
				:src="recordingUrl"
				:aria-label="t('decidiq', 'Meeting recording')" />
			<audio
				v-else
				ref="player"
				class="decidiq-transcription__player"
				data-testid="transcript-player"
				controls
				preload="metadata"
				:src="recordingUrl"
				:aria-label="t('decidiq', 'Meeting recording')" />
			<div
				v-for="group in groupedSegments"
				:key="group.key"
				class="decidiq-transcription__group"
				:data-testid="
					group.key === 'unassigned'
						? 'transcript-group-unassigned'
						: 'transcript-group'
				">
				<div class="decidiq-transcription__group-header">
					<h4 class="decidiq-transcription__group-title">
						{{ group.title }}
					</h4>
					<NcButton
						v-if="
							group.key === 'item'
							&& startTimes[group.id] !== undefined
						"
						variant="tertiary"
						data-testid="transcript-play-from-item"
						:aria-label="
							t('decidiq', 'Play the recording from {title}', {
								title: group.title,
							})
						"
						@click="playFrom(startTimes[group.id])">
						{{ t('decidiq', 'Play from here') }}
					</NcButton>
				</div>
				<p
					v-for="(seg, i) in group.segments"
					:id="segmentAnchor(seg.startTime)"
					:key="i"
					class="decidiq-transcription__segment"
					:class="{
						'decidiq-transcription__segment--linked':
							linkedStart !== null
							&& linkedStart === segmentStart(seg.startTime),
					}">
					<span class="decidiq-transcription__time">{{
						formatOffset(seg.startTime)
					}}</span>
					<strong>{{ seg.speakerLabel }}:</strong> {{ seg.text }}
				</p>
			</div>
		</section>

		<!-- Generate draft (hidden without an AI provider). -->
		<section
			v-if="transcript && transcript.status === 'done' && aiAvailable"
			class="decidiq-transcription__draft">
			<NcButton
				variant="primary"
				data-testid="transcription-generate-draft"
				:disabled="working"
				@click="generateDraft">
				{{ t('decidiq', 'Generate draft minutes') }}
			</NcButton>
		</section>

		<!-- Draft review banner + per-section markers. -->
		<section
			v-if="draft"
			class="decidiq-transcription__draft-review"
			data-testid="draft-review">
			<CnNoteCard
				type="info"
				data-testid="draft-provenance-banner"
				:title="t('decidiq', 'AI-generated draft')">
				{{
					t(
						'decidiq',
						'This draft was generated by AI from the transcript. Review every section before it enters the minutes. AI never approves or publishes minutes — the normal approval workflow is unchanged.',
					)
				}}
			</CnNoteCard>

			<div class="decidiq-transcription__use">
				<NcButton
					variant="primary"
					data-testid="draft-use-as-minutes"
					:disabled="working || keptCount === 0"
					@click="useAsMinutes">
					{{ t('decidiq', 'Use as minutes') }}
				</NcButton>
				<span class="decidiq-transcription__use-hint">
					{{
						t(
							'decidiq',
							'Kept sections that go into the minutes of this meeting: {count}',
							{ count: keptCount },
						)
					}}
				</span>
			</div>
			<CnNoteCard
				v-if="usedNotice"
				type="success"
				data-testid="draft-used-notice"
				:title="usedNotice" />

			<div
				v-for="(section, idx) in draft.sections"
				:key="idx"
				class="decidiq-transcription__section"
				:data-testid="
					section.discarded ? 'draft-section-discarded' : 'draft-section'
				">
				<div class="decidiq-transcription__section-head">
					<h4>{{ section.title }}</h4>
					<span
						v-if="!section.discarded"
						class="decidiq-transcription__ai-marker"
						data-testid="ai-section-marker">
						{{ t('decidiq', 'AI') }}
					</span>
				</div>

				<NcTextArea
					v-if="!section.discarded"
					v-model="section.summary"
					:label="t('decidiq', 'Section summary')"
					resize="vertical"
					@update:modelValue="markEdited(section)" />
				<p v-else class="decidiq-transcription__hint">
					{{
						t(
							'decidiq',
							'Section discarded — write your own text in the minutes editor.',
						)
					}}
				</p>

				<ul
					v-if="
						!section.discarded
						&& section.suggestions
						&& section.suggestions.length
					"
					class="decidiq-transcription__suggestions">
					<li
						v-for="(sug, sIdx) in section.suggestions"
						:key="sIdx"
						:data-testid="
							sug.unverified
								? 'suggestion-unverified'
								: 'suggestion-matched'
						">
						{{ sug.title }}
						<span
							v-if="sug.unverified"
							class="decidiq-transcription__unverified">
							{{ t('decidiq', 'unverified — no recorded outcome') }}
						</span>
						<span v-else class="decidiq-transcription__verified">
							{{ t('decidiq', 'linked to recorded outcome') }}
						</span>
					</li>
				</ul>

				<div
					v-if="!section.discarded"
					class="decidiq-transcription__section-actions">
					<NcButton
						variant="tertiary"
						data-testid="draft-section-discard"
						@click="discardSection(section)">
						{{ t('decidiq', 'Discard section') }}
					</NcButton>
				</div>
			</div>
		</section>

		<TranscriptionConsentModal
			v-if="consentOpen"
			@confirm="attachWithConsent"
			@close="consentOpen = false" />
	</div>
</template>

<script>
import { CnNoteCard, CnStatusBadge } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcSelect, NcTextArea } from '@nextcloud/vue'
import TranscriptionConsentModal from '../../modals/TranscriptionConsentModal.vue'
import {
	keptSections,
	minutesFromAiDraft,
	newMinutesFor,
} from '../../utils/minutesDraft.js'
import { isVideoRecording, itemStartTimes } from '../../utils/recordingJump.js'
import { saveOrThrow } from '../../utils/saveOrThrow.js'
import {
	formatOffset,
	segmentAnchor,
	segmentStart,
	startFromHash,
} from '../../utils/transcriptSegments.js'
import { ensureRelationType } from './useRelationStore.js'

/**
 * The id of a reference that is either an object or a plain id.
 *
 * @param {object|string} ref The reference.
 * @return {string} The id.
 */
function refOf(ref) {
	return ref && typeof ref === 'object' ? ref.id || ref.uuid : ref
}

/**
 * Whether minutes exist and are past the draft stage (no lifecycle is a draft).
 *
 * @param {object|undefined} minutes The minutes.
 * @return {boolean} True when the minutes must not be overwritten.
 */
function isPastDraft(minutes) {
	return Boolean(minutes) && (minutes.lifecycle || 'draft') !== 'draft'
}

export default {
	name: 'MeetingTranscriptionTab',
	components: {
		CnNoteCard,
		CnStatusBadge,
		NcButton,
		NcSelect,
		NcTextArea,
		TranscriptionConsentModal,
	},

	inject: {
		/**
		 * CnDetailPage's reactive `{ objectId, object, register, schema }`
		 * holder.
		 *
		 * This panel is declared in the manifest as a `type: "custom"` body
		 * widget on MeetingDetail, and CnDetailPage's `widget-<id>` slot binds
		 * ONLY `{ item, widget }` — never the page's object id. Without this
		 * injection the `objectId` prop is empty on that mount path, `refresh()`
		 * returns before calling the transcription API, `loaded` stays false and
		 * neither the provider-unavailable note nor the transcript ever renders.
		 * This is the same holder the declarative `@objectId` filter token
		 * resolves against.
		 */
		cnObjectContext: { default: null },
	},

	props: {
		objectId: { type: [String, Number], default: '' },
	},

	data() {
		return {
			loaded: false,
			working: false,
			error: '',
			providerAvailable: false,
			aiAvailable: false,
			sourceOptions: [],
			selectedSource: null,
			transcript: null,
			// The start, in seconds, of the segment the page was opened at.
			linkedStart: null,
			agendaTitles: {},
			draft: null,
			usedNotice: '',
			consentOpen: false,
		}
	},

	computed: {
		/**
		 * How many sections of the AI draft the secretary kept.
		 *
		 * @return {number} The kept count
		 * @spec openspec/specs/p2-minutes-and-decisions/spec.md#requirement-req-mds-002-use-the-ai-draft-as-the-minutes
		 */
		keptCount() {
			return keptSections(this.draft).length
		},

		/**
		 * The meeting this panel acts on: the explicit `objectId` prop when
		 * mounted directly, otherwise the id CnDetailPage provides on
		 * `cnObjectContext` (manifest body-widget mount, where no id prop is
		 * bound).
		 *
		 * @return {string} The meeting UUID, or '' when not resolvable.
		 * @spec openspec/specs/meeting-transcription/spec.md
		 */
		resolvedObjectId() {
			if (this.objectId) {
				return String(this.objectId)
			}
			const context = this.cnObjectContext
			// Vue unwraps an injected ref for the Options API, but the compat
			// build can hand back the ref itself — accept both shapes.
			const value =
				context && typeof context === 'object' && 'value' in context
					? context.value
					: context
			return value && value.objectId ? String(value.objectId) : ''
		},

		/** @spec openspec/specs/meeting-transcription/spec.md */
		statusColors() {
			return {
				pending: 'primary',
				processing: 'warning',
				done: 'success',
				failed: 'error',
			}
		},

		/** @spec openspec/specs/meeting-transcription/spec.md */
		statusLabel() {
			const map = {
				pending: this.t('decidiq', 'Pending'),
				processing: this.t('decidiq', 'Processing'),
				done: this.t('decidiq', 'Done'),
				failed: this.t('decidiq', 'Failed'),
			}
			return map[this.transcript?.status] || this.transcript?.status || ''
		},

		/** @spec openspec/specs/meeting-transcription/spec.md */
		canTranscribe() {
			return (
				this.providerAvailable
				&& this.transcript
				&& ['pending', 'failed'].includes(this.transcript.status)
			)
		},

		/**
		 * Where the player streams the recording from.
		 *
		 * @return {string}
		 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
		 */
		recordingUrl() {
			const id = this.transcriptId()
			return id
				? generateUrl('/apps/decidiq/api/transcripts/{id}/recording', { id })
				: ''
		},

		/**
		 * Whether the recording plays in a video player.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
		 */
		recordingIsVideo() {
			return isVideoRecording(this.transcript?.sourceFilePath)
		},

		/**
		 * The moment each agenda item started in the recording.
		 *
		 * @return {Object<string, number>}
		 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
		 */
		startTimes() {
			return itemStartTimes(this.transcript?.segments)
		},

		/**
		 * Segments grouped per agenda item, with an unassigned group last.
		 *
		 * @return {Array<object>} Ordered groups.
		 * @spec openspec/specs/meeting-transcription/spec.md
		 */
		groupedSegments() {
			const segments = (this.transcript && this.transcript.segments) || []
			const groups = {}
			const order = []
			segments.forEach((seg) => {
				const key = seg.agendaItem || 'unassigned'
				if (!groups[key]) {
					groups[key] = {
						key: key === 'unassigned' ? 'unassigned' : 'item',
						id: key,
						title:
							key === 'unassigned'
								? this.t('decidiq', 'Unassigned')
								: this.agendaTitles[key]
									|| this.t('decidiq', 'Agenda item'),
						segments: [],
					}
					order.push(key)
				}
				groups[key].segments.push(seg)
			})
			// Unassigned last.
			return order
				.sort(
					(a, b) =>
						(a === 'unassigned' ? 1 : 0) - (b === 'unassigned' ? 1 : 0),
				)
				.map((k) => groups[k])
		},
	},

	watch: {
		resolvedObjectId: {
			immediate: true,
			handler() {
				this.refresh()
			},
		},
	},

	methods: {
		/** @spec openspec/specs/meeting-transcription/spec.md */
		async refresh() {
			if (!this.resolvedObjectId) return
			this.error = ''
			try {
				const data = await this.callApi(
					`/meetings/${this.resolvedObjectId}/transcription/sources`,
					{},
					'GET',
				)
				this.providerAvailable = !!data.providerAvailable
				this.aiAvailable = !!data.aiAvailable
				this.sourceOptions = (data.sources || []).map((s) => ({
					label: `${s.name} (${s.type === 'talk-recording' ? this.t('decidiq', 'Talk recording') : this.t('decidiq', 'File')})`,
					...s,
				}))
				await this.loadExistingTranscript()
				await this.loadAgendaTitles()
			} catch (e) {
				this.error =
					e?.message
					|| this.t('decidiq', 'Could not load transcription state.')
			} finally {
				this.loaded = true
			}
		},

		/** @spec openspec/specs/meeting-transcription/spec.md */
		async loadExistingTranscript() {
			try {
				const store = ensureRelationType('transcript')
				const items = await store.fetchCollection('transcript', {
					meeting: this.resolvedObjectId,
					_limit: 1,
				})
				this.transcript = (items && items[0]) || null
			} catch (e) {
				this.transcript = null
			}
			this.showLinkedSegment()
		},

		/**
		 * Bring the segment the page was opened at into view and play from it.
		 *
		 * A speaker's slot on the agenda links here with #transcript-segment-<seconds>.
		 *
		 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-006-written-bijdrage-and-transcript-segment-linkage
		 */
		showLinkedSegment() {
			this.linkedStart = startFromHash(this.$route?.hash)
			if (this.linkedStart === null || !this.transcript) return
			this.$nextTick(() => {
				const segment = document.getElementById(
					segmentAnchor(this.linkedStart),
				)
				if (!segment) return
				segment.scrollIntoView?.({ block: 'center' })
				this.playFrom(this.linkedStart)
			})
		},

		formatOffset,
		segmentAnchor,
		segmentStart,

		/** @spec openspec/specs/meeting-transcription/spec.md */
		async loadAgendaTitles() {
			try {
				const store = ensureRelationType('agenda-item')
				const items = await store.fetchCollection('agenda-item', {
					meeting: this.resolvedObjectId,
					_limit: 200,
				})
				const map = {}
				;(items || []).forEach((it) => {
					map[it.id || it.uuid] = it.title || it.name
				})
				this.agendaTitles = map
			} catch (e) {
				this.agendaTitles = {}
			}
		},

		/**
		 * Set the selected recording source.
		 *
		 * @param {object} value The selected source option.
		 * @spec openspec/specs/meeting-transcription/spec.md
		 */
		onSelectSource(value) {
			this.selectedSource = value
		},

		/**
		 * Play the recording from a moment, in seconds.
		 *
		 * @param {number} seconds Where the agenda item started.
		 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
		 */
		playFrom(seconds) {
			const player = this.$refs.player
			if (!player) return
			player.currentTime = seconds
			const playing = player.play?.()
			if (playing && typeof playing.catch === 'function') {
				// A browser that blocks autoplay still leaves the player at
				// the moment; the member presses play.
				playing.catch(() => {})
			}
		},

		/** @spec openspec/specs/meeting-transcription/spec.md */
		openConsent() {
			if (!this.selectedSource) return
			this.consentOpen = true
		},

		/** @spec openspec/specs/meeting-transcription/spec.md */
		async attachWithConsent() {
			this.consentOpen = false
			if (!this.selectedSource) return
			this.working = true
			this.error = ''
			try {
				this.transcript = await this.callApi(
					`/meetings/${this.resolvedObjectId}/transcription/attach`,
					{
						sourceType: this.selectedSource.type,
						sourcePath: this.selectedSource.path,
						consent: true,
					},
				)
			} catch (e) {
				this.error =
					e?.message
					|| this.t('decidiq', 'Could not attach the recording.')
			} finally {
				this.working = false
			}
		},

		/** @spec openspec/specs/meeting-transcription/spec.md */
		async transcribe() {
			if (!this.transcript) return
			this.working = true
			this.error = ''
			try {
				await this.callApi(`/transcripts/${this.transcriptId()}/transcribe`)
				if (this.transcript) this.transcript.status = 'processing'
			} catch (e) {
				this.error =
					e?.message || this.t('decidiq', 'Could not start transcription.')
			} finally {
				this.working = false
			}
		},

		/** @spec openspec/specs/meeting-transcription/spec.md */
		async realign() {
			if (!this.transcript) return
			this.working = true
			this.error = ''
			try {
				this.transcript = await this.callApi(
					`/transcripts/${this.transcriptId()}/re-align`,
				)
			} catch (e) {
				this.error =
					e?.message
					|| this.t('decidiq', 'Could not re-align the transcript.')
			} finally {
				this.working = false
			}
		},

		/** @spec openspec/specs/meeting-transcription/spec.md */
		async generateDraft() {
			if (!this.transcript) return
			this.working = true
			this.error = ''
			try {
				const draft = await this.callApi(
					`/transcripts/${this.transcriptId()}/generate-draft`,
				)
				this.draft = {
					...draft,
					sections: (draft.sections || []).map((s) => ({
						...s,
						discarded: false,
						edited: false,
					})),
				}
			} catch (e) {
				this.error =
					e?.message || this.t('decidiq', 'Could not generate the draft.')
			} finally {
				this.working = false
			}
		},

		/**
		 * Write the kept sections of the AI draft into this meeting's minutes:
		 * the draft minutes if there are any, else a new draft record.
		 * Minutes past the draft stage are not overwritten.
		 *
		 * @spec openspec/specs/p2-minutes-and-decisions/spec.md#requirement-req-mds-002-use-the-ai-draft-as-the-minutes
		 */
		async useAsMinutes() {
			const meetingId = this.resolvedObjectId
			if (!meetingId || !this.draft) return
			this.working = true
			this.error = ''
			this.usedNotice = ''
			try {
				await this.writeDraftIntoMinutes(meetingId)
			} catch (e) {
				this.error =
					e?.message
					|| this.t(
						'decidiq',
						'The draft could not be written into the minutes.',
					)
			} finally {
				this.working = false
			}
		},

		/**
		 * Save the AI draft into the meeting's draft minutes, or into new
		 * minutes when it has none; refuse minutes past the draft stage.
		 *
		 * @param {string} meetingId The meeting.
		 * @spec openspec/specs/p2-minutes-and-decisions/spec.md#requirement-req-mds-002-use-the-ai-draft-as-the-minutes
		 */
		async writeDraftIntoMinutes(meetingId) {
			const store = ensureRelationType('minutes')
			const found = await store.fetchCollection('minutes', {
				meeting: meetingId,
				_limit: 20,
			})
			const minutes = (found || []).find((m) => refOf(m.meeting) === meetingId)
			if (isPastDraft(minutes)) {
				this.error = this.t(
					'decidiq',
					'The minutes of this meeting are past the draft stage, so the AI draft was not written into them.',
				)
				return
			}
			const target =
				minutes || newMinutesFor(meetingId, this.t('decidiq', 'Minutes'))
			await saveOrThrow(
				store,
				'minutes',
				minutesFromAiDraft(target, this.draft),
			)
			this.usedNotice = this.t(
				'decidiq',
				'The kept sections are in the minutes. Open the minutes to review them.',
			)
		},

		/**
		 * Discard a generated section (removes its AI content + marker).
		 *
		 * @param {object} section The draft section.
		 * @spec openspec/specs/resolution-minutes/spec.md
		 */
		discardSection(section) {
			section.discarded = true
		},

		/**
		 * Mark a generated section as edited by the secretary.
		 *
		 * @param {object} section The draft section.
		 * @spec openspec/specs/resolution-minutes/spec.md
		 */
		markEdited(section) {
			section.edited = true
		},

		/** @spec openspec/specs/meeting-transcription/spec.md */
		transcriptId() {
			return this.transcript && (this.transcript.id || this.transcript.uuid)
		},

		/**
		 * Call the decidiq transcription API.
		 *
		 * @param {string} path Path under /apps/decidiq/api.
		 * @param {object} body JSON body.
		 * @param {string} method HTTP method.
		 * @return {Promise<object>} Parsed response.
		 * @spec openspec/specs/meeting-transcription/spec.md
		 */
		async callApi(path, body = {}, method = 'POST') {
			const opts = {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken: window.OC?.requestToken,
				},
			}
			if (method !== 'GET') opts.body = JSON.stringify(body)
			const response = await fetch(
				generateUrl(`/apps/decidiq/api${path}`),
				opts,
			)
			const data = await response.json().catch(() => ({}))
			if (!response.ok) {
				throw new Error(
					data.message || this.t('decidiq', 'The action failed.'),
				)
			}
			return data
		},
	},
}
</script>

<style scoped>
.decidiq-transcription__use {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: var(--default-grid-baseline);
	margin-block: var(--default-grid-baseline);
}

.decidiq-transcription__use-hint {
	color: var(--color-text-maxcontrast);
}

.decidiq-tab {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
	padding: var(--default-grid-baseline);
}

.decidiq-tab__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
}

.decidiq-tab__title {
	margin: 0;
	font-size: 1rem;
	font-weight: bold;
}

.decidiq-transcription__attach,
.decidiq-transcription__status,
.decidiq-transcription__draft {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
}

.decidiq-transcription__status {
	flex-direction: row;
	align-items: center;
	flex-wrap: wrap;
}

.decidiq-transcription__label {
	font-weight: bold;
}

.decidiq-transcription__hint {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.decidiq-transcription__group {
	border-inline-start: 3px solid var(--color-primary-element);
	padding-inline-start: var(--default-grid-baseline);
	margin-block-end: var(--default-grid-baseline);
}

.decidiq-transcription__group-title {
	margin: 0 0 4px;
}

.decidiq-transcription__group-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: calc(var(--default-grid-baseline) * 2);
}

.decidiq-transcription__player {
	width: 100%;
	max-height: 360px;
	margin-bottom: calc(var(--default-grid-baseline) * 3);
}

.decidiq-transcription__segment {
	margin: 2px 0;
	scroll-margin-top: 80px;
}

.decidiq-transcription__segment--linked {
	background: var(--color-primary-element-light);
	border-radius: var(--border-radius);
}

.decidiq-transcription__time {
	color: var(--color-text-maxcontrast);
	font-variant-numeric: tabular-nums;
	margin-inline-end: 8px;
}

.decidiq-transcription__section {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: var(--default-grid-baseline);
	margin-block-end: var(--default-grid-baseline);
}

.decidiq-transcription__section-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
}

.decidiq-transcription__ai-marker {
	background: var(--color-primary-element-light);
	color: var(--color-primary-element);
	border-radius: var(--border-radius);
	padding: 0 8px;
	font-size: 0.8em;
	font-weight: bold;
}

.decidiq-transcription__unverified {
	color: var(--color-warning-text, var(--color-warning));
	font-style: italic;
	margin-inline-start: 6px;
}

.decidiq-transcription__verified {
	color: var(--color-success-text, var(--color-success));
	margin-inline-start: 6px;
}
</style>
