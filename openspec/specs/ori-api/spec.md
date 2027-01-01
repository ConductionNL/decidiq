---
status: done
status-note: In progress 2026-06-14 via unify-decision-supertype (ORI Motion serialization sourced from decisionType=motion decisions per ADR-003/ADR-005; endpoint path and response shape unchanged).
openspec-changes:
  - unify-decision-supertype
  - popolo-decision-makers
  - ori-anonymous-visibility
---

# ori-api Specification

## Purpose
Exposes Decidiq meetings, motions, persons, and memberships through publicly accessible, ORI-compatible open-data endpoints using Popolo and Akoma Ntoso vocabularies. Meeting events are serialized from CalDAV VEVENTs and motions from published typed decisions, with support for date and organisation filtering, pagination, and JSON-LD or XML content negotiation so external consumers such as Dutch municipalities can harvest the data without authentication.

## Requirements

### Requirement: REQ-ORI-001 — ORI Meeting endpoint

The system SHALL expose meetings via the ORI-compatible API endpoint `GET /api/ori/v1/events`. The endpoint SHALL serialize Meeting data from CalDAV VEVENTs into ORI Event/Meeting format with Popolo field names.

**ORI field mapping (ADR-003):**
| DecideDesk Property | ORI/Popolo Field | Source |
|-------------------|-----------------|--------|
| title | name | VEVENT SUMMARY |
| scheduledDate | start_date | VEVENT DTSTART |
| endDate | end_date | VEVENT DTEND |
| location | location | VEVENT LOCATION |
| meetingType | classification | X-DECIDESK-MEETING-TYPE |
| lifecycle | status | X-DECIDESK-LIFECYCLE |
| GovernanceBody.name | organization.name | Relation via wrapper |
| GovernanceBody.id | organization.id | Relation via wrapper |
| attendee count | attendee_count | VEVENT ATTENDEE count |
| Meeting.id | identifier | OpenRegister wrapper UUID |
| Meeting.uri | @id | OpenRegister URI |

#### Scenario: REQ-ORI-001-S1 — ORI event list

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Controller/OriPopoloResourcesTest.php (testFiveMeetingsAreFiveEventsInPopoloFieldNames) (phpunit)

- **GIVEN** 5 meetings exist for "Gemeenteraad Delft"
- **WHEN** GET `/api/ori/v1/events` is called
- **THEN** the response contains 5 objects in ORI Event format with Popolo field names

#### Scenario: REQ-ORI-001-S2 — ORI event with governance body
- **GIVEN** a meeting "Vergadering Gemeenteraad Delft" exists linked to body "Gemeenteraad Delft"
- **WHEN** GET `/api/ori/v1/events` is called
- **THEN** the event includes `organization: { "@id": "...", "name": "Gemeenteraad Delft", "classification": "council" }`

### Requirement: REQ-ORI-002 — ORI event filtering

The ORI event endpoint SHALL support filtering by date range and governance body (organization). Pagination SHALL follow ORI standard format with `page` and `size` parameters.

#### Scenario: REQ-ORI-002-S1 — Filter ORI events by date
- **GIVEN** meetings exist in April and May 2026
- **WHEN** GET `/api/ori/v1/events?start_date=2026-04-01&end_date=2026-04-30` is called
- **THEN** only April meetings are returned

#### Scenario: REQ-ORI-002-S2 — Filter ORI events by organization
- **GIVEN** meetings exist for multiple governance bodies
- **WHEN** GET `/api/ori/v1/events?organization_id={bodyId}` is called
- **THEN** only meetings for the specified body are returned

#### Scenario: REQ-ORI-002-S3 — ORI pagination
- **GIVEN** 30 meetings exist
- **WHEN** GET `/api/ori/v1/events?page=1&size=10` is called
- **THEN** the response includes 10 events and pagination metadata

### Requirement: REQ-ORI-003 — ORI event format compliance

The ORI event output SHALL comply with the ORI specification format, supporting both JSON and XML content types via Accept header negotiation. The JSON format SHALL use JSON-LD context referencing Popolo vocabulary.

**Akoma Ntoso vocabulary:** Meeting metadata elements (title, date, body reference) SHALL use Akoma Ntoso vocabulary where it extends beyond Popolo (e.g., `akomaNtoso:debateSection` for agenda items in the ORI feed).

