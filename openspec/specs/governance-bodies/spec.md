---
status: in-progress
status-note: In progress 2026-06-14 via popolo-decision-makers (ContactDetail Popolo schema added; Person + Membership become the governance-body decision-maker model per ADR-001/ADR-006). In progress 2026-06-14 via retire-board-portal (parallel Board schema + Board views retired per ADR-006; corporate boards become governance-body objects with bodyType=corporate-board and mode=corp labels). In progress 2026-08-19 via organisation-facet-composition (bodyType gains a `faction` value + new `parentBody` self-reference per ADR-006, so a faction is an ordinary GovernanceBody rather than the parallel schema the stale fractievoorzitter-fractie-koppeling draft proposed).
openspec-changes:
  - popolo-decision-makers
  - retire-board-portal
  - organisation-facet-composition
---

# governance-bodies Specification

## Purpose
Defines the GovernanceBody as the universal model for any decision-making body — municipal councils, associations, and corporate boards alike — carrying a workflowTemplate preset that governs its meeting lifecycle and a bodyType enum that absorbs corporate subtypes (supervisory-board, executive-board) so no separate Board schema is needed. People relate to a body through the Popolo Membership entity with typed multi-value ContactDetails, replacing the deprecated flat Participant model. The body detail page lists its scheduled and recent meetings and allows creating a meeting from the body regardless of mode.

## Requirements

### Requirement: REQ-GBD-001 — Governance body workflowTemplate property

The GovernanceBody entity SHALL include a `workflowTemplate` property (string, optional) that stores the governance domain preset key. Valid values: `legislative`, `association`, `corporate`, `operations`, `citizen`. This property determines which meeting lifecycle transitions are allowed for meetings of this body (see meeting-workflow spec). When it holds one of these keys it wins over the body's `domain` and `bodyType`. Without one, the template follows from the body's `domain` when that is a preset key, otherwise from the preset its `bodyType` names; this default is derived when a meeting's transitions are checked, not stored on the body.

**Entity property (ADR-000):**
| Property | Type | Required | Description |
|----------|------|----------|-------------|
| workflowTemplate | string | No | Domain preset key: legislative, association, corporate, operations, citizen |

@e2e exclude the preset a meeting's transitions follow, not a page; proven by tests/Unit/Service/MeetingDomainFromBodyTest.php (testABodyWithoutATemplateFollowsItsDomain, testAMeetingFollowsItsBodysChangedTemplate, and the workflowTemplate cases of testTheBodyPicksTheWorkflowPreset) (phpunit)

#### Scenario: REQ-GBD-001-S1 — Set workflowTemplate on body creation
- **GIVEN** the user creates a GovernanceBody with domain "legislative" and no workflowTemplate
- **WHEN** a meeting of that body checks its transitions
- **THEN** it follows the "legislative" preset, derived from the domain value

#### Scenario: REQ-GBD-001-S2 — Custom workflowTemplate override

@e2e exclude not built as written: workflowTemplate is a free string an admin may set, and no code or test ties a meeting's workflow preset to it here; no test can prove it until it is built

- **GIVEN** a GovernanceBody exists with domain "legislative" and workflowTemplate "legislative"
- **WHEN** the admin updates workflowTemplate to "association"
- **THEN** future meetings for this body follow the association workflow preset

### Requirement: REQ-GBD-002 — Governance body meetings section

The GovernanceBody detail page SHALL include a "Meetings" tab listing the body's meetings, newest first by `scheduledDate`, with the columns meeting title, type, date and status. The section is a manifest `object-list` widget over the `meeting` schema filtered on `governanceBody`, so meetings of other bodies never appear, and a row opens that meeting's detail page.

#### Scenario: REQ-GBD-002-S1 — Meetings listed on body detail page
@e2e tests/e2e/governance-body-meetings-section.spec.ts
- **GIVEN** GovernanceBody "Gemeenteraad Delft" has meetings in April and March, and another body has a meeting in May
- **WHEN** the user views the GovernanceBody detail page
- **THEN** the "Meetings" tab lists the April and March meetings, April first, and not the other body's meeting

