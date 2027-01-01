# Tasks

- [x] 1. Match the board for the body's members page (add-member dialog with account and role, link-account action).
- [x] 2. Register: `governanceBody` required on Membership and Participant; `role` on Membership confirmed.
- [x] 3. Add-member dialog: Nextcloud user picker (`NcSelect` with `inputLabel`) and role; link-account action for an existing person; fix the Body picker that saved a participant with no body.
- [x] 4. `GovernanceRoleScopeProjector` reads roles from memberships; reconcile on Membership and Person writes.
- [x] 5. Repair step turning body-level participant roles into membership roles, without duplicates.
- [x] 6. PHPUnit for the projector and the repair step, Newman for the body-required refusal, Playwright for adding a chair with an account.