#### Scenario: REQ-ORI-003-S1 — JSON-LD format
- **GIVEN** a client sends Accept: application/ld+json
- **WHEN** GET `/api/ori/v1/events` is called
- **THEN** the response includes `@context` referencing Popolo JSON-LD context

#### Scenario: REQ-ORI-003-S2 — XML format
- **GIVEN** a client sends Accept: application/xml
- **WHEN** GET `/api/ori/v1/events` is called
- **THEN** the response is valid ORI XML with Popolo namespaces

### Requirement: REQ-ORI-004 — ORI related entities

The ORI event output SHALL include references to related entities: agenda items (as `agendaItems` array with position and title), related decisions (as `relatedDecision` reference), and related minutes (as `relatedReport` reference). References use ORI URI format.

#### Scenario: REQ-ORI-004-S1 — Event with agenda items
- **GIVEN** a meeting has 5 agenda items
- **WHEN** the meeting is serialized as an ORI event
- **THEN** the event includes `agendaItems` array with 5 entries, each containing `position`, `name`, and `@id`

#### Scenario: REQ-ORI-004-S2 — Event with no minutes
- **GIVEN** a meeting has no associated Minutes record
- **WHEN** the meeting is serialized as an ORI event
- **THEN** the `relatedReport` field is null

### Requirement: REQ-ORI-005 — ORI endpoint public access

The ORI event endpoint SHALL be publicly accessible (no authentication required) to support open data consumers. The endpoint SHALL be annotated with `#[PublicPage]` and `#[NoCSRFRequired]`. A CORS OPTIONS route SHALL be registered.

**Nextcloud OCP interface:** `#[PublicPage]`, `#[NoCSRFRequired]` annotations

#### Scenario: REQ-ORI-005-S1 — Public access without authentication

