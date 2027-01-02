<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Decidiq app shell. Mounts CnAppRoot with the bundled manifest and the
 v2 kind-tagged registry prop (ADR-036); provides the `objectSidebarState`
 channel so detail pages (CnDetailPage) can drive a single host-rendered
 CnObjectSidebar through the #sidebar slot.

 @spec openspec/changes/archive/2026-05-11-decidesk-manifest-v1/tasks.md#task-7.2
-->
<template>
	<CnAppRoot
		ref="appRoot"
		:aiCompanion="true"
		:manifest="manifest"
		:registry="registry"
		:pageTypes="pageTypes"
		:formatters="cellFormatters"
		:cellWidgets="cellWidgets"
		:customComponents="headerActionHandlers"
		appId="decidiq"
		data-testid="app-root"
		:translate="translateForApp"
		:userSettingsSections="['app', 'credentials', 'walkthrough', 'integrations']"
		:permissions="permissions">
		<!--
			The user settings dialog. Every per-person preference lives here;
			decidiq has no Nextcloud personal settings page and no
			/user-settings page (Ruben, 11 Oct 2026). The five sections follow
			board DcMySettings; the library draws credentials, the tour
			replay and integrations after them. Its generic notifications pane
			is hidden: the board draws one Meldingen section, decidiq's own.
		-->
		<template #user-settings-sections>
			<UserSettings />
		</template>
		<template #sidebar>
			<CnObjectSidebar
				v-if="objectSidebarState.active"
				:title="objectSidebarState.title"
				:subtitle="objectSidebarState.subtitle"
				:objectType="objectSidebarState.objectType"
				:objectId="objectSidebarState.objectId"
				:register="objectSidebarState.register"
				:schema="objectSidebarState.schema"
				:hiddenTabs="objectSidebarState.hiddenTabs"
				:tabs="objectSidebarState.tabs"
				:useRegistry="objectSidebarState.useRegistry"
				:excludeIntegrations="objectSidebarState.excludeIntegrations"
				:registry="registry"
				:open="objectSidebarState.open"
				@update:open="objectSidebarState.open = $event" />
		</template>
	</CnAppRoot>
	<!-- Export with attachments: opened by the Motions and Decisions bulk action
	     (CnIndexPage emits open-modal to nobody, so the handler opens it here). -->
	<ExportBundleModal
		v-if="exportBundleState.open"
		:list="exportBundleState.list"
		:selectedIds="exportBundleState.selectedIds"
		:baseFilter="exportBundleState.baseFilter"
		@close="exportBundleState.open = false" />
	<!-- Moderation queue row actions: opened by the Approve and Reject handlers. -->
	<ReactionApproveModal
		v-if="reactionModerationState.kind === 'approve'"
		@confirm="moderateReaction('approve', $event)"
		@close="reactionModerationState.kind = null" />
	<ReactionRejectModal
		v-if="reactionModerationState.kind === 'reject'"
		@confirm="moderateReaction('reject', $event)"
		@close="reactionModerationState.kind = null" />
</template>

<script>
import { CnAppRoot } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import { translate as ncT } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { defineAsyncComponent, reactive } from 'vue'
import SpeakingRequestDeadlineCell from './components/cells/SpeakingRequestDeadlineCell.vue'
import ExportBundleModal from './modals/ExportBundleModal.vue'
import ReactionApproveModal from './modals/ReactionApproveModal.vue'
import ReactionRejectModal from './modals/ReactionRejectModal.vue'
import UserSettings from './views/settings/UserSettings.vue'
import { DEFAULT_MODE, MODE_LABELS } from './config/modeLabels.js'
import { approveReaction, rejectReaction } from './services/participationApi.js'
import { initializeStores, useSettingsStore } from './store/store.js'
import cellFormatters from './utils/cellFormatters.js'
import { createConnectionHandlers } from './utils/connectionRegistry.js'
import { createExportBundleHandlers } from './utils/exportBundle.js'
import { createPlannedAgendaReportHandlers } from './utils/plannedAgendaReport.js'
import {
	moderateReaction,
	reactionModerationHandlers,
	reactionModerationState,
} from './utils/reactionModeration.js'

/**
 * The object sidebar, loaded the first time a detail page opens it.
 *
 * A static import from the library's index put the sidebar and everything
 * its tabs need (files browser with webdav, notes with the rich text box,
 * audit trail, ...) in the first bundle of every page, though it only
 * renders while `objectSidebarState.active`. CnAppRoot already loads this
 * same module on demand for its own fallback sidebar, so both share one
 * chunk.
 *
 * @spec openspec/changes/archive/2026-05-11-decidesk-manifest-v1/tasks.md#task-7.2
 */