#### Scenario: REQ-GBD-002-S2 — Navigate to meeting from body
@e2e tests/e2e/governance-body-meetings-section.spec.ts
- **GIVEN** the "Meetings" tab displays meeting "Vergadering april 2026"
- **WHEN** the user clicks the meeting row
- **THEN** the router navigates to `/meetings/{meetingId}`

### Requirement: REQ-GBD-003 — Meeting creation from governance body
The system MUST allow creating a `meeting` from a `governance-body` regardless of
mode. After retiring the board portal, a corporate board meeting is a universal
`meeting` linked to a `governance-body` (no `board-meeting` schema). A corporate
`meeting` seed and `minutes` seed are provided so the corporate scenario is
demonstrable on install.


#### Scenario: Pre-filled meeting from a corporate governance body

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/CorporateBodyScenariosRegisterTest.php (testASupervisoryBoardMeetsInTheUniversalMeeting: no board-meeting schema, a meeting referencing the body fits) (phpunit)

- GIVEN a `governance-body` with `bodyType=supervisory-board`
- WHEN a meeting is created from it
- THEN a universal `meeting` is created (no `board-meeting` schema is used)

#### Scenario: Corporate meeting + minutes seeded

@e2e exclude seed data, not a page; proven by tests/Unit/Settings/CorporateBodyScenariosRegisterTest.php (testTheCorporateSetSeedsTheBoardMeetingAndItsMinutes) (phpunit)

- GIVEN the register is imported on a clean instance
- WHEN meetings and minutes are listed
- THEN a `meeting` seed `rvc-vergadering-2025-q2` and a `minutes` seed `notulen-rvc-2025-q2` exist

### Requirement: REQ-GBD-010 — ContactDetail schema (popolo:ContactDetail)
The system MUST define a `ContactDetail` schema (`schemaType: popolo:ContactDetail`)
providing typed, multi-value contacts for a Person or GovernanceBody, mirroring the
ADR-000 ContactDetail field set: `type` (required enum: email, phone, fax, cell, address,
url), `value` (required), `label`, `note`, `validFrom`/`validUntil` (date-time).
ContactDetail MUST declare `x-openregister-relations` to `Person` and `GovernanceBody`
(each `many-to-one`).

@e2e exclude schema/register-shape assertion (relation resolution at the API layer) — no UI surface distinct from existing e2e coverage; no dedicated PHPUnit test exists for the ContactDetail relations either, but this is pure OpenRegister relation-resolution behaviour, not app UI.

#### Scenario: Typed multi-value contact for a person

@e2e exclude the schema is proven by tests/Unit/Settings/GovernanceBodiesRegisterScenarioTest.php (testAContactDetailBelongsToAPersonOrABody: a type from a closed list, a value, and a person reference) (phpunit); no test links two contact details to one person and resolves them

- GIVEN a Person exists
- WHEN two ContactDetails of type "email" and "phone" are linked to the Person
- THEN both resolve their `Person` relation and carry distinct `type`/`value`

#### Scenario: Contact linked to a governance body

@e2e exclude the schema is proven by tests/Unit/Settings/GovernanceBodiesRegisterScenarioTest.php (testAContactDetailBelongsToAPersonOrABody: a governanceBody reference) (phpunit); the relation resolving an address is OpenRegister's and not tested here

- GIVEN a GovernanceBody exists
- WHEN a ContactDetail of type "address" is linked to the GovernanceBody
- THEN it resolves its `GovernanceBody` relation

### Requirement: REQ-GBD-011 — Person + Membership as the governance-body decision-maker model
The system MUST relate people to a GovernanceBody through the Popolo `Membership` entity
(Person ↔ GovernanceBody), and MUST provide seeded ContactDetail demo data linked to
seeded Persons and GovernanceBodies. The flat `Participant` schema MUST NOT be used as
the canonical decision-maker model for new data (it is retained as a deprecated shim —
see `participant-crud`).