@e2e exclude a public API answer with no screen; proven by tests/Unit/Controller/OriControllerTest.php (testTheEventsListIsPublicAndAnswersAnonymously: index is #[PublicPage] + #[NoCSRFRequired] and answers 200 with the public meeting)

- **GIVEN** no authentication token is provided
- **WHEN** GET `/api/ori/v1/events` is called
- **THEN** the system returns HTTP 200 with event data

#### Scenario: REQ-ORI-005-S2 — CORS preflight

@e2e exclude a cross-origin preflight has no screen; proven by tests/Unit/Controller/OriControllerTest.php (testPreflightReturnsCorsHeaders: 200 with Allow-Origin, Allow-Methods GET, OPTIONS and Allow-Headers)

- **GIVEN** an external client sends OPTIONS `/api/ori/v1/events`
- **WHEN** the request is processed
- **THEN** the system returns appropriate CORS headers allowing cross-origin access

### Requirement: REQ-ORI-006 — ORI Motion endpoint sourced from typed decisions

The system SHALL expose motions via the ORI-compatible endpoint `GET /api/ori/v1/motions`, serializing `decision` objects where `decisionType = motion` into Popolo/ORI Motion format. The folded decision fields SHALL map to Popolo Motion fields (`title → name`, `text → text`, `proposer → creator`, `coSigners → cosignatories`, `outcome → result`, `legalBasis → legislativeReference`). Storage SHALL be the unified `decision` schema; the Popolo mapping SHALL remain a boundary projection (ADR-001 §Consequences). The endpoint SHALL be publicly accessible (`#[PublicPage]`, `#[NoCSRFRequired]`) and SHALL only serialize decisions whose `isPublished = public`. The response shape SHALL be byte-compatible with the pre-fold ORI Motion output so existing ORI consumers (e.g. Dutch municipalities) require no change.

#### Scenario: REQ-ORI-006-S1 — Motion decisions serialized as ORI Motions

@e2e exclude open-data API contract — covered by Newman, not a UI flow

- **GIVEN** decisions exist with `decisionType = motion` and `isPublished = public`
- **WHEN** GET `/api/ori/v1/motions` is called
- **THEN** each published motion decision is returned as a Popolo/ORI Motion with `name`, `text`, `creator`, and `result` mapped from the folded decision fields

#### Scenario: REQ-ORI-006-S2 — Non-motion and non-public decisions are excluded

@e2e exclude open-data API contract — covered by Newman, not a UI flow

- **GIVEN** decisions exist with `decisionType = resolution` and decisions with `decisionType = motion` but `isPublished = internal`
- **WHEN** GET `/api/ori/v1/motions` is called
- **THEN** neither resolution decisions nor non-public motion decisions appear in the response

#### Scenario: REQ-ORI-006-S3 — Response shape unchanged for consumers

@e2e exclude open-data API contract — covered by Newman contract test asserting shape parity

- **GIVEN** the ORI Motion response shape recorded before the supertype fold
- **WHEN** GET `/api/ori/v1/motions` is called after the fold
- **THEN** the response shape (fields, JSON-LD `@context`, Popolo namespaces) is identical, now sourced from `decision` objects

### Requirement: REQ-ORI-006 — ORI persons and memberships sourced from Popolo schemas
The system MUST source the ORI `/api/ori/v1/persons` resource from the `person` schema
and the `/api/ori/v1/memberships` resource from the `membership` schema (not from
`participant`). The `OriController::RESOURCE_MAP` MUST map `persons` → `person` and
`memberships` → `membership`. The list path MUST use the OpenRegister config-array
pattern where `register`/`schema` live inside `filters`
(`findAll(['limit' => N, 'filters' => ['register' => 'decidiq', 'schema' => $schema, ...]])`).
The ORI `@type` labels (`Person`, `Membership`), endpoint paths, and JSON-LD envelope
MUST remain unchanged.

#### Scenario: Persons endpoint serializes real Popolo Persons

@e2e exclude a public API answer with no screen; proven by tests/Unit/Controller/OriVotePublicationTest.php (testAnonymousPersonsAreThePublicRoleHoldersWithThreeFields: @type Person, name from the Person record, only person objects)

- GIVEN seeded `Person` records exist
- WHEN GET `/api/ori/v1/persons` is called
- THEN the response is JSON-LD with `@type: Person`
- AND `items` contains the seeded Persons serialized with `name` from the Person `name` field
- AND no `Participant` objects are returned

#### Scenario: Memberships endpoint serializes real Popolo Memberships

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Controller/OriPopoloResourcesTest.php (testMembershipsComeFromTheMembershipSchema) (phpunit)

- GIVEN seeded `Membership` records exist
- WHEN GET `/api/ori/v1/memberships` is called
- THEN the response is JSON-LD with `@type: Membership`
- AND `items` contains the seeded Memberships
- AND no `Participant` objects are returned

#### Scenario: Persons are read through the person publication rule

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Controller/OriVotePublicationTest.php (persons tests) over the real OriPersonPublicationRule

- GIVEN a Person carries an `email`
- WHEN GET `/api/ori/v1/persons` is called anonymously
- THEN the serialized Person carries no `email`: persons are published by REQ-ORI-007, with their name, image and biography only

#### Scenario: Endpoint paths and envelope unchanged

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Controller/OriPopoloResourcesTest.php (testPersonsAndMembershipsKeepTheirPathsAndEnvelope) (phpunit)

- GIVEN an external ORI consumer
- WHEN it requests `/api/ori/v1/persons` or `/api/ori/v1/memberships`
- THEN the path and the `@context`/`@type`/`count`/`items` envelope are identical to before this change

### Requirement: REQ-ORI-007 The public ORI API names public role holders only

`GET /api/ori/v1/persons` SHALL return, to anonymous callers, every person who holds or held a public role: a membership with the role chair, vice-chair, secretary, treasurer or member (not observer or guest) in a governance body with `publishVotingRecords: true`, the body flag REQ-MPR-005 sets. The people are read in system context, so the caller's rights do not decide, and each person SHALL carry exactly `id`, `name`, `image` and `biography` (null when not set), never another field. `GET /api/ori/v1/persons/{id}` SHALL return exactly the people the collection returns and answer 404 for every other id. This lets a portal resolve the voter of a public vote (REQ-MPR-006) to a name.

#### Scenario: A portal resolves a council member's name

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Controller/OriVotePublicationTest.php (persons tests) over the real OriPersonPublicationRule

- GIVEN Marie Janssen is a member of Gemeenteraad Amsterdam, which publishes its voting records, with an image, a biography, an email and a birth date
- WHEN an anonymous caller requests `/api/ori/v1/persons` or `/api/ori/v1/persons/{Marie's id}`
- THEN Marie is returned with her id, name, image and biography only

#### Scenario: Nobody without a public role is named

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Controller/OriVotePublicationTest.php (persons tests) over the real OriPersonPublicationRule

- GIVEN Bas Smit has no membership, Kees Bakker is a member of a supervisory board that does not publish its voting records, and Gerda Gast is a guest of the council
- WHEN an anonymous caller requests `/api/ori/v1/persons`, or any of them by id
- THEN none of them is returned, and the request by id answers 404

### Requirement: REQ-FPP-001 The public sees commitment and motion progress

Commitments and motions SHALL be available on the public ORI API with their status, deadline and progress, without internal fields. A commitment SHALL appear only once its publication date has passed and while it is not depublished. The commitment item SHALL carry only the allow-listed fields: text, status, deadline, progress entries (date and note only), settlement note, the related motion and the publication date. A motion's execution status is its status field (`enacted` once carried out); its progress is followed through the commitments that name it.

#### Scenario: A journalist follows a promise
@e2e tests/e2e/followup-public-progress.spec.ts
- GIVEN the alderman committed to a housing report by 1 December with one progress entry
- WHEN a journalist reads the public commitments list
- THEN she sees the commitment, its deadline and the progress entry

#### Scenario: Internal fields stay internal
@e2e tests/e2e/followup-public-progress.spec.ts
- GIVEN a published commitment that names who made it, a settlement evidence link and a migration reference
- WHEN anyone reads it on the public commitments list or by its id
- THEN the answer carries none of those fields, and a progress entry carries only its date and note

#### Scenario: A commitment before its publication date is not public
@e2e tests/e2e/followup-public-progress.spec.ts
- GIVEN a commitment whose publication date is next week, and one with no publication date
- WHEN anyone reads the public commitments list or asks for either by its id
- THEN neither is listed and asking by id answers not found

### Requirement: REQ-FPP-002 The clerk adds a progress entry

The chair or secretary of the meeting a commitment was made in, or an administrator, SHALL be able to add a dated progress entry to the commitment from its page. Anyone else SHALL be refused.

#### Scenario: The clerk records progress
@e2e tests/e2e/followup-public-progress.spec.ts
- GIVEN the secretary of the council meeting where the commitment was made
- WHEN she adds the note "Draft report sent to the committee" on the commitment page
- THEN the commitment lists that entry with today's date, newest first

#### Scenario: A member cannot record progress
- GIVEN a council member who is not chair or secretary of that meeting
- WHEN she tries to add a progress entry
- THEN the request is refused and the commitment is unchanged

@e2e exclude the e2e session is an administrator, who may add progress; the refusal is proven by tests/Unit/Controller/CommitmentProgressTest.php::testMemberIsRefused over the real MeetingRoleGate.

### Requirement: REQ-MPR-005 A body decides whether its members' votes are public

A governance body SHALL carry `publishVotingRecords`, default `false`. Only votes in rounds of a body with `publishVotingRecords: true` SHALL be published by name.

#### Scenario: A council publishes, a supervisory board does not

@e2e exclude a public API answer with no screen; proven by tests/Unit/Controller/OriVotePublicationTest.php (testAPublicVoteNamesItsVoterOptionEventAndGroup for the council, testABodyWithoutTheSettingPublishesNoVotes for a supervisory board with the default)


- GIVEN Gemeenteraad Amsterdam with `publishVotingRecords: true` and Raad van Commissarissen ACME B.V. with the default
- WHEN both hold an open, adopted and published vote
- THEN the public API returns the council members' votes by name
- AND returns no vote of the supervisory board members

### Requirement: REQ-MPR-006 The public ORI API returns public votes with their voter

`GET /api/ori/v1/votes` SHALL return, to anonymous callers, every vote whose round is closed and not secret, whose subject decision has `isPublished: public`, whose value is set, and whose body publishes voting records. Each vote SHALL name its voter as an ORI person, its option (`yes`, `no`, `abstain`), its vote event and the voter's party. The endpoint SHALL accept `?voter={personId}`. `GET /api/ori/v1/votes/{id}` SHALL return exactly the votes the collection returns and refuse every other id. `GET /api/ori/v1/voteevents` SHALL return closed rounds whose subject decision is published, with their totals and without per-member values.

#### Scenario: A resident's portal reads a member's record

@e2e exclude a public API answer with no screen; proven by tests/Unit/Controller/OriVotePublicationTest.php (testAPublicVoteNamesItsVoterOptionEventAndGroup and testTheVoterParameterNarrowsTheCollection: option yes, vote event, group D66, ?voter narrows)


- GIVEN Marie Janssen voted for the published motion "Groen dak op het stadhuis" in a closed, open round of Gemeenteraad Amsterdam
- WHEN an anonymous caller requests `/api/ori/v1/votes?voter={Marie's person id}`
- THEN the response contains that vote with `option: yes`, the vote event, and group "D66"

#### Scenario: A secret or unpublished vote stays private

@e2e exclude a public API answer with no screen; proven by tests/Unit/Controller/OriVotePublicationTest.php (testABrokenConditionWithholdsTheVote: secret round and unpublished decision are not listed and answer 404 by id)


- GIVEN a secret round in the same council, and an open round on a decision that is not published
- WHEN an anonymous caller requests `/api/ori/v1/votes` or either vote by id
- THEN neither vote is returned, and the request by id answers 404

#### Scenario: Vote events publish totals only

@e2e exclude a public API answer with no screen; proven by tests/Unit/Controller/OriVotePublicationTest.php (testAVoteEventCarriesTotalsAndNoMemberValues: totals 23/8/1, result, and no per-member key)


- GIVEN the closed round on the published motion, with 23 for, 8 against and 1 abstain
- WHEN an anonymous caller requests `/api/ori/v1/voteevents`
- THEN the round is returned with those totals and its result
- AND no per-member value is part of the vote event

### Requirement: REQ-ORI-008 The public ORI API serves public meetings, their public agenda items and every governance body

`GET /api/ori/v1/events` SHALL return, to anonymous callers, every Meeting with `isPublic: true` whose lifecycle is `scheduled`, `opened`, `paused`, `adjourned` or `closed`; a `draft` or `cancelled` meeting, or one without `isPublic: true`, SHALL never be returned. `GET /api/ori/v1/agendaitems` SHALL return every AgendaItem whose `public` is not `false` and whose `confidentiality` is `public` or unset, and whose meeting the events collection returns; an item of any other meeting, or without a meeting, SHALL never be returned. `GET /api/ori/v1/organizations` SHALL return every governance body. Each item endpoint (`/{resource}/{id}`) SHALL apply the same predicate as its collection and answer 404 for every object the collection would not return, so the endpoint never confirms that a withheld object exists.

#### Scenario: A scheduled public meeting is listed, a draft one is not

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Controller/OriControllerTest.php and tests/Unit/Service/OriMeetingVisibilityTest.php

- GIVEN a public meeting in lifecycle `scheduled` and a public meeting in lifecycle `draft`
- WHEN an anonymous caller requests `/api/ori/v1/events`
- THEN only the scheduled meeting is returned
- AND `/api/ori/v1/events/{draft meeting id}` answers 404

#### Scenario: A non-public or cancelled meeting is withheld

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Service/OriMeetingVisibilityTest.php

- GIVEN a closed meeting with `isPublic: false` and a cancelled meeting with `isPublic: true`
- WHEN an anonymous caller requests either by id
- THEN both answer 404

#### Scenario: A confidential agenda item of a public meeting is withheld

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Controller/OriControllerTest.php

- GIVEN an opened public meeting with an agenda item without confidentiality and an agenda item with `confidentiality: confidential`
- WHEN an anonymous caller requests `/api/ori/v1/agendaitems`
- THEN only the item without confidentiality is returned
- AND the confidential item's id answers 404

#### Scenario: An agenda item of a draft meeting is withheld

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Controller/OriControllerTest.php

- GIVEN a public agenda item whose meeting is in lifecycle `draft`
- WHEN an anonymous caller requests it by id
- THEN it answers 404

#### Scenario: Every governance body is public reference data

@e2e exclude open-data API contract, not a UI flow; proven by tests/Unit/Controller/OriControllerTest.php

- GIVEN a governance body
- WHEN an anonymous caller requests `/api/ori/v1/organizations/{id}`
- THEN the body is returned
