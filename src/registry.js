/*!
 * Decidiq v2 component registry (ADR-036).
 *
 * Kind-tagged map passed as the `registry` prop to CnAppRoot. CnPageRenderer
 * resolves each manifest page's `component` string against entries whose
 * `kind === "page"` (with precedence over the deprecated `customComponents`
 * prop, which decidiq no longer ships).
 *
 * Each entry that is a bespoke page or detail-tab component is wrapped with
 * `page()` so CnPageRenderer can distinguish it from future `"widget"`,
 * `"modal"`, `"form-field"` or `"cell-renderer"` entries that share the
 * same registry map.
 *
 * Genuine exceptions kept here:
 *   - `LiveMeetingView` — realtime WebSocket shell; no abstract manifest
 *     primitive exists yet (documented as the canonical example for a
 *     future `type: "realtime"` lib extension).
 *   - Detail-tab components — one per cross-schema relation; resolution
 *     happens inside each component rather than the renderer, per the
 *     manifest-abstract-sidebar contract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

import { lazyComponent } from '@conduction/nextcloud-vue'

// Every component here loads with the page, widget or dialog that uses it, not
// with the app: the entry bundle holds the registry, not the components.
const AncillaryCompliancePanel = lazyComponent(
	() => import('./components/AncillaryCompliancePanel.vue'),
	'AncillaryCompliancePanel',
)
const UrgencyBanner = lazyComponent(
	() => import('./components/decision/UrgencyBanner.vue'),
	'UrgencyBanner',
)
const MyDeclarationsPanel = lazyComponent(
	() => import('./components/MyDeclarationsPanel.vue'),
	'MyDeclarationsPanel',
)
const ActionItemsSurface = lazyComponent(
	() => import('./components/tabs/ActionItemsSurface.vue'),
	'ActionItemsSurface',
)
const AgendaItemCaseTab = lazyComponent(
	() => import('./components/tabs/AgendaItemCaseTab.vue'),
	'AgendaItemCaseTab',
)
const AgendaItemConflictsTab = lazyComponent(
	() => import('./components/tabs/AgendaItemConflictsTab.vue'),
	'AgendaItemConflictsTab',
)
const AgendaItemPhaseTab = lazyComponent(
	() => import('./components/tabs/AgendaItemPhaseTab.vue'),
	'AgendaItemPhaseTab',
)
const AgendaItemReadersTab = lazyComponent(
	() => import('./components/tabs/AgendaItemReadersTab.vue'),
	'AgendaItemReadersTab',
)
const AgendaItemSpeakersTab = lazyComponent(
	() => import('./components/tabs/AgendaItemSpeakersTab.vue'),
	'AgendaItemSpeakersTab',
)
const AgendaItemThemesTab = lazyComponent(
	() => import('./components/tabs/AgendaItemThemesTab.vue'),
	'AgendaItemThemesTab',
)
const AgendaItemTypeFieldsTab = lazyComponent(
	() => import('./components/tabs/AgendaItemTypeFieldsTab.vue'),
	'AgendaItemTypeFieldsTab',
)
const AgendaMotionsTab = lazyComponent(
	() => import('./components/tabs/AgendaMotionsTab.vue'),
	'AgendaMotionsTab',
)
const AgendaPaperRenditionsTab = lazyComponent(
	() => import('./components/tabs/AgendaPaperRenditionsTab.vue'),
	'AgendaPaperRenditionsTab',
)
const AgendaPaperSummariesTab = lazyComponent(
	() => import('./components/tabs/AgendaPaperSummariesTab.vue'),
	'AgendaPaperSummariesTab',
)
const AgendaPublicationTab = lazyComponent(
	() => import('./components/tabs/AgendaPublicationTab.vue'),
	'AgendaPublicationTab',
)
const AmendmentDiffTab = lazyComponent(
	() => import('./components/tabs/AmendmentDiffTab.vue'),
	'AmendmentDiffTab',
)
const AmendmentParentMotionTab = lazyComponent(
	() => import('./components/tabs/AmendmentParentMotionTab.vue'),
	'AmendmentParentMotionTab',
)
const AmendmentVotingRoundTab = lazyComponent(
	() => import('./components/tabs/AmendmentVotingRoundTab.vue'),
	'AmendmentVotingRoundTab',
)
const BodyParticipationsTab = lazyComponent(
	() => import('./components/tabs/BodyParticipationsTab.vue'),
	'BodyParticipationsTab',
)
const CommitmentProgressTab = lazyComponent(
	() => import('./components/tabs/CommitmentProgressTab.vue'),
	'CommitmentProgressTab',
)
const CommitmentPublicationTab = lazyComponent(
	() => import('./components/tabs/CommitmentPublicationTab.vue'),
	'CommitmentPublicationTab',
)
const ConsultationReactionsTab = lazyComponent(
	() => import('./components/tabs/ConsultationReactionsTab.vue'),
	'ConsultationReactionsTab',
)
const DecisionActionItemsTab = lazyComponent(
	() => import('./components/tabs/DecisionActionItemsTab.vue'),
	'DecisionActionItemsTab',
)
const DecisionApprovalTab = lazyComponent(
	() => import('./components/tabs/DecisionApprovalTab.vue'),
	'DecisionApprovalTab',
)
const DecisionLifecycleTab = lazyComponent(
	() => import('./components/tabs/DecisionLifecycleTab.vue'),
	'DecisionLifecycleTab',
)
// Public-publication tabs (publish-decisions-via-opencatalogi): publish /
// withdraw / rectify actions on the decision, meeting (agenda), and minutes
// detail views. Three thin wrappers around the shared PublicationActionsTab.
const DecisionListSignersTab = lazyComponent(
	() => import('./components/tabs/DecisionListSignersTab.vue'),
	'DecisionListSignersTab',
)
const DecisionPublicationTab = lazyComponent(
	() => import('./components/tabs/DecisionPublicationTab.vue'),
	'DecisionPublicationTab',
)
const DecisionRouteTab = lazyComponent(
	() => import('./components/tabs/DecisionRouteTab.vue'),
	'DecisionRouteTab',
)
const DecisionThemesTab = lazyComponent(
	() => import('./components/tabs/DecisionThemesTab.vue'),
	'DecisionThemesTab',
)
const DecisionVotingTab = lazyComponent(
	() => import('./components/tabs/DecisionVotingTab.vue'),
	'DecisionVotingTab',
)
const DocumentAccessibilityTab = lazyComponent(
	() => import('./components/tabs/DocumentAccessibilityTab.vue'),
	'DocumentAccessibilityTab',
)
const DocumentAnnotationsTab = lazyComponent(
	() => import('./components/tabs/DocumentAnnotationsTab.vue'),
	'DocumentAnnotationsTab',
)
const DocumentMetadataTab = lazyComponent(
	() => import('./components/tabs/DocumentMetadataTab.vue'),
	'DocumentMetadataTab',
)
const DossierDispositionPanel = lazyComponent(
	() => import('./components/tabs/DossierDispositionPanel.vue'),
	'DossierDispositionPanel',
)
const GovernanceBodyCompositionTab = lazyComponent(
	() => import('./components/tabs/GovernanceBodyCompositionTab.vue'),
	'GovernanceBodyCompositionTab',
)
const GovernanceBodyEfficiencyTab = lazyComponent(
	() => import('./components/tabs/GovernanceBodyEfficiencyTab.vue'),
	'GovernanceBodyEfficiencyTab',
)
const GovernanceBodyEvaluationsTab = lazyComponent(
	() => import('./components/tabs/GovernanceBodyEvaluationsTab.vue'),
	'GovernanceBodyEvaluationsTab',
)
const GovernanceBodyMembersTab = lazyComponent(
	() => import('./components/tabs/GovernanceBodyMembersTab.vue'),
	'GovernanceBodyMembersTab',
)
const GovernanceBodyRetentionTab = lazyComponent(
	() => import('./components/tabs/GovernanceBodyRetentionTab.vue'),
	'GovernanceBodyRetentionTab',
)
const GovernanceBodyTemplateTab = lazyComponent(
	() => import('./components/tabs/GovernanceBodyTemplateTab.vue'),
	'GovernanceBodyTemplateTab',
)
const GoverningDocumentCitationsTab = lazyComponent(
	() => import('./components/tabs/GoverningDocumentCitationsTab.vue'),
	'GoverningDocumentCitationsTab',
)
const GoverningDocumentCitedByTab = lazyComponent(
	() => import('./components/tabs/GoverningDocumentCitedByTab.vue'),
	'GoverningDocumentCitedByTab',
)
const MeetingAgendaTab = lazyComponent(
	() => import('./components/tabs/MeetingAgendaTab.vue'),
	'MeetingAgendaTab',
)
// Meeting-scoped facet composition (meeting-facet-composition): kascommissie
// verklaringen (VvE mode-gated) and incoming documents routed onto this
// meeting's agenda (two-hop join). See design.md Decisions 3/4 for why each
// needs a thin wrapper rather than a pure declarative object-list widget.
const MeetingAuditStatementTab = lazyComponent(
	() => import('./components/tabs/MeetingAuditStatementTab.vue'),
	'MeetingAuditStatementTab',
)
const MeetingBroadcastTab = lazyComponent(
	() => import('./components/tabs/MeetingBroadcastTab.vue'),
	'MeetingBroadcastTab',
)
const MeetingCaseSystemTab = lazyComponent(
	() => import('./components/tabs/MeetingCaseSystemTab.vue'),
	'MeetingCaseSystemTab',
)
const MeetingDecisionsTab = lazyComponent(
	() => import('./components/tabs/MeetingDecisionsTab.vue'),
	'MeetingDecisionsTab',
)
const MeetingMinutesTab = lazyComponent(
	() => import('./components/tabs/MeetingMinutesTab.vue'),
	'MeetingMinutesTab',
)
const MeetingPackTab = lazyComponent(
	() => import('./components/tabs/MeetingPackTab.vue'),
	'MeetingPackTab',
)
const MeetingParticipantsTab = lazyComponent(
	() => import('./components/tabs/MeetingParticipantsTab.vue'),
	'MeetingParticipantsTab',
)
const MeetingRoomSystemTab = lazyComponent(
	() => import('./components/tabs/MeetingRoomSystemTab.vue'),
	'MeetingRoomSystemTab',
)
const MeetingRoutedDocumentsTab = lazyComponent(
	() => import('./components/tabs/MeetingRoutedDocumentsTab.vue'),
	'MeetingRoutedDocumentsTab',
)
const MeetingSeriesTab = lazyComponent(
	() => import('./components/tabs/MeetingSeriesTab.vue'),
	'MeetingSeriesTab',
)
const MeetingSessionsTab = lazyComponent(
	() => import('./components/tabs/MeetingSessionsTab.vue'),
	'MeetingSessionsTab',
)
const MeetingSpeakersTab = lazyComponent(
	() => import('./components/tabs/MeetingSpeakersTab.vue'),
	'MeetingSpeakersTab',
)
const MeetingStageTab = lazyComponent(
	() => import('./components/tabs/MeetingStageTab.vue'),
	'MeetingStageTab',
)
const MeetingTeamsTab = lazyComponent(
	() => import('./components/tabs/MeetingTeamsTab.vue'),
	'MeetingTeamsTab',
)
const MeetingTechnicalQuestionsTab = lazyComponent(
	() => import('./components/tabs/MeetingTechnicalQuestionsTab.vue'),
	'MeetingTechnicalQuestionsTab',
)
const MeetingTranscriptionTab = lazyComponent(
	() => import('./components/tabs/MeetingTranscriptionTab.vue'),
	'MeetingTranscriptionTab',
)
const MeetingVideoCallTab = lazyComponent(
	() => import('./components/tabs/MeetingVideoCallTab.vue'),
	'MeetingVideoCallTab',
)
const MeetingVotesTab = lazyComponent(
	() => import('./components/tabs/MeetingVotesTab.vue'),
	'MeetingVotesTab',
)
const MinutesActionsTab = lazyComponent(
	() => import('./components/tabs/MinutesActionsTab.vue'),
	'MinutesActionsTab',
)
const MinutesApprovalTab = lazyComponent(
	() => import('./components/tabs/MinutesApprovalTab.vue'),
	'MinutesApprovalTab',
)
const MinutesDocumentTab = lazyComponent(
	() => import('./components/tabs/MinutesDocumentTab.vue'),
	'MinutesDocumentTab',
)
const MinutesItemNotesTab = lazyComponent(
	() => import('./components/tabs/MinutesItemNotesTab.vue'),
	'MinutesItemNotesTab',
)
const MinutesPublicationTab = lazyComponent(
	() => import('./components/tabs/MinutesPublicationTab.vue'),
	'MinutesPublicationTab',
)
const MinutesSignersTab = lazyComponent(
	() => import('./components/tabs/MinutesSignersTab.vue'),
	'MinutesSignersTab',
)
const MotionAmendmentOrderTab = lazyComponent(
	() => import('./components/tabs/MotionAmendmentOrderTab.vue'),
	'MotionAmendmentOrderTab',
)
const MotionAmendmentsTab = lazyComponent(
	() => import('./components/tabs/MotionAmendmentsTab.vue'),
	'MotionAmendmentsTab',
)
const MotionChangeRecommendationsTab = lazyComponent(
	() => import('./components/tabs/MotionChangeRecommendationsTab.vue'),
	'MotionChangeRecommendationsTab',
)
const MotionCitizenAdviceTab = lazyComponent(
	() => import('./components/tabs/MotionCitizenAdviceTab.vue'),
	'MotionCitizenAdviceTab',
)
const MotionConflictsTab = lazyComponent(
	() => import('./components/tabs/MotionConflictsTab.vue'),
	'MotionConflictsTab',
)
const MotionSignersTab = lazyComponent(
	() => import('./components/tabs/MotionSignersTab.vue'),
	'MotionSignersTab',
)
const MotionForwardingTab = lazyComponent(
	() => import('./components/tabs/MotionForwardingTab.vue'),
	'MotionForwardingTab',
)
const MotionStageTab = lazyComponent(
	() => import('./components/tabs/MotionStageTab.vue'),
	'MotionStageTab',
)
const MotionTextLinesTab = lazyComponent(
	() => import('./components/tabs/MotionTextLinesTab.vue'),
	'MotionTextLinesTab',
)
const MotionVotesTab = lazyComponent(
	() => import('./components/tabs/MotionVotesTab.vue'),
	'MotionVotesTab',
)
const MotionVotingRoundTab = lazyComponent(
	() => import('./components/tabs/MotionVotingRoundTab.vue'),
	'MotionVotingRoundTab',
)
const OnboardingChecklistTab = lazyComponent(
	() => import('./components/tabs/OnboardingChecklistTab.vue'),
	'OnboardingChecklistTab',
)
const ParticipantProfileLink = lazyComponent(
	() => import('./components/tabs/ParticipantProfileLink.vue'),
	'ParticipantProfileLink',
)
const PersonMembershipsTab = lazyComponent(
	() => import('./components/tabs/PersonMembershipsTab.vue'),
	'PersonMembershipsTab',
)
const PersonVotingRecordTab = lazyComponent(
	() => import('./components/tabs/PersonVotingRecordTab.vue'),
	'PersonVotingRecordTab',
)
const PlannedAgendaActionsTab = lazyComponent(
	() => import('./components/tabs/PlannedAgendaActionsTab.vue'),
	'PlannedAgendaActionsTab',
)
const PlanningCycleStepsTab = lazyComponent(
	() => import('./components/tabs/PlanningCycleStepsTab.vue'),
	'PlanningCycleStepsTab',
)
const RelatedDecisionsTab = lazyComponent(
	() => import('./components/tabs/RelatedDecisionsTab.vue'),
	'RelatedDecisionsTab',
)
const RestrictedPaperViewsTab = lazyComponent(
	() => import('./components/tabs/RestrictedPaperViewsTab.vue'),
	'RestrictedPaperViewsTab',
)
const SyncConflictResolvePanel = lazyComponent(
	() => import('./components/tabs/SyncConflictResolvePanel.vue'),
	'SyncConflictResolvePanel',
)
const ThemePublicationTab = lazyComponent(
	() => import('./components/tabs/ThemePublicationTab.vue'),
	'ThemePublicationTab',
)
const ThemeTimelineTab = lazyComponent(
	() => import('./components/tabs/ThemeTimelineTab.vue'),
	'ThemeTimelineTab',
)
const WorksCouncilResponseTab = lazyComponent(
	() => import('./components/tabs/WorksCouncilResponseTab.vue'),
	'WorksCouncilResponseTab',
)
const WrittenResolutionTab = lazyComponent(
	() => import('./components/tabs/WrittenResolutionTab.vue'),
	'WrittenResolutionTab',
)
const AmendmentStepBar = lazyComponent(
	() => import('./components/widgets/AmendmentStepBar.vue'),
	'AmendmentStepBar',
)
const DecisionGoalWidget = lazyComponent(
	() => import('./components/widgets/DecisionGoalWidget.vue'),
	'DecisionGoalWidget',
)
const DecisionStepBar = lazyComponent(
	() => import('./components/widgets/DecisionStepBar.vue'),
	'DecisionStepBar',
)
const GoalContributionsWidget = lazyComponent(
	() => import('./components/widgets/GoalContributionsWidget.vue'),
	'GoalContributionsWidget',
)
const GoalParentWidget = lazyComponent(
	() => import('./components/widgets/GoalParentWidget.vue'),
	'GoalParentWidget',
)
const GoalProgressWidget = lazyComponent(
	() => import('./components/widgets/GoalProgressWidget.vue'),
	'GoalProgressWidget',
)
const GoalStepBar = lazyComponent(
	() => import('./components/widgets/GoalStepBar.vue'),
	'GoalStepBar',
)
const InForceOnDateFilter = lazyComponent(
	() => import('./components/widgets/InForceOnDateFilter.vue'),
	'InForceOnDateFilter',
)
const MeetingStepBar = lazyComponent(
	() => import('./components/widgets/MeetingStepBar.vue'),
	'MeetingStepBar',
)
const StepDownScheduleWidget = lazyComponent(
	() => import('./components/widgets/StepDownScheduleWidget.vue'),
	'StepDownScheduleWidget',
)
const ConfidentialityDecisionDialog = lazyComponent(
	() => import('./dialogs/ConfidentialityDecisionDialog.vue'),
	'ConfidentialityDecisionDialog',
)
const ConfidentialityImposeDialog = lazyComponent(
	() => import('./dialogs/ConfidentialityImposeDialog.vue'),
	'ConfidentialityImposeDialog',
)
const DecisionFormDialog = lazyComponent(
	() => import('./dialogs/DecisionFormDialog.vue'),
	'DecisionFormDialog',
)
const MeetingCreateDialog = lazyComponent(
	() => import('./dialogs/MeetingCreateDialog.vue'),
	'MeetingCreateDialog',
)
const SpeakingRequestApproveDialog = lazyComponent(
	() => import('./dialogs/SpeakingRequestApproveDialog.vue'),
	'SpeakingRequestApproveDialog',
)
const SpeakingRequestReferDialog = lazyComponent(
	() => import('./dialogs/SpeakingRequestReferDialog.vue'),
	'SpeakingRequestReferDialog',
)
const SpeakingRequestRejectDialog = lazyComponent(
	() => import('./dialogs/SpeakingRequestRejectDialog.vue'),
	'SpeakingRequestRejectDialog',
)
const AnnotationView = lazyComponent(
	() => import('./views/AnnotationView.vue'),
	'AnnotationView',
)
const ActiveDecisionsKpiWidget = lazyComponent(
	() => import('./views/dashboard/widgets/ActiveDecisionsKpiWidget.vue'),
	'ActiveDecisionsKpiWidget',
)
// Dashboard v2 widgets (decidesk-dashboard-v2-widgets). Bespoke CnDashboardPage
// slot components registered under kind: "widget".
//
// The follow-up config change decidesk-dashboard-v2-layout was supposed to
// reference them from src/manifest.json, and only ever did so for six of them.
// The other six .vue files sat in the tree ORPHANED: never imported here, never
// named by a `slots` entry, therefore never mounted and never rendered — while
// openspec/specs/dashboard/spec.md specifies each one by id, type and slot name.
// A component that no slot maps to produces no markup and no warning, so the
// dashboard simply rendered fewer widgets than the spec requires and nothing
// anywhere said so. All twelve are registered below; manifest.json now carries
// the matching `slots` entries.
const CreateMeetingAction = lazyComponent(
	() => import('./views/dashboard/widgets/CreateMeetingAction.vue'),
	'CreateMeetingAction',
)
const DashboardEmptyState = lazyComponent(
	() => import('./views/dashboard/widgets/DashboardEmptyState.vue'),
	'DashboardEmptyState',
)
const DashboardQuickActions = lazyComponent(
	() => import('./views/dashboard/widgets/DashboardQuickActions.vue'),
	'DashboardQuickActions',
)
const GovernanceHealthWidget = lazyComponent(
	() => import('./views/dashboard/widgets/GovernanceHealthWidget.vue'),
	'GovernanceHealthWidget',
)
const IncomingDocumentsWidget = lazyComponent(
	() => import('./views/dashboard/widgets/IncomingDocumentsWidget.vue'),
	'IncomingDocumentsWidget',
)
const MyActionItemsWidget = lazyComponent(
	() => import('./views/dashboard/widgets/MyActionItemsWidget.vue'),
	'MyActionItemsWidget',
)
const OverdueActionsKpiWidget = lazyComponent(
	() => import('./views/dashboard/widgets/OverdueActionsKpiWidget.vue'),
	'OverdueActionsKpiWidget',
)
const OverduePlannedAgendaKpiWidget = lazyComponent(
	() => import('./views/dashboard/widgets/OverduePlannedAgendaKpiWidget.vue'),
	'OverduePlannedAgendaKpiWidget',
)
// interests-and-integrity (REQ-INT-010): the overdue-review KPI card.
const OverdueReviewsKpiWidget = lazyComponent(
	() => import('./views/dashboard/widgets/OverdueReviewsKpiWidget.vue'),
	'OverdueReviewsKpiWidget',
)
const PendingVotesKpiWidget = lazyComponent(
	() => import('./views/dashboard/widgets/PendingVotesKpiWidget.vue'),
	'PendingVotesKpiWidget',
)
const PendingVotesListWidget = lazyComponent(
	() => import('./views/dashboard/widgets/PendingVotesListWidget.vue'),
	'PendingVotesListWidget',
)
const RecentDecisionsWidget = lazyComponent(
	() => import('./views/dashboard/widgets/RecentDecisionsWidget.vue'),
	'RecentDecisionsWidget',
)
const RunningProcessesWidget = lazyComponent(
	() => import('./views/dashboard/widgets/RunningProcessesWidget.vue'),
	'RunningProcessesWidget',
)
const StartProcessAction = lazyComponent(
	() => import('./views/dashboard/widgets/StartProcessAction.vue'),
	'StartProcessAction',
)
const UpcomingMeetingsKpiWidget = lazyComponent(
	() => import('./views/dashboard/widgets/UpcomingMeetingsKpiWidget.vue'),
	'UpcomingMeetingsKpiWidget',
)
const UpcomingMeetingsListWidget = lazyComponent(
	() => import('./views/dashboard/widgets/UpcomingMeetingsListWidget.vue'),
	'UpcomingMeetingsListWidget',
)
const LiveMeetingView = lazyComponent(
	() => import('./views/LiveMeeting.vue'),
	'LiveMeetingView',
)
const AdhocMeetingPage = lazyComponent(
	() => import('./views/meetings/AdhocMeetingPage.vue'),
	'AdhocMeetingPage',
)
const MeetingCalendarView = lazyComponent(
	() => import('./views/meetings/MeetingCalendarView.vue'),
	'MeetingCalendarView',
)
const MeetingViewToggle = lazyComponent(
	() => import('./views/meetings/MeetingViewToggle.vue'),
	'MeetingViewToggle',
)
const MotionIntegrations = lazyComponent(
	() => import('./views/MotionIntegrations.vue'),
	'MotionIntegrations',
)
const ModerationQueuePage = lazyComponent(
	() => import('./views/participation/ModerationQueuePage.vue'),
	'ModerationQueuePage',
)
// Citizen-participation pages (citizen-participation). The consultation/budget
// list+detail pages are auto-rendered by CnPageRenderer from the manifest
// schema config; these two are bespoke action surfaces (citizen + staff
// participation, and the staff moderation queue).
const ParticipationPage = lazyComponent(
	() => import('./views/participation/ParticipationPage.vue'),
	'ParticipationPage',
)
const PlannedAgendaBoard = lazyComponent(
	() => import('./views/plannedAgenda/PlannedAgendaBoard.vue'),
	'PlannedAgendaBoard',
)
// User settings (user-settings-v1): in-app mount of the personal settings
// sections (notification / display / delegation / communication). The
// canonical mount is the Nextcloud personal settings panel (ISettings).

/**
 * Wrap a Vue component into the v2 registry shape required by CnAppRoot's
 * `registry` prop (`kind: "page"` is the discriminator CnPageRenderer keys
 * page dispatch off — `kind: "widget"`/`"modal"`/`"form-field"`/
 * `"cell-renderer"` entries with the same name are NOT used for page
 * dispatch).
 *
 * @param {object} component Vue component options.
 *
 * @return {object} A `{ kind: "page", component }` registry entry.
 */
