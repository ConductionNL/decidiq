<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Export the step-down schedule (rooster van aftreden) of a governance body as
 a dated PDF (step-down-schedule-export, REQ-TOS-006). The publication date
 (today by default) and the optional depublication date are printed in the
 PDF header and stored nowhere.

 @spec openspec/changes/step-down-schedule-export/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
-->
<template>
	<CnDialog
		:name="t('decidiq', 'Export step-down schedule')"
		size="small"
		data-testid="step-down-export-dialog"
		@closing="$emit('close')">
		<template #default>
			<div class="step-down-export__form">
				<NcDateTimePickerNative
					id="step-down-export-publication"
					v-model="publicationDate"
					type="date"
					data-testid="step-down-export-publication"
					:label="t('decidiq', 'Publication date')" />
				<NcDateTimePickerNative
					id="step-down-export-depublication"
					v-model="depublicationDate"
					type="date"
					data-testid="step-down-export-depublication"
					:label="t('decidiq', 'Depublication date')" />
				<p
					v-if="error"
					class="step-down-export__error"
					role="alert"
					data-testid="step-down-export-error">
					{{ error }}
				</p>
			</div>
		</template>
		<template #actions>
			<NcButton
				variant="primary"
				:disabled="working"
				data-testid="step-down-export-submit"
				@click="submit">
				{{ working ? t('decidiq', 'Exporting…') : t('decidiq', 'Export PDF') }}
			</NcButton>
			<NcButton data-testid="step-down-export-cancel" @click="$emit('close')">
				{{ t('decidiq', 'Cancel') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcDateTimePickerNative } from '@nextcloud/vue'
import { exportQuery } from '../utils/stepDownSchedule.js'

export default {
	name: 'StepDownExportDialog',
	components: { CnDialog, NcButton, NcDateTimePickerNative },
	props: {
		/** The governance body whose schedule is exported. */
		bodyId: { type: [String, Number], required: true },
		/** The window the widget shows (next-12-months, this-term or all). */
		window: { type: String, default: 'next-12-months' },
	},

	emits: ['close'],
	data() {
		return {
			publicationDate: new Date(),
			depublicationDate: null,
			working: false,
			error: '',
		}
	},

	methods: {
		/**
		 * Ask the server for the PDF and hand it to the browser.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/step-down-schedule-export/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
		 */
		async submit() {
			const query = exportQuery(
				this.window,
				this.publicationDate,
				this.depublicationDate,
			)
			if (!query.valid) {
				this.error = this.t(
					'decidiq',
					'Choose a publication date, and a depublication date that is not before it.',
				)
				return
			}
			this.working = true
			this.error = ''
			try {
				const response = await axios.get(
					generateUrl(
						'/apps/decidiq/api/governance-bodies/{id}/step-down-schedule/export',
						{ id: String(this.bodyId) },
					),
					{ params: query.params, responseType: 'blob' },
				)
				this.download(response.data, `step-down-schedule-${query.params.publicationDate}.pdf`)
				this.$emit('close')
			} catch (e) {
				this.error =
					(await this.messageOf(e))
					|| this.t('decidiq', 'Could not export the step-down schedule.')
			} finally {
				this.working = false
			}
		},

		/**
		 * The server's refusal message inside a blob error response.
		 *
		 * @param {Error} e The axios error.
		 * @return {Promise<string>} The message, or ''.
		 */
		async messageOf(e) {
			try {
				const text = await e?.response?.data?.text?.()
				return JSON.parse(text || '{}').message || ''
			} catch {
				return ''
			}
		},

		/**
		 * Hand the PDF to the browser as a file.
		 *
		 * @param {Blob} blob The PDF.
		 * @param {string} name The file name.
		 * @return {void}
		 */
		download(blob, name) {
			const url = URL.createObjectURL(blob)
			const link = document.createElement('a')
			link.href = url
			link.download = name
			document.body.appendChild(link)
			link.click()
			link.remove()
			URL.revokeObjectURL(url)
		},
	},
}
</script>

<style scoped>
.step-down-export__form {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
}

.step-down-export__error {
	color: var(--color-error);
}
</style>
