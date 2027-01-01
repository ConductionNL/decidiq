## ADDED Requirements

### Requirement: Only the chair, the secretary or an administrator changes a body's configuration

Creating, updating or deleting a `BodyGovernanceConfiguration` SHALL be allowed only for the administrators, the secretariat and the chair and secretary of the body the configuration names, through a participant row or an active membership with that role. Reading it SHALL be allowed for the administrators, the secretariat and the members of that body. The server SHALL read the settings with the app's own authority, so a member's guarded actions keep following the configuration.

#### Scenario: A member cannot change the configuration

- GIVEN a signed-in member of a body who is not its chair or secretary and not in `decidiq-administrators`
- WHEN they create, update or delete that body's `body-governance-configuration` through OpenRegister's object API
- THEN the server answers 403 and nothing changes

#### Scenario: The chair or secretary changes the configuration

- GIVEN the body's chair or secretary, or an administrator
- WHEN they create or update the body's configuration
- THEN the change is saved

#### Scenario: Members still read the configuration

- GIVEN a member of the body
- WHEN the body page reads the configuration
- THEN the settings are shown
