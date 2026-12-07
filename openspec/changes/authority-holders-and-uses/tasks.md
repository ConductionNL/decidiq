# Tasks: authority-holders-and-uses

## 1. One rule for a delegation in force

- [ ] 1.1 `AllocationInForce` holds the act, window, ondermandaat-chain and ceiling rules; `DelegatedAuthorityCheck` uses it and its tests pass unchanged.

## 2. Holders and held authorities

- [ ] 2.1 `AuthorityHolders::heldBy(actor, moment)` lists the account's in-force delegations (REQ-DMR-011), with tests for user, group, withdrawn, empty acts and an unreadable register.
- [ ] 2.2 `AuthorityHolders::holdersOf(act, amount, moment)` names the accounts, groups and delegations that cover the act (REQ-DMR-012), with tests for the ceiling, a lapsed parent and an unreadable register.

## 3. The use log

- [ ] 3.1 Register fragment `151-authority-use.json`: schema `authority-use`, read for the secretariat and administrators, no write on the object API; demo objects in the mock register (gate 101).
- [ ] 3.2 `AuthorityUseLog::record()` writes a use only when the check authorises it, naming the delegation; `usesOf(subject)` and `usesUnder(allocation)` read the log (REQ-DMR-013), with tests.

## 4. Docs

- [ ] 4.1 `docs/Features` for the mandate register names the three new answers and that dossiq asks them in-process.
