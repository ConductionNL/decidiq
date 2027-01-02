## MODIFIED Requirements

### Requirement: REQ-PMB-010 — Person schema (Popolo identity)
The system MUST define a `Person` schema in `lib/Settings/decidesk_register.json`
(`schemaType: foaf:Person`) holding only identity data, mirroring the ADR-000 Person field
set: `name` (required), `familyName`, `givenName`, `gender`, `birthDate` (date), `image`,
`biography`, a convenience `email`, and `nextcloudUserId`, the Nextcloud account of the person
when they have one. The Person schema MUST NOT carry role, party, votingWeight, or
governance-body relationship fields; those belong to Membership.

#### Scenario: Person holds identity only

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/PersonAndMembershipRegisterTest.php (testAPersonHoldsIdentityOnly) (phpunit)

- GIVEN the decidesk register is imported
- WHEN the `Person` schema is inspected
- THEN it exposes `name`/`familyName`/`givenName`/`gender`/`birthDate`/`image`/`biography`/`email`/`nextcloudUserId`
- AND it does NOT define `role`, `party`, or `votingWeight`

#### Scenario: One person, multiple bodies

@e2e exclude seed data, not a page; proven by tests/Unit/Settings/PersonAndMembershipRegisterTest.php (testOnePersonHoldsMembershipsOfSeveralBodies) (phpunit)

- GIVEN a Person "Marie Janssen" exists
- WHEN she is a member of both "Gemeenteraad Amsterdam" and "Ledenraad VNG"
- THEN she has a single `Person` record linked by two separate `Membership` records (no duplicated identity)

## ADDED Requirements

### Requirement: REQ-PMB-014 A body member is added in one place, with their Nextcloud account and role

The body's members page SHALL let the secretary add a member in one dialog that picks the person's Nextcloud account and the role on the body, and SHALL store one Membership with that role whose Person carries the `nextcloudUserId`. The same page SHALL let the secretary link an existing person to a Nextcloud account. The member SHALL then be in the body's written-round electorate and, for the roles chair, vice-chair and secretary, recognised in the body's chair or signatory scope (REQ-RBAC-001), without a separate participant entry.

#### Scenario: Add a member with their account and role

- GIVEN the secretary opens the body's members
- WHEN they add a member, pick the person's Nextcloud account and choose role "chair"
- THEN one membership is stored with the person's `nextcloudUserId` set and role chair, and that member is both in the written-round electorate and recognised as chair of the body's meetings

#### Scenario: Link an existing person to an account

- GIVEN a person added earlier with only a name and email
- WHEN the secretary links them to a Nextcloud account
- THEN `person.nextcloudUserId` is set and written rounds include them

#### Scenario: The email matches a person who holds a different account

- GIVEN a person with email anna@example.org who already holds the account `anna.old`
- WHEN the secretary adds a member with that email and picks the account `anna`
- THEN the dialog refuses with a plain message naming the account the person already holds, and stores no membership

### Requirement: REQ-PMB-015 A membership always has a body

The system SHALL refuse to store a Membership, or a Participant holding a role in a body, without a governance body, through the app and through OpenRegister's object API alike, with a plain message, and SHALL store nothing.

#### Scenario: A membership always has a body

- GIVEN a membership or participant role without a body
- WHEN anyone saves it
- THEN the server refuses it with a plain message and stores nothing
