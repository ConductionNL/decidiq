## ADDED Requirements

### Requirement: REQ-WRS-008 Each member gets a personal answer link in Nextcloud and on the portal

When a written round opens, the system SHALL give each entitled member with a Nextcloud account two personal links: an in-app link to the decision page with the answer panel open, which requires sign-in, and a portal link carrying a token bound to that round and that member's membership, valid until the deadline. The token SHALL be an HMAC over the round id, the membership id and the deadline, SHALL be stored only as a hash, SHALL be checked server-side, and SHALL never be written to a log. Each member SHALL be sent a Nextcloud notification and a mail with their own two links and no other member's links. The opener SHALL see both links per member on the decision page with a copy button.

An answer through either link SHALL be stored as a vote related to the member's membership, as REQ-WRS-002 says. Through the portal, the system SHALL accept the answer only when the signed-in portal identity is the member's own Nextcloud account, and SHALL record "answered through the portal" in the audit trail. Any other use of the token SHALL be refused with 403 and SHALL store nothing. A member without a Nextcloud account SHALL get no link and SHALL stay refused as REQ-WRS-001 says. Once the round has closed, both links SHALL show the result and SHALL NOT accept an answer.

#### Scenario: REQ-WRS-008-S1 Two links per member when the round opens

- GIVEN a written round opens for three members, each with a Nextcloud account
- WHEN it is saved
- THEN each member has an in-app link (the decision page with the answer panel open, sign-in required) and a portal link (a single-member token bound to the round, valid until the deadline)
- AND the opener sees both links per member on the decision page with a copy button

#### Scenario: REQ-WRS-008-S2 Each member is sent their own links

- GIVEN a written round for three members with Nextcloud accounts
- WHEN the round opens
- THEN each member gets a Nextcloud notification and a mail, both carrying that member's own in-app link and portal link, and no other member's links

#### Scenario: REQ-WRS-008-S3 Answering through the in-app link

- GIVEN an open written round with the member in its electorate
- WHEN a member follows their in-app link and answers for
- THEN a vote `for` related to their membership is stored, exactly as REQ-WRS-002

#### Scenario: REQ-WRS-008-S4 Answering through the portal link

- GIVEN an open written round with the member in its electorate
- WHEN a member follows their portal link, signs in on the portal with the identity of their own Nextcloud account and answers for
- THEN decidiq stores a vote `for` related to that membership, and the audit trail records "answered through the portal"

#### Scenario: REQ-WRS-008-S5 A link is personal

- GIVEN a member's portal token
- WHEN anyone signed in as someone else, or nobody, uses it to answer
- THEN decidiq answers 403 and stores nothing

#### Scenario: REQ-WRS-008-S6 No account, no link

- GIVEN a member of the body without a Nextcloud account
- WHEN the round opens
- THEN that member gets no link and is refused as REQ-WRS-001 says; the portal link is another way in, not a new identity

#### Scenario: REQ-WRS-008-S7 A link dies with the round

- GIVEN the round closed (all answered, settled, or deadline passed)
- WHEN a member follows either link
- THEN they see the result and cannot answer

#### Scenario: REQ-WRS-008-S8 The outcome when all have confirmed

- GIVEN a `unanimous` written round where every member but one answered for
- WHEN the last member answers for through any link
- THEN the round closes `adopted` and the decision is `decided` (REQ-WRS-004)