function page(component) {
	return { kind: 'page', component }
}

/**
 * Wrap a Vue component into a v2 `kind: "modal"` registry entry: a manifest
 * action of `type: "open-modal"` opens it through CnAppRoot's `cnOpenModal`,
 * a row action with the row as `object` and its key as `objectId`.
 *
 * @param {object} component Vue component options.
 *
 * @return {object} A `{ kind: "modal", component, propsSchema }` registry entry.
 */
function modal(component) {
	return {
		kind: 'modal',
		component,
		propsSchema: {
			object: { type: 'object' },
			objectId: { type: 'string' },
		},
	}
}

/**
 * Wrap a Vue component into a v2 `kind: "widget"` registry entry.
 *
 * CnAppRoot validates every `widget` entry at mount: an unknown `kind`
 * throws, but a known kind with a missing metadata field only `console.warn`s
 * (see CnAppRoot `_validateRegistry` / `REGISTRY_KIND_REQUIRED_FIELDS.widget`).
 * The five required fields are therefore always supplied:
 *   - `defaultSize` / `minSize` / `maxSize` — `{ w, h }` grid spans the
 *     dashboard layout engine clamps the widget to.
 *   - `allowedSlots` — page-slot regions the widget may be placed in.
 *   - `propsSchema` — JSON-schema-ish description of the widget's
 *     manifest-tunable props (empty `{}` when the widget self-fetches and
 *     takes no manifest props).
 *
 * @param {object} component Vue component options.
 * @param {object} [meta] Size / slot / props metadata overrides.
 *
 * @return {object} A `{ kind: "widget", component, ...meta }` registry entry.
 */
