<?php

/**
 * Decidiq route table.
 *
 * Adopts the OpenRegister AppHost canonical route table
 * ({@see \OCA\OpenRegister\AppHost\Routes::standard()}) for the mechanical
 * fleet-standard routes (dashboard page + SPA catch-all, settings API,
 * per-user preferences, the observability /api/health + /api/metrics
 * endpoints), and appends decidiq's domain routes via `$extra`.
 *
 * `$extra` routes are inserted before the SPA catch-all so they keep priority
 * over the `/{path}` fallback; an `$extra` route whose name matches a canonical
 * one overrides it (used here to add the publication-config sub-routes under
 * the canonical `settings#*` controller without re-declaring it).
 *
 * ⚠️ The AppHost builder is invoked through a `class_exists()` guard. This file
 * is `include`d by Nextcloud's router for EVERY decidiq request, so an
 * unguarded static call to a class in another app makes every route in the app
 * fatal with HTTP 500 when openregister is absent — not just the AppHost ones.
 * The `$fallback` branch below is a byte-equivalent local copy of
 * `Routes::standard()`'s output so decidiq still routes (and degrades
 * per-endpoint) without openregister. See decidiq#377.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/adopt-apphost/tasks.md#task-2.2
 * @spec openspec/changes/adopt-apphost/specs/apphost-adoption/spec.md
 */

declare(strict_types=1);

