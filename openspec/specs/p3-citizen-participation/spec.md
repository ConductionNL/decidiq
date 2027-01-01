---
status: done
---

# p3-citizen-participation Specification

## Purpose
Opens governance processes to the public by letting citizens browse and cast votes on motions, join citizen panels, submit and vote on participatory budget proposals, and respond to public consultations and deliberation threads. The capability also provides a transparency portal with public decision search, meeting calendars, ORI and open-data exports, offline participation via QR-coded PDF forms, and GDPR-compliant citizen notification management, while enforcing governance-body isolation and excluding personally identifiable information from public responses.
## Requirements
### Requirement: Public active vote browsing
Residents SHALL find the motions they can advise on through decidiq's portal contribution, which lists published motions whose advisory vote is open (`citizenVotingAllowed: true` and `citizenVotingStatus: "open"`, REQ-CAV-001 in citizen-participation), with the motion title, voting method (`citizenVotingMethod`) and the motion's state. The list is read through OpenRegister as the signed-in resident; decidiq SHALL NOT serve an app-local `/api/citizens/...` read endpoint for it (citizen-participation: "the only anonymous read path is OR/OpenCatalogi's publication surface"). Staff-only motions (`citizenVotingAllowed: false`) SHALL NOT appear.

#### Scenario: Anonymous citizen views active votes
- **WHEN** a resident opens the portal's list of motions open for advice
- **THEN** it lists the published motions with `citizenVotingAllowed: true` whose advisory vote is open

#### Scenario: Closed vote excluded from active list
- **WHEN** the griffie has closed a motion's advisory vote (`citizenVotingStatus: "closed"`)
- **THEN** that motion is NOT offered for advice any more

#### Scenario: Staff-only motion excluded
- **WHEN** a motion has `citizenVotingAllowed: false`
- **THEN** it is NOT offered for advice, whoever asks

---

