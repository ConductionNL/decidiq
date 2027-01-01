## MODIFIED Requirements

### Requirement: REQ-RBAC-001 Governance-body roles project into OpenRegister RBAC scopes
decidiq SHALL maintain, per GovernanceBody, two OpenRegister RBAC scopes derived from the roles on the
body's active memberships: a **chair scope** (`decidesk:body:{bodyId}:chair`) containing members whose
role is `chair` (or the legacy `chairman`), and a **signatory scope** (`decidesk:body:{bodyId}:signatory`)
containing members whose role is `chair`, `vice-chair` or `secretary` (or the legacy `chairman` or
`vice-chairman`). A member enters a scope through the `nextcloudUserId` of the membership's person. A
role-projection hook SHALL reconcile both scopes to the body's current memberships whenever a membership
of that body, or the Nextcloud account of a member's person, is created, updated, or removed.
Participants SHALL NOT feed the scopes. Reconciliation SHALL be idempotent and SHALL fail closed (an
unresolved or empty scope denies rather than over-grants).

#### Scenario: Adding a chair populates both scopes
- **GIVEN** a GovernanceBody with no chair
- **WHEN** a member of that body is given the role `chair`
- **THEN** that member is present in both `decidesk:body:{bodyId}:chair` and
  `decidesk:body:{bodyId}:signatory`.

@e2e exclude backend role→scope projection with no distinct UI flow; the scope-group membership is maintained by GovernanceRoleScopeProjector on a roster write and is unit-proven in GovernanceRoleScopeProjectorTest (chair→both scopes).

#### Scenario: Secretary is a signatory but not a chair
- **GIVEN** a GovernanceBody
- **WHEN** a member is given the role `secretary`
- **THEN** that member is present in `decidesk:body:{bodyId}:signatory`
- **AND** that member is NOT present in `decidesk:body:{bodyId}:chair`.

@e2e exclude backend projection set-membership assertion with no distinct UI flow; unit-proven in GovernanceRoleScopeProjectorTest (secretary→signatory-only).

#### Scenario: Removing a role reconciles the scopes idempotently
- **GIVEN** a member currently in a body's chair scope
- **WHEN** that member's chair role is removed and the projection runs (or re-runs)
- **THEN** the member is absent from both scopes
- **AND** re-running the projection produces no further change.

@e2e exclude backend idempotent-reconcile invariant with no distinct UI flow; unit-proven in GovernanceRoleScopeProjectorTest (removal reconciles + re-run is a no-op).
