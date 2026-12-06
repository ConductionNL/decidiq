<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Sync conflict widget: the field's value in decidiq and in the external
 meeting system side by side, and the three choices the secretariat has:
 keep the decidiq value, take the external value, or enter a merged value.
 The server writes the chosen value and records who chose it; sending it
 back to the external system is integriq's.

 @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
-->
<template>
	<div class="decidiq-tab" data-testid="sync-conflict-resolve">
		<p v-if="loading" class="decidiq-tab__loading">
			{{ t('decidiq', 'Reading the conflict…') }}
		</p>
		<CnNoteCard
			v-else-if="error"
			type="warning"
			:title="t('decidiq', 'Sync conflict')">
			{{ error }}
		</CnNoteCard>
		<template v-else>
			<dl class="decidiq-sync-conflict__values">
				<dt>{{ t('decidiq', 'Value in decidiq') }}</dt>
				<dd data-testid="sync-conflict-local">
					{{ shownValue(conflict.localValue) }}
				</dd>
				<dt>{{ t('decidiq', 'External value') }}</dt>
				<dd data-testid="sync-conflict-external">
					{{ shownValue(conflict.externalValue) }}
				</dd>
			</dl>
			<p v-if="!open" data-testid="sync-conflict-resolved" role="status">
				{{
					t('decidiq', 'Resolved by {user} on {date}.', {
						user: conflict.resolvedBy || '?',
						date: conflict.resolvedAt || '?',
					})
				}}
			</p>
			<template v-else>
				<NcTextField
					v-model="mergedValue"
					:label="t('decidiq', 'Merged value')"
					data-testid="sync-conflict-merged-value" />
				<NcTextField
					v-model="note"
					:label="t('decidiq', 'Why (optional)')"
					data-testid="sync-conflict-note" />
				<div class="decidiq-tab__actions">
					<NcButton
						:disabled="busy"
						data-testid="sync-conflict-keep-local"
						@click="resolve('local')">
						{{ t('decidiq', 'Keep decidiq value') }}
					</NcButton>
					<NcButton
						:disabled="busy"
						data-testid="sync-conflict-take-external"
						@click="resolve('external')">
						{{ t('decidiq', 'Take external value') }}
					</NcButton>
					<NcButton
						variant="primary"
						:disabled="busy || !mergedValue.trim()"
						data-testid="sync-conflict-merge"
						@click="resolve('merged')">
						{{ t('decidiq', 'Merge') }}
					</NcButton>
				</div>
			</template>
			<p v-if="notice" role="status" data-testid="sync-conflict-notice">
				{{ notice }}
			</p>
		</template>
	</div>
</template>

<script>
import { CnNoteCard } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcTextField } from '@nextcloud/vue'
import {
	isOpen,
	resolveBody,
	resolveUrl,
	shownValue,
} from '../../utils/syncConflictResolve.js'

export default {
	name: 'SyncConflictResolvePanel',

	components: { CnNoteCard, NcButton, NcTextField },

	// The detail page also passes objectType, register and schema; the panel
	// only needs the conflict's id, so those stay off the root element.
	inheritAttrs: false,

	props: {
		objectId: { type: [String, Number], default: '' },
	},

	data() {
		return {
			conflict: {},
			mergedValue: '',
			note: '',
			loading: false,
			busy: false,
			notice: '',
			error: '',
		}
	},

	computed: {
		/** @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits */
		open() {
			return isOpen(this.conflict)
		},
	},

	watch: {
		objectId: {
			immediate: true,
			/** @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits */
			handler() {
				this.refresh()
			},
		},
	},

	methods: {
		shownValue,

		/**
		 * Read the conflict from OpenRegister.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
		 */
		async refresh() {
			if (!this.objectId) return
			this.loading = true
			this.error = ''
			try {
				this.conflict = await this.call(
					'GET',
					generateUrl(
						`/apps/openregister/api/objects/decidiq/sync-conflict/${encodeURIComponent(String(this.objectId))}`,
					),
				)
			} catch (e) {
				this.error = e.message
			} finally {
				this.loading = false
			}
		},

		/**
		 * Send one choice, then show the resolved conflict.
		 *
		 * @param {string} resolution local, external or merged
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
		 */
		async resolve(resolution) {
			const body = resolveBody(resolution, this.mergedValue, this.note)
			if (body === null) {
				this.notice = this.t('decidiq', 'Enter the merged value.')
				return
			}
			this.busy = true
			this.notice = ''
			try {
				this.conflict = await this.call(
					'POST',
					generateUrl(resolveUrl(String(this.objectId))),
					body,
				)
				this.notice = this.t('decidiq', 'The conflict is resolved.')
			} catch (e) {
				this.notice = e.message
			} finally {
				this.busy = false
			}
		},

		/**
		 * One JSON request; a refusal throws its message.
		 *
		 * @param {string} method The HTTP method
		 * @param {string} url    The URL
		 * @param {object} [body] The JSON body
		 * @return {Promise<object>}
		 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
		 */
		async call(method, url, body = undefined) {
			const response = await fetch(url, {
				method,
				headers: {
					requesttoken: window.OC?.requestToken,
					'Content-Type': 'application/json',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const answer = await response.json().catch(() => ({}))
			if (!response.ok) {
				throw new Error(
					answer.message
						|| this.t(
							'decidiq',
							'The sync conflict could not be saved.',
						),
				)
			}
			return answer
		},
	},
}
</script>

<style scoped>
.decidiq-sync-conflict__values {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: calc(var(--default-grid-baseline) * 1)
		calc(var(--default-grid-baseline) * 4);
}

.decidiq-sync-conflict__values dt {
	font-weight: bold;
}

.decidiq-tab__actions {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 2);
	margin-top: calc(var(--default-grid-baseline) * 2);
}
</style>