$extra = [
        // The OpenAPI document of decidiq's own API, public, served under /api/v1/ too.
    ['name' => 'openApi#show', 'url' => '/api/openapi.json', 'verb' => 'GET'],
        // Publication configuration (publish-decisions-via-opencatalogi).
        // @spec openspec/changes/publish-decisions-via-opencatalogi/specs/public-publication/spec.md
        // First-time setup wizard (ADR-042) - the standard CnSetupWizard contract.
        ['name' => 'setup#status',    'url' => '/api/setup/status',            'verb' => 'GET'],
        ['name' => 'setup#runAction', 'url' => '/api/setup/action/{actionId}', 'verb' => 'POST', 'requirements' => ['actionId' => '[a-z0-9\\-]+']],
        // A `choice` step POSTs its answer here before it advances; the
        // `run-action` step that follows reads it back, because runAction()
        // carries no body and so cannot carry the answer itself.
        ['name' => 'setup#saveConfig', 'url' => '/api/setup/config',           'verb' => 'POST'],
        ['name' => 'fullExport#start',    'url' => '/api/export/full',        'verb' => 'POST'],
        ['name' => 'fullExport#latest',   'url' => '/api/export/full',        'verb' => 'GET'],
        ['name' => 'fullExport#download', 'url' => '/api/export/full/{name}', 'verb' => 'GET'],
        // The case system through integriq (platform-case-system-document-exchange, plt-23, plt-24).
        ['name' => 'caseSystem#status',         'url' => '/api/case-system/status',                     'verb' => 'GET'],
        ['name' => 'caseSystem#linkCase',       'url' => '/api/agenda-items/{id}/case',                 'verb' => 'POST'],
        ['name' => 'caseSystem#listDocuments',  'url' => '/api/agenda-items/{id}/case-documents',       'verb' => 'GET'],
        ['name' => 'caseSystem#fetchDocuments', 'url' => '/api/agenda-items/{id}/case-documents',       'verb' => 'POST'],
        ['name' => 'caseSystem#send',           'url' => '/api/meetings/{id}/case-system/send',         'verb' => 'POST'],
        ['name' => 'caseSystem#resend',         'url' => '/api/case-exchange-records/{id}/resend',      'verb' => 'POST'],
        // The room's conference and voting system through integriq (live-room-conference-system-link, REQ-RCSL-001, REQ-RCSL-006).
        ['name' => 'roomSystem#meeting',        'url' => '/api/meetings/{id}/room-system',              'verb' => 'GET'],
        ['name' => 'roomSystem#apply',          'url' => '/api/room-system-messages/{id}/apply',        'verb' => 'POST'],
        // @spec openspec/changes/archive/2026-11-25-platform-baseline-on-nextcloud/specs/platform-baseline/spec.md#requirement-req-plb-006-the-rooms-cameras-and-microphones-follow-the-speaker
        ['name' => 'roomSystem#floor',          'url' => '/api/meetings/{id}/room-system/floor',        'verb' => 'POST'],
        ['name' => 'exportBundle#formats', 'url' => '/api/exports/decision-bundle/formats', 'verb' => 'GET'],
        ['name' => 'exportBundle#create',  'url' => '/api/exports/decision-bundle',         'verb' => 'POST'],
        // The long-term agenda as a formatted report (planning-long-term-agenda-tracks-and-report, REQ-LTAT-004).
        ['name' => 'plannedAgendaReport#create', 'url' => '/api/planned-agenda/report', 'verb' => 'POST'],
        ['name' => 'settings#getPublicationConfig', 'url' => '/api/settings/publication-config', 'verb' => 'GET'],
        ['name' => 'settings#setPublicationConfig', 'url' => '/api/settings/publication-config', 'verb' => 'PUT'],
        // The decision type vocabulary, edited from the admin settings page (decision-types-as-configuration 4.2).
        ['name' => 'decisionTypes#update', 'url' => '/api/settings/decision-types', 'verb' => 'PUT'],
        // Rights per record type (platform-role-rights-per-record-type, plt-03).
        ['name' => 'roleRights#index', 'url' => '/api/settings/role-rights', 'verb' => 'GET'],
        ['name' => 'roleRights#update', 'url' => '/api/settings/role-rights', 'verb' => 'PUT'],

        // Publication action endpoints — publish/withdraw/rectify ONLY (ADR-022; CRUD stays on OR object API).
        // @spec openspec/changes/publish-decisions-via-opencatalogi/specs/public-publication/spec.md
        ['name' => 'publication#publish',  'url' => '/api/publications',                     'verb' => 'POST'],
        ['name' => 'publication#withdraw', 'url' => '/api/publications/{recordId}/withdraw', 'verb' => 'POST'],
        ['name' => 'publication#rectify',  'url' => '/api/publications/{recordId}/rectify',  'verb' => 'POST'],
        // Theme pages (publication-theme-pages, REQ-THP-002): the staff timeline of a theme.
        // Theme CRUD and its links stay on the OpenRegister object API (ADR-022).
        // @spec openspec/changes/archive/2026-11-24-publication-theme-pages/specs/public-publication/spec.md#requirement-req-thp-002-a-theme-shows-a-timeline-of-what-belongs-to-it
        ['name' => 'theme#timeline', 'url' => '/api/themes/{id}/timeline', 'verb' => 'GET'],

        // On-demand accessibility scan of one paper (document-accessibility-check REQ-001); reports stay on the OR object API.
        // @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
        ['name' => 'accessibility#scan', 'url' => '/api/accessibility/scan', 'verb' => 'POST'],

        // Approval routes (approval-routes) — instantiate a sign-off route against
        // a subject, and record an action on it. Two DISTINCT route names: a
        // duplicate name is the route identifier colliding, which throws while
        // the table is built and takes every route in the app down with it.
        // @spec openspec/specs/approval-routes/spec.md
        ['name' => 'approvalRoute#instantiate', 'url' => '/api/approval-routes/instantiate', 'verb' => 'POST'],
        ['name' => 'approvalRoute#record',      'url' => '/api/approval-routes/actions',     'verb' => 'POST'],
        // The one question a sibling app gates closure on: has everything that
        // had to sign off signed off. A consumer that cannot reach this reads
        // the subject as NOT cleared; absence of an engine is not an approval.
        // @spec openspec/specs/approval-routes/spec.md
        ['name' => 'approvalRoute#clearance',   'url' => '/api/approval-routes/clearance',   'verb' => 'GET'],
        // The route steps of a subject, read from its approval runs (retire-the-stage-approval-engine 7.1).
        ['name' => 'approvalRoute#steps',       'url' => '/api/approval-routes/steps',       'verb' => 'GET'],

        // Process template management (admin-only — AuthorizedAdminSetting on every method).
        // @spec openspec/specs/process-configuration/spec.md
        ['name' => 'processTemplate#index',     'url' => '/api/process-templates',                  'verb' => 'GET'],
        ['name' => 'processTemplate#validate',  'url' => '/api/process-templates/validate',         'verb' => 'POST'],
        ['name' => 'processTemplate#create',    'url' => '/api/process-templates',                  'verb' => 'POST'],
        ['name' => 'processTemplate#show',      'url' => '/api/process-templates/{id}',             'verb' => 'GET'],
        ['name' => 'processTemplate#update',    'url' => '/api/process-templates/{id}',             'verb' => 'PUT'],
        ['name' => 'processTemplate#duplicate', 'url' => '/api/process-templates/{id}/duplicate',   'verb' => 'POST'],
        ['name' => 'processTemplate#destroy',   'url' => '/api/process-templates/{id}',             'verb' => 'DELETE'],

        // Action items — VTODO write path (the action-item schema is a read-only
        // projection; the object API rejects writes). @spec action-items-vtodo-deck-reconcile.
        ['name' => 'actionItem#create',  'url' => '/api/action-items',       'verb' => 'POST'],
        ['name' => 'actionItem#update',  'url' => '/api/action-items/{uid}', 'verb' => 'PUT',    'requirements' => ['uid' => '[^/]+']],
        ['name' => 'actionItem#destroy', 'url' => '/api/action-items/{uid}', 'verb' => 'DELETE', 'requirements' => ['uid' => '[^/]+']],

        // Member pathways — granting and revoking a member's groups (secretariat of the body).
        // @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md
        ['name' => 'memberPathway#assignGroups', 'url' => '/api/member-onboardings/{id}/assign-groups', 'verb' => 'POST'],
        ['name' => 'memberPathway#deliverInductionPack', 'url' => '/api/member-onboardings/{id}/induction-pack', 'verb' => 'POST'],
        ['name' => 'memberPathway#revokeGroups', 'url' => '/api/member-offboardings/{id}/revoke-groups', 'verb' => 'POST'],
        ['name' => 'memberPathway#turnoverSuggestions', 'url' => '/api/governance-bodies/{bodyId}/turnover/suggestions', 'verb' => 'POST'],
        ['name' => 'memberPathway#confirmTurnover', 'url' => '/api/governance-bodies/{bodyId}/turnover/confirm', 'verb' => 'POST'],
        // step-down-schedule-export (REQ-TOS-006): the rooster van aftreden as a dated PDF, nothing stored.
        ['name' => 'stepDownSchedule#export', 'url' => '/api/governance-bodies/{bodyId}/step-down-schedule/export', 'verb' => 'GET'],

        // Member import (admin-only — AuthorizedAdminSetting on every method).
        // @spec openspec/specs/admin-settings/spec.md
        ['name' => 'memberImport#groups',       'url' => '/api/member-import/groups',                   'verb' => 'GET'],
        ['name' => 'memberImport#groupMembers', 'url' => '/api/member-import/groups/{groupId}/members', 'verb' => 'GET'],
        ['name' => 'memberImport#match',        'url' => '/api/member-import/match',                    'verb' => 'POST'],

        // Analytics endpoint — personal action-item list only.
        // @spec openspec/changes/migrate-engagement-analytics-to-analytics-leaf/tasks.md#task-3.2
        ['name' => 'analytics#getMyItems',             'url' => '/api/analytics/action-items/my-items',         'verb' => 'GET'],

        // Live meeting endpoints — live decision recording during active meetings.
        // @spec openspec/changes/p2-minutes-and-decisions-core-t3/tasks.md#task-2
        ['name' => 'liveMeeting#recordLiveDecision', 'url' => '/api/meetings/{meetingId}/live-decisions', 'verb' => 'POST'],

        // Minutes endpoints — specific routes must precede the wildcard catch-all.
        // @spec openspec/changes/p2-minutes-and-decisions/tasks.md#task-1
        ['name' => 'minutes#generateDraft',   'url' => '/api/minutes/{minutesId}/generate-draft',  'verb' => 'POST'],
        ['name' => 'minutes#transition',      'url' => '/api/minutes/{minutesId}/transition',       'verb' => 'POST'],

        // ALV minutes endpoints.
        // @spec openspec/changes/p2-minutes-and-decisions-core-t3/tasks.md#task-3
        ['name' => 'minutes#generateALVDraft',    'url' => '/api/minutes/{minutesId}/generate-alv', 'verb' => 'POST'],
        ['name' => 'minutes#distributeALVMinutes', 'url' => '/api/minutes/{minutesId}/distribute',  'verb' => 'POST'],

        // Action item extraction endpoints.
        // @spec openspec/changes/p2-minutes-and-decisions-core-t3/tasks.md#task-4
        ['name' => 'minutes#extractActionItems',         'url' => '/api/minutes/{minutesId}/extract-action-items',              'verb' => 'POST'],
        ['name' => 'minutes#saveExtractedActionItems',   'url' => '/api/minutes/{minutesId}/save-extracted-action-items',       'verb' => 'POST'],

        // Minutes approval endpoints.
        // @spec openspec/changes/p2-minutes-and-decisions-core-t3/tasks.md#task-6
        ['name' => 'minutes#submitForApproval',          'url' => '/api/minutes/{minutesId}/submit-for-approval',               'verb' => 'POST'],

        // Minutes approval workflow + document generation (minutes-ui-v1).
        // @spec openspec/specs/resolution-minutes/spec.md
        ['name' => 'minutesCorrection#addCorrection',     'url' => '/api/minutes/{minutesId}/corrections',                'verb' => 'POST'],
        ['name' => 'minutesCorrection#resolveCorrection', 'url' => '/api/minutes/{minutesId}/corrections/{correctionId}', 'verb' => 'PUT'],
        ['name' => 'minutes#reject',            'url' => '/api/minutes/{minutesId}/reject',                       'verb' => 'POST'],
        ['name' => 'minutes#generateDocument',  'url' => '/api/minutes/{minutesId}/generate-document',            'verb' => 'POST'],
        // works-council-consultation (REQ-WCC-005): the formal advice or consent document of a WOR traject (works council chair, secretary or admin).
        ['name' => 'worksCouncilConsultation#generateResponseDocument', 'url' => '/api/works-council-consultations/{id}/response-document', 'verb' => 'POST'],

        // Notarial proof package (minutes-ui-v1) — chair/secretary gated.
        // @spec openspec/specs/resolution-minutes/spec.md
        ['name' => 'meeting#proofPackage', 'url' => '/api/meetings/{id}/proof-package', 'verb' => 'POST'],

        // Meeting transcription action endpoints (meeting-transcription-ai-minutes).
        // @spec openspec/changes/meeting-transcription-ai-minutes/specs/meeting-transcription/spec.md
        ['name' => 'transcription#sources',         'url' => '/api/meetings/{meetingId}/transcription/sources', 'verb' => 'GET'],
        ['name' => 'transcription#attach',          'url' => '/api/meetings/{meetingId}/transcription/attach',  'verb' => 'POST'],
        ['name' => 'transcription#transcribe',      'url' => '/api/transcripts/{transcriptId}/transcribe',      'verb' => 'POST'],
        ['name' => 'transcription#realign',         'url' => '/api/transcripts/{transcriptId}/re-align',        'verb' => 'POST'],
        // Play the recording, seekable (live-recording-jump-to-item, liv-08).
        ['name' => 'recording#play',                'url' => '/api/transcripts/{transcriptId}/recording',       'verb' => 'GET'],
        ['name' => 'transcription#generateDraft',   'url' => '/api/transcripts/{transcriptId}/generate-draft',  'verb' => 'POST'],
        ['name' => 'transcription#retentionConfig', 'url' => '/api/governance-bodies/{bodyId}/retention-config', 'verb' => 'PUT'],

        // Decision endpoints — server-side publish enforces governance access control.
        // @spec openspec/changes/p2-minutes-and-decisions/tasks.md#task-6.2
        ['name' => 'decision#publish', 'url' => '/api/decisions/{decisionId}/publish', 'verb' => 'POST'],
        ['name' => 'decision#withdraw', 'url' => '/api/decisions/{decisionId}/withdraw', 'verb' => 'POST'],

        // Decision lifecycle state machine (guarded transition map).
        // @spec openspec/specs/decision-management/spec.md
        ['name' => 'decision#transition',  'url' => '/api/decisions/{decisionId}/transition',  'verb' => 'POST'],
        ['name' => 'decision#transitions', 'url' => '/api/decisions/{decisionId}/transitions', 'verb' => 'GET'],
        // Urgent decision procedure: declare urgency, open the expedited written round.
        // @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md
        ['name' => 'urgentProcedure#declareUrgency',       'url' => '/api/decisions/{decisionId}/urgency',          'verb' => 'POST'],
        ['name' => 'urgentProcedure#expeditedRound', 'url' => '/api/decisions/{decisionId}/expedited-round', 'verb' => 'POST'],
        // Urgent-decisions-register REQ-021: record the report to the ratifying body, once.
        // @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md#requirement-req-021-the-report-to-the-ratifying-body-is-recorded-once
        ['name' => 'urgentProcedure#reported',       'url' => '/api/decisions/{decisionId}/urgency/reported', 'verb' => 'POST'],

        // Whether a decision's drafter may take it (delegatie- en mandaatregister), for the decisions leaf.
        // @spec openspec/specs/decidesk-contract-decision-hub/spec.md
        ['name' => 'decisionAuthority#show', 'url' => '/api/decisions/{decisionId}/authority', 'verb' => 'GET'],

        // Meeting lifecycle transitions (CRUD is handled by OpenRegister's object API directly).
        ['name' => 'meeting#lifecycle', 'url' => '/api/meetings/{id}/lifecycle', 'verb' => 'POST'],
        ['name' => 'meeting#transitions', 'url' => '/api/meetings/{id}/transitions', 'verb' => 'GET'],

        // Recurring series generation + document package assembly
        // (meeting-agenda-gaps-v1). @spec openspec/specs/meeting-management/spec.md
        ['name' => 'meeting#createSeries',    'url' => '/api/meetings/{id}/series',  'verb' => 'POST'],
        // Change the pattern, cancel the whole series, list meetings by series (meeting-series REQ-MSR-003..005).
        // @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md
        ['name' => 'meetingSeries#update',  'url' => '/api/meetings/{id}/series', 'verb' => 'PUT'],
        ['name' => 'meetingSeries#destroy', 'url' => '/api/meetings/{id}/series', 'verb' => 'DELETE'],
        ['name' => 'meetingSeries#index',   'url' => '/api/meeting-series',       'verb' => 'GET'],
        ['name' => 'meeting#assemblePackage', 'url' => '/api/meetings/{id}/package', 'verb' => 'POST'],
        // Meeting pack (board book): compile is chair/secretary gated, status is for the meeting's participants.
        ['name' => 'boardBook#compile', 'url' => '/api/meetings/{id}/board-book', 'verb' => 'POST'],
        ['name' => 'boardBook#status', 'url' => '/api/meetings/{id}/board-book/status', 'verb' => 'GET'],
        ['name' => 'meeting#myRoles',         'url' => '/api/meetings/{meetingId}/my-roles', 'verb' => 'GET'],
        ['name' => 'guestInvitation#invite',  'url' => '/api/meetings/{id}/guests',  'verb' => 'POST'],
        // bodies-substitute-mandate-swap (REQ-MSW-001 to REQ-MSW-004): the seats and the mandate swap.
        // governing-documents-register (REQ-GDR-004): the version of a governing document in force on a date.
        ['name' => 'governingDocument#inForce', 'url' => '/api/governing-documents/{id}/in-force', 'verb' => 'GET'],
        // governing-documents-register (REQ-GDR-005): the decisions citing a governing document.
        ['name' => 'governingDocument#citedBy', 'url' => '/api/governing-documents/{id}/cited-by', 'verb' => 'GET'],
        // governing-documents-register (REQ-GDR-007): the public view of a document marked public.
        ['name' => 'governingDocument#publicView', 'url' => '/api/public/governing-documents/{id}', 'verb' => 'GET'],
        ['name' => 'mandateSubstitution#seats',           'url' => '/api/meetings/{meetingId}/seats', 'verb' => 'GET'],
        ['name' => 'mandateSubstitution#substitute',      'url' => '/api/meetings/{meetingId}/substitutions', 'verb' => 'POST'],
        ['name' => 'mandateSubstitution#endSubstitution', 'url' => '/api/meetings/{meetingId}/substitutions/{id}/end', 'verb' => 'POST'],
        // agenda-office-files-to-pdf (age-17): queue a new conversion of a paper whose conversion failed.
        ['name' => 'paperConversion#convert', 'url' => '/api/papers/{schema}/{objectId}/{fileId}/convert', 'verb' => 'POST'],
        // agenda-paper-watermark REQ-WMK-002: open a paper, stamped with the reader's name when the meeting asks for it.
        ['name' => 'paper#view', 'url' => '/api/papers/{schema}/{objectId}/{fileId}/view', 'verb' => 'GET'],
        // agenda-ai-paper-summaries (REQ-APS-002/003): ask for an AI summary or comparison of a paper; is a provider installed.
        // Named portal readers of a confidential item (portal-voting-record-and-confidential-papers REQ-PSH-002).
        // embargo-geheimhouding REQ-EMB-001: impose a confidentiality restriction (the imposing body's chair, vice-chair or secretary, the secretariat or an admin).
        ['name' => 'confidentialityRestriction#impose', 'url' => '/api/confidentiality/restrictions/impose', 'verb' => 'POST'],
        // embargo-geheimhouding REQ-EMB-004: lift a restriction on the body's lifting decision (same authority as imposing).
        // embargo-geheimhouding REQ-EMB-003: record the ratifying decision (imposing or ratifying body's authority).
        ['name' => 'confidentialityRestriction#ratify', 'url' => '/api/confidentiality/restrictions/{id}/ratify', 'verb' => 'POST'],
        ['name' => 'confidentialityRestriction#lift', 'url' => '/api/confidentiality/restrictions/{id}/lift', 'verb' => 'POST'],
        // embargo-geheimhouding REQ-EMB-007: who opened the restriction's papers (the imposing body's staff).
        ['name' => 'confidentialityRestriction#views', 'url' => '/api/confidentiality/restrictions/{id}/views', 'verb' => 'GET'],
        ['name' => 'confidentialReader#create',  'url' => '/api/agenda-items/{id}/readers',            'verb' => 'POST'],
        ['name' => 'confidentialReader#destroy', 'url' => '/api/agenda-items/{id}/readers/{personId}', 'verb' => 'DELETE'],
        ['name' => 'paperSummary#create',       'url' => '/api/agenda-items/{id}/paper-summaries', 'verb' => 'POST'],
        ['name' => 'paperSummary#availability', 'url' => '/api/paper-summaries/availability',      'verb' => 'GET'],
        // platform-microsoft-365-calendar-and-teams (REQ-M365-004): the Teams meeting of a digital or hybrid meeting.
        ['name' => 'teams_meeting#status', 'url' => '/api/meetings/{meetingId}/teams-meeting', 'verb' => 'GET'],
        ['name' => 'teams_meeting#create', 'url' => '/api/meetings/{meetingId}/teams-meeting', 'verb' => 'POST'],
        // live-public-livestream (REQ-LSTR-002 to REQ-LSTR-004): test, go live, pause, resume and stop a meeting's broadcast.
        ['name' => 'broadcast#status',     'url' => '/api/meetings/{meetingId}/broadcast',       'verb' => 'GET'],
        ['name' => 'broadcast#test',       'url' => '/api/meetings/{meetingId}/broadcast/test',  'verb' => 'POST'],
        ['name' => 'broadcast#testResult', 'url' => '/api/meeting-broadcasts/{id}/test-result',  'verb' => 'POST'],
        ['name' => 'broadcast#start',      'url' => '/api/meeting-broadcasts/{id}/start',        'verb' => 'POST'],
        ['name' => 'broadcast#pause',      'url' => '/api/meeting-broadcasts/{id}/pause',        'verb' => 'POST'],
        ['name' => 'broadcast#resume',     'url' => '/api/meeting-broadcasts/{id}/resume',       'verb' => 'POST'],
        ['name' => 'broadcast#stop',       'url' => '/api/meeting-broadcasts/{id}/stop',         'verb' => 'POST'],
        ['name' => 'broadcast#captions',        'url' => '/api/meeting-broadcasts/{id}/captions',                    'verb' => 'POST'],
        ['name' => 'broadcast#releaseCaptions', 'url' => '/api/meeting-broadcasts/{id}/captions/{language}/release', 'verb' => 'POST'],

        // inspreekrecht-plenair (REQ-INS-004/005): register to speak, and the secretariat's moderation.
        ['name' => 'speakingRequest#create',  'url' => '/api/speaking-requests',               'verb' => 'POST'],
        ['name' => 'speakingRequest#approve', 'url' => '/api/speaking-requests/{id}/approve',  'verb' => 'POST'],
        ['name' => 'speakingRequest#reject',  'url' => '/api/speaking-requests/{id}/reject',   'verb' => 'POST'],
        ['name' => 'speakingRequest#refer',   'url' => '/api/speaking-requests/{id}/refer',    'verb' => 'POST'],
        ['name' => 'speakingRequest#outcome', 'url' => '/api/speaking-requests/{id}/outcome',  'verb' => 'POST'],
        ['name' => 'speakingRequest#agenda',  'url' => '/api/meetings/{meetingId}/speaking-slots',        'verb' => 'GET'],
        ['name' => 'speakingRequest#publicAgenda', 'url' => '/api/meetings/{meetingId}/speaking-slots/public', 'verb' => 'GET'],
        ['name' => 'speakingRequest#queue',   'url' => '/api/meetings/{meetingId}/speaking-queue',        'verb' => 'GET'],

        // Agenda lifecycle routes (task-1.3) — specific routes BEFORE wildcard catch-all.
        ['name' => 'agenda#publish',             'url' => '/api/agendas/{meetingId}/publish',      'verb' => 'POST'],
        ['name' => 'agenda#revise',              'url' => '/api/agendas/{meetingId}/revise',       'verb' => 'PUT'],
        ['name' => 'agendaExport#csv',            'url' => '/api/agendas/{meetingId}/export',       'verb' => 'GET'],
        ['name' => 'agenda#advanceBobPhase',     'url' => '/api/agenda-items/{id}/bob-phase',      'verb' => 'PUT'],
        ['name' => 'agenda#processHamerstukken', 'url' => '/api/agendas/{meetingId}/hamerstukken', 'verb' => 'POST'],
        ['name' => 'agenda#reorder',             'url' => '/api/agendas/{meetingId}/reorder',      'verb' => 'PUT'],
        // A member adds an item, or withdraws their own, until the meeting opens (members-add-agenda-items, REQ-BLD-008).
        ['name' => 'agendaItemSubmission#create',  'url' => '/api/agendas/{meetingId}/items',          'verb' => 'POST'],
        ['name' => 'agendaItemSubmission#destroy', 'url' => '/api/agendas/{meetingId}/items/{itemId}', 'verb' => 'DELETE'],
        // Mark an agenda item as a formality (agenda-formalities-hamerstukken, age-07).
        ['name' => 'agenda#formality',           'url' => '/api/agendas/{meetingId}/items/{itemId}/formality', 'verb' => 'PUT'],
        // The chair or secretary adds, edits or removes any item of the meeting (live-agenda-chair-rights, REQ-LIV-005).
        // Adding and removing share the member routes above, which hand a meeting in session to liveAgendaItem#create and #destroy.
        ['name' => 'liveAgendaItem#update',  'url' => '/api/agendas/{meetingId}/items/{itemId}', 'verb' => 'PATCH'],
        ['name' => 'liveAgendaItem#proposal', 'url' => '/api/agendas/{meetingId}/items/{itemId}/proposal', 'verb' => 'PUT'],
        // The chair's current agenda item on the live meeting (live-meeting-shared-current-item, liv-01).
        ['name' => 'agenda#currentItem',         'url' => '/api/agendas/{meetingId}/current-item', 'verb' => 'PUT'],
        // The clerk adds a progress entry to a commitment (followup-public-progress, fol-06).
        ['name' => 'commitment#addProgress',     'url' => '/api/commitments/{id}/progress', 'verb' => 'POST'],

        // Motion lifecycle and co-signature routes (specific before wildcard).
        ['name' => 'motion#transition',     'url' => '/api/motions/{id}/transition',      'verb' => 'POST'],
        // Motion stage buttons (mot-08) — @spec openspec/specs/motion-status-management/spec.md#requirement-req-mst-001-move-a-motion-through-its-stages-on-its-page
        ['name' => 'motion#transitions',    'url' => '/api/motions/{id}/transitions',     'verb' => 'GET'],
        ['name' => 'motion#coSignRequest',  'url' => '/api/motions/{id}/co-sign-request', 'verb' => 'POST'],
        ['name' => 'motion#coSignConfirm',  'url' => '/api/motions/{id}/co-sign-confirm', 'verb' => 'POST'],
        ['name' => 'motion#budgetImpact',   'url' => '/api/motions/{id}/budget-impact',   'verb' => 'POST'],

        // Amendment lifecycle routes (specific before wildcard).
        ['name' => 'motion#amendmentTransition', 'url' => '/api/amendments/{id}/transition', 'verb' => 'POST'],

        // Chair-set amendment voting order — @spec openspec/specs/motion-amendment/spec.md.
        ['name' => 'motion#amendmentOrder', 'url' => '/api/motions/{id}/amendment-order', 'verb' => 'POST'],

        // Voting round routes (specific before wildcard).
        ['name' => 'voting#open',        'url' => '/api/voting-rounds',             'verb' => 'POST'],
        ['name' => 'voting#cast',        'url' => '/api/voting-rounds/{id}/cast',   'verb' => 'POST'],
        ['name' => 'voting#close',       'url' => '/api/voting-rounds/{id}/close',  'verb' => 'POST'],
        ['name' => 'paperVote#record',   'url' => '/api/voting-rounds/{id}/recorded-votes', 'verb' => 'POST'],
        // motion-change-recommendations (REQ-MCR-003/004): the chair or secretary decides a recommended text change without a vote.
        ['name' => 'changeRecommendation#accept', 'url' => '/api/change-recommendations/{id}/accept', 'verb' => 'POST'],
        ['name' => 'changeRecommendation#reject', 'url' => '/api/change-recommendations/{id}/reject', 'verb' => 'POST'],
        ['name' => 'voting#publish',     'url' => '/api/voting-rounds/{id}/publish','verb' => 'POST'],
        ['name' => 'voting#tally',       'url' => '/api/voting-rounds/{id}/tally',  'verb' => 'POST'],
        ['name' => 'votingRecount#requestRecount', 'url' => '/api/voting-rounds/{id}/recount', 'verb' => 'POST'],
        ['name' => 'votingRecount#resolveRecount', 'url' => '/api/voting-rounds/{id}/recount-resolve', 'verb' => 'POST'],
        // Running count of an open round for the voting panel (vot-14, #1375).
        ['name' => 'votingRoundLive#liveTally', 'url' => '/api/voting-rounds/{id}/live-tally', 'verb' => 'GET'],
        // Invited / voted counts and the chair's reminder to non-voters (real-time-ballot-distribution, REQ-RBD-002/003).
        ['name' => 'votingRoundParticipation#distribution', 'url' => '/api/voting-rounds/{id}/distribution', 'verb' => 'GET'],
        ['name' => 'votingRoundParticipation#remind', 'url' => '/api/voting-rounds/{id}/remind', 'verb' => 'POST'],
        // The opener's per-member answer links of a written round (written-round-answer-links, REQ-WRS-008).
        ['name' => 'writtenRoundLinks#index', 'url' => '/api/voting-rounds/{id}/answer-links', 'verb' => 'GET'],
        // The signed-in member's own answer on a decision's open written round (members-open-written-rounds, REQ-WRS-007-S5).
        ['name' => 'writtenRoundOwnAnswer#show', 'url' => '/api/decisions/{id}/written-round/own-answer', 'verb' => 'GET'],
        // Portal answerWrittenRound: portaliq forwards it with a signed X-Portal-Subject assertion (REQ-DKPORT-007).
        ['name' => 'writtenRoundPortal#answer', 'url' => '/api/portal/written-rounds/answer', 'verb' => 'POST'],
        // Portal readWrittenRound: the decision a member's link is for, read before answering (REQ-DKPORT-007).
        ['name' => 'writtenRoundPortal#read', 'url' => '/api/portal/written-rounds/read', 'verb' => 'POST'],
        // voting-named-paper-vote-entry: the chair or secretary records a roll call by name.
        // Its own path: recorded-votes is the paper-vote entry of any public round (paperVote#record).
        ['name' => 'namedVotes#record', 'url' => '/api/voting-rounds/{id}/named-votes',    'verb' => 'POST'],
        // Result per member and per faction (voting-results-by-faction-and-member, vot-03).
        ['name' => 'voteBreakdown#show', 'url' => '/api/voting-rounds/{id}/breakdown', 'verb' => 'GET'],
        // A person's votes in closed, open rounds (bodies-member-profile-and-voting-record, vot-18).
        ['name' => 'votingRecord#forPerson', 'url' => '/api/people/{personId}/voting-record', 'verb' => 'GET'],
        // Board composition: a body's competences, members' competences and their confirmation (bod-11).
        ['name' => 'memberCompetence#createCompetence', 'url' => '/api/competences',                      'verb' => 'POST'],
        ['name' => 'memberCompetence#updateCompetence', 'url' => '/api/competences/{id}',                 'verb' => 'PUT'],
        ['name' => 'memberCompetence#record',           'url' => '/api/member-competences',               'verb' => 'POST'],
        ['name' => 'memberCompetence#update',           'url' => '/api/member-competences/{id}',          'verb' => 'PUT'],
        ['name' => 'memberCompetence#confirm',          'url' => '/api/member-competences/{id}/confirm',  'verb' => 'POST'],
        // A meeting's archival dossier: form, gather again, close (records-management-archiving, pub-11).
        ['name' => 'archivalDossier#form',     'url' => '/api/meetings/{meetingId}/archival-dossier', 'verb' => 'POST'],
        ['name' => 'archivalDossier#assemble', 'url' => '/api/dossiers/{id}/assemble', 'verb' => 'POST'],
        ['name' => 'archivalDossier#close',    'url' => '/api/dossiers/{id}/close',    'verb' => 'POST'],
        // Where a closed dossier goes, handing it to OpenRegister's list, and what OpenRegister did (pub-11).
        ['name' => 'dossierDisposition#show',    'url' => '/api/dossiers/{id}/disposition', 'verb' => 'GET'],
        ['name' => 'dossierDisposition#propose', 'url' => '/api/dossiers/{id}/disposition', 'verb' => 'POST'],
        ['name' => 'dossierDisposition#outcome', 'url' => '/api/dossiers/{id}/outcome',     'verb' => 'POST'],
        ['name' => 'dossierDisposition#certificate', 'url' => '/api/dossiers/{id}/certificate', 'verb' => 'POST'],
        // A dossier's own Selectielijst category, when it differs from the schema's (DECISIONS row 48).
        ['name' => 'dossierDisposition#category',    'url' => '/api/dossiers/{id}/category',    'verb' => 'PUT'],
        ['name' => 'votingRoundProxies#show', 'url' => '/api/voting-rounds/{id}/proxy',  'verb' => 'GET'],
        ['name' => 'voting#proxy',       'url' => '/api/voting-rounds/{id}/proxy',  'verb' => 'POST'],
        ['name' => 'voting#revokeProxy', 'url' => '/api/voting-rounds/{id}/proxy',  'verb' => 'DELETE'],
        ['name' => 'voting#permissions',       'url' => '/api/meetings/{meetingId}/voting-permissions', 'verb' => 'GET'],
        ['name' => 'voting#globalPermissions', 'url' => '/api/voting-permissions', 'verb' => 'GET'],

        // Voting behaviour (stats) routes — @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
        ['name' => 'votingBehaviour#getStats', 'url' => '/api/voting-behaviour/{participantId}', 'verb' => 'GET'],

        // Projection public-state routes — @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-2
        ['name' => 'projection#page', 'url' => '/projection/{id}', 'verb' => 'GET'],
        ['name' => 'projectionPublish#publish', 'url' => '/api/voting-rounds/{id}/projection', 'verb' => 'POST'],
        ['name' => 'projection#publicState', 'url' => '/api/voting-rounds/{id}/public-state', 'verb' => 'GET'],

        // Motion forwarding routes — @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-3
        ['name' => 'motion_forwarding#forward', 'url' => '/api/motions/{id}/forward', 'verb' => 'POST'],
        ['name' => 'motion_forwarding#forwarding', 'url' => '/api/motions/{id}/forwarding', 'verb' => 'GET'],
        // Residents' advisory vote on a motion (#1418) — @spec openspec/changes/participation-citizen-advisory-vote-on-motions/specs/citizen-participation/spec.md
        ['name' => 'citizenAdvice#open',  'url' => '/api/motions/{id}/citizen-advice/open',  'verb' => 'POST'],
        ['name' => 'citizenAdvice#close', 'url' => '/api/motions/{id}/citizen-advice/close', 'verb' => 'POST'],

        // Governance services (retained from the retired board portal,
        // retargeted onto the unified entities per ADR-006).
        // Conflict-of-interest declarations.
        ['name' => 'conflictOfInterest#declare',     'url' => '/api/conflicts',                  'verb' => 'POST'],
        ['name' => 'conflictOfInterest#forMember',   'url' => '/api/members/{id}/conflicts',     'verb' => 'GET'],
        ['name' => 'conflictOfInterest#recordAction', 'url' => '/api/conflicts/{id}/action',     'verb' => 'PUT'],

        // Audit log (secretary/admin only — enforced inside controller).
        ['name' => 'auditLog#index',  'url' => '/api/audit-log',                'verb' => 'GET'],
        ['name' => 'auditLog#verify', 'url' => '/api/audit-log/{id}/verify',    'verb' => 'GET'],
        ['name' => 'auditLog#export', 'url' => '/api/audit-log/export',         'verb' => 'GET'],

        // eIDAS QES integration on minutes (task-3.3).
        ['name' => 'eIDASSignature#initiate',   'url' => '/api/minutes/{minutesId}/eidas/initiate',  'verb' => 'POST'],
        ['name' => 'eIDASSignature#verify',     'url' => '/api/minutes/{minutesId}/eidas/verify',    'verb' => 'POST'],
        ['name' => 'eIDASSignature#finalize',   'url' => '/api/minutes/{minutesId}/eidas/finalize',  'verb' => 'POST'],
        ['name' => 'eIDASSignature#certStatus', 'url' => '/api/eidas/validate-cert',                 'verb' => 'POST'],

        // Send minutes, a meeting's decision list or a motion for signature in order,
        // and collect the signed copy (signing-external-service-with-order, min-17).
        // bodies-onboarding-checklist-walkthrough: mark one checklist step completed or skipped (secretariat or admin).
        ['name' => 'onboarding#updateStep', 'url' => '/api/onboarding/{kind}/{id}/steps/{index}', 'verb' => 'PUT', 'requirements' => ['kind' => 'onboarding|offboarding', 'index' => '\\d+']],
        ['name' => 'signing#send',    'url' => '/api/signing/{subjectType}/{subjectId}/send',    'verb' => 'POST'],
        ['name' => 'signing#collect', 'url' => '/api/signing/{subjectType}/{subjectId}/collect', 'verb' => 'POST'],

        // Proxy voting (task-5.1).
        ['name' => 'proxyVote#index',    'url' => '/api/proxies',               'verb' => 'GET'],
        ['name' => 'proxyVote#suspend',  'url' => '/api/proxies/{id}/suspend',  'verb' => 'PUT'],
        ['name' => 'proxyVote#revoke',   'url' => '/api/proxies/{id}',          'verb' => 'DELETE'],

        // Board self-evaluation (board-self-evaluation).
        // @spec openspec/changes/board-self-evaluation/specs/board-self-evaluation/spec.md
        ['name' => 'boardEvaluation#respond', 'url' => '/api/board-evaluations/{id}/respond', 'verb' => 'POST'],
        ['name' => 'boardEvaluation#close',   'url' => '/api/board-evaluations/{id}/close',   'verb' => 'POST'],
        ['name' => 'boardEvaluation#publish', 'url' => '/api/board-evaluations/{id}/publish', 'verb' => 'POST'],
        ['name' => 'boardEvaluation#report',  'url' => '/api/board-evaluations/{id}/report',  'verb' => 'POST'],

        // Governance reporting (task-5.4).
        ['name' => 'governanceReport#generate', 'url' => '/api/governance-reports',                       'verb' => 'POST'],
        ['name' => 'governanceReport#index',    'url' => '/api/governance-reports',                       'verb' => 'GET'],
        ['name' => 'governanceReport#show',     'url' => '/api/governance-reports/{id}',                  'verb' => 'GET'],
        ['name' => 'governanceReport#export',   'url' => '/api/governance-reports/{id}/export/{format}',  'verb' => 'GET'],

        // Regulator export (task-6.1).
        ['name' => 'regulatorExport#generate', 'url' => '/api/regulator-exports',         'verb' => 'POST'],
        ['name' => 'regulatorExport#index',    'url' => '/api/regulator-exports',         'verb' => 'GET'],
        ['name' => 'regulatorExport#download', 'url' => '/api/regulator-exports/{id}',    'verb' => 'GET'],

        // Multilingual reconciliation (task-6.3).
        ['name' => 'multilingualReconciliation#queue',    'url' => '/api/multilingual/queue',          'verb' => 'POST'],
        ['name' => 'multilingualReconciliation#status',   'url' => '/api/multilingual/queue',          'verb' => 'GET'],
        ['name' => 'multilingualReconciliation#process',  'url' => '/api/multilingual/queue/process',  'verb' => 'POST'],

        // Public REST API — versioned v1 (REQ-API-001..004).
        // @spec openspec/changes/p4-integration/tasks.md#task-1
        // Legacy health endpoint — public, no auth. Re-pointed at the AppHost
        // engine via the decidiq HealthController subclass; kept on the
        // historical /api/v1/health URL for reverse-proxy probes (deprecation
        // window — see openspec/changes/adopt-apphost/tasks.md#task-2.3). The
        // canonical /api/health (health#index) comes from Routes::standard().
        // @spec openspec/changes/adopt-apphost/tasks.md#task-2.3
        // Canonical /api/health re-declared here (identical to the entry
        // Routes::standard() would inject) so the decidiq HealthController
        // subclass route target is statically visible (gate-14); the $extra
        // override is behaviour-neutral. @spec openspec/changes/adopt-apphost/tasks.md#task-2.2
        ['name' => 'health#index',           'url' => '/api/health',     'verb' => 'GET'],
        ['name' => 'health#status',          'url' => '/api/v1/health',  'verb' => 'GET'],
        ['name' => 'health#statusOptions',   'url' => '/api/v1/health',  'verb' => 'OPTIONS'],
        // Decision-type registry (REQ-DCDH-002) — a LITERAL /api/v1 GET, so it
        // MUST precede the api#index wildcard below. Nextcloud matches in
        // declaration order; declared after the wildcard (where the rest of the
        // integration-hub group sits) the wildcard swallowed it and answered
        // 404 "Unknown resource", so the picker silently fell back to its 13
        // shipped types and an admin-added type never appeared. The exact trap
        // the write routes document further down.
        ['name' => 'decisionTypes#index',    'url' => '/api/v1/decision-types',  'verb' => 'GET'],
        // CORS preflight for the whole v1 surface — must precede the catch-all GET.
        ['name' => 'api#preflight',          'url' => '/api/v1/{resource}',      'verb' => 'OPTIONS', 'requirements' => ['resource' => '[a-z\-]+']],
        ['name' => 'api#preflightItem',      'url' => '/api/v1/{resource}/{id}', 'verb' => 'OPTIONS', 'requirements' => ['resource' => '[a-z\-]+']],
        // Read-only public entity endpoints (REQ-API-002).
        ['name' => 'api#index',              'url' => '/api/v1/{resource}',      'verb' => 'GET', 'requirements' => ['resource' => '[a-z\-]+']],
        ['name' => 'api#show',               'url' => '/api/v1/{resource}/{id}', 'verb' => 'GET', 'requirements' => ['resource' => '[a-z\-]+']],

        // ORI API 1.4 endpoints (REQ-ORI-001..004).
        // @spec openspec/changes/p4-integration/tasks.md#task-11
        ['name' => 'ori#preflight',     'url' => '/api/ori/v1/{resource}',      'verb' => 'OPTIONS', 'requirements' => ['resource' => '[a-z\-]+']],
        ['name' => 'ori#preflightItem', 'url' => '/api/ori/v1/{resource}/{id}', 'verb' => 'OPTIONS', 'requirements' => ['resource' => '[a-z\-]+']],
        ['name' => 'ori#index',         'url' => '/api/ori/v1/{resource}',      'verb' => 'GET', 'requirements' => ['resource' => '[a-z\-]+']],
        ['name' => 'ori#show',          'url' => '/api/ori/v1/{resource}/{id}', 'verb' => 'GET', 'requirements' => ['resource' => '[a-z\-]+']],

        // Public ORI RSS feeds (ori-adoption REQ-ORIA-004).
        // @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
        ['name' => 'oriFeed#meetings',    'url' => '/feed/ori/meetings.rss',     'verb' => 'GET'],
        ['name' => 'oriFeed#agendaItems', 'url' => '/feed/ori/agenda-items.rss', 'verb' => 'GET'],
        ['name' => 'oriFeed#documents',   'url' => '/feed/ori/documents.rss',    'verb' => 'GET'],

        // Notification preference endpoints (own preferences).
        ['name' => 'notificationPreference#show',   'url' => '/api/notification-preference', 'verb' => 'GET'],
        ['name' => 'notificationPreference#update', 'url' => '/api/notification-preference', 'verb' => 'PUT'],

        // Engagement capture and query.
        ['name' => 'engagement#capture', 'url' => '/api/engagement', 'verb' => 'POST'],
        ['name' => 'engagement#index',   'url' => '/api/engagement', 'verb' => 'GET'],

        // Motion co-authoring (specific routes before motion wildcard).
        ['name' => 'motionCoauthor#addCoauthor',    'url' => '/api/motions/{id}/coauthors',            'verb' => 'POST'],
        ['name' => 'motionCoauthor#removeCoauthor', 'url' => '/api/motions/{id}/coauthors/{personId}', 'verb' => 'DELETE'],
        ['name' => 'motionCoauthor#updateText',     'url' => '/api/motions/{id}/text',                 'verb' => 'POST'],
        ['name' => 'motionCoauthor#history',        'url' => '/api/motions/{id}/history',              'verb' => 'GET'],

        // Integration hub endpoints — create-decision, outcome query, subscribe (REQ-DCDH-002..004).
        // decisionTypes#index belongs to this group but is declared ABOVE the
        // api#index wildcard, where a literal /api/v1 GET has to live.
        // @spec openspec/changes/decidesk-contract-decision-hub/tasks.md#phase-2
        ['name' => 'integration#createDecision', 'url' => '/api/v1/decisions',                   'verb' => 'POST'],
        ['name' => 'integration#getOutcome',     'url' => '/api/v1/decisions/{id}/outcome',       'verb' => 'GET'],
        ['name' => 'integration#subscribe',      'url' => '/api/v1/decisions/{id}/subscriptions', 'verb' => 'POST'],

        // Writes on the public REST surface. DECLARED AFTER the integration
        // routes above, and that ordering is load-bearing: Nextcloud matches in
        // declaration order, so a `{resource}` wildcard placed earlier would
        // capture `POST /api/v1/decisions` and answer "Unknown resource" where
        // integration#createDecision used to create one. The literal routes
        // must win.
        //
        // Only `governance-bodies` is accepted, enforced by
        // ApiController::RESOURCE_WRITABLE rather than by the route pattern — a
        // pattern naming the one resource would silently stop matching the day
        // another is added, and read as "no route" instead of "not writable".
        // Authorization is OpenRegister's RBAC; see the method.
        //
        // TWO NAMES, not one shared `api#write`. A route `name` becomes the route
        // IDENTIFIER (`decidiq.api.write`), so declaring it twice collides — and
        // it does not fail locally at the duplicate. It throws out of
        // Routes::standard() while the table is built, which takes down EVERY
        // route in the app: measured, the whole /api/v1 surface answered 500,
        // including endpoints this change never touched.
        ['name' => 'api#create',             'url' => '/api/v1/{resource}',      'verb' => 'POST', 'requirements' => ['resource' => '[a-z\-]+']],
        ['name' => 'api#update',             'url' => '/api/v1/{resource}/{id}', 'verb' => 'PUT',  'requirements' => ['resource' => '[a-z\-]+']],

        // Citizen-participation ACTION endpoints (lifecycle, intake, moderation, voting,
        // publication). Plain CRUD stays on the OpenRegister object API per ADR-022.
        // @spec openspec/changes/citizen-participation/specs/citizen-participation/spec.md
        ['name' => 'participation#transitionConsultation',     'url' => '/api/participation/consultations/{consultationId}/transition',       'verb' => 'POST'],
        ['name' => 'participation#submitReaction',             'url' => '/api/participation/consultations/{consultationId}/reactions',        'verb' => 'POST'],
        ['name' => 'participation#submitAnonymousReaction',    'url' => '/api/participation/public/consultations/{consultationId}/reactions', 'verb' => 'POST'],
        ['name' => 'participation#publishConsultationResults', 'url' => '/api/participation/consultations/{consultationId}/publish',          'verb' => 'POST'],
        ['name' => 'participation#approveReaction',            'url' => '/api/participation/reactions/{reactionId}/approve',                  'verb' => 'POST'],
        ['name' => 'participation#rejectReaction',             'url' => '/api/participation/reactions/{reactionId}/reject',                   'verb' => 'POST'],
        ['name' => 'participation#publishReaction',            'url' => '/api/participation/reactions/{reactionId}/publish',                  'verb' => 'POST'],
        // Participatory budget — same URLs, handled by ParticipationBudgetController.
        ['name' => 'participationBudget#transitionBudgetRound', 'url' => '/api/participation/budgets/{budgetId}/transition',                  'verb' => 'POST'],
        ['name' => 'participationBudget#submitProposal',        'url' => '/api/participation/budgets/{budgetId}/proposals',                   'verb' => 'POST'],
        ['name' => 'participationBudget#publishBudgetResults',  'url' => '/api/participation/budgets/{budgetId}/publish',                     'verb' => 'POST'],
        ['name' => 'participationBudget#validateProposal',      'url' => '/api/participation/proposals/{proposalId}/validate',                'verb' => 'POST'],
        ['name' => 'participationBudget#castAdvisoryVote',      'url' => '/api/participation/proposals/{proposalId}/vote',                    'verb' => 'POST'],
        // Document annotations: every read filtered by who may see each one,
        // every change the author's alone (AnnotationVisibilityService). The
        // literal `export` and `own` routes come before `{id}` so they win.
        // @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md
        ['name' => 'annotation#index',      'url' => '/api/documents/{fileId}/annotations',         'verb' => 'GET',    'requirements' => ['fileId' => '\\d+']],
        ['name' => 'annotation#create',     'url' => '/api/documents/{fileId}/annotations',         'verb' => 'POST',   'requirements' => ['fileId' => '\\d+']],
        ['name' => 'annotation#counts',     'url' => '/api/meetings/{meetingId}/annotation-counts', 'verb' => 'GET'],
        // The order numbers of the closed items the caller cannot read, so the
        // agenda shows them as "Besloten punt" (agenda-item-confidential-papers).
        // @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md
        ['name' => 'closedAgendaItem#index', 'url' => '/api/meetings/{meetingId}/closed-items', 'verb' => 'GET'],
        ['name' => 'annotation#export',     'url' => '/api/annotations/export',                    'verb' => 'GET'],
        ['name' => 'annotation#destroyOwn', 'url' => '/api/annotations/own',                       'verb' => 'DELETE'],
        ['name' => 'annotation#update',     'url' => '/api/annotations/{id}',                      'verb' => 'PUT'],
        ['name' => 'annotation#destroy',    'url' => '/api/annotations/{id}',                      'verb' => 'DELETE'],
        // Change notubiz-ibabs-griffie-koppeling (REQ-NIK-004): a sync reports a field
        // changed on both sides; the secretariat resolves the conflict.
        // @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
        ['name' => 'syncConflict#create',  'url' => '/api/sync-conflicts',              'verb' => 'POST'],
        ['name' => 'syncConflict#resolve', 'url' => '/api/sync-conflicts/{id}/resolve', 'verb' => 'POST'],
];

