<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Motion widget: forwarding (Doorzending).

 Shows where the motion was forwarded to ("Doorgestuurd naar") and where it
 came from ("Afkomstig van"), each with a link to the other motion. The
 Forward action shows only when the server says the caller's role in the
 motion's governance body is one the Doorzending setting allows; the server
 checks it again when the motion is forwarded.

 @spec openspec/specs/motion-forwarding-controls/spec.md
-->
<template>
	<div class="decidiq-tab" data-testid="motion-forwarding-tab">
		<section
			v-if="panel.forwardedFrom"
			class="decidiq-forwarding__panel"
			data-testid="motion-forwarding-from">
			<h3 class="decidiq-forwarding__title">
				{{ t('decidiq', 'Comes from') }}
			</h3>
			<p>
				<router-link :to="motionRoute(panel.forwardedFrom.motionId)">
					{{ panel.forwardedFrom.bodyName || t('decidiq', 'Motion') }}
				</router-link>
			</p>
		</section>

		<section
			v-if="panel.forwardedTo.length > 0"
			class="decidiq-forwarding__panel"
			data-testid="motion-forwarding-to">
			<h3 class="decidiq-forwarding__title">
				{{ t('decidiq', 'Forwarded to') }}
			</h3>
			<ul>
				<li v-for="entry in panel.forwardedTo" :key="entry.motionId">
					<router-link :to="motionRoute(entry.motionId)">
						{{ entry.bodyName || t('decidiq', 'Motion') }}
					</router-link>
					<template v-if="entry.forwardedAt">
						({{ formatDate(entry.forwardedAt) }})
					</template>
				</li>
			</ul>
		</section>

		<p
			v-if="!panel.forwardedFrom && panel.forwardedTo.length === 0"
			class="decidiq-forwarding__empty">
			{{ t('decidiq', 'This motion has not been forwarded.') }}
		</p>

		<NcButton
			v-if="panel.canForward && !formOpen"
			variant="secondary"
			data-testid="motion-forwarding-open"
			@click="formOpen = true">
			{{ t('decidiq', 'Forward motion') }}
		</NcButton>

		<form
			v-if="panel.canForward && formOpen"
			class="decidiq-forwarding__form"
			data-testid="motion-forwarding-form"
			@submit.prevent="forward">
			<NcSelect
				v-model="target"
				:options="panel.targets"
				label="name"
				:inputLabel="t('decidiq', 'Receiving body')"
				:disabled="busy"
				data-testid="motion-forwarding-target" />
			<NcTextArea
				v-model="justification"
				:label="t('decidiq', 'Reason for forwarding')"
				:disabled="busy"
				data-testid="motion-forwarding-justification" />
			<div class="decidiq-forwarding__actions">
				<NcButton
					type="submit"
					variant="primary"
					:disabled="busy || !target || justification.trim() === ''"
					data-testid="motion-forwarding-submit">
					{{ t('decidiq', 'Forward') }}
				</NcButton>
				<NcButton :disabled="busy" @click="formOpen = false">
					{{ t('decidiq', 'Cancel') }}
				</NcButton>
			</div>
		</form>

		<p v-if="error" class="decidiq-forwarding__error" role="alert">
			{{ error }}
		</p>
	</div>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcSelect, NcTextArea } from '@nextcloud/vue'
import {
	forwardingPanelPath,
	forwardPath,
	motionRoute,
	readForwardingAnswer,
} from '../../utils/motionForwarding.js'
import { objectIdLoader } from './objectIdLoader.js'

export default {
	name: 'MotionForwardingTab',
	components: { NcButton, NcSelect, NcTextArea },

	/** @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded */
	mixins: [objectIdLoader],

	data() {
		return {
			panel: readForwardingAnswer(null),
			formOpen: false,
			target: null,
			justification: '',
			busy: false,
			error: '',
		}
	},

	methods: {
		motionRoute,

		/**
		 * @param {string} iso An ISO date-time
		 * @return {string} The date in the reader's locale
		 */
		formatDate(iso) {
			const date = new Date(iso)
			return Number.isNaN(date.getTime()) ? iso : date.toLocaleDateString()
		},

		/**
		 * Read the panel from the server. Fails closed: without an answer the
		 * Forward action is hidden.
		 *
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
		 */
		async load() {
			this.panel = readForwardingAnswer(null)
			if (!this.objectId) return
			try {
				const response = await fetch(
					generateUrl(forwardingPanelPath(this.objectId)),
					{
						headers: {
							Accept: 'application/json',
							requesttoken: OC.requestToken,
						},
					},
				)
				if (response.ok) {
					this.panel = readForwardingAnswer(await response.json())
				}
			} catch {
				this.panel = readForwardingAnswer(null)
			}
		},

		/**
		 * Forward the motion to the chosen body, then show the new lineage.
		 *
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
		 */
		async forward() {
			this.error = ''
			this.busy = true
			try {
				const response = await fetch(
					generateUrl(forwardPath(this.objectId)),
					{
						method: 'POST',
						headers: {
							'Content-Type': 'application/json',
							Accept: 'application/json',
							requesttoken: OC.requestToken,
						},
						body: JSON.stringify({
							targetBodyId: this.target.id,
							justification: this.justification.trim(),
						}),
					},
				)
				const payload = await response.json().catch(() => ({}))
				if (!response.ok) {
					this.error =
						payload?.message
						|| this.t('decidiq', 'The motion could not be forwarded.')
					return
				}
				this.formOpen = false
				this.target = null
				this.justification = ''
				await this.load()
			} catch (e) {
				this.error =
					e?.message
					|| this.t('decidiq', 'The motion could not be forwarded.')
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.decidiq-forwarding__panel {
	margin-block-end: calc(var(--default-grid-baseline, 4px) * 3);
}

.decidiq-forwarding__title {
	font-weight: bold;
	margin-block-end: var(--default-grid-baseline, 4px);
}

.decidiq-forwarding__form {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline, 4px) * 2);
	max-width: 600px;
}

.decidiq-forwarding__actions {
	display: flex;
	gap: calc(var(--default-grid-baseline, 4px) * 2);
}

.decidiq-forwarding__error {
	color: var(--color-error-text, var(--color-error));
}
</style>