@e2e exclude seed-data/schema-shape assertion (decision-makers represented as Person+Membership, ContactDetails present after import) — no UI surface distinct from existing e2e coverage; verified structurally by the register's seed data, not a browser interaction. The related resolver logic is separately covered by tests/Unit/Service/ParticipantToPersonMembershipResolverTest.php.

#### Scenario: Body membership via Membership, not Participant
- GIVEN a GovernanceBody "Gemeenteraad Amsterdam"
- WHEN its decision makers are seeded
- THEN they are represented as `Person` + `Membership` records (not new `Participant` records)

#### Scenario: Seeded contact details
- GIVEN the register is imported on a clean instance
- WHEN ContactDetails are listed
- THEN at least one email, one phone, and one address ContactDetail exist, linked to a Person or GovernanceBody

### Requirement: REQ-GBD-012 — Corporate board is the universal governance-body (mode=corp)
A corporate board MUST be expressed as a `governance-body` with
`bodyType=supervisory-board` / `executive-board` (ADR-006) and mode=corp labels —
never a separate schema. The parallel `Board` / `BoardMember` schemas, the
`BoardList` / `BoardDetail` views, the `BoardCreateModal`, and the board-CRUD
controller/service are removed; board members are `Person` + `Membership`
(ADR-001, `popolo-decision-makers`). The corporate scenario is re-seeded on the
universal `governance-body`.

@e2e exclude schema/seed-data assertion — the "no Board/BoardMember schema exists" half is covered by tests/Unit/RegisterJsonTest.php::testAllSchemasExist; the "`raad-van-commissarissen-acme-bv` seed exists" and the bodyType-enum halves have no dedicated assertion (the enum content is covered separately by testGovernanceBodySchema, see the scenario below) — no UI surface for the schema-listing assertion itself.

#### Scenario: Corporate board uses the universal governance-body

@e2e exclude proven by tests/Unit/Settings/GovernanceBodiesRegisterScenarioTest.php (testACorporateBoardIsAGovernanceBody: no board or board-member schema, the supervisory-board body type, and the corporate profile seeds raad-van-commissarissen-acme-bv with that type) (phpunit)

- GIVEN the register is imported on a clean instance
- WHEN the schemas are listed
- THEN no `Board` or `BoardMember` schema exists
- AND a `governance-body` seed `raad-van-commissarissen-acme-bv` with `bodyType=supervisory-board` exists

#### Scenario: bodyType enum carries the corporate subtypes
- GIVEN the `GovernanceBody` schema
- WHEN its `bodyType` enum is inspected
- THEN it includes `supervisory-board` and `executive-board` (alongside the existing values)

@e2e exclude schema/register-shape assertion, covered by tests/Unit/RegisterJsonTest.php::testGovernanceBodySchema (asserts `supervisory-board` and `executive-board` are both members of the bodyType enum) — no UI surface.

### Requirement: REQ-GBD-013 — Faction is a GovernanceBody discriminator, not a parallel schema