### Requirement: Authenticated citizen vote casting
The system SHALL let a signed-in resident cast a `CitizenVote` (`schema:VoteAction`) on a motion as an OpenRegister object (the portal's Give your advice on this motion action, REQ-CAV-002). Before the row is persisted decidiq SHALL refuse it, whatever path it arrives by (`PortalCreateOpenParentGuardListener` and `MotionAdviceGuard`), when the motion's advisory vote is not open, when the value is not `voor`, `tegen` or `onthoud`, or when the same resident already advised on that motion. The voter is the session's account, never a value the request claims. There is no app-local `/api/citizens/motions/{motionId}/votes` route.

#### Scenario: Citizen successfully casts a vote

@e2e exclude server-side guard on the stored row, the portal's create action has no decidiq screen; proven by tests/Unit/Listener/PortalCreateOpenParentGuardListenerTest.php (testMotionAdviceWhileOpenAllowed) and tests/Unit/Listener/MotionAdviceGuardTest.php (testRefusesAResidentVotingUnderAnotherVoterId, testAcceptsTheResidentAsHerselfAnAdminPaperVoteAndAWriteWithoutSession) (phpunit)

- **WHEN** a signed-in resident creates a citizen vote `{ "voteValue": "voor" }` on a motion whose advisory vote is open
- **THEN** the CitizenVote object is stored with the resident as voter

#### Scenario: Duplicate vote rejected

@e2e exclude server-side refusal before the row is persisted; proven by tests/Unit/Listener/PortalCreateOpenParentGuardListenerTest.php (testSecondMotionAdviceBySameResidentRejected) and tests/Unit/Listener/MotionAdviceGuardTest.php (testRefusesASecondVoteFromTheSameVoter) (phpunit)

- **WHEN** the same resident tries to cast a second vote on the same motion
- **THEN** the vote is refused with "You have already given your advice on this motion" and nothing is stored

#### Scenario: Vote rejected after deadline

@e2e exclude server-side refusal on any write path; proven by tests/Unit/Listener/PortalCreateOpenParentGuardListenerTest.php (testMotionAdviceWhenNotOpenRejected: closed, not-open and unset) (phpunit)

- **WHEN** a vote reaches OpenRegister for a motion whose advisory vote is not open (closed, or never opened)
- **THEN** it is refused and nothing is stored

#### Scenario: Unauthenticated vote attempt rejected
@e2e exclude a server-side refusal; proven by tests/Unit/Controller/ParticipationCitizenActionAuthorizationTest.php (testCastAdvisoryVoteRefusedWithoutASession: 401 and no vote is cast) (phpunit)
- **WHEN** a vote is sent without a signed-in Nextcloud session
- **THEN** it is refused (OpenRegister grants anonymous callers no `create` on CitizenVote)

---

### Requirement: Voting results with staff and citizen separation
When the griffie closes a motion's advisory vote, decidiq SHALL count the citizen votes on that motion and store the counts on the motion (`citizenAdviceFor`, `citizenAdviceAgainst`, `citizenAdviceAbstain`; `CitizenAdviceService::close`). The statutory VotingRound tally SHALL never count citizen votes; the motion page SHALL show the citizen counts apart from the council's voting round (REQ-CAV-003). Residents read the counts through the portal after closing. Individual voter identities SHALL NOT be part of any result. There is no app-local `/api/citizens/motions/{motionId}/votes/results` route.

#### Scenario: Results returned after voting closes
@e2e tests/e2e/motion-citizen-advice.spec.ts
- **WHEN** the advisory vote on a motion is closed
- **THEN** the motion carries the voor, tegen and onthoud counts of the citizen votes, separate from the VotingRound's own `votesFor`, `votesAgainst` and `votesAbstain`

#### Scenario: Voter identity excluded from results
@e2e tests/e2e/motion-citizen-advice.spec.ts
- **WHEN** the counts are read from the motion
- **THEN** they are three numbers; no `voterId` or other personal field is part of them

#### Scenario: Results unavailable before voting closes
@e2e tests/e2e/motion-citizen-advice.spec.ts
- **WHEN** the advisory vote is still open
- **THEN** the motion carries no citizen counts yet

---

### Requirement: Multi-method citizen voting support
The system SHALL support three voting methods configurable per motion via `citizenVotingMethod`: `simple` (Voor / Tegen / Onthoud), `weighted` (numeric weight allocation), and `ranked` (ordered preference list). The voting UI SHALL adapt to the configured method. Ranked-choice results SHALL be calculated server-side and included in the results response.

#### Scenario: Simple majority vote UI rendered
- **WHEN** a citizen views a motion with `citizenVotingMethod: "simple"`
- **THEN** the voting UI presents exactly three options: Voor, Tegen, Onthoud as radio buttons

#### Scenario: Ranked-choice vote accepted
- **WHEN** a citizen POSTs `{ "voteValue": ["optionA", "optionB", "optionC"] }` for a motion with `citizenVotingMethod: "ranked"`
- **THEN** HTTP 201 is returned and the ranked order is stored in `CitizenVote.voteValue`

---

### Requirement: Governance body isolation for citizen votes
The system SHALL enforce that a citizen can only cast votes on motions belonging to the governance body they are authorized for. Cross-body access SHALL be rejected at the per-object authorization layer using OpenRegister multi-tenancy.

#### Scenario: Cross-body vote attempt rejected
- **WHEN** an authenticated citizen from governance body A attempts to vote on a motion belonging to governance body B
- **THEN** HTTP 403 is returned

---

<!-- ============================================================ -->
<!-- Capability: citizen-panels                                   -->
<!-- Schema.org: schema:Organization (citizen advisory body)     -->
<!-- Popolo: Organization with classification=citizen-panel      -->
<!-- ============================================================ -->

### Requirement: Public citizen panel browsing
The system SHALL expose `GET /api/citizens/panels` returning all `CitizenPanel` objects with `statusLifecycle: "active"` for the relevant governance body. The response SHALL be accessible without authentication. Sensitive fields (internal notes, moderator email) SHALL be excluded from the public response.

#### Scenario: Anonymous user browses panels
- **WHEN** an unauthenticated GET is sent to `/api/citizens/panels`
- **THEN** HTTP 200 is returned with an array of active citizen panels including `name`, `description`, `scope`, `memberCount`, `termStart`, `termEnd`

#### Scenario: Inactive panels excluded
- **WHEN** a CitizenPanel has `statusLifecycle: "inactive"` or `termEnd` in the past
- **THEN** it is NOT included in the public panel listing

---

### Requirement: Panel membership request
The system SHALL allow an authenticated citizen to apply to join a panel via `POST /api/citizens/panels/{panelId}/join`. The request SHALL require Nextcloud authentication. The system SHALL create a membership relation on the CitizenPanel and send a confirmation notification. Staff SHALL be able to approve or reject applications via the governance management UI.

#### Scenario: Authenticated citizen applies to join a panel
- **WHEN** an authenticated citizen POSTs to `/api/citizens/panels/{panelId}/join`
- **THEN** HTTP 201 is returned, membership status is set to `"pending"`, and a confirmation notification is queued

#### Scenario: Duplicate application rejected
- **WHEN** a citizen already has an active or pending membership in the panel
- **THEN** HTTP 409 is returned

---

### Requirement: Panel feedback publication
The system SHALL expose `GET /api/citizens/panels/{panelId}/feedback` returning published feedback statements from panel members linked to decisions or motions. Feedback SHALL only be visible publicly after staff has marked it as published. Unpublished feedback items SHALL NOT appear in the public response.

#### Scenario: Published panel feedback returned
- **WHEN** an unauthenticated GET is sent to `/api/citizens/panels/{panelId}/feedback`
- **THEN** HTTP 200 is returned with an array of published feedback items including `title`, `content`, `publishedAt`, and any linked `relatedDecision`

#### Scenario: Unpublished feedback excluded
- **WHEN** a feedback item has not been marked published by staff
- **THEN** it does NOT appear in the public feedback response

---

### Requirement: Sanitized public panel roster
The system SHALL expose `GET /api/citizens/panels/{panelId}/members` returning a sanitized list of panel members. The public response SHALL include only `displayName` and `role`. Contact details, BSN, date of birth, and email SHALL be excluded from the public response.

#### Scenario: Public roster excludes PII
- **WHEN** an unauthenticated GET is sent to `/api/citizens/panels/{panelId}/members`
- **THEN** HTTP 200 is returned with member names and roles only; no email, phone, or address fields are present in the response

---

<!-- ============================================================ -->
<!-- Capability: participatory-budgeting                         -->
<!-- Schema.org: schema:Grant (ParticipatoryBudget),             -->
<!--             schema:Proposal (BudgetProposal)                -->
<!-- ============================================================ -->

### Requirement: Public budget and proposal browsing
`ParticipatoryBudget` and `BudgetProposal` objects SHALL be readable by the public through OpenRegister's object API once staff published them: the schemas' public-group `authorization.read` rule matches `publicationDate <= $now` (citizen-participation, "Result publication via OpenCatalogi and the RBAC published-predicate"). The public read SHALL include the lifecycle status. decidiq SHALL NOT serve app-local `/api/citizens/budgets[...]` read endpoints.

#### Scenario: Anonymous citizen views open budgets
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** an unauthenticated caller lists `participatory-budget` objects through the OpenRegister object API
- **THEN** HTTP 200 is returned and each published round includes `name`, `totalAmount`, `currency`, `submissionDeadline`, `votingDeadline`, `status`

#### Scenario: Proposals listed per budget
- **WHEN** an unauthenticated caller lists the published `budget-proposal` objects of a round through the OpenRegister object API
- **THEN** HTTP 200 is returned with proposals including `title`, `description`, `requestedAmount`, `category`, `status`, `votesFor`, `votesAgainst`

---

### Requirement: Budget proposal submission
The system SHALL allow authenticated citizens to submit `BudgetProposal` objects via `POST /api/participation/budgets/{budgetId}/proposals` during the submission phase (`ParticipatoryBudget.status = "submission"` and `submissionDeadline` not passed). The submitter SHALL be the session's account. The system SHALL validate that `requestedAmount` does not exceed `totalAmount`.

#### Scenario: Citizen submits a valid proposal
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** an authenticated citizen POSTs a valid proposal to `/api/participation/budgets/{budgetId}/proposals`
- **THEN** HTTP 201 is returned and a BudgetProposal object is created with `status: "submitted"` and the citizen as `submitter`

#### Scenario: Submission rejected after deadline
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** `submissionDeadline` has passed or `ParticipatoryBudget.status != "submission"`
- **THEN** HTTP 400 is returned with the static message "This budget round is not open for proposal submission" and nothing is created

#### Scenario: Oversized proposal rejected
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** `requestedAmount` exceeds `ParticipatoryBudget.totalAmount`
- **THEN** HTTP 422 is returned with a validation error naming `requestedAmount`

---

### Requirement: Budget proposal voting
The system SHALL allow authenticated citizens to vote on a validated budget proposal via `POST /api/participation/proposals/{proposalId}/vote` during the voting phase (`ParticipatoryBudget.status = "voting"` and `votingDeadline` not passed). Each citizen MAY vote on multiple proposals within a single budget. Staff validate proposals via `POST /api/participation/proposals/{proposalId}/validate` and move the round via `POST /api/participation/budgets/{budgetId}/transition`.

#### Scenario: Citizen votes on a proposal
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** an authenticated citizen POSTs `{ "value": "voor" }` within the voting phase
- **THEN** HTTP 201 is returned and `BudgetProposal.votesFor` is incremented

#### Scenario: Vote rejected outside voting phase
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** the budget `status` is not `"voting"` or `votingDeadline` has passed
- **THEN** HTTP 400 is returned with "Voting is closed for this budget round" and the tally is unchanged

---

### Requirement: Budget results visualization
When staff publish a closed round's results (`POST /api/participation/budgets/{budgetId}/publish`, `resultsPublished = true`), the system SHALL write a result summary with the proposal rankings, allocated amounts (top-ranked proposals funded greedily within `totalAmount`) and the total participation count, and set its `publicationDate`, so the public reads it through OpenRegister's published-predicate surface. There is no app-local `/api/citizens/budgets/{budgetId}/results` route.

#### Scenario: Results available after publication
- **WHEN** `ParticipatoryBudget.resultsPublished = true` and the public reads the round's result summary through OpenRegister
- **THEN** it holds the ranked proposals, each with `allocatedAmount` and whether it is funded

#### Scenario: Results withheld before publication

@e2e exclude no screen of its own, the public reads the round through OpenRegister; proven by tests/Unit/Settings/ParticipatoryBudgetResultsRegisterTest.php (testResultsWithheldBeforePublication: the only public read rule matches publicationDate <= now, and neither publicationDate nor resultsSummary has a default) and tests/Unit/Service/ParticipationPublicationServiceEdgesTest.php (testPublishBudgetResultsRoutesToTheBodysCatalog: publishing is what writes the summary and sets resultsPublished) (phpunit)

- **WHEN** `resultsPublished = false`
- **THEN** no published result summary exists, so the public reads none

---

<!-- ============================================================ -->
<!-- Capability: public-consultations                            -->
<!-- Schema.org: schema:Event (PublicConsultation),              -->
<!--             schema:DiscussionForumPosting (Deliberation)    -->
<!-- Akoma Ntoso: akomantoso:debate for deliberation threads     -->
<!-- ============================================================ -->

### Requirement: Public consultation browsing
Published `PublicConsultation` objects SHALL be readable by the public through OpenRegister's object API (public-group read rule on `publicationDate <= $now`), each with `title`, `description`, `submissionDeadline`, `status` and `submissionCount`. decidiq SHALL NOT serve an app-local `/api/citizens/consultations` endpoint.

#### Scenario: Active consultations listed

@e2e exclude a read through OpenRegister's object API, no decidiq screen; proven by tests/Unit/Settings/PublicConsultationRegisterTest.php (testActiveConsultationsListed: the shipped public read rule matches publicationDate <= now, with the listed fields) (phpunit)

- **WHEN** an unauthenticated caller lists `public-consultation` objects through the OpenRegister object API, sorted by `submissionDeadline` descending
- **THEN** HTTP 200 is returned with the published open and recently-closed consultations

---

### Requirement: Consultation feedback submission
The system SHALL allow citizens to submit feedback (a `ConsultationReaction`) on an open consultation via `POST /api/participation/consultations/{consultationId}/reactions` (signed in) or, when the consultation allows anonymous reactions, `POST /api/participation/public/consultations/{consultationId}/reactions` (rate-limited). After the `submissionDeadline` the system SHALL reject new submissions. Feedback becomes public only when staff approved it and published it (`POST /api/participation/reactions/{reactionId}/approve` and `.../publish`); the public reads it through OpenRegister's object API.

#### Scenario: Anonymous feedback submitted before deadline

@e2e exclude anonymous intake endpoint, no screen; proven by tests/Unit/Controller/ParticipationAnonymousReactionTest.php (testAnonymousReactionReturns201AndCarriesNoUserIdentity) and tests/Unit/Service/ReactionIntakeServiceTest.php (testAnonymousAlwaysPendingPseudonymous: moderationStatus pending) (phpunit)

- **WHEN** an unauthenticated POST with feedback content is sent to the public reaction intake of a consultation that allows anonymous reactions, before `submissionDeadline`
- **THEN** HTTP 201 is returned and the reaction enters the moderation queue

#### Scenario: Feedback submission rejected after deadline
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** the `submissionDeadline` has passed
- **THEN** HTTP 400 is returned with the static message "This consultation is not open for submissions" and nothing is created

#### Scenario: Published feedback visible after deadline
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** staff approved and published one reaction and approved but did not publish another, and the public lists the consultation's `consultation-reaction` objects through the OpenRegister object API
- **THEN** HTTP 200 is returned with the published reaction and without the unpublished one

---

### Requirement: Deliberation thread participation
The system SHALL expose `GET /api/citizens/deliberations/{deliberationId}/posts` and `POST /api/citizens/deliberations/{deliberationId}/posts` for threaded discussion. GET is public. POST is optionally authenticated. Nested replies SHALL be supported via `parentPostId` field. The Deliberation entity maps to `akomantoso:debate` for legislative deliberation contexts.

#### Scenario: Anonymous citizen reads deliberation thread
- **WHEN** an unauthenticated GET is sent to `/api/citizens/deliberations/{deliberationId}/posts`
- **THEN** HTTP 200 is returned with posts ordered by creation time, including `parentPostId` for nested replies

#### Scenario: Citizen posts to an open deliberation
- **WHEN** a POST is sent to a deliberation with `discussionStatus: "open"`
- **THEN** HTTP 201 is returned and `Deliberation.postsCount` is incremented

#### Scenario: Post rejected on closed deliberation
- **WHEN** a POST is sent to a deliberation with `discussionStatus: "closed"`
- **THEN** HTTP 400 is returned

---

### Requirement: Deliberation post moderation
The system SHALL allow authenticated staff members to moderate deliberation posts via `PUT /api/citizens/deliberations/{deliberationId}/posts/{postId}/moderate`. Moderated posts SHALL be hidden from the public view with a `[verwijderd door moderator]` placeholder. Only staff with the governance body admin role SHALL access moderation endpoints.

#### Scenario: Staff moderates a post
- **WHEN** an authenticated staff member PUTs `{ "moderated": true, "reason": "off-topic" }` to the moderation endpoint
- **THEN** HTTP 200 is returned and the post `content` is replaced with a placeholder in the public view

#### Scenario: Non-staff moderation attempt rejected
- **WHEN** a citizen attempts to access the moderation endpoint
- **THEN** HTTP 403 is returned

---

<!-- ============================================================ -->
<!-- Capability: citizen-dashboard                               -->
<!-- Schema.org: schema:WebPage (citizen dashboard)              -->
<!-- OCP: IUserSession for personalization                       -->
<!-- ============================================================ -->

### Requirement: Active participation opportunities overview
The `CitizenDashboard.vue` component SHALL display a summary of currently active participation opportunities: open citizen votes, active citizen panels, open budget submission/voting phases, and open public consultations. This view SHALL be accessible without authentication (showing governance-body-level opportunities); authenticated users MAY see personalized highlights.

#### Scenario: Anonymous citizen sees active opportunities
- **WHEN** an unauthenticated user visits `/citizens/dashboard`
- **THEN** the dashboard displays counts and links for: active votes, active panels, open budgets, open consultations

#### Scenario: Authenticated citizen sees personalized dashboard
- **WHEN** an authenticated citizen visits `/citizens/dashboard`
- **THEN** the dashboard additionally shows panel invitations, their past votes, and budget proposals they submitted

---

### Requirement: Participation history for authenticated citizens
The system SHALL provide authenticated citizens with a personal participation history panel on the dashboard showing: past CitizenVote objects cast, BudgetProposal objects submitted, and consultations responded to, with links to the relevant governance item.

#### Scenario: Participation history displayed
- **WHEN** an authenticated citizen views their dashboard
- **THEN** a "Mijn participatie" panel lists their CitizenVote records, BudgetProposal submissions, and consultation responses in reverse chronological order

---

### Requirement: In-app notification center
The citizen dashboard SHALL include a notification center showing unread Notification objects (`channel: "inapp"`) for the authenticated citizen. Citizens SHALL be able to dismiss notifications and navigate to the linked governance item. Unread count SHALL be visible in the navigation.

#### Scenario: Unread notifications shown
- **WHEN** an authenticated citizen views the dashboard
- **THEN** unread in-app notifications are shown with count badge; each notification includes `subject`, `content`, and a link to the relevant item

#### Scenario: Notification dismissed
- **WHEN** a citizen dismisses a notification
- **THEN** the notification `status` is updated to `"read"` via a PATCH call and disappears from the unread list

---

<!-- ============================================================ -->
<!-- Capability: transparency-portal                             -->
<!-- Schema.org: schema:WebPage (transparency portal)            -->
<!-- ORI: /api/ori/v1/decisions (ADR-003 extension)             -->
<!-- Woo compliance: public access to governance information     -->
<!-- ============================================================ -->

### Requirement: Published decision search
The system SHALL expose `GET /api/citizens/decisions` returning only `Decision` objects with `isPublished: "public"`. The endpoint SHALL support filtering by `decisionDate` (date range), `outcome`, and full-text search on `title` and `text`. No authentication required. The response SHALL map to ORI Decision fields as defined in ADR-003.

**ORI field mappings:** `title` → `name`, `decisionDate` → `date`, `outcome` → `result`, `legalBasis` → `classification`.

#### Scenario: Anonymous search returns only public decisions
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** an unauthenticated GET is sent to `/api/citizens/decisions?q=windmolens`
- **THEN** HTTP 200 is returned with only decisions where `isPublished: "public"` matching the search term

#### Scenario: Internal decisions excluded
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** a decision has `isPublished: "internal"` or `isPublished: "confidential"`
- **THEN** it does NOT appear in the public decisions endpoint response

#### Scenario: Date range filter applied
- **WHEN** GET `/api/citizens/decisions?from=2026-01-01&to=2026-12-31` is called
- **THEN** only public decisions with `decisionDate` within that range are returned

---

### Requirement: Public meeting calendar
The system SHALL expose `GET /api/citizens/meetings/calendar` returning only `Meeting` objects (read from CalDAV per ADR-002) where `isPublic: true`. Each entry SHALL include meeting `title`, `scheduledDate`, `endDate`, `location`, `meetingType`, and links to published agenda and minutes (if available). No authentication required.

**ORI field mappings:** `title` → `name`, `scheduledDate` → `start_date`, `location` → `location` (Popolo Event).

#### Scenario: Public meeting calendar returned
- **WHEN** an unauthenticated GET is sent to `/api/citizens/meetings/calendar`
- **THEN** HTTP 200 is returned with upcoming meetings where `isPublic: true`, sorted by `scheduledDate` ascending

#### Scenario: Non-public meetings excluded
- **WHEN** a Meeting has `isPublic: false`
- **THEN** it does NOT appear in the public calendar

#### Scenario: Published agenda linked
- **WHEN** a public meeting has a published agenda
- **THEN** the calendar response includes `agendaUrl` linking to `GET /api/citizens/meetings/{meetingId}/agenda`

---

### Requirement: ORI API public access for decisions
The system SHALL expose `GET /api/ori/v1/decisions` per ADR-003 endpoint structure, serializing public Decision objects in ORI-compatible JSON-LD format. The endpoint SHALL be unauthenticated and SHALL only include decisions where `isPublished: "public"`.

#### Scenario: ORI decisions endpoint returns public decisions
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** an unauthenticated GET is sent to `/api/ori/v1/decisions`
- **THEN** HTTP 200 is returned with decisions serialized in ORI JSON-LD format, each including `@type: "Motion"` and all required ORI fields

#### Scenario: Non-public decisions excluded from ORI endpoint
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** a decision has `isPublished != "public"`
- **THEN** it is NOT included in the ORI decisions response

---

### Requirement: Open data export
The transparency portal SHALL offer downloadable exports of public governance data. `GET /api/citizens/decisions/export` SHALL return a CSV or JSON download of all public decisions. `GET /api/citizens/meetings/export` SHALL return a CSV or JSON download of public meeting records. Format is controlled by an `Accept` header (`text/csv` or `application/json`).

#### Scenario: CSV export of public decisions
- **WHEN** `GET /api/citizens/decisions/export` is called with `Accept: text/csv`
- **THEN** HTTP 200 is returned with `Content-Type: text/csv` and a downloadable CSV including all public decisions

---

<!-- ============================================================ -->
<!-- Capability: offline-participation                           -->
<!-- Accessibility: WCAG 2.1 AA, PDF/UA tagged PDF              -->
<!-- ============================================================ -->

### Requirement: PDF voting form generation with QR code
The system SHALL generate accessible PDF voting forms via `GET /api/citizens/forms/vote/{motionId}.pdf` for motions with `citizenVotingAllowed: true`. Each PDF SHALL include: motion title, description, voting options, and a QR code linking to the digital voting page. PDFs SHALL be tagged (PDF/UA) for screen reader accessibility.

#### Scenario: Voting PDF generated for public motion

@e2e exclude spec drift, not built: appinfo/routes.php has no `/api/citizens/forms/vote/{motionId}.pdf` route and lib/ has no PDF form generator, so there is no tagged PDF to assert
- **WHEN** `GET /api/citizens/forms/vote/{motionId}.pdf` is called for a motion with `citizenVotingAllowed: true`
- **THEN** HTTP 200 is returned with `Content-Type: application/pdf` and a tagged PDF containing the motion details and QR code

#### Scenario: PDF rejected for non-citizen-voting motion

@e2e exclude spec drift, not built: the voting-form PDF route does not exist (see the first PDF scenario), so there is no 404 for a motion without `citizenVotingAllowed` to assert
- **WHEN** `citizenVotingAllowed: false` on the motion
- **THEN** HTTP 404 is returned

---

### Requirement: QR code scanning and form prefill
The citizen portal SHALL provide a QR code scanning page at `/citizens/scan` that reads a QR code from a downloaded form and redirects the citizen to the pre-filled digital voting or proposal form. The system SHALL use `QrCodeService` to generate and validate QR codes. QR codes SHALL include an HMAC signature to prevent forgery and SHALL expire 30 days after generation.

#### Scenario: Valid QR code scanned

@e2e exclude spec drift, not built: lib/ has no `QrCodeService` and no `/citizens/scan` page, so there is no QR payload to redirect or prefill from
- **WHEN** a citizen scans a valid, unexpired QR code
- **THEN** they are redirected to the corresponding digital form with fields pre-populated from the QR payload

#### Scenario: Expired QR code rejected

@e2e exclude spec drift, not built: lib/ has no `QrCodeService`, so no HMAC-signed QR code with a 30-day expiry exists to reject
- **WHEN** a QR code older than 30 days is scanned
- **THEN** the citizen is shown an error page indicating the form has expired with instructions to download a new form

---

### Requirement: Offline submission import
The system SHALL provide `POST /api/citizens/submissions/import` allowing staff to upload scanned paper form images. The `OfflineSubmissionImporter` SHALL parse the form data (via OCR or structured QR payload), display a staff review preview, and — upon staff confirmation — create the corresponding digital object (CitizenVote, BudgetProposal) in OpenRegister with `notes` recording the offline origin.

#### Scenario: Staff imports a scanned voting form

@e2e exclude spec drift, not built: appinfo/routes.php has no `/api/citizens/submissions/import` route and lib/ has no `OfflineSubmissionImporter`, so there is no parsed preview to assert
- **WHEN** staff POSTs a scanned form image to `/api/citizens/submissions/import`
- **THEN** HTTP 200 is returned with parsed form data for staff preview; no vote is recorded until staff confirms

#### Scenario: Staff confirms offline submission

@e2e exclude spec drift, not built: the offline import route and `OfflineSubmissionImporter` do not exist, so no CitizenVote is created with the paper-form note
- **WHEN** staff confirms the parsed data via `POST /api/citizens/submissions/import/confirm`
- **THEN** a CitizenVote is created with `notes: "Ingediend via papieren formulier"` and `isProxy: false`

---

<!-- ============================================================ -->
<!-- Capability: citizen-notifications                           -->
<!-- Schema.org: schema:Message (Notification entity)           -->
<!-- GDPR: explicit opt-in, single-click unsubscribe            -->
<!-- OCP: IMailer, IEventDispatcher                             -->
<!-- ============================================================ -->

### Requirement: Notification preference management
The system SHALL provide authenticated citizens with endpoints to manage notification preferences: `GET /api/citizens/notifications/preferences` and `PUT /api/citizens/notifications/preferences`. Preferences SHALL control channel (email, inapp) and notification type (vote_opened, panel_invitation, budget_submission_open, consultation_deadline, vote_closing_soon). Preferences SHALL be stored as OpenRegister metadata on the citizen's Notification objects.

#### Scenario: Citizen retrieves preferences
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** an authenticated citizen calls `GET /api/citizens/notifications/preferences`
- **THEN** HTTP 200 is returned with current channel and type preference settings

#### Scenario: Citizen updates preferences
- **WHEN** an authenticated citizen PUTs `{ "email": false, "inapp": true, "types": ["vote_opened"] }`
- **THEN** HTTP 200 is returned and subsequent notifications respect the updated preferences

---

### Requirement: Notification delivery triggers
The `NotificationService` SHALL dispatch notifications for the following events using `IEventDispatcher`: vote opened (`vote_opened`), vote closing within 24 hours (`vote_closing_soon`), panel invitation (`panel_invitation`), budget submission phase opened (`budget_submission_open`), and consultation deadline approaching within 48 hours (`consultation_deadline`). Email delivery SHALL use Nextcloud `IMailer`. In-app delivery SHALL create Notification objects in OpenRegister.

#### Scenario: Vote-opened notification dispatched
- **WHEN** a VotingRound for a `citizenVotingAllowed` motion opens
- **THEN** all opted-in citizens of that governance body receive a `vote_opened` notification via their preferred channels

#### Scenario: Email notification delivered
- **WHEN** a notification is dispatched for a citizen with `email: true` preference
- **THEN** `IMailer::send()` is called with the notification `subject` and `content`

---

### Requirement: GDPR-compliant notification unsubscribe
The system SHALL include a one-click unsubscribe link in all email notifications. Clicking the unsubscribe link SHALL disable all email notifications for the recipient without requiring authentication. The unsubscribe action SHALL be logged in OpenRegister audit trail per Woo requirements. No PII SHALL be stored in notification logs.

#### Scenario: One-click unsubscribe from email
- **WHEN** a citizen clicks the unsubscribe link in a notification email (no login required)
- **THEN** all email notifications are disabled for that recipient and a confirmation page is shown

#### Scenario: Unsubscribe action logged
- **WHEN** the unsubscribe action is completed
- **THEN** the event is recorded in the OpenRegister `auditTrail` of the recipient's notification preference object

#### Scenario: No PII in notification logs
- **WHEN** any Notification object is created or updated
- **THEN** the `auditTrail` entry does NOT contain BSN, date of birth, or residential address fields

---

### Requirement: Meeting public visibility flag
The `Meeting` entity (stored as CalDAV VEVENT per ADR-002) SHALL support an `isPublic` boolean property stored as `X-DECIDESK-PUBLIC` X-property. When `isPublic: true`, the meeting's agenda (if published), minutes (if published), and recording URL (if available) SHALL be visible in the public transparency portal without authentication. When `isPublic: false` (default), the meeting remains staff-only. Governance bodies MAY configure a default publication policy.

The `Meeting` schema definition in `decidesk_register.json` SHALL include `isPublic` as an optional boolean field without a schema default, so that a meeting created without a value can take its governance body's policy; an absent value reads as `false` everywhere. The `GovernanceBody` schema SHALL include an optional `publishingPolicy` (`public` | `staff`). The CalDAV wrapper object in OpenRegister SHALL store `isPublic` for relational query purposes.

#### Scenario: Public meeting appears in citizen calendar
- **WHEN** a meeting has `isPublic: true` and its `scheduledDate` is in the future
- **THEN** it appears in `GET /api/citizens/meetings/calendar` response

#### Scenario: Non-public meeting hidden from citizens

@e2e exclude a server-side visibility rule; the anonymous meeting surface is the public ORI events feed (there is no /api/citizens/ route). Proven by tests/Unit/Service/OriMeetingVisibilityTest.php (testAMeetingNotMarkedPublicIsWithheld: isPublic false, absent or not a boolean is withheld in any state) and tests/Unit/Controller/OriControllerTest.php (testEventsListsPublicMeetingsLeftDraft: the list asks only for isPublic true; testShowEventByTheSameRule: a non-public meeting by id answers 404) (phpunit)

- **WHEN** a meeting has `isPublic: false` (or the field is absent on an existing meeting)
- **THEN** it does NOT appear in any `/api/citizens/` endpoint

#### Scenario: Existing meetings default to non-public

@e2e exclude a server-side visibility rule; proven by tests/Unit/Service/OriMeetingVisibilityTest.php (testAMeetingNotMarkedPublicIsWithheld: a meeting with no isPublic field is withheld, so an upgraded meeting stays staff-only) (phpunit)

- **WHEN** Decidiq is upgraded and existing Meeting objects have no `isPublic` field
- **THEN** those meetings behave as `isPublic: false` (staff-only) — no change in behavior

#### Scenario: Governance body sets default publication policy

@e2e exclude a create-time default filled server-side, no screen of its own; proven by tests/Unit/Listener/MeetingDefaultsListenerTest.php (testAPublicBodyMakesANewMeetingPublic) (phpunit)

- **WHEN** a governance body configures `publishingPolicy: "public"` in GovernanceBody settings
- **THEN** new meetings created for that body default to `isPublic: true`

#### Scenario: An entered public flag wins over the body's policy

@e2e exclude a create-time default filled server-side, no screen of its own; proven by tests/Unit/Listener/MeetingDefaultsListenerTest.php (testAnEnteredFlagOrAStaffBodyKeepsTheMeetingAsIs) (phpunit)

- **WHEN** staff create a meeting for a body with `publishingPolicy: "public"` and enter `isPublic: false`
- **THEN** the meeting is saved with `isPublic: false`

---

<!-- ============================================================ -->
<!-- Modified capability: motion-and-voting                      -->
<!-- BREAKING: adds citizenVotingAllowed + citizenVotingMethod   -->
<!--           to Motion entity                                  -->
<!-- Default: false — existing motions unaffected               -->
<!-- Schema.org: opengov:Motion (existing)                      -->
<!-- ============================================================ -->

### Requirement: Citizen voting configuration on motions
The `Motion` entity SHALL support two new optional fields: `citizenVotingAllowed` (boolean, default `false`) and `citizenVotingMethod` (string enum: `simple` | `weighted` | `ranked`, optional; only meaningful when `citizenVotingAllowed: true`). When `citizenVotingAllowed: true`, the motion is eligible for an advisory vote by residents, which the griffie opens and closes (REQ-CAV-001 in citizen-participation) and residents cast as CitizenVote objects ("Authenticated citizen vote casting" above). The voting results page SHALL display separate tabs for staff votes (from VotingRound) and citizen votes (from CitizenVote objects).

The `Motion` schema definition in `decidesk_register.json` SHALL be updated to include both fields. Existing motions without these fields SHALL default to `citizenVotingAllowed: false`.

#### Scenario: Motion enabled for citizen voting
@e2e tests/e2e/motion-citizen-advice.spec.ts
- **WHEN** staff sets `citizenVotingAllowed: true` and `citizenVotingMethod: "simple"` on a motion
- **THEN** the griffie can open its advisory vote, after which it is offered to residents for advice and they can cast CitizenVote objects

#### Scenario: Existing motions unaffected by upgrade
@e2e tests/e2e/motion-citizen-advice.spec.ts
- **WHEN** Decidiq is upgraded and existing Motion objects have no `citizenVotingAllowed` field
- **THEN** those motions behave as `citizenVotingAllowed: false` — citizens cannot vote on them

#### Scenario: Voting results show separate tabs
- **WHEN** a motion has both a VotingRound with Vote objects and CitizenVote objects
- **THEN** the results endpoint returns both `staffVotes` and `citizenVotes` objects plus a `combined` summary

#### Scenario: citizenVotingMethod defaults to simple
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** `citizenVotingAllowed: true` is set without specifying `citizenVotingMethod`
- **THEN** the system uses `"simple"` (Voor / Tegen / Onthoud) as the default voting method

---

<!-- ============================================================ -->
<!-- Modified capability: decisions                              -->
<!-- BREAKING: replaces isPublished boolean with enum           -->
<!-- Values: internal | public | confidential                   -->
<!-- Default: internal — existing decisions unaffected          -->
<!-- ORI: public decisions exposed at /api/ori/v1/decisions     -->
<!-- ============================================================ -->

### Requirement: Decision publication status
The `Decision` entity SHALL support `isPublished` as an enum field with three values: `internal` (staff-only, default), `public` (visible in transparency portal and ORI API), and `confidential` (explicitly restricted; hidden from all non-authenticated users including staff from other bodies). The previous `isPublished` boolean field (if present from Phase 2) SHALL be migrated: `true` → `public`, `false` → `internal`.

When `isPublished: "public"`, the decision SHALL appear in:
- `GET /api/citizens/decisions` (transparency portal search)
- `GET /api/ori/v1/decisions` (ORI API endpoint per ADR-003)

The `Decision` schema definition in `decidesk_register.json` SHALL be updated to use the enum type. A repair-step migration SHALL convert any existing boolean `isPublished` values to the corresponding enum string.

**ORI field mapping:** `isPublished: "public"` → included in ORI output; `internal` / `confidential` → excluded.

#### Scenario: Public decision appears in transparency portal
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** a decision has `isPublished: "public"`
- **THEN** it appears in `GET /api/citizens/decisions` and `GET /api/ori/v1/decisions`

#### Scenario: Internal decision hidden from citizens
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** a decision has `isPublished: "internal"` (or the field is absent on an existing decision)
- **THEN** it does NOT appear in any `/api/citizens/` or `/api/ori/v1/` endpoint

#### Scenario: Confidential decision excluded from all public endpoints
- **WHEN** a decision has `isPublished: "confidential"`
- **THEN** it is excluded from `/api/citizens/decisions`, `/api/ori/v1/decisions`, and all staff endpoints outside the originating governance body

#### Scenario: Boolean migration executed correctly
- **WHEN** the repair-step migration runs on an existing Decision with `isPublished: true`
- **THEN** the field value is updated to `"public"` without data loss

#### Scenario: Existing decisions default to internal on upgrade
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- **WHEN** Decidiq is upgraded and an existing Decision has no `isPublished` field
- **THEN** it behaves as `isPublished: "internal"` — no change in behavior for staff workflows

### Requirement: Consultation supertype with consultationType
The system SHALL treat `PublicConsultation` as a supertype distinguished by a stored, queryable
`consultationType` enum (`citizen-participation` | `market-consultation` | `tender` | `idea-box` |
`participatory-budget`), so that all consultation kinds reuse one list + detail surface filtered by
type. Existing consultations without a value SHALL be treated as `citizen-participation`.
Type-specific fields are optional and additive; no shared field is removed.

#### Scenario: Default type for legacy consultations
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- GIVEN a `PublicConsultation` created before this change with no `consultationType`
- WHEN it is read or listed
- THEN it is treated as `consultationType = citizen-participation` and renders unchanged.

#### Scenario: Filtering by type returns only that type
@e2e tests/e2e/p3-citizen-participation/hub.spec.ts
- GIVEN consultations of several `consultationType` values
- WHEN the Consultations list is filtered to `tender`
- THEN only consultations with `consultationType = tender` are returned (server-side filter on the
  stored field, no client derivation).

### Requirement: Single Consultations hub with in-bar type filters
The system SHALL present engagement under ONE top-level "Consultations" navigation entry whose index
offers in-action-bar quick-filter tabs to switch between `All` and each consultation type
(`Citizen participation`, `Market consultations`, `Tenders`, `Idea box`, `Participatory budgets`).
The separate top-level "Participation" and "Participatory budgets" leaves SHALL NOT appear as
top-level peers (Participatory budgets becomes the `participatory-budget` type view inside the hub).
The "Moderation queue" leaf is retained (see the hub-wide moderation requirement).

#### Scenario: One engagement entry in the menu
@e2e tests/e2e/p3-citizen-participation/menu.spec.ts
- GIVEN the app navigation
- WHEN it renders
- THEN there is a single "Consultations" entry (id `Consultations`, labelled "Public consultations";
  the menu layout nests it under Decisions), the separate "Participation" and "Participatory
  budgets" leaves are gone, and "Moderation queue" remains as its own leaf (the menu layout parks it
  in the settings foldout).

