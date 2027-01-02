## ADDED Requirements

### Requirement: REQ-GBD-014 A body's roles and its electorate come from its memberships

The system SHALL derive a body's chair and signatory roles and its written-round electorate from the same source: the body's active memberships. `GovernanceRoleScopeProjector` SHALL read the roles from memberships, not from a separate participant list. Participants SHALL remain only for one meeting's attendees and guests. A meeting's role checks SHALL read the active memberships of the meeting's body (role, start and end date, and the person's `nextcloudUserId`); a participant row of the body SHALL still count for a guest and for a participant the repair step could not move. The OpenRegister rules that admit a body's members and its chair and secretary to agenda items, papers and meeting packs SHALL match them on an active membership of the body; for that a membership SHALL carry its person's `nextcloudUserId`, set by the server on every save of the membership and whenever the person's account changes, never taken from the request. A new agenda item that names a governance body other than its meeting's SHALL be refused. A repair step SHALL turn existing body-level participant roles into membership roles without creating duplicate memberships, and running it twice SHALL change nothing. The step SHALL put the role on the person's membership of the body that is active today; when every such membership has ended, it SHALL create a new membership, because a participant role is a current role. A membership the step creates SHALL have no start date. The step SHALL report, and not move, a participant that matches more than one person, and SHALL report memberships that have no body.

A meeting's voting electorate SHALL be the body's active memberships of members with a Nextcloud account, joined with the body's participant rows. A member whose account already has a participant row keeps that row, so votes recorded against participant ids stay attributed to the same person; participant rows remain for guests. Counts, reminders, minutes attendance, proxies and substitutions SHALL read the same electorate.

#### Scenario: Roles and electorate come from the same source

- GIVEN a body with three active memberships, one of them chair
- WHEN a written round opens or the chair's rights are checked
- THEN both read the memberships; no separate participant entry is needed

#### Scenario: A chair with only a membership runs the meeting

- GIVEN a body whose chair has an active membership with role chair and a Nextcloud account, and no participant row
- WHEN the chair opens a meeting of the body
- THEN the meeting reports the chair role for them, they can convene, open and run it, and they can add an agenda item on its Agenda tab

#### Scenario: An ended term or another body gives no role

- GIVEN a person whose chair membership of the body has ended, or who is chair of another body only
- WHEN their role in a meeting of the body is checked
- THEN they hold no role in it

#### Scenario: An agenda item cannot be put in another body's meeting

- GIVEN the chair of body A
- WHEN they create an agenda item that names body A but a meeting of body B
- THEN the server refuses it and stores nothing

#### Scenario: A member of a memberships-only body votes in a meeting round

<!-- @e2e exclude covered by tests/Unit/Service/ParticipantResolverMembershipTest.php::testAMembershipsOnlyBodyHasItsMembersAsElectorate, tests/Unit/Service/VoteCastGuardTest.php::testTheCallerVotesUnderTheirRowInTheMeeting and tests/Unit/Service/VotingServiceCasterTest.php::testTheRowInTheRoundsMeetingWins (phpunit) — the electorate and the caster are resolved on the server; the tests assert every active member gets a row in the meeting and the cast endpoint takes it -->
- GIVEN a body whose members exist only as memberships with a Nextcloud account
- WHEN the chair opens a voting round in a meeting of that body
- THEN every member with an active membership is in the electorate and can cast a vote

#### Scenario: Counts and minutes use the same members

<!-- @e2e exclude covered by tests/Unit/Service/ParticipantResolverMembershipTest.php::testAMembershipsOnlyBodyHasItsMembersAsElectorate (phpunit) — the counts (VotingRoundResults), the minutes attendance (MinutesService) and the reminders (MeetingReminderService, VotingReminderAudience) all read ParticipantResolver::resolveMeetingParticipants, so they name the members the test asserts; a live round is still to be run in Newman once openregister#23546 lets the sandbox stack list objects on SQLite -->
- GIVEN that round has closed
- THEN the counts, the attendance in the minutes and the reminders name the same members

#### Scenario: Existing votes keep working

<!-- @e2e exclude covered by tests/Unit/Service/ParticipantResolverMembershipTest.php::testAnExistingParticipantRowWinsOverTheMembership (phpunit) — no rendered surface; the test asserts a member who already has a participant row keeps that row's id, so votes stored against it still resolve to the same person -->
- GIVEN votes recorded against participant ids before this change
- WHEN the round or the minutes are read
- THEN those votes are still counted and attributed to the same person

#### Scenario: Existing participant roles become membership roles

- GIVEN a body whose chair was entered only as a participant with role chair, and whose person already has a membership of the body with role member
- WHEN the repair step runs
- THEN that membership has role chair and no second membership is created
- AND running the step again changes nothing

#### Scenario: A role whose terms have all ended gets a new membership

- GIVEN a participant with role chair whose person's memberships of the body have all ended
- WHEN the repair step runs
- THEN a new membership of the body with role chair and no start date is created, and the ended memberships are left as they are

#### Scenario: An ambiguous participant is reported, not guessed

- GIVEN a participant whose email matches two persons
- WHEN the repair step runs
- THEN nothing is written for that participant and the step reports one participant matching more than one person
