---
kind: code
depends_on: []
---

# Proposal: authority-holders-and-uses

## Summary

Give the delegatie- en mandaatregister the three answers dossiq's own mandate matrix still gives today, so dossiq can drop its ten `Mandaat*` classes and ask decidiq instead (dossiq `procedures-are-configuration-dossiq` T12, lane R9, capability C17): who holds an authority for an act, which authorities an account holds, and a record of every use of an authority.

## Why

Decision 182 (procedures are configuration) and hydra ADR-118 put the mandate registry in decidiq. `delegated-authority-check` (archived 2026-11-28) answers "may this account perform this act" (REQ-DMR-009) and imports a mandate matrix through OpenRegister (REQ-DMR-010); dossiq's `delegated-authority-guard` (archived 2026-11-25) already asks it at the transition. What is left in dossiq is everything around that one answer:

| dossiq class | What it answers | Here |
|---|---|---|
| `MandaatCheckService::getApplicableForUser`, `CaseType/RoleMandateCeilings`, `MandaatMatrixController::applicable` | which authorities (acts, ceilings) an account holds | REQ-DMR-011 |
| `MandaatEscalatieService::resolveEscalatiePath` | who may act when the requester may not (the next holder) | REQ-DMR-012 |
| `MandaatGebruikService` | an append-only log of each use of a mandate, per subject and per mandate | REQ-DMR-013 |
| `MandaatImportService`, `Mandaat/MandaatCsvParser`, `Mandaat/MandaatRepository`, `Mandaat/MandaatRegistryService` | the matrix import | already REQ-DMR-010 (OpenRegister import) |
| `MandaatCheckService::isAuthorized`, `DecisionDocument/MandaatVerifier` | may this account act | already REQ-DMR-009 |

## What changes

- `AllocationInForce`: the rules a delegation must meet to grant anything (act listed, effective, in its window, every ondermandaat parent permitting and in force, within the ceiling), lifted out of `DelegatedAuthorityCheck` unchanged so the three new answers judge a row exactly as the check does.
- `AuthorityHolders::heldBy()` (REQ-DMR-011) and `AuthorityHolders::holdersOf()` (REQ-DMR-012), in-process for another app through the container, as the check is.
- New schema `authority-use` (fragment 151): append-only, read by the secretariat and administrators, no write on the object API. `AuthorityUseLog::record()` writes a use only when the check authorises the act at that moment and names the covering delegation; `usesOf()` and `usesUnder()` read the log per subject and per delegation (REQ-DMR-013).

## Not in this change

- REQ-DMR-006 stands: decidiq gates none of its own Decision transitions on these answers. The asking app enforces.
- The escalation lifecycle (approve, reject, reroute on a personnel change) stays out of decidiq: in dossiq it becomes a user task assigned to the holders REQ-DMR-012 names (OpenRegister tasks), built in dossiq's pair change.
- No REST surface: dossiq asks in-process, as it asks the check. A route follows when an app outside the Nextcloud instance needs it.

## Pair

dossiq `procedures-are-configuration-dossiq` T12: dossiq replaces its `Mandaat*` classes with calls to `DelegatedAuthorityCheck`, `AuthorityHolders` and `AuthorityUseLog`, and its stored keys `mandaat_decidesk_connection`, `mandaat_default_extension_days`, `mandaat_auto_finalize_approved` retire with them.