#### Scenario: Type tabs live in the action bar
@e2e tests/e2e/p3-citizen-participation/hub.spec.ts
- GIVEN the Consultations index
- WHEN it renders
- THEN the type quick-filters (including `Participatory budgets`) render inside the action bar (not
  as a separate row), and selecting a tab re-fetches the list with the merged `consultationType`
  filter.

### Requirement: Tender scope boundary (publish, manage, award only)
For `consultationType = tender`, the system SHALL own only **publishing** the tender, **managing the
responses**, and recording the **award decision** (`awardedTo`). The system SHALL NOT provide tender
*authoring* (owned by procest) nor bidder *response/submission* authoring (owned by pipelinq, the
CRM); a tender consultation MAY link back to the procest process that authored it and reference
pipelinq-sourced responses where present.

#### Scenario: Award is recorded as a decision outcome
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- GIVEN a `tender` consultation in `evaluation`
- WHEN staff record the winning party
- THEN `awardedTo` is set and the status advances to `awarded`, treated as a decision outcome.

#### Scenario: Authoring and bidding are out of scope

@e2e exclude a property of the shipped schema, not of a page; proven by tests/Unit/Settings/PublicConsultationRegisterTest.php (testAuthoringAndBiddingAreOutOfScope) (phpunit)

- GIVEN a tender consultation
- WHEN a user looks for tender-document authoring or bid submission
- THEN decidiq does not provide them; the schema carries a `procestProcessRef` link-back field for
  the procest authoring process (rendering the link-out + surfacing pipelinq responses is a
  documented follow-up).

