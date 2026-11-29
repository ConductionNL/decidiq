# Tasks: meeting-pack-board-book

## Implementation Tasks

### Task 1: Docudesk `PdfService::mergePdfs()` (cross-project, first)
- **spec_ref**: `openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-001-one-click-compilation-of-a-complete-meeting-pack`
- **files**: `../docudesk/lib/Service/PdfService.php`, `../docudesk/tests/Unit/Service/PdfServiceMergeTest.php`
- **acceptance_criteria**:
  - GIVEN an array of PDF byte streams and a bookmark list WHEN `mergePdfs()` runs THEN one PDF is returned with continuous pagination and a named outline entry per bookmark (mPDF 8.2 + FPDI import, no new library)
  - GIVEN an unparsable PDF in the input WHEN merging THEN a `PdfMergeException`-style typed failure identifies the offending stream so the caller can substitute a placeholder
  - Existing `renderPdf`/`generatePdfFromHtml` callers are behaviourally unchanged (additive method only)
- [x] Implement
- [x] Test
- Done in filinq (ConductionNL/filinq#2132), as `PdfMerger::mergePdfs()` with `PdfMergeException::getStreamIndex()` rather than on `PdfService`, which would otherwise go past phpmd's public-method limit; `PdfService` and its render methods are unchanged. Tests: filinq `tests/unit/Service/PdfMergerTest.php` (6, over real mPDF output). Decidiq's `FilinqPdf::merge()` now asks filinq's `PdfMerger`, then a `PdfService` that carries `mergePdfs()`; until filinq#2132 is on an instance the pack keeps its placeholders (`FilinqPdfTest`).

### Task 2: Register — `MeetingPack` schema, `AgendaItem.confidentiality`, declarative notification
- **spec_ref**: `openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-003-meetingpack-version-tracking`
- **files**: `lib/Settings/decidesk_register.json`
- **acceptance_criteria**:
  - GIVEN a clean register import WHEN schemas are listed THEN `MeetingPack` exists (`schema:DigitalDocument`; meeting relation, version, changeNote, generatedAt, generatedBy, fingerprint, filePath, pageCount, skipped) and `AgendaItem` has optional `confidentiality` enum public/internal/confidential defaulting to internal
  - GIVEN the `MeetingPack` schema WHEN inspected THEN it declares `x-openregister-notifications` (trigger `created`, channel `nc-notification`, recipients `object-acl` read, bilingual subject) matching the canonical dialect (gate-18) — no imperative dispatch anywhere
  - Schema refs use slugs, notification/lifecycle dialects validate (gates 28/30/51/52 pattern)
- [x] Implement
- [x] Test
- Note: `lib/Settings/register.d/132-meeting-pack.json` (the register is split into fragments). `MeetingPack` 0.1.0 declares its own authorization: the secretariat and administrators write; `read`/`list` are for signed-in users, because the register baseline would also grant anonymous reads. Tested in `tests/Unit/Settings/MeetingPackRegisterTest.php`; `RegisterAuthorizationTest` classifies it with the other staff-written schemas.

### Task 3: Seed data for `MeetingPack` + confidential AgendaItem seed
- **spec_ref**: `openspec/changes/archive/2026-11-29-meeting-pack-board-book/design.md#seed-data`
- **files**: `lib/Settings/decidesk_register.json`
- **acceptance_criteria**:
  - GIVEN a clean install WHEN the register imports THEN the 4 `x-openregister-seeds` MeetingPack objects from design.md exist (vergaderbundel-raad-2025-01-15 v1+v2 with changeNote and a skipped entry, rvc-q1 v1, directieoverleg v1) linked to the existing Meeting seeds
  - GIVEN the AgendaItem seeds WHEN imported THEN `jaarrekening-2024` carries `confidentiality: confidential` and the others remain internal
- [x] Implement
- [x] Test
- Note: the seeds live in the example sets, not the register: two council packs in `profiles/municipality.json` (with `jaarrekening-2024` confidential), the RvC and directie packs in `profiles/corporate.json`; both sets' `objectCount` updated.

### Task 4: `BoardBookService` — compose, delegate to Docudesk, fingerprint, versioning
- **spec_ref**: `openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-001-one-click-compilation-of-a-complete-meeting-pack`
- **files**: `lib/Service/BoardBookService.php`, `tests/Unit/Service/BoardBookServiceTest.php`
- **acceptance_criteria**:
  - GIVEN a meeting with ordered agenda items and PDF attachments WHEN compiled THEN one PDF (cover, TOC with page numbers, sections in orderNumber order, merged attachments, per-item bookmarks) is written versioned into the meeting folder via `MeetingFolderService` and a `MeetingPack` object (version, fingerprint, filePath, pageCount, skipped) is created
  - GIVEN Docudesk absent WHEN compiling THEN the existing `MeetingPackageService` folder package is produced and the result honestly states no PDF was rendered (MinutesDocumentService pattern)
  - GIVEN a prior version WHEN recompiling without a changeNote THEN compilation is refused; with a changeNote THEN version N+1 is created and version N's file is untouched
  - GIVEN an empty agenda WHEN compiling THEN a validation error and no pack
- [x] Implement
- [x] Test
- Note: `BoardBookService` with `BoardBook/BoardBookAgenda` (reads), `BoardBookComposer` (pages, bookmarks, file name, fingerprint), `BoardBookRenderer` + `BoardBookPlan` (sections and attachments in order) through `FilinqPdf` (`fromHtml()`, new `merge()`). Each version is written under its own name (`Vergaderbundel <meeting> <date> vN.pdf`) in the meeting's `Vergaderbundel` folder and never overwrites an existing file. Without filinq the folder package is assembled and the result says no PDF was compiled. Not done here: page numbers in the table of contents and continuous pagination need filinq's `mergePdfs()` (task 1, filinq); until it exists every attachment is a placeholder page and the skip report says merging is not available. Tests: `BoardBookServiceTest`, `BoardBookComposerTest`, `BoardBookAgendaTest`.

### Task 5: Confidential exclusion + defensive merge placeholders
- **spec_ref**: `openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-005-access-control-and-confidential-item-exclusion`
- **files**: `lib/Service/BoardBookService.php`, `tests/Unit/Service/BoardBookServiceTest.php`
- **acceptance_criteria**:
  - GIVEN an item with `confidentiality: confidential` WHEN compiled THEN its TOC line remains but its section body is only the closed-doors placeholder — no description, no attachments, for every compiled pack (no per-user variants)
  - GIVEN a non-PDF or unmergeable/oversized attachment WHEN compiled THEN compilation succeeds, a placeholder page names the file, and it appears in `skipped`
  - Mutation check: removing the exclusion branch makes the unit test fail (no fake green)
- [x] Implement
- [x] Test
- Note: a confidential item keeps its title in the table of contents and its bookmark; its section is only the closed-doors text and its attachments are never read into the pack. Non-PDF, oversized, unparsable or encrypted attachments get a placeholder page and a skip line (`NN - <item>/<file> (<reason>)`). Mutation-checked: removing either exclusion branch fails `BoardBookRendererTest` / `BoardBookComposerTest`.

### Task 6: `BoardBookController` + routes + `BoardBookCompileJob`
- **spec_ref**: `openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-004-pack-outdated-indicator`
- **files**: `lib/Controller/BoardBookController.php`, `lib/BackgroundJob/BoardBookCompileJob.php`, `appinfo/routes.php`
- **acceptance_criteria**:
  - GIVEN a secretary/chair WHEN POST `/api/meetings/{id}/board-book` THEN a queued job is enqueued (one in-flight per meeting) and 202 returned; GIVEN any other authenticated user THEN 403 (explicit guard in the method body — `#[NoAdminRequired]` alone never suffices; guard resolver denies on failure, never fails open)
  - GIVEN packs exist WHEN GET `/api/meetings/{id}/board-book/status` THEN state, latest/current fingerprints, `outdated`, skip report and delivery failures are returned
  - Both routes registered and reachable (gates: route-auth, semantic-auth, route-reachability); no pass-through CRUD wrappers for reading packs (redundant-controller gate — frontend reads MeetingPack via the OR objects API)
- [x] Implement
- [x] Test
- Note: `POST /api/meetings/{id}/board-book` (chair or secretary through `MeetingRoleGateInterface`, which fails closed; 409 while a compilation is queued or running; 422 for an empty agenda or a missing change note) queues `BoardBookCompileJob`, which runs as the user who asked. `GET .../board-book/status` (participants, chair, secretary) returns the state, the latest version, both fingerprints, `outdated`, `skipped` and `deliveryFailures`. Both documented in `openapi.json`. Tests: `BoardBookControllerTest`, `BoardBookCompileJobTest`.

### Task 7: Offline delivery to attendees' Files
- **spec_ref**: `openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-006-offline-delivery-into-attendees-own-files`
- **files**: `lib/Service/BoardBookService.php`, `tests/Unit/Service/BoardBookServiceTest.php`
- **acceptance_criteria**:
  - GIVEN a compiled pack WHEN delivery runs THEN each active attendee (leftAt null, resolvable NC account) gets a read-only, non-reshareable share of the versioned pack file visible in their own Files (native clients can sync it offline)
  - GIVEN one unresolvable attendee among five WHEN delivering THEN the four others receive the pack and the failure is reported per attendee, not fatal
- [x] Implement
- [x] Test
- Note: `BoardBookDelivery` shares the pack file read-only (no reshare bit) with every participant whose `leftAt` is empty and whose `nextcloudUserId` exists, except the compiler; each failure is a line in the pack's `deliveryFailures`. Test: `BoardBookDeliveryTest` (one without an account, one who left, one share that fails).

### Task 8: Meeting detail page — "Vergaderbundel" section
- **spec_ref**: `openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-008-pack-section-on-the-meeting-detail-page`
- **files**: `src/` meeting detail view + store wiring (MeetingPack via `useObjectStore` against the OR objects API)
- **acceptance_criteria**:
  - GIVEN a secretary WHEN viewing a meeting THEN the CnDetailCard section shows compile/recompile in `#header-actions` (changeNote dialog for v2+), the version list (version, generatedAt, generatedBy, changeNote, pageCount, download per version) and the latest skip report
  - GIVEN a plain participant WHEN viewing THEN the section is read-only (download only, no compile action)
  - GIVEN the agenda changed after the latest pack WHEN the page loads THEN the "Vergaderbundel verouderd" `CnStatusBadge` shows (text + color, WCAG AA); fresh pack shows no badge
  - All strings nl/en with English i18n keys; NL Design System CSS variables only
- [x] Implement
- [x] Test
- Note: `MeetingPackTab` on MeetingDetail (full and simple structures; in the simple one under Documents) with the pure helpers in `src/utils/meetingPack.js`. It shows the versions newest first (version, compiled, by, change note, pages, download), the latest skip report, the delivery report for the chair or secretary, and the `CnStatusBadge` "Vergaderbundel verouderd" when the status endpoint says the agenda moved since the latest pack. The compile action (a change note field from version 2) shows only when `my-roles` says chair, secretary or administrator; without an answer it stays hidden. The section is a manifest custom widget, not a `CnDetailCard` header action, because MeetingDetail is a manifest page whose widgets are tabs. English keys with Dutch in `l10n/nl.json`. Tests: `tests/vitest/meetingPack.spec.js` (6); `simpleMeetingPage.spec.js` counts the new widget.

### Task 9: End-to-end coverage for changed scenarios
- **spec_ref**: `openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-002-defensive-attachment-merging-with-placeholder-pages`
- **files**: `tests/e2e/` board-book spec(s), Newman collection for the two endpoints
- **acceptance_criteria**:
  - Every Scenario in the change spec is referenced by a Playwright e2e test or carries a reason-bearing `@e2e exclude` (gate-19); at minimum compile-happy-path, outdated badge, confidential exclusion, and participant read-only are browser-tested on the Postgres 8080 instance
  - Newman covers POST compile (202 + 403) and GET status
- [x] Implement (gate-19 green for this spec on 24 Nov: 14 scenarios tagged, the Docudesk fallback excluded in the spec with its PHPUnit evidence; Newman collection written)
- [x] Test (the read rule is narrowed now, per the coordinator decision of 28 Nov 2026 option (a): 132-meeting-pack reads and lists packs for the secretariat, the administrators and the participants of the meeting's governance body, which the pack carries from compile on; live 28 Nov 2026 on a sandbox Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main bb351e6e, filinq development: 7 passed, 1 failed, 2 not reached. Passed: no access (stranger 403 on status and compile, pack object refused), compile happy path with skip report, empty agenda, change note required, participant without outdated badge, reorder marks outdated, participant sees both versions and has no compile action. Failed: the attendee's notification. Anna's own-Files copy is a PDF and read-only, but no "Meeting pack available" reaches her. The referrers recipient finds her participant row, then OpenRegister's read check for her uid evaluates `$memberOf` against the session user (ConditionMatcher::resolveMemberOf), so in the compile job nobody is admitted; queued for OpenRegister. The confidential-exclusion and recompile tests are serial after it and did not run)
  - Live 29 Nov 2026 (sandbox Nextcloud 34.0.6 + PostgreSQL 16 + Redis, OpenRegister main b8eacc54 with openregister#11415, filinq development, background jobs run by cron.php every 5 s): Playwright `tests/e2e/meeting-pack-board-book.spec.ts` 9 passed, 1 skipped. The attendee's notification is green now: openregister#11415 evaluates the read rule's `$memberOf` as the asked user, so the referrers recipient admits the participant in the compile job. The skip is the second half of the confidential-exclusion test, by design: bookmarks of items 1 and 3 and the open item's paper are found in the PDF and the confidential item's paper is not, but this PDF encodes its body text by glyph, so the absent description text is judged by `BoardBookComposerTest::testAConfidentialSectionCarriesOnlyThePlaceholder`. Newman `tests/integration/decidiq-meeting-pack-board-book.postman_collection.json` 19 requests, 30/30 assertions (compile 401/403/422/202, status 200/401/403/404); the collection's seeds gained the now-required `domain` and `meetingMode`, and its stranger probes moved to `{{noAuthBase}}` because Newman's cookie jar sent the admin's session along with the stranger's basic auth (202/200 instead of 403; curl as the same stranger answers 403/403). A first run skipped the compile tests because the queue was still busy with OpenRegister's setup jobs past the 120 s poll; the rerun on a warm queue is the one counted.
- Written, not run (20 Nov): `tests/e2e/meeting-pack-board-book.spec.ts` (14 of 15 scenarios: compile happy path with placeholders and skip report, delivery and notification, confidential exclusion read from the PDF, outdated badge, recompile with change note, empty agenda, participant read-only, no access) and `tests/integration/decidiq-meeting-pack-board-book.postman_collection.json` (POST compile 202, 401, 403, 422; GET status 200, 401, 403, 404). The stranger test asserts the spec (403 or 404 on the pack object) while `meeting-pack` reads are granted to `authenticated` in 132-meeting-pack, so it is expected to fail until that rule narrows. Running it needs a live instance.

## Quality checklist

- All new/changed business logic covered by PHPUnit unit tests (`tests/Unit/`)
- New/changed API endpoints covered by Newman/Postman tests
- UI changes covered by Playwright browser tests
- All tests pass (`composer test`, `newman run`); `composer check:strict` clean in decidiq and docudesk
- Feature documentation updated in `docs/` (user-facing feature, ADR-010) with screenshot
- Dutch (`nl_NL`) and English (`en_US`) translation strings added for all new user-facing strings (ADR-005/ADR-007)
- `openspec validate` passes; hydra gates green (incl. notification-dialect, redundant-controller, orphan-auth, e2e-coverage)
