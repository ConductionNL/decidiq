---
status: done
---

# global-search Specification

## Purpose
Decidiq's search is Nextcloud's unified search, fed by Decidiq's search provider (`lib/Search/DecidiqSearchProvider.php`). A person types in Nextcloud's own search; the provider answers with decisions, meetings and minutes they may read, each labelled by type, and a click opens the item's page in Decidiq. The search box, its dropdown and its keyboard behaviour belong to Nextcloud core.

## Requirements

### Requirement: REQ-SRC-001 Decidiq answers Nextcloud's unified search
The provider SHALL search the decision, meeting and minutes schemas of the Decidiq register for the typed term, each schema once and in that order, and return at most 5 results per schema. It SHALL refuse only an empty term (blank or whitespace): a term of one or two characters is searched like any other. The section header SHALL be the translated name "Decidiq governance".

#### Scenario: A term is searched in every schema
@e2e exclude the search is Nextcloud core's search box answered by a provider, not a Decidiq page; proven by tests/Unit/Search/DecidiqSearchProviderBehaviourTest.php (testQueriesEverySchemaWithTheTrimmedTerm: each of the three schemas is asked once with the trimmed term and a limit of 5) (phpunit)
- **WHEN** a user searches Nextcloud for `woningbouw`
- **THEN** the provider asks OpenRegister once per schema (decision, meeting, minutes) for that term with a limit of 5

#### Scenario: A short term is searched
@e2e exclude the search is Nextcloud core's search box answered by a provider, not a Decidiq page; proven by tests/Unit/Search/DecidiqSearchProviderBehaviourTest.php (testAShortTermIsSearched: one and two character terms reach every schema) (phpunit)
- **WHEN** a user searches for a term of one or two characters
- **THEN** the provider searches every schema for it, as for a longer term

#### Scenario: An empty term is refused
@e2e exclude the search is Nextcloud core's search box answered by a provider, not a Decidiq page; proven by tests/Unit/Search/DecidiqSearchProviderBehaviourTest.php (testEmptyTermAsksNothing) and tests/Unit/Search/DecidiqSearchProviderTest.php (testEmptyTermShortCircuits) (phpunit)
- **WHEN** the term is empty or only whitespace
- **THEN** OpenRegister is not asked and the result is empty

---

### Requirement: REQ-SRC-002 Each result shows its type and opens its page
Each result SHALL carry the object's title and a subline that starts with its translated type (Decision, Meeting or Minutes), followed by its status or lifecycle and its date when it has them. Opening a result SHALL go to the item's page in Decidiq: `/decisions/<id>`, `/meetings/<id>` or `/minutes/<id>` under the app's route. A row without an id or a title SHALL be left out.

#### Scenario: A result shows type, status and date and opens its page
@e2e exclude the result is an entry in Nextcloud's search results, not a Decidiq page; proven by tests/Unit/Search/DecidiqSearchProviderBehaviourTest.php (testDecisionEntryFields, testStatusFallbacksAndBareSubline) and tests/Unit/Search/DecidiqSearchProviderTest.php (testMinutesAreFoundAndOpenTheMinutesPage, testEveryHitOpensItsPageWithoutAnEmDash) (phpunit)
- **WHEN** the provider returns a decision, a meeting or a minutes record
- **THEN** its subline starts with its type, then its status and date when it has them, and its link is the item's page in Decidiq

#### Scenario: A row that cannot be shown is left out
@e2e exclude the result list is Nextcloud core's; proven by tests/Unit/Search/DecidiqSearchProviderBehaviourTest.php (testUnusableRowsAreSkipped) and tests/Unit/Search/DecidiqSearchProviderTest.php (testMapsRowsAcrossSchemas) (phpunit)
- **WHEN** OpenRegister returns a row without an id or without a title
- **THEN** the row is not in the results

---

### Requirement: REQ-SRC-003 Search across all council information
A single query SHALL return results from more than one type at once, each labelled by its type.

#### Scenario: Cross-entity results returned
@e2e exclude the search provider's answer, not a page; proven by tests/Unit/Search/DecidiqSearchProviderTest.php (testCrossEntityResultsAreLabelledByType: a query matching a meeting and a decision returns both, each subline starting with its type) (phpunit)
- **WHEN** a query matches objects from multiple entity types (e.g. both a Meeting and a Decision)
- **THEN** results from all matching types are shown, labelled by type

---

### Requirement: REQ-SRC-004 A searcher only gets what they may read
The provider SHALL leave OpenRegister's read rules on, so a searcher only gets objects they may read, and a failing register SHALL give an empty or partial result and a log entry, never an error in Nextcloud's search.

#### Scenario: Read rules stay on
@e2e exclude the read rules are applied by OpenRegister inside findAll; proven by tests/Unit/Search/DecidiqSearchProviderTest.php (testSearchKeepsOpenRegisterReadRules) (phpunit)
- **WHEN** the provider asks OpenRegister for results
- **THEN** it passes only its search config, so OpenRegister's default read rules apply

#### Scenario: A failing register does not break search
@e2e exclude the failure is logged and Nextcloud's search keeps working; proven by tests/Unit/Search/DecidiqSearchProviderTest.php (testFailsSoftOnBrokenRegister) and tests/Unit/Search/DecidiqSearchProviderBehaviourTest.php (testFailureIsLoggedAndEarlierHitsKept) (phpunit)
- **WHEN** OpenRegister fails while a schema is searched
- **THEN** the failure is logged and the results found so far are returned

---

### Requirement: REQ-SRC-005 The search box and its keyboard behaviour are Nextcloud's
Decidiq SHALL NOT draw its own search bar, dropdown or keyboard handling. Typing, the results dropdown, arrow keys, Enter and Escape are Nextcloud core's unified search.

#### Scenario: Keyboard use belongs to Nextcloud
@e2e exclude Decidiq draws no search box; the dropdown, arrow keys, Enter and Escape are Nextcloud core's unified search and are tested there
- **WHEN** a user opens the search, moves through the results with the arrow keys and presses Escape
- **THEN** Nextcloud core handles every key, and Decidiq's provider is asked only for results
