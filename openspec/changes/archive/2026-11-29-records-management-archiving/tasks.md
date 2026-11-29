# Tasks: records-management-archiving

> **Consumption-first.** OpenRegister already ships retention resolution, Selectielijst storage, MDTO serialization, SIP packaging, e-depot transfer, destruction (dual approval + legal holds), and the `verklaring_van_vernietiging` certificate. None of that is re-implemented here. Target `retention` / `tmlo` — **never** `_retention` (transient, read-only) or `_tmlo` (does not exist).

## Implementation Tasks

### Task 1: Register fragment — ArchivalDossier schema, archive config, classification
- **spec_ref**: `openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-001-archival-dossier-assembly`
- **files**: `lib/Settings/register.d/115-records-management-archiving.json`, `src/icons.js`, `tests/Unit/Settings/RecordsManagementRegisterTest.php`
- **acceptance_criteria**:
  - GIVEN the register is imported on a clean instance WHEN schemas are listed THEN `archival-dossier` exists with `x-openregister-lifecycle` (canonical `field`/`initial`/`states`/`terminal`/`transitions` keys), aggregations, calculations, notifications (ADR-031 dialect), and relations — and no `retention-rule`, `transfer-package`, or `destruction-list` schema is created
  - GIVEN archivable schemas WHEN their `archive` config (`enabled`, `classificatie`, afleidingswijze where needed) is imported THEN OR's `RetentionService::applyArchivalMetadata()` populates the persisted `retention` field on save
  - GIVEN existing Minutes/Decision/Meeting/DigitalDocument objects WHEN the additive `securityClassification` property is imported THEN existing objects validate unchanged (defaults to `openbaar`)
- Note (2 Oct): the lifecycle, archive block and classification ship here; the aggregations and the transfer-deadline notification ship with the dashboard in task 6, where their counters are read.
- [x] Implement
- [x] Test

### Task 2: Seed data — Selectielijst 2020 as OR SelectionList objects + example dossiers
- **spec_ref**: `openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice`
- **files**: `lib/Settings/register.d/115-records-management-archiving.json` (`components.selectionLists`), `lib/Settings/profiles/municipality.json`, `lib/Settings/decidiq_mock_register.json`
- **acceptance_criteria**:
  - GIVEN a clean install WHEN seeds import THEN 4 OpenRegister `SelectionList` objects exist (categories 2.1/3.1 bewaren, 19.1/11.1 vernietigen, per design Seed Data) — no decidiq-local retention-rule objects
  - GIVEN the 3 seeded ArchivalDossiers (forming/closed/closed-due) WHEN they are saved THEN OR resolves `retention.classificatie`, `.archiefnominatie`, and `.archiefactiedatum` — the seeds MUST NOT author those values
  - GIVEN the seeded due dossier WHEN the compliance dashboard loads THEN the due-for-destruction and completeness counters are non-zero (seeds make the feature testable on install, ADR-016)
- Note (2 Oct): OpenRegister reads one category per schema (design.md, open question), so the example set holds a forming dossier, a closed one and one closed with a reason, all category 2.1; a destruction-due example waits on that decision.
- [x] Implement
- [x] Test

### Task 3: ArchivalDossierService — assembly, completeness, close
- **spec_ref**: `openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-001-archival-dossier-assembly`
- **files**: `lib/Service/ArchivalDossierService.php`, `lib/Service/DossierMemberCollector.php`, `lib/Exception/DossierRefusedException.php`, `lib/Controller/ArchivalDossierController.php`, `appinfo/routes.php`, `tests/Unit/Service/ArchivalDossierServiceTest.php`, `tests/Unit/Controller/ArchivalDossierControllerTest.php`
- **acceptance_criteria**:
  - GIVEN a completed meeting WHEN assemble runs THEN the dossier enumerates approved minutes, all linked decisions (incl. decisionType variants), voting rounds, and attachments by UUID
  - GIVEN a forming dossier with unapproved minutes WHEN close is called without override THEN it is refused naming the gap; WHEN called with an override reason THEN it closes and stores the reason
  - GIVEN a closed dossier WHEN a member mutation is attempted THEN it is rejected