### Requirement: Hub-wide moderation queue retained
In addition to the per-consultation Reactions tab, the system SHALL retain a hub-wide "Moderation
queue" view listing all `pending` `ConsultationReaction`s across every consultation, using the same
`ConsultationReactionsTab` moderation component and approve/reject endpoints.

#### Scenario: Cross-consultation pending list
@e2e tests/e2e/p3-citizen-participation/hub.spec.ts
- GIVEN pending reactions on several consultations
- WHEN a staff user opens the Moderation queue
- THEN all pending reactions across consultations are listed and can be approved/rejected with the
  same component used on the detail tab.

### Requirement: Participatory budget as a consultation type
The system SHALL model participatory budgets as `consultationType = participatory-budget` on the
Consultation supertype, with optional fields `budgetCeiling`, `currency`, `votingMethod`,
`proposalDeadline`, `votingDeadline`. Budget proposals SHALL be expressible as
`ConsultationReaction`s carrying a proposal shape (`proposalTitle`, `proposalAmount`, `voteCount`).
The legacy `ParticipatoryBudget`/`BudgetProposal` schemas and their `BudgetRounds` page SHALL be
retained as a transitional surface reachable from the hub; folding existing legacy data into the
supertype is a documented follow-up migration (no hard deletion of legacy data in this change).

