## ADDED Requirements

### Requirement: A failed ORI publication is retried with a growing wait
The system SHALL queue a background retry when publishing a voting round to the ORI endpoint fails on a network error or a 5xx answer, wait longer before each further retry, and stop after six retries. It SHALL NOT retry a failure that another try cannot fix.

#### Scenario: ORI endpoint is unreachable, retry queued
- **GIVEN** the ORI endpoint returns a network error or a 5xx
- **WHEN** `OriPublicationService::publish()` fails
- **THEN** a background job retries with exponential backoff, and the voting round panel shows "Publicatie in behandeling"
- <!-- @e2e exclude covered by tests/Unit/Service/OriPublicationServiceTest.php and tests/Unit/BackgroundJob/OriPublicationRetryJobTest.php (phpunit) -->

### Requirement: A cast vote appears in the motion's activity
The system SHALL publish a `vote_cast` activity entry for every saved ballot, naming the acting user and the round, and SHALL leave the vote value out of the entry of a secret round.

#### Scenario: Vote cast is logged in Activity stream
- **GIVEN** a participant casts a vote in a voting round
- **WHEN** the vote is saved
- **THEN** an activity entry with subject `vote_cast` names the actor and the round, and shows in the motion's Activity tab (for a secret round without the vote value)
- <!-- @e2e exclude covered by tests/Unit/Service/VoteCastActivityTest.php and tests/Unit/Service/VoteCastGoldenTest.php (phpunit) -->
