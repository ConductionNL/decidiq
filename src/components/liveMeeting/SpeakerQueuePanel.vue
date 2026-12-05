<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Speaker queue panel (meeting-efficiency / speaking time management).

 Maintains an ordered speaker queue for the active discussion: an NcSelect
 speaker picker (request to speak), chair up/down reorder and remove, a
 configurable per-speaker time limit with an over-limit alert, and the current
 speaker highlighted with a running timer. Stopping (or switching) a speaker
 records the speech via the existing POST /api/engagement endpoint so the
 speakingDuration lands in the EngagementRecord aggregate. The 1-second
 interval lives here; all queue decisions live in src/utils/speakerQueue.js
 (pure, vitest-covered).

 @spec openspec/specs/meeting-efficiency/spec.md
-->
<template>
	<section
		class="speaker-queue"
		data-testid="speaker-queue-panel"
		:aria-label="t('decidiq', 'Speaker queue')">
		<div class="speaker-queue__header">
			<h4 class="speaker-queue__title">
				{{ t('decidiq', 'Speaker queue') }}
			</h4>
			<div v-if="isChair" class="speaker-queue__limit">
				<label class="speaker-queue__limit-label" for="speaker-queue-limit">
					{{ t('decidiq', 'Speaking limit (min)') }}
				</label>
				<NcTextField
					id="speaker-queue-limit"
					v-model="limitMinutes"
					type="number"
					:label="t('decidiq', 'Speaking limit (min)')"
					data-testid="speaker-queue-limit-input"
					min="0" />
			</div>
		</div>

		<div v-if="isChair" class="speaker-queue__add">
			<NcSelect
				v-model="selectedParticipant"
				:options="participantOptions"
				:inputLabel="t('decidiq', 'Add speaker to queue')"
				:placeholder="t('decidiq', 'Select a participant')"
				label="label"
				data-testid="speaker-queue-add-select" />
			<NcButton
				variant="primary"
				:disabled="!selectedParticipant"
				data-testid="speaker-queue-add-button"
				:aria-label="t('decidiq', 'Add to queue')"
				@click="addSelected">
				{{ t('decidiq', 'Add to queue') }}
			</NcButton>
		</div>

		<ol
			v-if="queue.length"
			class="speaker-queue__list"
			role="list"
			data-testid="speaker-queue-list">
			<li
				v-for="(entry, idx) in queue"
				:key="entry.participantId"
				class="speaker-queue__item"
				:class="{
					'speaker-queue__item--speaking': entry.speaking,
					'speaker-queue__item--over': entry.speaking && overLimit(entry),
				}"
				role="listitem"
				:aria-current="entry.speaking ? 'true' : undefined"
				:data-testid="
					entry.speaking
						? 'speaker-queue-current'
						: 'speaker-queue-waiting'
				">
				<span class="speaker-queue__order" aria-hidden="true">{{
					idx + 1
				}}</span>
				<span class="speaker-queue__name">{{ entry.displayName }}</span>
				<span
					v-if="isPublicSpeaker(entry)"
					class="speaker-queue__public-tag"
					data-testid="speaker-queue-public-speaker">
					{{ t('decidiq', 'Public speaker') }}
				</span>
				<span
					class="speaker-queue__elapsed"
					:class="{
						'speaker-queue__elapsed--over':
							entry.speaking && overLimit(entry),
					}">
					{{ elapsedText(entry) }}
				</span>
				<span
					v-if="entry.speaking && overLimit(entry)"
					class="speaker-queue__over-tag"
					role="alert"
					data-testid="speaker-queue-over-limit">
					{{ t('decidiq', 'Over limit') }}
				</span>
				<template v-if="isChair">
					<NcButton
						v-if="!entry.speaking"
						size="small"
						data-testid="speaker-queue-give-floor"
						:aria-label="
							t('decidiq', 'Give floor to {name}', {
								name: entry.displayName,
							})
						"
						@click="giveFloor(entry.participantId)">
						{{ t('decidiq', 'Give floor') }}
					</NcButton>
					<NcButton
						v-else
						size="small"
						variant="secondary"
						data-testid="speaker-queue-stop"
						:aria-label="
							t('decidiq', 'Stop {name}', { name: entry.displayName })
						"
						@click="stop">
						{{ t('decidiq', 'Stop') }}
					</NcButton>
					<NcButton
						size="small"
						:disabled="idx === 0"
						:aria-label="
							t('decidiq', 'Move {name} up', {
								name: entry.displayName,
							})
						"
						@click="move(entry.participantId, -1)">
						↑
					</NcButton>
					<NcButton
						size="small"
						:disabled="idx === queue.length - 1"
						:aria-label="
							t('decidiq', 'Move {name} down', {
								name: entry.displayName,
							})
						"
						@click="move(entry.participantId, 1)">
						↓
					</NcButton>
					<template v-if="isPublicSpeaker(entry) && markOutcome">
						<NcButton
							size="small"
							variant="secondary"
							data-testid="speaker-queue-spoke"
							:disabled="outcomeBusy === entry.participantId"
							:aria-label="
								t('decidiq', 'Mark {name} as spoken', {
									name: entry.displayName,
								})
							"
							@click="recordOutcome(entry, 'spoke')">
							{{ t('decidiq', 'Spoke') }}
						</NcButton>
						<NcButton
							size="small"
							variant="secondary"
							data-testid="speaker-queue-no-show"
							:disabled="outcomeBusy === entry.participantId"
							:aria-label="
								t('decidiq', 'Mark {name} as no-show', {
									name: entry.displayName,
								})
							"
							@click="recordOutcome(entry, 'no-show')">
							{{ t('decidiq', 'No-show') }}
						</NcButton>
					</template>
					<NcButton
						v-if="!isPublicSpeaker(entry)"
						size="small"
						variant="secondary"
						data-testid="speaker-queue-question"
						:aria-label="
							t('decidiq', 'Log a question by {name}', {
								name: entry.displayName,
							})
						"
						@click="recordQuestion(entry)">
						{{ t('decidiq', 'Question raised') }}
					</NcButton>
					<NcButton
						size="small"
						variant="tertiary"
						data-testid="speaker-queue-remove"
						:aria-label="
							t('decidiq', 'Remove {name} from queue', {
								name: entry.displayName,
							})
						"
						@click="remove(entry.participantId)">
						✕
					</NcButton>
				</template>
			</li>
		</ol>
		<p v-else class="speaker-queue__empty" data-testid="speaker-queue-empty">
			{{ t('decidiq', 'No speakers in the queue.') }}
		</p>
		<p
			v-if="outcomeError"
			class="speaker-queue__error"
			role="alert"
			data-testid="speaker-queue-outcome-error">
			{{ outcomeError }}
		</p>

		<div
			v-if="contributions.length"
			class="speaker-queue__contributions"
			data-testid="speaker-queue-contributions">
			<h5 class="speaker-queue__contributions-title">
				{{ t('decidiq', 'Contributions on this item') }}
			</h5>
			<ul>
				<li
					v-for="(contribution, idx) in contributions"
					:key="`${contribution.participantId}-${contribution.kind}-${idx}`">
					{{
						contribution.kind === 'speech'
							? t('decidiq', '{name} spoke for {time}', {
									name: contribution.name,
									time: durationLabel(contribution.duration),
								})
							: t('decidiq', '{name} raised a question', {
									name: contribution.name,
								})
					}}
				</li>
			</ul>
		</div>
	</section>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcSelect, NcTextField } from '@nextcloud/vue'
