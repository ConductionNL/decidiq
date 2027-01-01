## ADDED Requirements

### Requirement: A body chooses how members put items on the agenda

`BodyGovernanceConfiguration` SHALL declare `agendaSubmission` with the values `direct` and `proposal`. With `direct`, an item a member adds before the meeting opens SHALL join the agenda at once. With `proposal`, an item a member adds SHALL wait in the chair's inbox with status `proposed`. A body without a configuration, or without the setting, SHALL behave as `proposal`. The setting SHALL be read server-side when the item is stored, never taken from the request.

#### Scenario: A management team lets its members fill the agenda

- GIVEN a management team whose configuration sets `agendaSubmission` to `direct`
- WHEN a member adds an item to the next scheduled meeting
- THEN the item is on the agenda without review

#### Scenario: A body without the setting reviews proposals

- GIVEN a council whose configuration does not set `agendaSubmission`
- WHEN a member adds an item to a scheduled meeting
- THEN the item is stored with status `proposed` and is not on the agenda yet
