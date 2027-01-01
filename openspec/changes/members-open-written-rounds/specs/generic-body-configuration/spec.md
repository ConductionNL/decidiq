## ADDED Requirements

### Requirement: A body chooses who may open a written round

`BodyGovernanceConfiguration` SHALL declare `writtenRoundOpeners` with the values `presiding` and `members`. With `presiding`, only the body's chair, vice-chair and secretary SHALL be able to open a written round. With `members`, any active member of the body with a Nextcloud account whose role is not `observer` or `guest` SHALL be able to. A body without a configuration, or without the setting, SHALL behave as `presiding`. The setting SHALL be read server-side when the round is opened.

#### Scenario: A management team lets every member decide in writing

- GIVEN a management team whose configuration sets `writtenRoundOpeners` to `members`
- WHEN an ordinary member opens a written round on a decision of that team
- THEN the round opens

#### Scenario: A board without the setting keeps the presiding roles

- GIVEN a supervisory board whose configuration does not set `writtenRoundOpeners`
- WHEN an ordinary member opens a written round
- THEN the server answers 403