- [x] Implement
- [x] Test

### Task 4: MDTO fields + transfer/destruction hand-off to OpenRegister
- **spec_ref**: `openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-004-transfer-via-openregister-transfer-lists-and-e-depot`
- **files**: `lib/Service/ArchivalDossierService.php`, `lib/Controller/ArchivalDossierController.php`
- **acceptance_criteria**:
  - GIVEN a dossier being closed WHEN it is saved THEN its OR `tmlo` field carries MDTO descriptive metadata and OR's `MdtoXmlGenerator` serves its MDTO record — decidiq contains no MDTO mapping table, serializer, or item-level derivation
  - GIVEN a transfer-routed dossier and a configured OR e-depot transport WHEN transfer is triggered THEN decidiq creates an OR transfer list over the member UUIDs via `TransferListService` and OR performs packaging/delivery; on OR success the dossier becomes `transferred`
  - GIVEN an unconfigured OR e-depot WHEN staff open a transfer-routed dossier THEN the UI states automated transfer is unavailable and points to OR's e-depot settings; no dossier state change and no decidiq-side package
  - GIVEN a dossier past its `retention.archiefactiedatum` with a destruction nominatie WHEN destruction is proposed THEN it is an OR destruction list approved via OR's routes; decidiq implements no approval, deletion, or sweep job; the dossier reflects `destroyed` on OR execution
- Note (2 Oct): built against openregister#4228 (branch feat/archival-for-apps @42995c06de, not landed) with fakes that follow it: `lib/Service/Records/{SelectionCategoryReader,OpenRegisterArchive,DossierDisposition,ArchivistGuard}.php`, `lib/Controller/DossierDispositionController.php` (GET/POST `/api/dossiers/{id}/disposition`, POST `/api/dossiers/{id}/outcome`). Closing sets `@self.tmlo.archiefstatus` to `semi_statisch` (an update; only with the register's `tmloEnabled`). The live check waits for that branch to land.
- [x] Implement
- [x] Test

### Task 5: Vernietigingsverklaring rendering + security classification
- **spec_ref**: `openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-006-vernietigingsverklaring-rendering`
- **files**: `lib/Service/ArchivalDossierService.php`, `lib/Service/PublicationEligibilityService.php`
- **acceptance_criteria**:
  - GIVEN an OR destruction execution has produced a `verklaring_van_vernietiging` certificate WHEN decidiq renders it THEN it is fetched from OR's certificates route, rendered (Docudesk PDF, markdown fallback), persisted with permanent retention, never destruction-eligible, and OR-reported skipped objects are visible — decidiq does not compose or re-derive the certificate
  - GIVEN a `vertrouwelijk` object WHEN a publish request targets it THEN the payload builder refuses structurally before eligibility evaluation
  - GIVEN a dossier classification WHEN it is validated THEN it maps onto OR's `VERTROUWELIJKHEIDAANDUIDING_LEVELS` at the same relative position, and a dossier less restrictive than a member surfaces the computed-classification warning
- Note (2 Oct): `lib/Service/Records/{DestructionCertificateRenderer,SecurityClassification}.php`, POST `/api/dossiers/{id}/certificate`; the copy is filed in the meeting's Archive folder and referenced from the dossier (`destructionCertificate`), whose schema is a keep category and which never sits on a destruction list itself. `PublicationEligibilityService::isDeniedType()` refuses any label above openbaar; the dossier carries `classificationWarning` naming the most restrictive member.
- [x] Implement
- [x] Test

