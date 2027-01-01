## ADDED Requirements

### Requirement: REQ-GBD-014 A body's roles and its electorate come from its memberships

The system SHALL derive a body's chair and signatory roles and its written-round electorate from the same source: the body's active memberships. `GovernanceRoleScopeProjector` SHALL read the roles from memberships, not from a separate participant list. Participants SHALL remain only for one meeting's attendees and guests. A repair step SHALL turn existing body-level participant roles into membership roles without creating duplicate memberships, and running it twice SHALL change nothing.

#### Scenario: Roles and electorate come from the same source

- GIVEN a body with three active memberships, one of them chair
- WHEN a written round opens or the chair's rights are checked
- THEN both read the memberships; no separate participant entry is needed

#### Scenario: Existing participant roles become membership roles

- GIVEN a body whose chair was entered only as a participant with role chair, and whose person already has a membership of the body with role member
- WHEN the repair step runs
- THEN that membership has role chair and no second membership is created
- AND running the step again changes nothing
