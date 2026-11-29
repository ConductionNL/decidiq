<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<!-- Board DcBeheerSysteem (hydra admin-settings-tabs): the library admin
	     shell draws the title and the path, then a tab strip. General holds
	     the version card first, then the organisation, the process templates,
	     the organisation defaults, the menu structure and the decision types;
	     each other tab holds one part of the page. `lazyTabs` mounts only the
	     open tab, and `tabInFragment` keeps it in the address (#publication). -->
	<CnAdminSettingsShell
		appId="decidiq"
		appName="Decidiq"
		look="board"
		:title="t('decidiq', 'Administration')"
		:breadcrumbs="breadcrumbs"
		:breadcrumbNote="
			t('decidiq', 'For administrators of decidiq. Changes apply to everyone.')
		"
		data-testid="admin-root"
		:showSetup="true"
		:setupSteps="setupSteps"
		:tabs="adminTabs"
		tabsVariant="underline"
		lazyTabs
		tabInFragment
		@reimported="onReimported">
		<Settings v-if="storesReady" part="general" />
		<!-- The menu structure is not on board DcBeheer: it follows the sections the board draws. -->
		<MenuStructureTab />
		<CnSettingsSection :name="t('decidiq', 'Decision types')">
			<DecisionTypeSettings v-if="storesReady" />
		</CnSettingsSection>

		<template #tab-meetings>
			<Settings v-if="storesReady" part="meetings" />
			<CnSettingsSection :name="t('decidiq', 'Voting groups')">
				<VotingGroupsSettings v-if="storesReady" />
			</CnSettingsSection>
			<CnSettingsSection :name="t('decidiq', 'Forward motions')">
				<MotionForwardingSettings v-if="storesReady" />
			</CnSettingsSection>
			<CnSettingsSection :name="t('decidiq', 'Office papers as PDF')">
				<OfficePaperSettings v-if="storesReady" />
			</CnSettingsSection>
		</template>

		<template #tab-people>
			<CnSettingsSection :name="t('decidiq', 'Member provisioning')">
				<MemberProvisioningSettings v-if="storesReady" />
			</CnSettingsSection>
			<CnSettingsSection :name="t('decidiq', 'Rights per record type')">
				<RoleRightsSettings v-if="storesReady" />
			</CnSettingsSection>
		</template>

		<template #tab-publication>
			<CnSettingsSection :name="t('decidiq', 'Public publication')">
				<PublicationSettings v-if="storesReady" />
			</CnSettingsSection>
			<Settings v-if="storesReady" part="publication" />
			<CnSettingsSection :name="t('decidiq', 'Export all data')">
				<FullExportSettings v-if="storesReady" />
			</CnSettingsSection>
		</template>

		<template #tab-documents>
			<CnSettingsSection :name="t('decidiq', 'Confidential papers on the portal')">
				<ConfidentialPapersSettings v-if="storesReady" />
			</CnSettingsSection>
			<CnSettingsSection :name="t('decidiq', 'Document accessibility check')">
				<DocumentScanSettings v-if="storesReady" />
			</CnSettingsSection>
			<CnSettingsSection :name="t('decidiq', 'Case system')">
				<CaseSystemSettings v-if="storesReady" />
			</CnSettingsSection>
		</template>

		<template #tab-accessibility>
			<CnSettingsSection :name="t('decidiq', 'Accessibility')">
				<AccessibilitySettings />
			</CnSettingsSection>
		</template>
	</CnAdminSettingsShell>
</template>

<script>
import { CnAdminSettingsShell, CnSettingsSection } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import AccessibilitySettings from './AccessibilitySettings.vue'
import CaseSystemSettings from './CaseSystemSettings.vue'
import ConfidentialPapersSettings from './ConfidentialPapersSettings.vue'
import DecisionTypeSettings from './DecisionTypeSettings.vue'
import DocumentScanSettings from './DocumentScanSettings.vue'
import FullExportSettings from './FullExportSettings.vue'
import MemberProvisioningSettings from './MemberProvisioningSettings.vue'
import MotionForwardingSettings from './MotionForwardingSettings.vue'
import OfficePaperSettings from './OfficePaperSettings.vue'
import PublicationSettings from './PublicationSettings.vue'
import RoleRightsSettings from './RoleRightsSettings.vue'
import Settings from './Settings.vue'
import MenuStructureTab from './tabs/MenuStructureTab.vue'
import VotingGroupsSettings from './VotingGroupsSettings.vue'
import manifest from '../../manifest.json'
import { initializeStores } from '../../store/store.js'
import { adminTabs } from './adminTabs.js'

export default {
	name: 'AdminRoot',
	components: {
		AccessibilitySettings,
		CnAdminSettingsShell,
		CnSettingsSection,
		CaseSystemSettings,
		DecisionTypeSettings,
		DocumentScanSettings,
		MenuStructureTab,
		MemberProvisioningSettings,
		ConfidentialPapersSettings,
		MotionForwardingSettings,
		Settings,
		FullExportSettings,
		OfficePaperSettings,
		PublicationSettings,
		RoleRightsSettings,
		VotingGroupsSettings,
	},

	data() {
		return {
			storesReady: false,
			/*
			 * Board DcBeheer: the path under the title, "Beheerinstellingen /
			 * Decidiq / Beheer". The first crumb goes back to the server's
			 * administration settings.
			 */
			breadcrumbs: [
				{
					label: this.t('decidiq', 'Administration settings'),
					href: generateUrl('/settings/admin'),
				},
				{ label: 'Decidiq' },
				{ label: this.t('decidiq', 'Administration') },
			],

			/*
			 * 🔴 SETUP HAD NO WAY BACK IN. `CnAppRoot` opens the wizard while an
			 * optional step is outstanding and never again once it is settled, so
			 * an administrator who picked "None" on install, or who inherited an
			 * instance somebody else set up, had no way to load example data at
			 * all. The steps are the ones the app bundles, so this button and the
			 * first-run wizard always ask the same question.
			 */
			setupSteps: (manifest.setup && manifest.setup.steps) || [],
		}
	},

	computed: {
		/**
		 * The tab strip: General, Meetings and voting, People and rights,
		 * Publication, Documents, Accessibility.
		 *
		 * @return {Array<{id: string, label: string}>} The tabs
		 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		adminTabs() {
			return adminTabs(this.t)
		},
	},

	/** @spec exclude lifecycle hook; only boots Pinia stores then flips the storesReady flag, framework setup */
	async created() {
		await initializeStores()
		this.storesReady = true
	},

	methods: {
		/** @spec exclude re-init stores after a configuration re-import; no business logic */
		onReimported() {
			initializeStores()
		},
	},
}
</script>
