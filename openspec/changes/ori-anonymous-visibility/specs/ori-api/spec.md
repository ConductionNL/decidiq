# Spec Delta: ori-api — what an anonymous caller sees of meetings, agenda items and bodies

## ADDED Requirements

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
