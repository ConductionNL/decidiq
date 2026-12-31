# The global-search spec describes Decidiq's unified search provider

## Why

The spec described an app-owned search bar across five schemas with up to ten results, a "Geen resultaten gevonden" message and its own keyboard handling. The app has none of that. It ships a search provider for Nextcloud's unified search that searches decisions, meetings and minutes, at most 5 per schema, and refuses only an empty term. A spec that does not match the app cannot be tested, and the gap hides.

Source: ConductionNL/decidiq#3314.

## What changes

- `openspec/specs/global-search/spec.md` is rewritten around `lib/Search/DecidiqSearchProvider.php`: the schemas it searches, its per-schema limit, the type label on each result, the page a result opens, the read rules and the soft failure.
- The three-character minimum is dropped. Nextcloud core debounces the search box and the provider answers any non-empty term, so a rule in the provider would only hide short terms from the people who type them. A test now pins that a one or two character term is searched.
- The dropdown, arrow keys, Enter and Escape are left to Nextcloud core, with a reasoned `@e2e exclude`.

## Impact

- `openspec/specs/global-search/spec.md` and its requirement ids (REQ-SRC-001 to 005).
- One new unit test in `tests/Unit/Search/DecidiqSearchProviderBehaviourTest.php`. No code change.