#### Scenario: Budget round appears in the hub
@e2e tests/e2e/p3-citizen-participation/hub.spec.ts
- GIVEN a participatory-budget consultation
- WHEN the Consultations hub is filtered to `Participatory budgets`
- THEN it appears with its `budgetCeiling`/`currency`, and the filter additionally deep-links to the
  retained BudgetRounds view for the legacy budget flow.

#### Scenario: Legacy budget data stays usable during transition
@e2e tests/e2e/p3-citizen-participation/hub.spec.ts
- GIVEN budget rounds created under the legacy `ParticipatoryBudget`/`BudgetProposal` model
- WHEN a user opens the retained BudgetRounds view from the hub
- THEN the legacy budget data is fully readable/usable and is not hard-deleted; a follow-up migration
  will fold it into `consultationType = participatory-budget` consultations.

### Requirement: In-context reaction moderation on the consultation detail
The consultation detail page SHALL include a Reactions tab listing that consultation's
`ConsultationReaction`s with inline approve/reject for staff, using the existing approve/reject
endpoints. A reaction's `moderationStatus` SHALL gate its visibility and its contribution to
`submissionCount` exactly as today.

#### Scenario: Moderate a reaction from the consultation it belongs to
@e2e tests/e2e/p3-citizen-participation/hub.spec.ts
- GIVEN a staff user on a consultation detail with a `pending` reaction
- WHEN they approve it from the Reactions tab
- THEN the reaction's `moderationStatus` becomes `approved` and it counts toward results — without
  leaving the consultation detail.