### Task 6: Manifest fragment — pages, compliance dashboard, i18n, docs
- **spec_ref**: `openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-007-archive-completeness-and-compliance-dashboard`
- **files**: `src/manifest.d/records-management.json`, `l10n/`, `docs/features/records-management.md`
- **acceptance_criteria**:
  - GIVEN the manifest fragment (schema refs by slug) WHEN the app loads THEN dossier index/detail pages and dashboard widgets render with counters from declarative aggregations (dossiers per state, overdue transfers, unresolved retention, meetings without dossier, pending OR destruction lists)
  - GIVEN the seeded overdue/gap data WHEN the dashboard is viewed THEN counters read OR's `retention.archiefactiedatum` / `.archiefstatus`, match the underlying objects, and link to filtered lists
  - GIVEN the UI WHEN strings render THEN Dutch and English are available (statutory Dutch terms kept with English gloss) and pages meet WCAG 2.1 AA
- Note (2 Oct): shipped `src/manifest.d/records-management.json` (Archive dashboard, dossier index and detail with the `DossierDispositionPanel` route panel), the weekly `dossierWaitingForTransfer` notification, the Meeting `archivalDossierCount` aggregation, 41 strings in 24 locales and `docs/features/records-management.md`. NOT yet: the overdue-transfer, unresolved-retention and meeting-without-dossier counters. OpenRegister's count endpoint takes scalar equality only (the open-commitments-overdue note in `src/manifest.json`), so they wait for range filters on `retention.archiefactiedatum`. Not ticked until those land and the pages are checked live.
- Note (24 Nov): the overdue-transfer and unresolved-retention counters are built: `dossiers-transfer-overdue` (closed, routed to transfer, `@self.retention.archiefactiedatum` before today) and `dossiers-retention-unresolved` (`@self.retention.archiefnominatie` isnull), both counted through the list total, plus the same two sets as quick filters on the dossier index. They read the date and the nomination where OpenRegister writes them; decidiq computes nothing. They need openregister#11047 (a `@self` filter can name a field inside `retention`), built for this task and waiting for the OpenRegister integrator. Test: `tests/vitest/archiveRetentionCounters.spec.js`. Still open: the meeting-without-dossier counter (absence across two schemas, an anti-join no filter expresses) and the live check of the pages.
- Note (25 Nov): the meeting-without-dossier counter is built. Decision: a meeting names its dossier (`archivalDossier`, fragment `144-a-meeting-names-its-archival-dossier.json`), so the gap is one isnull filter on one schema; the dossier's own `meeting` stays the source. `MeetingDossierLink` writes the reference when `ArchivalDossierService::formForMeeting` forms the dossier or answers an existing one (a failed link is logged, never fails the dossier), and the `FillMeetingArchivalDossier` repair step writes it once for dossiers formed before. The `meetings-without-dossier` stat counts closed meetings with an empty reference through the list total and routes to the Meetings list. Tests: `ArchivalDossierServiceTest` (link on form, relink of an earlier dossier), `FillMeetingArchivalDossierTest`, `tests/vitest/archiveRetentionCounters.spec.js`.
- [x] Implement
- [x] Test
- Live check (25 Nov 2026, sandbox Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main with openregister#11047, municipality example set): `tests/e2e/archive-dashboard-counters.spec.ts` 11/11. Each of the nine counters equals OpenRegister's list total for the filter the card links to, and links to that list. The run found that seeded dossiers name their meeting but the meetings never named the dossier (the link is written only when the app forms a dossier), so "Meetings without dossier" counted 4 where 2 was right: the example-set import now runs the same backfill the repair step runs (`MeetingDossierBackfill`, called by `SeedProfileService::install()`). One seeded meeting ("Informatieavond windpark Noord") had no `meetingType`, a required property, so it could not be saved again and stayed unlinked: it now names `informational-session`, and `SeededMeetingsCarryRequiredFieldsTest` keeps every seeded meeting complete.
- [x] Live check of the archive dashboard and dossier pages, counters against seeded gaps (live pass, decision 139)

### Task 7: A dossier's own Selectielijst category (DECISIONS row 48)
- **spec_ref**: `openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice`
- **files**: `lib/Settings/register.d/115-records-management-archiving.json`, `lib/Service/Records/{SelectionCategoryReader,DossierCategory,DossierDisposition}.php`, `lib/Controller/DossierDispositionController.php`
- **acceptance_criteria**:
  - GIVEN the dossier schema's category 2.1 and a dossier whose own `selectielijstCategorie` is 11.1 WHEN it is routed THEN it goes to destruction, and the disposition says the category is the dossier's own
  - GIVEN an own category the register ships no row for WHEN the dossier is routed THEN the schema's category stands
  - GIVEN an archivist WHEN they set a category THEN a category that differs from the schema's is written on the dossier, the schema's own clears it, an unknown one is refused, and a dossier on a list keeps its category
- Note (2 Oct): `SelectionCategoryReader::forObject()` is the one place a dossier's category is decided (design.md). OpenRegister's per-object read of `archive.classificationProperty` is the openregister lane's (openregister#4228 follow-up), so the live check, that OpenRegister writes the dossier's own retention, stays open.
- [x] Implement
- [x] Test
- [x] Live check once OpenRegister reads the per-object category (live pass, decision 139)
  - Live 29 Nov 2026 (sandbox Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main b8eacc54 plus openregister#11421, decidiq development). OpenRegister reads the per-object category since `ClassificationOverride` (archive.classificationProperty); its selectielijst lookup missed every row until openregister#11421 (it filtered the magic table on `object->categorie`). With a selectielijst register and schema set under OpenRegister's Retention settings, decidiq's four `components.selectionLists` rows are seeded on import, and: a dossier without its own category gets `classification 2.1, archiefnominatie bewaren, selectielijstBron app:decidiq`; a dossier whose own `selectielijstCategorie` is 11.1 gets `11.1, vernietigen, P10Y`; decidiq's `GET /api/dossiers/{id}/disposition` agrees (11.1: destruction, overridden true; 2.1: transfer, overridden false). Differs from this task's second criterion at the OpenRegister layer: a dossier saved with an own category no row exists for (99.9) is refused by OpenRegister (`matches no selectielijst row`) instead of falling back to the schema's category; decidiq's archivist path refuses an unknown one too. Without a configured selectielijst register OpenRegister finds no rows at all, so every own category is refused and the schema's category carries no period: an install needs those Retention settings.

## Verification
- All tasks checked off; `openspec validate` passes
- Register-import verified on a clean Postgres instance (lifecycle dialect actually applied — no silent-ignore; `retention` actually resolved by OR — no phantom seed values)
- Live verification through the UI: form → close → OR transfer list → transfer (and degrade path) → OR destruction list → OR approval → OR execution → verklaring rendered
- Grep-verified: no decidiq code writes `_retention`, references `_tmlo`, computes an archiefactiedatum, serializes MDTO, or deletes a member object
- Hydra gates green (route-auth, semantic-auth, no-admin-idor, notification-dialect, manifest-validation, redundant-controller — the last one matters most here)

## Quality checklist

- All new/changed business logic covered by PHPUnit unit tests (`tests/Unit/`)
- New/changed API endpoints covered by Newman/Postman tests (`tests/integration/decidiq-records-management.postman_collection.json`). Written, not run (21 Nov): form (401, 403, 404, 201, one per meeting), gather, close (403, 422 with the gaps, 200 with a reason, 409 frozen), disposition (401, 403 before 404, 404, the schema's category routes to transfer), hand a forming dossier to a list (409 not-closed), outcome and certificate (403), and the own category (403, 422 unknown, 11.1 routes to destruction, the schema's category clears it), as an `archivaris` probe user. It never hands a dossier to an OpenRegister list. Running it needs a live instance.
- UI changes covered by Playwright browser tests
- All tests pass (`composer test`, `newman run`); `composer check:strict` clean
- Feature documentation updated in `docs/` (ADR-010) with screenshot
- Dutch (`nl_NL`) and English (`en_US`) translation strings added (ADR-005/ADR-007)
- `openspec validate` passes