import { contributionsOn, engagementBody } from '../../utils/liveMeeting.js'
import { formatClock } from '../../utils/meetingTimer.js'
import { floorRequest } from '../../utils/roomFloor.js'
import {
	addSpeaker,
	isOverLimit,
	moveSpeaker,
	removeSpeaker,
	speakerElapsedSeconds,
	startSpeaker,
	stopSpeaker,
} from '../../utils/speakerQueue.js'
import {
	entryLimitSeconds,
	isPublicSpeaker,
	preloadSpeakers,
} from '../../utils/speakingRequests.js'

/**
 * @spec openspec/specs/meeting-efficiency/spec.md
 */
export default {
	name: 'SpeakerQueuePanel',

	components: { NcButton, NcSelect, NcTextField },

	props: {
		meetingId: { type: String, required: true },
		// The agenda item being dealt with; speeches and questions carry it
		// (live-meeting-shared-current-item).
		currentItemId: { type: String, default: null },
		participants: { type: Array, default: () => [] },
		isChair: { type: Boolean, default: false },
		// Approved public speakers of an agenda item, `{ itemId, entries }`
		// (inspreekrecht-plenair REQ-INS-009). Placed once, when the item is
		// current, ahead of the chair's own entries; the chair's edits win after.
		preload: { type: Object, default: null },
		// Records a public speaker's outcome: `(requestId, 'spoke'|'no-show') => Promise`.
		// Absent, the spoke/no-show buttons are not shown.
		markOutcome: { type: Function, default: null },
	},

	data() {
		return {
			queue: [],
			selectedParticipant: null,
			limitMinutes: 3,
			now: Date.now(),
			intervalId: null,
			// This meeting's engagement records, for the contributions on
			// the current item (live-meeting-shared-current-item).
			records: [],
			// The agenda item whose public speakers were last placed.
			preloadedFor: null,
			// The entry whose outcome is being recorded.
			outcomeBusy: null,
			outcomeError: '',
		}
	},

	computed: {
		/** @spec openspec/specs/meeting-efficiency/spec.md */
		limitSeconds() {
			const m = Number(this.limitMinutes)
			return Number.isFinite(m) && m > 0 ? m * 60 : null
		},

		/**
		 * Who spoke and who raised a question on the current item.
		 *
		 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-004-speeches-and-questions-are-logged-per-item
		 */
		contributions() {
			return contributionsOn(this.currentItemId, {
				records: this.records,
				participants: this.participants,
			})
		},

		/** @spec openspec/specs/meeting-efficiency/spec.md */
		participantOptions() {
			const queued = new Set(this.queue.map((e) => e.participantId))
			return this.participants
				.filter((p) => !queued.has(p.id))
				.map((p) => ({ id: p.id, label: p.displayName || p.name || p.id }))
		},
	},

	watch: {
		/**
		 * Read the contributions again when the chair moves to another item.
		 *
		 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-004-speeches-and-questions-are-logged-per-item
		 */
		currentItemId: {
			/** @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-004-speeches-and-questions-are-logged-per-item */
			handler() {
				this.loadRecords()
			},

			immediate: true,
		},

		/**
		 * Place an item's approved public speakers once it is current.
		 *
		 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-agenda-live/spec.md#requirement-req-ins-009-approved-insprekers-preload-the-speaker-queue-and-status-flows-back
		 */
		preload: {
			/** @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-agenda-live/spec.md#requirement-req-ins-009-approved-insprekers-preload-the-speaker-queue-and-status-flows-back */
			handler() {
				this.applyPreload()
			},

			immediate: true,
		},
	},

	/** @spec exclude lifecycle hook; starts the 1s render tick only */
	mounted() {
		this.intervalId = setInterval(() => {
			this.now = Date.now()
		}, 1000)
	},

	/** @spec exclude lifecycle teardown; clears the render interval */
	beforeUnmount() {
		if (this.intervalId) clearInterval(this.intervalId)
	},

	methods: {
		isPublicSpeaker,

		/**
		 * Put the preloaded public speakers in the queue, once per agenda item.
		 *
		 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-agenda-live/spec.md#requirement-req-ins-009-approved-insprekers-preload-the-speaker-queue-and-status-flows-back
		 */
		applyPreload() {
			const preload = this.preload
			if (!preload || !preload.itemId || preload.itemId !== this.currentItemId)
				return
			if (this.preloadedFor === preload.itemId) return
			this.preloadedFor = preload.itemId
			this.queue = preloadSpeakers(this.queue, preload.entries)
		},

		/**
		 * Record that a public speaker spoke or did not show up; on success the
		 * entry leaves the queue. Removing an entry with ✕ records nothing.
		 *
		 * @param {object} entry The public speaker's queue entry.
		 * @param {'spoke'|'no-show'} outcome The outcome.
		 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-agenda-live/spec.md#requirement-req-ins-009-approved-insprekers-preload-the-speaker-queue-and-status-flows-back
		 */
		async recordOutcome(entry, outcome) {
			if (!this.markOutcome || !entry?.requestId) return
			this.outcomeBusy = entry.participantId
			this.outcomeError = ''
			try {
				if (entry.speaking) this.stop()
				await this.markOutcome(entry.requestId, outcome)
				this.queue = removeSpeaker(this.queue, entry.participantId)
			} catch (e) {
				this.outcomeError =
					e?.response?.data?.message
					|| this.t('decidiq', 'The outcome could not be saved.')
			} finally {
				this.outcomeBusy = null
			}
		},

		/** @spec openspec/specs/meeting-efficiency/spec.md */
		addSelected() {
			if (!this.selectedParticipant) return
			this.queue = addSpeaker(
				this.queue,
				{
					id: this.selectedParticipant.id,
					displayName: this.selectedParticipant.label,
				},
				Date.now(),
			)
			this.selectedParticipant = null
		},

		/**
		 * @param participantId
		 * @spec openspec/specs/meeting-efficiency/spec.md
		 */
		remove(participantId) {
			this.queue = removeSpeaker(this.queue, participantId)
		},

		/**
		 * @param participantId
		 * @param direction
		 * @spec openspec/specs/meeting-efficiency/spec.md
		 */
		move(participantId, direction) {
			this.queue = moveSpeaker(this.queue, participantId, direction)
		},

		/**
		 * @param participantId
		 * @spec openspec/specs/meeting-efficiency/spec.md
		 */
		giveFloor(participantId) {
			const { queue, stopped } = startSpeaker(
				this.queue,
				participantId,
				Date.now(),
			)
			this.queue = queue
			if (stopped) this.recordSpeech(stopped)
			this.announceFloor(participantId)
		},

		/**
		 * Tell the room system who has the floor, so its cameras and
		 * microphones follow (REQ-PLB-006). Fail-soft: the server sends
		 * nothing without a linked room system, and a failed call never
		 * stops the queue.
		 *
		 * @param {string} participantId The participant given the floor.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-25-platform-baseline-on-nextcloud/specs/platform-baseline/spec.md#requirement-req-plb-006-the-rooms-cameras-and-microphones-follow-the-speaker
		 */
		async announceFloor(participantId) {
			const request = floorRequest(this.meetingId, participantId)
			if (request === null) return
			try {
				await fetch(generateUrl(request.path), {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						requesttoken: OC.requestToken,
					},
					body: JSON.stringify(request.body),
				})
			} catch (e) {
				// eslint-disable-next-line no-console
				console.warn(
					'decidiq: the room system was not told who has the floor',
					e,
				)
			}
		},

		/** @spec openspec/specs/meeting-efficiency/spec.md */
		stop() {
			const { queue, stopped } = stopSpeaker(this.queue, Date.now())
			this.queue = queue
			if (stopped) this.recordSpeech(stopped)
		},

		/**
		 * @param entry
		 * @spec openspec/specs/meeting-efficiency/spec.md
		 */
		elapsedText(entry) {
			return formatClock(speakerElapsedSeconds(entry, this.now))
		},

		/**
		 * @param entry
		 * @spec openspec/specs/meeting-efficiency/spec.md
		 */
		overLimit(entry) {
			return isOverLimit(
				entry,
				entryLimitSeconds(entry, this.limitSeconds),
				this.now,
			)
		},

		/**
		 * Post one engagement on the current item of this meeting.
		 *
		 * @param {{participant: string, eventType: string, extra?: object}} event What happened.
		 * @return {Promise<Response>} The response.
		 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-004-speeches-and-questions-are-logged-per-item
		 */
		postEngagement(event) {
			return fetch(OC.generateUrl('/apps/decidiq/api/engagement'), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					requesttoken: OC.requestToken,
				},
				body: JSON.stringify(
					engagementBody({
						...event,
						meetingId: this.meetingId,
						itemId: this.currentItemId,
					}),
				),
			})
		},

		/**
		 * Persist a completed speech to the EngagementRecord aggregate via the
		 * existing engagement endpoint (server-side chair/secretary/admin guard).
		 *
		 * @param {{participantId: string, durationSeconds: number}} stopped The recorded speech.
		 *
		 * @spec openspec/specs/meeting-efficiency/spec.md
		 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-004-speeches-and-questions-are-logged-per-item
		 */
		async recordSpeech(stopped) {
			if (!stopped || stopped.durationSeconds <= 0) return
			// A public speaker is not a participant: the speaking request's
			// outcome records it (REQ-INS-009), not an engagement record.
			if (isPublicSpeaker({ participantId: stopped.participantId })) return
			try {
				await this.postEngagement({
					participant: stopped.participantId,
					eventType: 'speech',
					extra: { duration: stopped.durationSeconds },
				})
				this.$emit('speech-recorded', stopped)
				await this.loadRecords()
			} catch (e) {
				// eslint-disable-next-line no-console
				console.error('Failed to record speech:', e)
			}
		},

		/**
		 * Log that a member raised a question on the current item.
		 *
		 * @param {{participantId: string}} entry The queue entry.
		 *
		 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-004-speeches-and-questions-are-logged-per-item
		 */
		async recordQuestion(entry) {
			try {
				await this.postEngagement({
					participant: entry.participantId,
					eventType: 'question',
				})
				await this.loadRecords()
			} catch (e) {
				// eslint-disable-next-line no-console
				console.error('Failed to record question:', e)
			}
		},

		/**
		 * A speech's length as m:ss.
		 *
		 * @param {number} seconds The duration.
		 *
		 * @return {string} The clock text.
		 *
		 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-004-speeches-and-questions-are-logged-per-item
		 */
		durationLabel(seconds) {
			return formatClock(seconds)
		},

		/**
		 * Read this meeting's engagement records; the server narrows them to
		 * the caller's own unless the caller chairs or takes the minutes.
		 *
		 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-004-speeches-and-questions-are-logged-per-item
		 */
		async loadRecords() {
			try {
				const response = await fetch(
					OC.generateUrl('/apps/decidiq/api/engagement')
						+ '?meeting='
						+ encodeURIComponent(this.meetingId),
					{ headers: { requesttoken: OC.requestToken } },
				)
				const data = response.ok ? await response.json() : {}
				this.records = Array.isArray(data?.records) ? data.records : []
			} catch {
				this.records = []
			}
		},
	},
}
</script>

