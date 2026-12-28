<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Admin settings panel: forward motions (board DcAdmin, Moties doorsturen).
 The administrator decides whether a motion forwarded to another body waits
 for the chair of that body. MotionForwardingService reads the switch.

 Rendered by the Nextcloud settings framework via AdminSettings.php, not the
 in-app router.
-->
<template>
	<div class="decidiq-motion-forwarding" data-testid="motion-forwarding-settings">
		<p>
			{{
				t(
					'decidiq',
					'A motion can be forwarded to another body, which then deals with it.',
				)
			}}
		</p>

		<CnNoteCard
			v-if="error"
			type="error"
			:title="t('decidiq', 'The setting was not saved')">
			{{ error }}
		</CnNoteCard>

		<NcCheckboxRadioSwitch
			v-if="loaded"
			type="switch"
			:modelValue="requiresApproval"
			:disabled="saving"
			data-testid="motion-forwarding-settings-switch"
			@update:modelValue="save">
			{{ t('decidiq', 'The chair of the receiving body has to approve') }}
		</NcCheckboxRadioSwitch>

		<fieldset
			v-if="loaded"
			class="decidiq-motion-forwarding__roles"
			data-testid="motion-forwarding-settings-roles">
			<legend class="decidiq-motion-forwarding__title">
				{{ t('decidiq', 'Who may forward a motion') }}
			</legend>
			<NcCheckboxRadioSwitch
				v-for="role in roleOptions"
				:key="role.id"
				:modelValue="roles.includes(role.id)"
				:disabled="saving"
				:data-testid="'motion-forwarding-settings-role-' + role.id"
				@update:modelValue="saveRole(role.id, $event)">
				{{ role.label }}
			</NcCheckboxRadioSwitch>
		</fieldset>
	</div>
</template>

<script>
import { CnNoteCard } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcCheckboxRadioSwitch } from '@nextcloud/vue'
import {
	forwardingPayload,
	forwardingRoles,
	forwardingRolesPayload,
	forwardingSetting,
} from '../../utils/motionForwarding.js'

const SETTINGS_PATH = '/apps/decidiq/api/settings'

export default {
	name: 'MotionForwardingSettings',
	components: { CnNoteCard, NcCheckboxRadioSwitch },
	data() {
		return {
			loaded: false,
			saving: false,
			requiresApproval: false,
			roles: [],
			error: '',
		}
	},

	computed: {
		/**
		 * The roles the admin can allow, labelled as the board shows them.
		 *
		 * @return {Array<{id: string, label: string}>} The options.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		roleOptions() {
			return [
				{ id: 'chair', label: this.t('decidiq', 'Chair') },
				{ id: 'secretary', label: this.t('decidiq', 'Secretary') },
				{ id: 'member', label: this.t('decidiq', 'Member') },
			]
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * The settings as this section shows them now.
		 *
		 * @return {object} The two settings.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		current() {
			return {
				...forwardingPayload(this.requiresApproval),
				...forwardingRolesPayload(this.roles),
			}
		},

		/**
		 * Read the section from the app settings.
		 *
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		async load() {
			try {
				const { data } = await axios.get(generateUrl(SETTINGS_PATH))
				this.apply(data)
			} catch {
				this.apply({})
			}
		},

		/**
		 * Show the section as the settings hold it.
		 *
		 * @param {object} settings The settings.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		apply(settings) {
			this.requiresApproval = forwardingSetting(settings).requiresApproval
			this.roles = forwardingRoles(settings)
			this.loaded = true
		},

		/**
		 * Write the approval switch.
		 *
		 * @param {boolean} on The new state.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		async save(on) {
			await this.write(forwardingPayload(on))
		},

		/**
		 * Allow or stop one role from forwarding motions.
		 *
		 * @param {string} role The role.
		 * @param {boolean} on Whether it may forward.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		async saveRole(role, on) {
			const roles = on
				? [...this.roles, role]
				: this.roles.filter((r) => r !== role)
			await this.write(forwardingRolesPayload(roles))
		},

		/**
		 * Write part of the settings and show what the server holds.
		 *
		 * @param {object} payload The PUT /api/settings body.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		async write(payload) {
			this.saving = true
			try {
				const { data } = await axios.put(generateUrl(SETTINGS_PATH), payload)
				this.apply(data?.config || { ...this.current(), ...payload })
				this.error = ''
			} catch (e) {
				this.error = this.failure(e)
			} finally {
				this.saving = false
			}
		},

		/**
		 * @param {Error} e The failed request
		 * @return {string} The server's message, or a request to try again.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		failure(e) {
			return (
				e?.response?.data?.message
				|| this.t('decidiq', 'Try again in a moment.')
			)
		},
	},
}
</script>

<style scoped>
.decidiq-motion-forwarding {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	max-width: 700px;
	margin-block-start: calc(var(--default-grid-baseline) * 3);
}

.decidiq-motion-forwarding__roles {
	border: none;
	padding: 0;
	margin: 0;
}

.decidiq-motion-forwarding__title {
	font-weight: bold;
}
</style>
