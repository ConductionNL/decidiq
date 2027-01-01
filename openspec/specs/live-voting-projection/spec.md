---
status: done
---

# live-voting-projection Specification

## Purpose
Provides a public fullscreen projection screen that displays the live state of a voting round — motion title, voting method, and aggregate vote counts — for showing on a projector without requiring Nextcloud login. The view refreshes every few seconds, highlights the leading option tile (showing none when tied), and reveals only aggregate data through a public-state API that never exposes individual votes, participant identities, or vote values. The chair or secretary can copy the projection link directly from the voting-round panel.

## Requirements

### Requirement: REQ-LVP-001 A public fullscreen projection route displays the live VotingRound state
The app SHALL expose a fullscreen route `/apps/decidiq/projection/{votingRoundId}` accessible without Nextcloud login. The route renders `ProjectionView.vue` showing: motion title, voting method, aggregate vote counts, and a preselected option tile when one option leads.

#### Scenario: Projector screen displays live vote totals
- @e2e tests/e2e/live-voting-projector-page.spec.ts
- **GIVEN** an open VotingRound linked to the motion "Motie Duurzame Energie"
- **WHEN** the projector URL `/apps/decidiq/projection/{id}` is opened on a device not logged in to Nextcloud
- **THEN** the page renders in fullscreen with the motion title, vote counts (Voor: 15, Tegen: 4, Onthouding: 1), and the elapsed time since `openedAt`; no individual Participant names are shown

#### Scenario: Projection view refreshes every 3 seconds without requiring login
- @e2e tests/e2e/live-voting-projector-page.spec.ts
- **GIVEN** the projection page on a standalone screen
- **WHEN** new votes are cast by participants
- **THEN** the displayed counts update within 3 seconds; no authentication prompt appears

---

### Requirement: REQ-LVP-002 The leading option tile is preselected in the projection dialog
The app SHALL visually preselect the currently leading vote option (Voor/Tegen/Onthouding) in `ProjectionView.vue` when one option has strictly more votes than the others. When tied, no tile is preselected.

#### Scenario: "Voor" tile is highlighted when it leads
- @e2e tests/e2e/live-voting-projector-page.spec.ts
- **GIVEN** a VotingRound with Voor: 18, Tegen: 5, Onthouding: 2
- **WHEN** the projection view polls for the latest state
- **THEN** the "Voor" tile is rendered with the `--color-primary-element` highlight token and a visual indicator (enlarged border or checkmark icon); "Tegen" and "Onthouding" tiles are rendered in neutral style

#### Scenario: No tile is preselected when tied
- @e2e tests/e2e/live-voting-projector-page.spec.ts
- **GIVEN** a VotingRound with Voor: 12, Tegen: 12, Onthouding: 1
- **WHEN** the projection view renders
- **THEN** all three tiles are rendered in neutral style with no preselection; a subtle "Gelijkstand" label appears below the counts

#### Scenario: Preselection does not reveal individual vote identity
@e2e exclude a payload contract of the public projection endpoint, not a page; proven by tests/Unit/Service/VotingRoundProjectionTest.php (testThePreselectionRevealsNoVoterIdentity: the state is an allow-list of aggregate fields, a new vote changes only its count, and no participant name, uid or single vote appears) (phpunit)
- **GIVEN** a projection view with Voor: 18 and preselection active
- **WHEN** a new vote is added changing the tally
- **THEN** only aggregate counts and the new preselection state are updated — no Participant name, UID, or individual vote value is transmitted to or rendered on the projection view

---

### Requirement: REQ-LVP-003 The projection public-state API returns only aggregate data
The app SHALL provide a `GET /api/voting-rounds/{id}/public-state` endpoint annotated `#[PublicPage]` that returns aggregate vote counts and the preselection flag. It SHALL NOT return individual Vote objects, Participant identifiers, or `Vote.value` fields.

#### Scenario: Public state endpoint returns correct payload

@e2e exclude a public JSON endpoint, not the projector page; proven by tests/Unit/Controller/ProjectionControllerTest.php (testPublicStateReturns200WithAggregateState) (phpunit)

- **GIVEN** a GET to `/api/voting-rounds/{id}/public-state`
- **WHEN** the request is unauthenticated
- **THEN** the response is 200 with body `{ "motionTitle": "...", "votingMethod": "for-against-abstain", "isOpen": true, "votesFor": 18, "votesAgainst": 5, "votesAbstain": 2, "preselectedOption": "for", "openedAt": "2025-04-15T14:20:00+02:00" }`

#### Scenario: Public state endpoint returns 404 for unknown round

@e2e exclude a public JSON endpoint, not the projector page; proven by tests/Unit/Controller/ProjectionControllerTest.php (testPublicStateReturns404WhenRoundNotFound) (phpunit)

- **GIVEN** a GET to `/api/voting-rounds/nonexistent-id/public-state`
- **WHEN** the request is made
- **THEN** the response is 404 with `{ "message": "VotingRound not found" }`

---

### Requirement: REQ-LVP-004 The projection link is copyable from the VotingRound panel
The app SHALL display a "Projectielink kopiëren" button in `VotingRoundPanel.vue` for users with role `chair` or `secretary` when a VotingRound is open. Clicking the button copies the full projection URL to the clipboard.

#### Scenario: Chair copies projection URL during voting
@e2e tests/e2e/vote-casting.spec.ts
- @e2e tests/e2e/vote-casting.spec.ts
- **GIVEN** an open VotingRound and the chair is viewing `VotingRoundPanel.vue`
- **WHEN** the chair clicks "Projectielink kopiëren"
- **THEN** the URL `/apps/decidiq/projection/{votingRoundId}` is written to the system clipboard and a transient "Link gekopieerd" toast notification appears

### Requirement: REQ-LVP-005 The chair shows an open round on the projector page
The app SHALL offer the chair or secretary a "Show on projector" button in `VotingRoundPanel.vue` while a round is open, backed by `POST /api/voting-rounds/{id}/projection`, which marks the round `projectionPublished`. Until then the public-state endpoint answers 404 for the round. A secret ballot SHALL never be shown, and the endpoint SHALL refuse a caller who is not chair or secretary of the round's meeting.

#### Scenario: Chair shows an open round on the projector
@e2e tests/e2e/vote-casting.spec.ts
- @e2e tests/e2e/vote-casting.spec.ts
- **GIVEN** an open, non-secret VotingRound that is not yet shown on the projector
- **WHEN** the chair clicks "Show on projector"
- **THEN** a toast confirms it and the public projection URL, opened without a login, shows the round's counts

#### Scenario: A secret ballot is never shown
@e2e exclude a refusal of the service; proven by tests/Unit/Service/VotingRoundProjectionTest.php (testPublishingForTheProjectorSavesTheFlagAndRefusesSecretRounds) (phpunit)
- **GIVEN** a secret VotingRound
- **WHEN** the chair asks to show it on the projector
- **THEN** the request is refused and the public-state endpoint still answers 404
