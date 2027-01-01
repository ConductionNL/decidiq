## ADDED Requirements

### Requirement: Only a body's chair, secretary or an administrator changes its configuration

A body's governance configuration SHALL be created, changed and deleted only by the administrators, the secretariat and the chair or secretary of the body it names. Members of the body and staff SHALL read it.

#### Scenario: A member cannot change the configuration
- **GIVEN** a signed-in member of a body who is not its chair or secretary and not an administrator
- **WHEN** they create, update or delete that body's configuration through the object API
- **THEN** the server answers 403 and nothing changes

#### Scenario: The chair or secretary changes the configuration
- **GIVEN** the body's chair or secretary, or an administrator
- **WHEN** they create or update the body's configuration
- **THEN** the change is saved

#### Scenario: Members still read the configuration
- **GIVEN** a member of the body
- **WHEN** they read the body's configuration
- **THEN** the settings are returned