const CnObjectSidebar = defineAsyncComponent(() =>
	import('@conduction/nextcloud-vue/dist/esm/components/CnObjectSidebar/CnObjectSidebar.vue.js').then(
		(m) => m.default,
	),
)

/**
 * The location hash that opens the user settings dialog.
 */
const USER_SETTINGS_HASH = '#user-settings'

export default {
	name: 'App',

	components: {
		CnAppRoot,
		CnObjectSidebar,
		ExportBundleModal,
		ReactionApproveModal,
		ReactionRejectModal,
		UserSettings,
	},

	/** @spec exclude Vue provide() wiring only; exposes the objectSidebarState channel, no domain logic */
	provide() {
		return {
			// Channel for CnDetailPage → host-rendered CnObjectSidebar.
			// reactive() makes the plain object reactive (Vue 3).
			objectSidebarState: this.objectSidebarState,
		}
	},

	props: {
		/**
		 * Manifest object — passed from main.js bootstrap. CnAppRoot reads
		 * `manifest.dependencies` for the dependency-check phase and
		 * `manifest.menu` for the default CnAppNav.
		 */
		manifest: {
			type: Object,
			required: true,
		},

		/**
		 * v2 kind-tagged component registry (ADR-036). Passed as the `registry`
		 * prop to CnAppRoot and CnObjectSidebar. Each entry is shaped as
		 * `{ kind: "page", component }` so CnPageRenderer can dispatch
		 * `type: "custom"` pages and sidebar tabs by name.
		 *
		 * Replaces the deprecated `customComponents` prop.
		 */
		registry: {
			type: Object,
			default: () => ({}),
		},

		/**
		 * Page-type registry — `{ index, detail, dashboard, settings, ... }`.
		 * Wired through to descendant `CnPageRenderer` instances via
		 * provide/inject.
		 */
		pageTypes: {
			type: Object,
			default: null,
		},

		/**
		 * The permission strings this account holds, built by
		 * `utils/permissions.js` from the server's own `isAdmin` answer and
		 * forwarded to `CnAppNav`'s filter.
		 *
		 * 🔴 THIS USED TO BE A COMPUTED READING `window`, AND THAT WAS THE BUG:
		 *
		 *     window.OC?.currentUser?.permissions ?? []
		 *
		 * `OC.currentUser` is the uid STRING, so `.permissions` is `undefined`
		 * and that expression is always `[]` — and `CnAppNav.passesPermission`
		 * reads an empty list as "the app did not say" and renders the entry
		 * anyway. The filter therefore failed OPEN for every gated entry.
		 *
		 * `required: false` with a DENYING default rather than `required: true`:
		 * a mount that forgets this prop should hide the gated entries, not
		 * throw a dev-only warning in production and show them. The default is
		 * `['user']` rather than `[]` because an EMPTY list is exactly the
		 * input that trips the library's escape.
		 */
		permissions: {
			type: Array,
			default: () => ['user'],
		},
	},

	data() {
		// The export dialog's state; the bulk action handlers below fill it.
		const exportBundleState = reactive({
			open: false,
			list: 'Decisions',
			baseFilter: {},
			selectedIds: [],
		})

		return {
			exportBundleState,

			/**
			 * Cell-formatter registry passed to CnAppRoot's `formatters`
			 * prop (see src/utils/cellFormatters.js). Static — no need to
			 * be reactive. The Integrations page's connectionStatus and
			 * connectionSettingsLabel are nextcloud-vue built-ins, which
			 * CnAppRoot merges under this registry.
			 */
			cellFormatters,
			/**
			 * Cell-widget registry passed to CnAppRoot's `cellWidgets` prop: a
			 * column's `widget` id names one. `speaking-deadline` is the
			 * registration deadline warning on the speaking requests overview
			 * (inspreekrecht-plenair REQ-INS-010).
			 */
			cellWidgets: {
				'speaking-deadline': SpeakingRequestDeadlineCell,
			},

			/**
			 * Header-action handlers resolved by name. CnIndexPage looks a
			 * `headerActions[].handler` name up in `customComponents` only, not
			 * in `registry`, so the Integrations page's Add integration handler
			 * has to travel through that prop. CnAppRoot logs a one-time
			 * deprecation notice for it beside a v2 manifest.
			 */
			headerActionHandlers: {
				...createConnectionHandlers({
					generateUrl,
					assign: (url) => window.location.assign(url),
				}),

				// Bulk actions resolve their handler name the same way.
				...createExportBundleHandlers(exportBundleState),

				// The long-term agenda's Download report (REQ-LTAT-004).
				...createPlannedAgendaReportHandlers({
					post: (url, body, options) => axios.post(url, body, options),
					generateUrl,
					open: (file) => {
						const url = URL.createObjectURL(file)
						window.open(url, '_blank', 'noopener')
						// The new tab has the file by then; freeing the URL keeps it out of memory.
						setTimeout(() => URL.revokeObjectURL(url), 60000)
					},
					query: () => (this.$route ? this.$route.query : {}),
					notify: (kind, message) =>
						({
							success: showSuccess,
							warning: showWarning,
							error: showError,
						})[kind](message),
				}),
			},

			objectSidebarState: reactive({
				active: false,
				open: true,
				objectType: '',
				objectId: '',
				title: '',
				subtitle: '',
				register: '',
				schema: '',
				hiddenTabs: [],
				tabs: undefined,
				// Pluggable integration registry (ADR-019). Set by
				// CnDetailPage when its manifest `config.sidebar.useRegistry`
				// is true; the host CnObjectSidebar then renders one tab per
				// registered integration provider.
				useRegistry: false,
				excludeIntegrations: [],
			}),
		}
	},

	computed: {
		/**
		 * The moderation dialog state the row action handlers fill.
		 *
		 * @return {object} `kind` and `reaction`.
		 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
		 */
		reactionModerationState() {
			return reactionModerationState
		},

		/**
		 * Active organisatie_modus from the settings store.
		 * Defaults to DEFAULT_MODE ('gov') when not yet configured.
		 *
		 * @spec openspec/specs/app-navigation/spec.md#requirement-req-nav-006-mode-aware-label-resolution-at-the-translate-chokepoint
		 * @return {string}
		 */
		organisatieModus() {
			const settingsStore = useSettingsStore()
			return settingsStore.getSettings?.organisatie_modus || DEFAULT_MODE
		},
	},

	/** @spec exclude lifecycle hook; only boots Pinia stores via initializeStores(), framework setup */
	async created() {
		// Pinia stores still need to come up so legacy custom components
		// (LiveMeeting, settings store, etc.) keep working through the
		// transition. CnAppRoot itself doesn't depend on them.
		await initializeStores()
	},

	/** @spec openspec/specs/user-settings/spec.md */
	/**
	 * Register the moderation queue's row action handlers beside the others.
	 *
	 * @return {void}
	 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
	 */
	created() {
		Object.assign(this.headerActionHandlers, reactionModerationHandlers)
	},

	mounted() {
		window.addEventListener('hashchange', this.openUserSettingsFromHash)
		this.openUserSettingsFromHash()
	},

	/** @spec openspec/specs/user-settings/spec.md */
	beforeUnmount() {
		window.removeEventListener('hashchange', this.openUserSettingsFromHash)
	},

	methods: {
		/**
		 * Approve or reject the reaction the moderation dialog was opened for,
		 * then reload the queue so the row leaves it.
		 *
		 * @param {string} kind `approve` or `reject`.
		 * @param {string} text The approval note or the rejection reason.
		 * @return {Promise<void>}
		 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
		 */
		async moderateReaction(kind, text) {
			const reaction = this.reactionModerationState.reaction
			this.reactionModerationState.kind = null
			const ok = await moderateReaction({
				kind,
				id: reaction.id,
				text,
				api: { approve: approveReaction, reject: rejectReaction },
			})
			if (ok) {
				window.location.reload()
			}
		},

		/**
		 * The mounted CnAppRoot, or null before it mounts.
		 *
		 * @return {object|null} The CnAppRoot instance.
		 * @spec openspec/specs/user-settings/spec.md
		 */
		appRoot() {
			return this.$refs.appRoot || null
		},

		/**
		 * Open the user settings dialog when the location hash is
		 * `#user-settings`, the deep link that replaces /settings/user/decidiq.
		 *
		 * @return {void}
		 * @spec openspec/specs/user-settings/spec.md
		 */
		openUserSettingsFromHash() {
			const root = this.appRoot()
			if (root && window.location.hash === USER_SETTINGS_HASH) {
				root.userSettingsOpen = true
			}
		},

		/**
		 * Translate function passed down to CnAppRoot / CnAppNav /
		 * CnPageRenderer. Closes over the Nextcloud `translate` import so
		 * the lib never has to know our app id.
		 *
		 * Mode-aware label resolution: consults MODE_LABELS for the active
		 * organisatie_modus to redirect a canonical label to its mode-specific
		 * i18n key before calling t(). Falls back to the canonical key when
		 * no mode-specific mapping exists (pass-through to standard l10n).
		 *
		 * @spec openspec/specs/app-navigation/spec.md#requirement-req-nav-006-mode-aware-label-resolution-at-the-translate-chokepoint
		 * @param {string} key Canonical translation key.
		 * @return {string} Translated string (or the key on miss).
		 */
		translateForApp(key) {
			const mode = this.organisatieModus
			const modeMap = MODE_LABELS[mode] || {}
			const resolved = modeMap[key] || key
			return ncT('decidiq', resolved)
		},
	},
}
</script>
