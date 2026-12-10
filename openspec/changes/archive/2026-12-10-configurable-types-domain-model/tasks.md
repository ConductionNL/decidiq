# Tasks: configurable-types-domain-model

Staged deliberately. **Stage 1 is this PR** — it establishes the pattern and
proves it end to end with the acceptance scenario. Stages 2–4 are follow-ups so
one PR stays reviewable; a rename detonates every diff-scoped gate at once, and
collapsing 24 schemas in one commit would do the same.

## Stage 1 — the type layer and the acceptance scenario (this PR)

### Schemas

- [x] 1.1 New fragment `lib/Settings/register.d/70-configurable-types.json`
- [x] 1.2 `MeetingType` — `governanceBody` FK, `allowedAgendaItemTypes[]`, quorum/voting defaults, `initialLifecycle`, publish gate (`isDraft`/`validFrom`/`validUntil`)
- [x] 1.3 `AgendaItemType` — `owningBody` FK (independent of the meeting's body), `votable`, `decisionType` FK, `fields` fragment, lifecycle
- [x] 1.4 `PositionType` — `governanceBody` back-FK, `seats`, `order`, `allowedHoldTypes[]`, `termDurationMonths`, `maxConsecutiveTerms`, `votingWeight`
- [x] 1.5 `PositionHold` — `membership` FK, `position` FK (`x-relation-filter` scoped to the membership's body), `holdType`, `startDate`, `endDate`, `termNumber`, `appointedBy`
- [x] 1.6 `GovernanceBodyComposition` — `composite`, `component`, `compositionType`, `seats`, `seatPosition` FK, dates
- [x] 1.7 `Meeting.type` FK added (enum `meetingType` retained, deprecated)
- [x] 1.8 `AgendaItem.type` FK added
- [x] 1.9 `Decision.type` FK added; `DecisionTemplate` gains `competentBody` + `competentPositionTypes`
- [x] 1.10 Bump register `info.version` — the importer skips a version that is not higher

### Migration evidence

- [x] 1.11 `occ openregister:tables:reconcile` run; new columns asserted present
- [x] 1.12 Descriptor verified `installed == shipped` at the new version
- [x] 1.13 Object counts recorded before/after — a schema landing is not data moving

### Acceptance scenario (Ruben's)

- [x] 1.14 Seed `GovernanceBody` **Management team**
- [x] 1.15 Seed `GovernanceBody` **Development team**
- [x] 1.16 Seed `GovernanceBody` **Pub quiz**, composed of both via two `direct` compositions
- [x] 1.17 Seed `MeetingType` "Pub quiz night" on Pub quiz
- [x] 1.18 Seed a **pub quiz meeting** of that type
- [x] 1.19 Seed votable `AgendaItemType` "Quiz question" + three questions with voting rounds
- [x] 1.20 Verify in a browser that the meeting and its votable questions render

### UI (Part C)

- [x] 1.21 `RunningProcessesWidget` margin — fixed as a **defect class**: every decidiq-local dashboard widget insets 0px where shared-lib widgets inset ~17px
- [x] 1.22 Dashboard reorder — the two KPI-shaped widgets stranded at `gridY 14`/`18` move into the KPI band at the top
- [x] 1.23 Meeting index calendar view — decidiq-local toggle, no shared-library edit
- [x] 1.24 (settled by the board and the shared library, 5 Dec: `DcDashboard` on design-system main draws the KPI cards and the dashboard widgets without icons, so nothing on decidiq's dashboard asks for a colour; a widget that does show a header icon gets the theme colour from nextcloud-vue `CnWidgetWrapper` `titleIconVariant`, default `primary`, already in the pinned 2.312.0-dev.7. No decidiq code. Seen live on NC 34 + PostgreSQL 16 with the municipality set.) Coloured widget icons — **not done here.** Comes free from the shared `nextcloud-vue` change owned by another agent this wave

### Nav

- [x] 1.25 "Factions & bodies" → a single label; the UI stops implying two concepts

## Stage 2 — collapse the agenda-item schemas (follow-up)

- [x] 2.1 (delivered by `questions-as-agenda-items` and `documents-as-agenda-items`: the types are seeded per example set in `lib/Settings/profiles/`; the audit-committee report went to `AuditStatement` through `generic-audit-statement` instead) Seed five `AgendaItemType` objects replacing `MondelingeVraag`, `Interpellatieverzoek`, `IngekomenStuk`, `Raadsinformatiebrief`, `KascommissieVerklaring`
- [x] 2.2 (delivered: `MigrateQuestionsToAgendaItems`, `MigrateDocumentsToAgendaItems` and `MigrateKascommissieToAuditStatement`, each counted and registered in `appinfo/info.xml`) Migrate existing objects of those five schemas onto `AgendaItem` + type; report a **count**, treat `0` as failure
- [x] 2.3 (delivered: the five schemas are superseded non-destructively in fragments 75, 76 and 85 and their menu leaves are gone from `src/manifest.json` and `src/menu-layout.simple.json`) Retire the five schemas and their five menu leaves; keep every route resolvable (gate-53 / ADR-044)
- [x] 2.4 (delivered by `questions-as-agenda-items`, fragment 76) Retire `VragenuurConfiguratie` into `AgendaItemType`

## Stage 3 — retire the retirement schedule (follow-up)

- [x] 3.1 (delivered by `bodies-term-of-office-and-step-down`: `src/utils/stepDownSchedule.js` and `StepDownScheduleWidget` compute it on read from memberships and position holds, nothing stored) Build the derived retirement-schedule view over `Membership.endDate` ∪ `PositionHold.endDate`
- [x] 3.2 (decided otherwise by `retire-the-unbuilt-rooster`: `RoosterRegel` was a projection no writer ever filled, so its rows are not copied; the term rules it derived from moved onto `PositionType` through `MigrateTermRulesToPositionTypes`) Migrate `RoosterRegel` rows onto `PositionHold`, counted
- [x] 3.3 (delivered by `retire-the-unbuilt-rooster`, fragment 80) Retire `RoosterVanAftreden`, `RoosterRegel`, `TermijnRegeling`
- [x] 3.4 (done 10 Dec: change `step-down-schedule-export`, REQ-TOS-006: `publicationDate` and `depublicationDate` are parameters of `GET /api/governance-bodies/{bodyId}/step-down-schedule/export` and are printed in the exported PDF's header; no stored object carries them. `StepDownScheduleTest` asserts the export writes nothing) Move `publicationDate`/`depublicationDate` onto the export artifact
- [x] 3.5 (done: `BodyParticipation` is superseded in fragment 99-participations-are-compositions, its rows copied by the counted `MigrateParticipationsToCompositions`, and `BodyParticipationsTab`, `BodyParticipationDialog`, `MemberAddDialog` and `src/utils/bodyParticipations.js` now read and write `representation` compositions; the municipality example set seeds compositions. 22 Nov: the writer is repointed and the migration is written. Fragment `99-positions-replace-posts` points `Decision.targetPosts` at `position-type` and marks `Post` superseded; enacting an appointment no longer writes `Membership.post` but a `position-hold` per paired membership (`AppointmentPositionHolds`, from the enactment day, appointed by the decision); the counted repair step `MigratePostsToPositions` copies each post onto a position type, each membership's post onto a hold (no start date invented) and repoints an appointment's targets only when every entry maps. Tests: `AppointmentPositionHoldsTest`, `MigratePostsToPositionsTest`, `PositionsReplacePostsRegisterTest`, `DecisionLifecycleServiceTest`. 22 Nov, second PR: the corporate, municipality and works-council profiles and the Zuiddrecht example set seed position types and position holds instead of `post` rows and `Membership.post`, and `Post` is inactive (`hardDelete: false`, so stored rows stay readable). `Membership.post` stays declared for the rows the migration reads) Supersede `Post` and `BodyParticipation`

## Stage 4 — competence enforcement (follow-up, security-reviewed)

- [x] 4.1 `DecisionCompetenceGuard::assertCompetent()` — throws, never returns nullable
- [x] 4.2 Invoke it from the decision write path **before** persistence
- [x] 4.3 Test that fails when the *call* is removed, not only when the guard is
- [x] 4.4 Run `hydra-gate-orphan-auth`, `hydra-gate-unsafe-auth-resolver`, `hydra-gate-no-admin-idor`, `hydra-gate-semantic-auth`
- [x] 4.5 No implicit competence: a type with no `competentBody` falls back to the meeting's body, else refuses

## Stage 5 — humaniq handoff (not implemented here)

- [x] 5.1 Inventory what decidiq holds and what humaniq already ships
- [x] 5.2 Write `humaniq-handoff.md` — adopt onboarding/offboarding, move terms, delete the rooster
- [x] 5.3 (cancelled 29 Nov 2026, FINISH-ORDER.md DECISIONS "configurable-types-domain-model 5.3/5.4 humaniq handoff" option (a): council seat onboarding is governance, not employment; decidiq keeps `OnboardingTraject`/`OffboardingTraject`, built and archived as member-onboarding on 24 Nov, and humaniq keeps Onboarding for employees. Nothing deleted, no humaniq proposal opened) ~~Open the proposal on humaniq's backlog, sequenced after `humaniq-rule-compliance-enforcement`~~
- [x] 5.4 (cancelled with 5.3, same decision: nothing is deleted) ~~Delete decidiq's `OnboardingTraject` / `OffboardingTraject` once humaniq accepts~~

## Cancelled

- [x] C.1 **`fractievoorzitter-fractie-koppeling`'s `Fractie` schema is cancelled.** A faction is a `GovernanceBody` with `bodyType: faction`; a faction leader is a `PositionHold`. Landing a `Fractie` schema would re-introduce the duplication ADR-006 retired.