// Preferred path: the OpenRegister AppHost owns the canonical route table.
// `class_exists()` autoloads without fatalling when the class is unavailable.
if (class_exists('OCA\OpenRegister\AppHost\Routes') === true) {
    // Every unversioned API route is also served under /api/v1/, mostly by the same
    // route (/api{action}/...); see ApiPathAliases::withVersionedPaths(). Readers that
    // list paths read this declaration through ApiPathAliases::expanded().
    return (new \OCA\Decidiq\Middleware\Support\ApiPathAliases())->withVersionedPaths(\OCA\OpenRegister\AppHost\Routes::standard($extra));
}

// Fallback: openregister is not installed. Reproduce `Routes::standard()`
// locally — canonical routes first (minus any name `$extra` overrides), then
// `$extra`, then the SPA catch-all LAST so it never shadows a real route.
$canonicalRoutes = [
    ['name' => 'dashboard#page', 'url' => '/', 'verb' => 'GET'],
    ['name' => 'settings#index', 'url' => '/api/settings', 'verb' => 'GET'],
    ['name' => 'settings#create', 'url' => '/api/settings', 'verb' => 'POST'],
    ['name' => 'settings#update', 'url' => '/api/settings', 'verb' => 'PUT'],
    ['name' => 'settings#load', 'url' => '/api/settings/load', 'verb' => 'POST'],
    ['name' => 'preferences#getPreference', 'url' => '/api/preferences/{key}', 'verb' => 'GET'],
    ['name' => 'preferences#setPreference', 'url' => '/api/preferences/{key}', 'verb' => 'PUT'],
    ['name' => 'metrics#index', 'url' => '/api/metrics', 'verb' => 'GET'],
    ['name' => 'health#index', 'url' => '/api/health', 'verb' => 'GET'],
];

$catchAllRoute = [
    'name'         => 'dashboard#catchAll',
    'url'          => '/{path}',
    'verb'         => 'GET',
    'requirements' => ['path' => '.+'],
    'defaults'     => ['path' => ''],
];

$extraNames = [];
foreach ($extra as $extraRoute) {
    if (isset($extraRoute['name']) === true) {
        $extraNames[(string) $extraRoute['name']] = true;
    }
}

$mergedRoutes = [];
foreach ($canonicalRoutes as $canonicalRoute) {
    if (isset($extraNames[$canonicalRoute['name']]) === true) {
        continue;
    }

    $mergedRoutes[] = $canonicalRoute;
}

$mergedRoutes   = array_merge($mergedRoutes, $extra);
$mergedRoutes[] = $catchAllRoute;

return (new \OCA\Decidiq\Middleware\Support\ApiPathAliases())->withVersionedPaths(['routes' => $mergedRoutes]);