function widget(component, meta = {}) {
	return {
		kind: 'widget',
		component,
		defaultSize: meta.defaultSize || { w: 3, h: 2 },
		minSize: meta.minSize || { w: 2, h: 2 },
		maxSize: meta.maxSize || { w: 12, h: 8 },
		allowedSlots: meta.allowedSlots || ['dashboard'],
		propsSchema: meta.propsSchema || {},
	}
}

export default {
	// --- Genuine exception: realtime UI, no abstract analogue. ---
	// Live meeting shell — WebSocket subscriptions, frame-by-frame UI,
	// per-vote-card animations. Documented as the canonical example for
	// a future `type: "realtime"` lib extension.
	LiveMeetingView: page(LiveMeetingView),

	// --- Meeting calendar (configurable-types-domain-model). ---
	// A month view alongside the manifest index table. CnIndexPage's
	// viewMode validator accepts table/cards/list/map only, so `calendar`
	// cannot be a shared view mode without editing
	// @conduction/nextcloud-vue — which a leaf app must not fork. The
	// toggle rides the index page's actionsComponent slot and routes
	// between the two pages, leaving the table surface untouched.
	MeetingCalendarView: page(MeetingCalendarView),
	AdhocMeetingPage: page(AdhocMeetingPage),
	MeetingViewToggle: page(MeetingViewToggle),

	// --- Integration-registry surfaces (ADR-019 / ADR-022). ---
	// Mounts CnDetailPage in `useRegistry` mode bound to its OR object so
	// every registered integration provider — including the Talk leaf —
	// surfaces as a tab. Replaces the retired in-app linking surfaces.
	//
	// ONLY the motion page is registered here, and that is not an omission.
	// A registry entry is consulted for a manifest page of `type: "custom"`.
	// The decision and agenda-item integration pages are `type: "detail"`
	// with a full declarative body (`config.widgets` + `config.layout`), and
	// the renderer builds THAT and never resolves `component` — measured in
	// the browser: both routes rendered their manifest widgets and neither
	// `.vue` root testid ever appeared. Registering a component there does
	// not make it render; it only makes a dead file look reachable. The two
	// `.vue` files were deleted for that reason.
	//
	// The inverse mistake is recorded here too, because it is one line away:
	// this motion page's component was once named by the manifest and never
	// registered, so resolution fell through and the page rendered NOTHING.
	// `type: "custom"` needs the registration; `type: "detail"` ignores it.
	MotionIntegrations: page(MotionIntegrations),

	// --- Detail-tab components (one per cross-schema relation). ---
	// Each lives in /components/tabs/. Full-CRUD (or read-only where
	// authoring lives elsewhere — votes are LiveMeeting-only by design).
	// Cross-schema lookups resolve inside each component rather than the
	// renderer, per the manifest-abstract-sidebar contract.
	ConsultationReactionsTab: page(ConsultationReactionsTab),
	GovernanceBodyMembersTab: page(GovernanceBodyMembersTab),
	// Member profile (bodies-member-profile-and-voting-record, bod-05 vot-18).
	PersonMembershipsTab: page(PersonMembershipsTab),
	PersonVotingRecordTab: page(PersonVotingRecordTab),
	ParticipantProfileLink: page(ParticipantProfileLink),
	// Archival dossier route, hand-over and certificate (records-management-archiving, pub-11).
	DossierDispositionPanel: page(DossierDispositionPanel),
	SyncConflictResolvePanel: page(SyncConflictResolvePanel),
	GovernanceBodyTemplateTab: page(GovernanceBodyTemplateTab),
	// Meeting-efficiency analytics tab (meeting-efficiency): per-body duration
	// trend, agenda completion, speaking distribution, cost trend and time
	// allocation accuracy, all computed client-side from OR objects.
	GovernanceBodyEfficiencyTab: page(GovernanceBodyEfficiencyTab),
	// Board self-evaluation results/respond tab (board-self-evaluation):
	// anonymous respond flow, per-dimension/overall score bars with
	// small-body suppression, and close/publish/report actions.
	GovernanceBodyEvaluationsTab: page(GovernanceBodyEvaluationsTab),
	MeetingAgendaTab: page(MeetingAgendaTab),
	MeetingParticipantsTab: page(MeetingParticipantsTab),
	// Recurring-series generation (meeting-agenda-gaps-v1): pattern form,
	// preview count, generate action, and the series instance list.
	MeetingSeriesTab: page(MeetingSeriesTab),
	// Per-meeting authoring/overview tabs (refactor-decidesk-ia-alignment):
	// Minutes + Decisions are create+browse (split with the top-level
	// register index pages); Votes is the read-only post-meeting aggregate.
	MeetingMinutesTab: page(MeetingMinutesTab),
	MeetingTranscriptionTab: page(MeetingTranscriptionTab),
	GovernanceBodyRetentionTab: page(GovernanceBodyRetentionTab),
	GovernanceBodyCompositionTab: page(GovernanceBodyCompositionTab),
	// Participating organisations of a shared body (bodies-shared-body-participations, bod-13).
	BodyParticipationsTab: page(BodyParticipationsTab),
	// Step-down schedule of a body (bodies-term-of-office-and-step-down, bod-07).
	// @custom-widget-ratchet exclude the step-down schedule unions two schemas (memberships and position holds) into one list sorted by end date, which one object-list cannot do
	StepDownScheduleWidget: page(StepDownScheduleWidget),
	// The 'geldig op' date choice above the delegations index (delegatie-mandaatregister, REQ-DMR-004).
	// @custom-widget-ratchet exclude no built-in index filter takes a user-chosen date into a four-key validity-window query (status, validFrom <= X, validTo >= X or empty); the widget only writes that query into the address
	InForceOnDateFilter: page(InForceOnDateFilter),
	DecisionGoalWidget: page(DecisionGoalWidget),
	// The goal page (goals-linked-to-decisions Task 4, board DcGoal).
	// @custom-widget-ratchet exclude the progress card counts objects of three schemas against their totals, which one stats tile cannot do
	GoalProgressWidget: page(GoalProgressWidget),
	// @custom-widget-ratchet exclude the contributions list joins four schemas (commitment, action item, planned agenda item, decision) into one list, which one object-list cannot do
	GoalContributionsWidget: page(GoalContributionsWidget),
	GoalParentWidget: page(GoalParentWidget),
	GoalStepBar: page(GoalStepBar),
	// Steps of a planning cycle in order (planning-cycle-generate-from-template, pla-12).
	PlanningCycleStepsTab: page(PlanningCycleStepsTab),
	MeetingDecisionsTab: page(MeetingDecisionsTab),
	MeetingVotesTab: page(MeetingVotesTab),
	// Meeting-scoped facet composition (meeting-facet-composition): mode-gated
	// kascommissie facet + the routed-incoming-documents two-hop join.
	MeetingAuditStatementTab: page(MeetingAuditStatementTab),
	MeetingRoutedDocumentsTab: page(MeetingRoutedDocumentsTab),
	AgendaItemTypeFieldsTab: page(AgendaItemTypeFieldsTab),
	AgendaMotionsTab: page(AgendaMotionsTab),
	MotionAmendmentsTab: page(MotionAmendmentsTab),
	MotionChangeRecommendationsTab: page(MotionChangeRecommendationsTab),
	MotionTextLinesTab: page(MotionTextLinesTab),
	// Chair-controlled amendment voting order (motion-amendment spec).
	MotionAmendmentOrderTab: page(MotionAmendmentOrderTab),
	MotionVotesTab: page(MotionVotesTab),
	MotionVotingRoundTab: page(MotionVotingRoundTab),
	AmendmentVotingRoundTab: page(AmendmentVotingRoundTab),
	MotionCitizenAdviceTab: page(MotionCitizenAdviceTab),
	AmendmentParentMotionTab: page(AmendmentParentMotionTab),
	// Visual diff against the parent motion text (motion-amendment spec).
	AmendmentDiffTab: page(AmendmentDiffTab),
	MinutesSignersTab: page(MinutesSignersTab),
	MinutesActionsTab: page(MinutesActionsTab),
	// signing-external-service-with-order (min-17): the same Signers widget on
	// motions and on a meeting's decision list.
	MotionSignersTab: page(MotionSignersTab),
	MotionConflictsTab: page(MotionConflictsTab),
	// motions-stages-and-themes (mot-08): stage buttons on the motion page.
	MotionForwardingTab: page(MotionForwardingTab),
	MotionStageTab: page(MotionStageTab),
	// followup-public-progress (fol-06): progress entries on a commitment.
	CommitmentProgressTab: page(CommitmentProgressTab),
	// termijnagenda: reschedule / realise / lapse on a long-term agenda item.
	PlannedAgendaActionsTab: page(PlannedAgendaActionsTab),
	// toezeggingen-ingekomen-stukken Task 7: publish, withdraw, settle a commitment.
	CommitmentPublicationTab: page(CommitmentPublicationTab),
	AgendaItemConflictsTab: page(AgendaItemConflictsTab),
	AgendaItemPhaseTab: page(AgendaItemPhaseTab),
	// Public speakers (inspreekrecht-plenair REQ-INS-007): approved slots and
	// pending requests on the agenda item, and the meeting-level ones.
	AgendaItemSpeakersTab: page(AgendaItemSpeakersTab),
	MeetingSpeakersTab: page(MeetingSpeakersTab),
	// Moderation of a pending speaking request from the overview row
	// (inspreekrecht-plenair REQ-INS-005), opened by `open-modal` row actions.
	// New meeting with its Recurrence panel (REQ-RMS-001), opened by the Meetings page's `createModal`.
	MeetingCreateDialog: modal(MeetingCreateDialog),
	SpeakingRequestApproveDialog: modal(SpeakingRequestApproveDialog),
	SpeakingRequestRejectDialog: modal(SpeakingRequestRejectDialog),
	// embargo-geheimhouding REQ-EMB-001, 003, 004: impose, ratify and lift a confidentiality restriction.
	ConfidentialityImposeDialog: modal(ConfidentialityImposeDialog),
	ConfidentialityDecisionDialog: modal(ConfidentialityDecisionDialog),
	SpeakingRequestReferDialog: modal(SpeakingRequestReferDialog),
	// The case system on the agenda item and meeting pages
	// (platform-case-system-document-exchange).
	AgendaItemCaseTab: page(AgendaItemCaseTab),
	MeetingCaseSystemTab: page(MeetingCaseSystemTab),
	MeetingRoomSystemTab: page(MeetingRoomSystemTab),
	MeetingBroadcastTab: page(MeetingBroadcastTab),
	// The Teams meeting of a digital or hybrid meeting (platform-microsoft-365-calendar-and-teams).
	MeetingTeamsTab: page(MeetingTeamsTab),
	MeetingSessionsTab: page(MeetingSessionsTab),
	MeetingPackTab: page(MeetingPackTab),
	DecisionListSignersTab: page(DecisionListSignersTab),
	MinutesItemNotesTab: page(MinutesItemNotesTab),
	MeetingTechnicalQuestionsTab: page(MeetingTechnicalQuestionsTab),
	MeetingStageTab: page(MeetingStageTab),
	MeetingVideoCallTab: page(MeetingVideoCallTab),
	// Minutes approval workflow + document generation (minutes-ui-v1):
	// lifecycle timeline with guarded submit/approve/reject actions and
	// participant correction suggestions; document generation into the
	// meeting Files folder plus the notarial proof package trigger.
	MinutesApprovalTab: page(MinutesApprovalTab),
	MinutesDocumentTab: page(MinutesDocumentTab),
	DecisionActionItemsTab: page(DecisionActionItemsTab),
	// action-item-deck-board: surface switch — Deck-board projection (real
	// Nextcloud Deck cards via the OR leaf) when Deck is installed, else the
	// table tab. The manifest decision action-items tab points here.
	ActionItemsSurface: page(ActionItemsSurface),

	// --- Form-dialog slot replacement (decision-types-as-configuration). ---
	// Mounted into CnIndexPage's `form-dialog` slot on the Decisions and
	// Motions pages (each page's `slots` map). Same CnFormDialog over the
	// same schema as the built-in dialog, except the decisionType picker is
	// fed from the `decision_types` registry via the shared decisionLink.js
	// helpers (#1104) — the stored schema deliberately carries no enum since
	// #1099, so the built-in picker rendered "No results". Registered with
	// page() because slot resolution (resolveRegistryName) ignores `kind`;
	// what matters is that the kind is one CnAppRoot's validator knows.
	DecisionFormDialog: page(DecisionFormDialog),
	// Index-page slot (below-header) on AncillaryPositions.
	AncillaryCompliancePanel: page(AncillaryCompliancePanel),
	// Index-page slot (below-header) on MyDeclarations.
	MyDeclarationsPanel: page(MyDeclarationsPanel),

	// --- Dashboard v2 widgets (decidesk-dashboard-v2-widgets). ---
	// Eleven CnDashboardPage slot components. CnPageRenderer / CnWidgetGrid
	// resolve these by name once decidesk-dashboard-v2-layout references them
	// from the Dashboard page's `widgets` array. Each self-fetches its data
	// via src/services/dashboardData.js + dashboardRefreshMixin, so propsSchema
	// is empty. KPI cards are small (3×2); list/chart widgets and the empty
	// state span wider.
	PendingVotesKpiWidget: widget(PendingVotesKpiWidget, {
		defaultSize: { w: 3, h: 2 },
		minSize: { w: 2, h: 2 },
		maxSize: { w: 4, h: 3 },
		allowedSlots: ['dashboard', 'kpi'],
	}),
	// The other three KPI cards of the spec'd four-card Row 1. Same geometry as
	// PendingVotesKpiWidget above — they are the same kind of card.
	ActiveDecisionsKpiWidget: widget(ActiveDecisionsKpiWidget, {
		defaultSize: { w: 3, h: 2 },
		minSize: { w: 2, h: 2 },
		maxSize: { w: 4, h: 3 },
		allowedSlots: ['dashboard', 'kpi'],
	}),
	UpcomingMeetingsKpiWidget: widget(UpcomingMeetingsKpiWidget, {
		defaultSize: { w: 3, h: 2 },
		minSize: { w: 2, h: 2 },
		maxSize: { w: 4, h: 3 },
		allowedSlots: ['dashboard', 'kpi'],
	}),
	OverdueActionsKpiWidget: widget(OverdueActionsKpiWidget, {
		defaultSize: { w: 3, h: 2 },
		minSize: { w: 2, h: 2 },
		maxSize: { w: 4, h: 3 },
		allowedSlots: ['dashboard', 'kpi'],
	}),
	OverduePlannedAgendaKpiWidget: widget(OverduePlannedAgendaKpiWidget, {
		defaultSize: { w: 3, h: 2 },
		minSize: { w: 2, h: 2 },
		maxSize: { w: 4, h: 3 },
		allowedSlots: ['dashboard', 'kpi'],
	}),
	OverdueReviewsKpiWidget: widget(OverdueReviewsKpiWidget, {
		defaultSize: { w: 3, h: 2 },
		minSize: { w: 2, h: 2 },
		maxSize: { w: 4, h: 3 },
		allowedSlots: ['dashboard', 'kpi'],
	}),
	// List / chart widgets — same geometry as the already-registered
	// PendingVotesListWidget they share a row with.
	UpcomingMeetingsListWidget: widget(UpcomingMeetingsListWidget, {
		defaultSize: { w: 6, h: 4 },
		minSize: { w: 4, h: 3 },
		maxSize: { w: 12, h: 8 },
		allowedSlots: ['dashboard'],
	}),
	RecentDecisionsWidget: widget(RecentDecisionsWidget, {
		defaultSize: { w: 12, h: 4 },
		minSize: { w: 4, h: 3 },
		maxSize: { w: 12, h: 8 },
		allowedSlots: ['dashboard'],
	}),
	GovernanceHealthWidget: widget(GovernanceHealthWidget, {
		defaultSize: { w: 6, h: 4 },
		minSize: { w: 4, h: 3 },
		maxSize: { w: 12, h: 8 },
		allowedSlots: ['dashboard'],
	}),
	PendingVotesListWidget: widget(PendingVotesListWidget, {
		defaultSize: { w: 6, h: 4 },
		minSize: { w: 4, h: 3 },
		maxSize: { w: 12, h: 8 },
		allowedSlots: ['dashboard'],
	}),
	// @custom-widget-ratchet exclude the incoming documents waiting list filters on the agenda item type's incomingDocument flag, a two-object condition no built-in widget's filter can express (age-13)
	IncomingDocumentsWidget: widget(IncomingDocumentsWidget, {
		_note: 'agenda-incoming-documents-list (age-13): incoming documents without a meeting, with Put on agenda. object-table cannot filter on a property of the referenced agenda item type.',
		defaultSize: { w: 12, h: 4 },
		minSize: { w: 6, h: 3 },
		maxSize: { w: 12, h: 8 },
		allowedSlots: ['dashboard'],
	}),
	RunningProcessesWidget: widget(RunningProcessesWidget, {
		defaultSize: { w: 6, h: 4 },
		minSize: { w: 4, h: 3 },
		maxSize: { w: 12, h: 8 },
		allowedSlots: ['dashboard'],
	}),
	MyActionItemsWidget: widget(MyActionItemsWidget, {
		defaultSize: { w: 6, h: 4 },
		minSize: { w: 4, h: 3 },
		maxSize: { w: 12, h: 8 },
		allowedSlots: ['dashboard'],
	}),
	DashboardEmptyState: widget(DashboardEmptyState, {
		defaultSize: { w: 12, h: 5 },
		minSize: { w: 6, h: 4 },
		maxSize: { w: 12, h: 8 },
		allowedSlots: ['dashboard', 'full'],
	}),
	CreateMeetingAction: widget(CreateMeetingAction, {
		defaultSize: { w: 1, h: 1 },
		minSize: { w: 1, h: 1 },
		maxSize: { w: 2, h: 1 },
		allowedSlots: ['dashboard'],
	}),
	StartProcessAction: widget(StartProcessAction, {
		defaultSize: { w: 1, h: 1 },
		minSize: { w: 1, h: 1 },
		maxSize: { w: 2, h: 1 },
		allowedSlots: ['dashboard'],
	}),
	DashboardQuickActions: widget(DashboardQuickActions, {
		defaultSize: { w: 12, h: 1 },
		minSize: { w: 3, h: 1 },
		maxSize: { w: 12, h: 1 },
		allowedSlots: ['dashboard'],
	}),

	// Decision state machine (decision-state-machine-v1): lifecycle
	// timeline + guarded transition buttons, and the read-only
	// decision → motion → voting-round → vote results aggregate.
	DecisionLifecycleTab: page(DecisionLifecycleTab),
	// The step bar of the simple decision page (simple-decision-page). Named
	// as a widget `type` in src/menu-layout.simple.json, which the detail
	// page resolves here.
	DecisionStepBar: page(DecisionStepBar),
	// The step bar of the simple meeting page (simple-meeting-page), named
	// the same way.
	MeetingStepBar: page(MeetingStepBar),
	// And the step bar of the simple amendment page (simple-amendment-page).
	AmendmentStepBar: page(AmendmentStepBar),
	// The decision's approval route, and sending it along one (routes-send-proposal-along-route).
	DecisionApprovalTab: page(DecisionApprovalTab),
	DecisionRouteTab: page(DecisionRouteTab),
	UrgencyBanner: page(UrgencyBanner),
	DecisionVotingTab: page(DecisionVotingTab),
	WrittenResolutionTab: page(WrittenResolutionTab),
	RelatedDecisionsTab: page(RelatedDecisionsTab),

	// Public-publication action tabs (publish-decisions-via-opencatalogi).
	DecisionPublicationTab: page(DecisionPublicationTab),
	AgendaPublicationTab: page(AgendaPublicationTab),

	// Document details on meeting and agenda item pages
	// (platform-document-metadata-fields).
	DocumentAccessibilityTab: page(DocumentAccessibilityTab),
	DocumentMetadataTab: page(DocumentMetadataTab),
	// governing-documents-register (REQ-GDR-005): a decision's citations and a document's citing decisions.
	GoverningDocumentCitationsTab: page(GoverningDocumentCitationsTab),
	GoverningDocumentCitedByTab: page(GoverningDocumentCitedByTab),
	// Office papers as PDF on meeting and agenda item pages
	// (agenda-office-files-to-pdf).
	AgendaPaperRenditionsTab: page(AgendaPaperRenditionsTab),
	// Theme pages (publication-theme-pages): the staff timeline and Publish on
	// the theme page, and Add to theme on agenda item and decision pages.
	ThemeTimelineTab: page(ThemeTimelineTab),
	ThemePublicationTab: page(ThemePublicationTab),
	AgendaItemReadersTab: page(AgendaItemReadersTab),
	// embargo-geheimhouding REQ-EMB-007: who opened the papers of a restriction.
	RestrictedPaperViewsTab: page(RestrictedPaperViewsTab),
	AgendaItemThemesTab: page(AgendaItemThemesTab),
	DecisionThemesTab: page(DecisionThemesTab),
	AgendaPaperSummariesTab: page(AgendaPaperSummariesTab),
	MinutesPublicationTab: page(MinutesPublicationTab),
	WorksCouncilResponseTab: page(WorksCouncilResponseTab),
	OnboardingChecklistTab: page(OnboardingChecklistTab),

	// Document annotations (document-annotations): the PDF papers of a meeting
	// or agenda item with Annotate, and the annotator itself, which loads
	// pdf.js in a chunk of its own only when it opens.
	DocumentAnnotationsTab: page(DocumentAnnotationsTab),
	AnnotationView: page(AnnotationView),

	// --- User settings (user-settings-v1). ---
	// Four personal-preference sections; per-user REST endpoints only.

	// --- Citizen participation (citizen-participation). ---
	// Bespoke action surfaces: the citizen+staff participation view (reaction
	// form, proposal form, advisory voting cards, staff lifecycle/publish) and
	// the staff reaction moderation queue.
	ParticipationPage: page(ParticipationPage),
	// termijnagenda: the per-body period board (REQ-LTA-005).
	PlannedAgendaBoard: page(PlannedAgendaBoard),
	ModerationQueuePage: page(ModerationQueuePage),
}