#### Scenario: Reject requires a reason
@e2e tests/e2e/p3-citizen-participation/hub.spec.ts
- GIVEN a staff user rejecting a reaction from the Reactions tab
- WHEN they confirm
- THEN a rejection reason is required and stored on the reaction, mirroring the prior queue behaviour.

### Requirement: Per-type consultation lifecycle
Each `consultationType` SHALL define its `status` via declarative `x-openregister-lifecycle` with
stored, queryable states: citizen-participation (`draft → open → closed → results-published`),
market-consultation (`… → report-published`), tender (`draft → published → questions → submission →
evaluation → awarded`), idea-box (`draft → open → closed`, reactions vote-countable),
participatory-budget (`draft → proposals-open → voting → closed → results-published`).

#### Scenario: Tender phase progression
@e2e tests/e2e/p3-citizen-participation/api.spec.ts
- GIVEN a `tender` consultation in `published`
- WHEN staff advance it
- THEN it moves through `questions → submission → evaluation → awarded`, each a stored status that
  drives the list badge and filters.

### Requirement: Staff set up a citizen panel with fixed members and a term

Staff SHALL be able to create a citizen panel as a governance body of type citizen panel, with a term start and end date and a fixed list of members, each member with the date they joined and the date they left.

#### Scenario: Staff create a panel for one year

@e2e tests/e2e/p3-citizen-participation/citizen-panel.spec.ts
- **WHEN** a staff member creates the body "Climate panel 2027" of type citizen panel with a term from 1 January to 31 December 2027 and adds twelve members
- **THEN** the panel is stored with that term and those twelve members
- **AND** the panel's page shows the term and the member list
