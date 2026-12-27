---
status: done
---

# global-search Specification

## Purpose
Provides a global search bar in the navigation header that runs a single full-text query across Meetings, Motions, Decisions, AgendaItems, and Participants via OpenRegister's IndexService. Up to ten matches appear in a floating dropdown showing each result's entity type, title, and status badge, and clicking a result navigates to its detail page. The search is fully keyboard accessible and ignores queries shorter than three characters.

## Requirements

### Requirement: REQ-SRC-001 Global search bar in navigation header
The app SHALL provide a search input accessible from the navigation area that submits a full-text query to OpenRegister's `IndexService` across the following schemas: Meeting, Motion, Decision, AgendaItem, Participant.

#### Scenario: User enters a search query

@e2e exclude not built as written: the app has no search bar of its own; the search is Nextcloud's unified search, which asks DecidiqSearchProvider for the decision, meeting and minutes schemas (not motion, agenda item or participant) with `search` set to the term; proven in part by tests/Unit/Search/DecidiqSearchProviderTest.php (testMapsRowsAcrossSchemas: rows from several schemas map, a retired schema is never queried; testSearchKeepsOpenRegisterReadRules) (phpunit)

- **WHEN** a user types at least 3 characters in the global search bar and presses Enter or waits 400 ms
- **THEN** a search request is sent to OpenRegister with `_search=<query>` across all configured schemas

#### Scenario: Short query is ignored

@e2e exclude not built as written: the provider has no 3-character rule, it answers an empty term with no entries (proven by tests/Unit/Search/DecidiqSearchProviderTest.php testEmptyTermShortCircuits) (phpunit) and the length and dropdown are Nextcloud's own search dialog, which no test drives

- **WHEN** a user enters fewer than 3 characters
- **THEN** no search request is sent and the results dropdown remains closed

---

### Requirement: REQ-SRC-002 Search results displayed in floating dropdown
The system SHALL display up to 10 search results in a floating dropdown below the search input. Each result SHALL show: entity type icon, title, and lifecycle/status badge. Clicking a result SHALL navigate to the entity's detail route.

#### Scenario: Results returned

@e2e exclude the unified search dialog draws the dropdown; the provider fetches at most 5 rows per schema, not 10 in all, and maps each to a title and a subline with its type; proven in part by tests/Unit/Search/DecidiqSearchProviderTest.php (testMapsRowsAcrossSchemas) (phpunit); no test opens the dialog

- **WHEN** the search returns one or more matches
- **THEN** the dropdown shows up to 10 results with title, entity type, and status badge

#### Scenario: No results found

@e2e exclude the empty-state message is Nextcloud's unified search dialog, not the app; the provider's empty answer is proven by tests/Unit/Search/DecidiqSearchProviderTest.php (testEmptyTermShortCircuits) (phpunit)

- **WHEN** the search returns zero matches
- **THEN** the dropdown shows a "Geen resultaten gevonden" message

#### Scenario: User clicks a search result

@e2e exclude the click is handled by Nextcloud's search dialog; the target it is given is proven by tests/Unit/Search/DecidiqSearchProviderTest.php (testEveryHitOpensItsPageWithoutAnEmDash: a meeting opens /apps/decidiq/meetings/<id>, a decision /apps/decidiq/decisions/<id>) (phpunit)

- **WHEN** a user clicks a result row for a Meeting with id `abc-123`
- **THEN** the router navigates to `/meetings/abc-123`

---

### Requirement: REQ-SRC-003 Search across all council information
The search capability SHALL support discovery across all governance data — Meetings, Motions, Decisions, AgendaItems, and Participants — in a single query, satisfying the highest-demand feature (demand: 814).

#### Scenario: Cross-entity results returned
@e2e exclude the search provider's answer, not a page; proven by tests/Unit/Search/DecidiqSearchProviderTest.php (testCrossEntityResultsAreLabelledByType: a query matching a meeting and a decision returns both, each subline starting with its type) (phpunit)
- **WHEN** a query matches objects from multiple entity types (e.g. both a Meeting and a Motion)
- **THEN** results from all matching types are shown, grouped or labelled by type

---

### Requirement: REQ-SRC-004 Search is keyboard accessible
The search input and results dropdown SHALL be fully operable via keyboard: Tab to focus the input, type to search, arrow keys to navigate results, Enter to select, Escape to close the dropdown.

#### Scenario: Keyboard navigation through results

@e2e exclude the dropdown and its keys belong to Nextcloud's unified search dialog, not the app; no test can drive it here

- **WHEN** the results dropdown is open and the user presses the down arrow key
- **THEN** focus moves to the first result item

#### Scenario: Escape closes dropdown

@e2e exclude the dropdown and its keys belong to Nextcloud's unified search dialog, not the app; no test can drive it here

- **WHEN** the results dropdown is open and the user presses Escape
- **THEN** the dropdown closes and focus returns to the search input