<style scoped>
.speaker-queue {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	padding: calc(var(--default-grid-baseline) * 2);
	margin-block: calc(var(--default-grid-baseline) * 2);
}

.speaker-queue__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--default-grid-baseline);
	flex-wrap: wrap;
}

.speaker-queue__title {
	margin: 0;
}

.speaker-queue__limit {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
}

.speaker-queue__limit-label {
	font-size: 0.875rem;
	color: var(--color-text-maxcontrast);
}

.speaker-queue__add {
	display: flex;
	align-items: flex-end;
	gap: var(--default-grid-baseline);
	margin-block: var(--default-grid-baseline);
}

.speaker-queue__list {
	list-style: none;
	margin: 0;
	padding: 0;
}

.speaker-queue__item {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	padding: var(--default-grid-baseline) 0;
	border-bottom: 1px solid var(--color-border);
}

.speaker-queue__item:last-child {
	border-bottom: none;
}

.speaker-queue__item--speaking {
	background: var(--color-primary-element-light);
	border-radius: var(--border-radius);
	padding-inline: var(--default-grid-baseline);
}

.speaker-queue__item--over {
	background: var(--color-error-hover, var(--color-background-hover));
}

.speaker-queue__order {
	font-weight: 700;
	min-width: 1.5rem;
	text-align: right;
	color: var(--color-text-maxcontrast);
}

.speaker-queue__name {
	flex: 1;
}

.speaker-queue__public-tag {
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius-pill);
	padding: 0 8px;
	font-size: 0.9em;
}

.speaker-queue__error {
	color: var(--color-error-text);
}

.speaker-queue__elapsed {
	font-variant-numeric: tabular-nums;
	font-weight: 600;
}

.speaker-queue__elapsed--over {
	color: var(--color-error);
}

.speaker-queue__over-tag {
	font-size: 0.75rem;
	font-weight: 600;
	padding: 2px 6px;
	border-radius: var(--border-radius);
	background: var(--color-error);
	color: var(--color-primary-element-text);
}

.speaker-queue__empty {
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.speaker-queue__contributions-title {
	margin: 0 0 calc(var(--default-grid-baseline) * 1);
}

.speaker-queue__contributions ul {
	margin: 0;
	padding-inline-start: calc(var(--default-grid-baseline) * 5);
	list-style: disc;
}
</style>
