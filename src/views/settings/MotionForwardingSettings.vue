<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Admin settings panel: forward motions (board DcAdmin, Moties doorsturen).
 The administrator decides whether a motion forwarded to another body waits
 for the chair of that body (MotionForwardingService reads the switch), and
 which membership roles may forward at all (motion_forwarding_roles, checked by
 MotionController::forward() on the motion's meeting).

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
				v-for="choice in roleChoices"
				:key="choice.role"
				type="checkbox"
				:modelValue="roles.includes(choice.role)"
				:disabled="
					saving || (roles.length === 1 && roles.includes(choice.role))
				"
				:data-testid="`motion-forwarding-settings-role-${choice.role}`"
				@update:modelValue="toggleRole(choice.role, $event)">
				{{ choice.label }}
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
	FORWARDING_ROLE_CHOICES,
	forwardingPayload,
	forwardingRoles,
	forwardingRolesPayload,
	forwardingSetting,
} from '../../utils/motionForwarding.js'

/**
 * The app settings endpoint.
 *
 * @return {string} The URL.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */
function settingsUrl() {
	return generateUrl('/apps/decidiq/api/settings')
}

export default {
	name: 'MotionForwardingSettings',
	components: { CnNoteCard, NcCheckboxRadioSwitch },
	data() {
		return {
			loaded: false,
			saving: false,
			requiresApproval: false,
			roles: ['chair', 'secretary'],
			error: '',
		}
	},

	computed: {
		/**
		 * The roles the admin can allow, with their labels.
		 *
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		roleChoices() {
			const labels = {
				chair: this.t('decidiq', 'Chair'),
				secretary: this.t('decidiq', 'Secretary'),
				member: this.t('decidiq', 'Member'),
			}
			return FORWARDING_ROLE_CHOICES.map((role) => ({
				role,
				label: labels[role],
			}))
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/** Read the switch from the app settings. */
		async load() {
			try {
				const { data } = await axios.get(
					generateUrl('/apps/decidiq/api/settings'),
				)
				this.apply(data)
			} catch {
				this.apply({})
			}
		},

		/**
		 * Show the switch and the roles as the settings hold them.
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
		 * Write the switch.
		 *
		 * @param {boolean} on The new state.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		async save(on) {
			await this.write(forwardingPayload(on))
		},

		/**
		 * Allow or stop one role, keeping at least one.
		 *
		 * @param {string} role The role.
		 * @param {boolean} on Whether the role may forward.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		async toggleRole(role, on) {
			const roles = FORWARDING_ROLE_CHOICES.filter((choice) =>
				choice === role ? on : this.roles.includes(choice),
			)
			if (roles.length === 0) {
				return
			}
			await this.write(forwardingRolesPayload(roles))
		},

		/**
		 * Write settings and show what the server stored.
		 *
		 * @param {object} payload The settings to write.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		async write(payload) {
			this.saving = true
			this.error = ''
			try {
				const { data } = await axios.put(settingsUrl(), payload)
				this.apply(this.afterWrite(payload, data?.config))
			} catch (e) {
				this.error =
					e?.response?.data?.message
					|| this.t('decidiq', 'Try again in a moment.')
			} finally {
				this.saving = false
			}
		},

		/**
		 * Both settings as they stand after a write: what was shown, then what
		 * was sent, then what the server answered.
		 *
		 * @param {object} payload The settings sent.
		 * @param {object|undefined} config The settings the server answered with.
		 * @return {object} The settings to show.
		 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
		 */
		afterWrite(payload, config) {
			return {
				motion_forwarding_requires_approval: this.requiresApproval
					? 'true'
					: 'false',

				motion_forwarding_roles: JSON.stringify(this.roles),
				...payload,
				...(config || {}),
			}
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

.decidiq-motion-forwarding__title {
	font-weight: bold;
}

.decidiq-motion-forwarding__roles {
	border: 0;
	margin: 0;
	padding: 0;
}
</style>