A faction (fractie) MUST be represented as an ordinary `GovernanceBody` object with
`bodyType=faction` and a `parentBody` reference to the council/body it belongs to —
never as a separate `Fractie` schema. This is the ADR-006 mode/type-adaptation
mechanism ("Type discriminators — where a real subtype distinction exists, use an
enum field on the universal entity... not a new schema") applied to factions the
same way it was already applied to corporate boards (`bodyType=supervisory-board`,
REQ-GBD-012). The `GovernanceBody` schema MUST add:
- `bodyType` enum value `faction`, alongside the existing ten values.
- `parentBody` property (`type: string`, `format: uuid`, `$ref: GovernanceBody`,
  nullable) — the parent body a faction (or, generically, any sub-body) belongs to.
  Not restricted to `bodyType=faction`; any `GovernanceBody` MAY set it.

Members of a faction relate to it exactly as they relate to any other
`GovernanceBody` — via `Membership.governanceBody` pointing at the faction's own
object id, per REQ-GBD-011. No new relation schema is introduced for
faction membership.

#### Scenario: Faction is a bodyType value, not a new schema
- **GIVEN** the `GovernanceBody` schema
- **WHEN** its `bodyType` enum is inspected
- **THEN** it includes `faction` alongside the existing ten values
- **AND** no `Fractie` schema exists in the register

@e2e exclude schema/register-shape assertion, covered by tests/Unit/RegisterJsonTest.php::testGovernanceBodySchema (asserts `faction` is a member of the bodyType enum) — no dedicated assertion that a `Fractie` schema is absent, but no such schema was ever declared; no UI surface for this schema-listing assertion.

#### Scenario: A faction references its parent council via parentBody

@e2e exclude the schema is proven by tests/Unit/Settings/GovernanceBodiesRegisterScenarioTest.php (testAFactionNamesItsParentBody: the faction body type and a nullable parentBody reference to governance-body) (phpunit); the relation resolving to the parent object is OpenRegister's and not tested here

- **GIVEN** a `GovernanceBody` "Gemeenteraad Amsterdam" (`bodyType=legislative`)
- **WHEN** a `GovernanceBody` "GroenLinks-fractie" is created with `bodyType=faction`
  and `parentBody` set to the Gemeenteraad Amsterdam object id
- **THEN** `parentBody` resolves to the Gemeenteraad Amsterdam `GovernanceBody`

#### Scenario: Faction members use the same Membership relation as any other body
- **GIVEN** the "GroenLinks-fractie" `GovernanceBody` from the scenario above
- **WHEN** a raadslid's `Membership.governanceBody` is set to the faction's object id
- **THEN** that Membership resolves the faction as its `GovernanceBody`, identically
  to a Membership in a non-faction body

@e2e exclude schema/register-shape assertion (relation resolution at the API layer, no new relation mechanism introduced) — no dedicated e2e assertion opens a faction's own detail page and lists its Memberships distinctly from a non-faction body's; no UI surface beyond the existing Membership-listing pattern already exercised for non-faction bodies.

### Requirement: REQ-BMT-001 A membership records from when to when

The Members widget SHALL write a start date when a member is added and SHALL list past members with their start and end dates on request.

#### Scenario: The clerk sees who left the council
@e2e tests/e2e/bodies-membership-terms-contacts-and-factions.spec.ts
- GIVEN council member Anna was removed from the council on 1 June
- WHEN the clerk turns on Past members on the council page
- THEN Anna is listed with her start date and 1 June as end date

### Requirement: REQ-BMT-002 Contact details for members and bodies

The body page SHALL show and edit contact details (email, phone, address) for each member and for the body itself, stored as ContactDetail records.

#### Scenario: The clerk adds a phone number
@e2e tests/e2e/bodies-membership-terms-contacts-and-factions.spec.ts
- GIVEN council member Pieter has only an email address
- WHEN the clerk opens Contact details on his row and adds 06 12345678 as phone
- THEN the members table shows his phone number after a reload

### Requirement: REQ-BMT-003 Members belong to a faction with its own workspace

A membership SHALL reference its faction body, and a faction page SHALL offer the faction a shared Collectives workspace.

#### Scenario: A faction gets its workspace
@e2e tests/e2e/bodies-membership-terms-contacts-and-factions.spec.ts
- GIVEN the council has a faction Groen with three members
- WHEN a member of Groen opens the faction page
- THEN the page shows the faction workspace widget and the three members

### Requirement: REQ-TOS-001 A member's term is entered when the member is added

The Leden add and edit form on a body's page SHALL ask "Termijn begint" and "Termijn eindigt" and store them on the membership's `startDate` and `endDate`. "Termijn begint" MUST default to the start of the body's current term.

#### Scenario: adding a council member with a term

- GIVEN the Gemeenteraad with term 30 March 2026 to 29 March 2030
- WHEN the griffier adds Rachid Yilmaz through Lid toevoegen
- THEN the form shows Termijn begint filled with 30 March 2026
- AND after saving, Rachid's membership carries that start date and the end date the griffier entered

### Requirement: REQ-TOS-002 The step-down schedule lists every term that ends, soonest first

The body's page SHALL offer "Rooster van aftreden" under Meer > Functies en integriteit. The list MUST union the body's memberships and position holds whose end date falls in the chosen window, sorted by end date ascending, with name, position or "Lid", term number, end date and Herbenoembaar. The list MUST be computed on read; the system MUST NOT store a copy of it.

#### Scenario: a position term ends before a membership term
@e2e exclude The order of the schedule rows; proven by tests/vitest/stepDownSchedule.spec.js (lists a position term ending before a membership term first: the 2027-01-01 Plaatsvervanger hold precedes the 2030-03-29 membership line) (vitest)

- GIVEN Lars de Koning's membership ends on 29 March 2030
- AND his hold of Plaatsvervanger ends on 1 January 2027
- WHEN the griffier opens Rooster van aftreden with the window "alles"
- THEN the Plaatsvervanger line for 1 January 2027 is listed before the membership line for 29 March 2030


#### Scenario: nothing is stored
@e2e exclude a register property, not a page; proven by tests/Unit/Settings/TermOfOfficeRemindersRegisterTest.php (testTheScheduleIsNotStored: no step-down-schedule or term-of-office schema exists to store one) (phpunit)


- GIVEN the griffier opened the schedule
- WHEN the register is searched for a schedule object
- THEN none exists

### Requirement: REQ-TOS-003 Herbenoembaar follows the position's rules

For a position hold, Herbenoembaar MUST read "nee" when the position type is not reappointable, "laatste termijn" when the term number equals the position type's maximum consecutive terms, and "ja" otherwise.

#### Scenario: a treasurer in the last allowed term
@e2e exclude a property of the schedule's lines, not of a page; proven by tests/Unit/Service/StepDown/StepDownScheduleScenariosTest.php (testATreasurerInTheLastAllowedTerm: term 2 of a 2-term Penningmeester is last-term, worded Laatste termijn in Dutch) (phpunit)

- GIVEN position type Penningmeester allows 2 consecutive terms
- AND Joost Hendriks holds it in term 2
- WHEN the schedule is shown
- THEN Joost's line reads "laatste termijn"

### Requirement: REQ-TOS-004 The secretary is reminded before a term ends

The register SHALL declare a notification to the body's secretary group a number of days before a membership or position hold ends. The number of days MUST come from the body's `termReminderDays`, default 90.

#### Scenario: a reminder 90 days ahead
@e2e exclude a scheduled notification declared in the register, not a page; proven by tests/Unit/Settings/TermOfOfficeRemindersRegisterTest.php (testTheReminderFiresNinetyDaysBeforeTheEndDate, testTheReminderNamesExistingProperties, testTheReminderGoesToTheSecretariat: daily sweep, endDate within P90D, subject naming the end date, sent to the secretariat group) (phpunit)


- GIVEN a body without its own reminder setting
- AND a position hold ending on 1 January 2027
- WHEN the notification sweep runs on 3 October 2026
- THEN the body's secretary group gets one notice naming the holder, the position and the end date

### Requirement: REQ-TOS-005 Ended memberships show as former members without a write

A membership whose end date has passed MUST be listed under "Oud-leden" on the body's page and MUST NOT be listed under the current members. The system MUST NOT change the membership record when its term ends.

#### Scenario: a term passes

- GIVEN Sanne Mulder's membership ended yesterday
- WHEN the griffier opens the body's page
- THEN Sanne is listed under Oud-leden
- AND her membership record is unchanged

### Requirement: REQ-TOS-006 The step-down schedule exports as a dated document

The griffier SHALL be able to export a body's step-down schedule for the chosen window as a PDF. The export MUST take a publication date and MAY take a depublication date, MUST refuse a depublication date before the publication date, and MUST print both dates in the document header. The exported lines MUST equal the lines the schedule shows for that window. The export MUST NOT store a schedule or an export object; the publication and depublication dates exist only on the exported document.

#### Scenario: an export carries its publication dates
@e2e exclude a PDF export, not a page; proven by tests/Unit/Service/StepDown/StepDownScheduleTest.php (testExportCarriesDatesAndLinesAndStoresNothing: Commissie Ruimte, header shows 2027-01-15 and 2027-12-31, the rows equal the schedule's lines in order) (phpunit)

- GIVEN the Commissie Ruimte has two terms ending in the next 12 months
- WHEN the griffier exports the schedule with publication date 15 January 2027 and depublication date 31 December 2027
- THEN the PDF header shows both dates
- AND the PDF lists the same two lines in the same order as the schedule

#### Scenario: a depublication date before the publication date is refused

@e2e exclude a refusal of the export request, before anything is read; proven by tests/Unit/Service/StepDown/StepDownScheduleTest.php (testDepublicationBeforePublicationIsRefused) (phpunit)

- GIVEN the griffier exports with publication date 15 January 2027
- WHEN the depublication date is 1 January 2027
- THEN the export is refused with a message naming both dates

#### Scenario: an export stores nothing

@e2e exclude a property of the export service, not of a page; proven by tests/Unit/Service/StepDown/StepDownScheduleTest.php (testExportCarriesDatesAndLinesAndStoresNothing) (phpunit)

- GIVEN the griffier exported the schedule
- WHEN the register is searched for a schedule or export object
- THEN none exists

### Requirement: REQ-BCS-001 A body lists the competences it needs

A user in a body's signatory scope SHALL be able to create, edit and deactivate the body's competences, each with a name, a description and how many members should hold it. Other users SHALL be able to read them and SHALL NOT be able to change them.

#### Scenario: The secretary sets up the board profile

- GIVEN Jan de Vries is secretary of "Raad van Commissarissen Waterschap Amstel, Gooi en Vecht"
- WHEN Jan opens the body page, opens the "Composition" widget and adds "IT and cybersecurity" with one required holder
- THEN the competence exists for that body and appears as a column in the skills matrix

#### Scenario: A member cannot change the profile

@e2e exclude a server refusal; proven by tests/Unit/Service/MemberCompetenceServiceTest.php (testOnlyASignatoryChangesTheBodysCompetences: mark is refused, nothing saved) (phpunit)

- GIVEN Mark van den Berg is an ordinary member of the board
- WHEN Mark tries to edit the required holders of "Legal"
- THEN the change is refused and the competence is unchanged

### Requirement: REQ-BCS-002 A member's competences are recorded and confirmed

A member SHALL be able to record their own competence against their membership with a level (basic, experienced or expert); a signatory SHALL be able to record one for any member. Only a signatory SHALL be able to confirm a competence. Changing the level of a confirmed competence SHALL clear the confirmation.

#### Scenario: A member records and the chair confirms

- GIVEN Mark van den Berg is a member of the board
- WHEN Mark records "Water management" at level expert
- THEN the matrix shows "expert, unconfirmed" in his row
- AND after chair Janneke de Bruin confirms it, the cell shows "expert" and names her as confirmer

#### Scenario: A member cannot confirm their own competence

@e2e exclude an authorisation refusal in the service; proven by tests/Unit/Service/MemberCompetenceServiceTest.php (testTheMemberCannotConfirmTheirOwn) (phpunit)

- GIVEN Mark's unconfirmed competence
- WHEN Mark tries to confirm it
- THEN the confirm action is refused

### Requirement: REQ-BCS-003 The skills matrix shows where the body falls short

The "Composition" widget SHALL show a matrix of the body's current members against its active competences. Under each competence it SHALL show how many members hold it confirmed at level experienced or expert, against how many the body requires, and SHALL mark the competence "Gap" when fewer hold it.

#### Scenario: The board sees its gaps

@e2e tests/e2e/bodies-board-composition-skills-and-diversity.spec.ts
- GIVEN the seeded board with Finance and audit held by Janneke (expert, confirmed), Legal by Jan (experienced, confirmed), Water management by Mark (expert, unconfirmed) and nobody holding IT and cybersecurity
- WHEN any board member opens the "Composition" widget
- THEN "IT and cybersecurity" and "Water management" are marked "Gap"
- AND "Finance and audit" and "Legal" are not

### Requirement: REQ-BCS-004 The body sees its composition figures against its own targets

The "Composition" widget SHALL show the current members by gender, age band, nationality, independence and whether they sit from outside, as counts and shares, each with a "not recorded" count. A body SHALL be able to set targets as a minimum share for a value of a dimension, and the widget SHALL show each target as met or not met. The widget SHALL NOT list names per value.

#### Scenario: A gender target is met

@e2e tests/e2e/bodies-board-composition-skills-and-diversity.spec.ts
- GIVEN the board has three current members, one recorded as female and two as male, and a target of at least 0.33 female
- WHEN a board member opens the "Composition" widget
- THEN the gender figures show female 1 (33%), male 2 (67%), not recorded 0
- AND the target is shown as met

#### Scenario: Missing data is counted, not guessed

@e2e tests/e2e/bodies-board-composition-skills-and-diversity.spec.ts
- GIVEN one member has no birth date recorded
- WHEN the widget shows age bands
- THEN that member is counted under "not recorded" and in no age band

### Requirement: REQ-DRM-001 A position holder's remuneration is recorded per year

The app SHALL let the secretariat record, per position hold and year, a fixed annual fee, a fee per meeting, an expense allowance, the currency, the decision that set them, and whether the record is disclosed with a publication date. Only the secretariat and administrators SHALL read these records, except that anyone SHALL read a record that is disclosed and whose publication date has passed.

#### Scenario: The company secretary records the chair's fee

@e2e exclude a property of the merged register and seed, not of a page; proven by tests/Unit/Settings/CorporateBodyScenariosRegisterTest.php (testTheSecretaryRecordsTheChairsFeeOnTheHold) (phpunit)

- GIVEN the general meeting decided the supervisory board's fees for 2026
- WHEN the company secretary records 32000 EUR fixed and 1500 EUR expenses for the chair, linked to that decision
- THEN the record is saved and shows on the chair's position hold

#### Scenario: A member cannot read a colleague's pay
@e2e exclude the read rule is register configuration OpenRegister enforces; proven by tests/Unit/Settings/MandateRemunerationRegisterTest.php (testOnlyTheSecretariatReadsUndisclosedPay: neither authenticated nor public reads an undisclosed record) (phpunit)
- GIVEN the chair's record is not disclosed
- WHEN a member of the supervisory board lists remuneration
- THEN the chair's record is not returned

#### Scenario: Disclosed pay is public
@e2e exclude the read rule is register configuration OpenRegister enforces; proven by tests/Unit/Settings/MandateRemunerationRegisterTest.php (testOnlyTheSecretariatReadsUndisclosedPay: the public group reads a record once disclosed and its publicationDate has passed) (phpunit)
- GIVEN the chair's record is disclosed with publication date 30 April 2026
- WHEN an anonymous visitor reads it on 1 May 2026
- THEN the record is returned

### Requirement: REQ-DRM-002 The body page shows this year's remuneration and its total

The governance body page SHALL show the remuneration records of the current year and the total of their fixed fees, to readers allowed to read them.

#### Scenario: The secretary checks the board's cost
- GIVEN two records for 2026, of 32000 and 24000 EUR fixed
- WHEN the company secretary opens the supervisory board's page
- THEN she sees both records and a total of 56000 EUR

### Requirement: REQ-DRM-003 A position hold lists its remuneration over the years

The position hold page SHALL list that hold's remuneration records, newest year first.

#### Scenario: Two years of fees
@e2e exclude a reading of the page's declaration; proven by tests/vitest/holdRemunerationNewestFirst.spec.js (lists the hold's own remuneration records, newest year first: PositionHoldDetail's hold-remuneration list filters on the hold and sorts on year descending) (vitest)
- GIVEN the chair's hold has records for 2025 and 2026
- WHEN the company secretary opens the hold
- THEN 2026 is listed above 2025
