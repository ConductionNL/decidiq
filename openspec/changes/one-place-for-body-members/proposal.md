# One place for body members

## Why

To be chair, signatory or an answering member of a written round, a person needs a role on the body and a Nextcloud account. Today these live in two places. "Add member" only asks for a name and an email, so there is no screen to link a person to a Nextcloud account; `person.nextcloudUserId` stays empty, and written rounds need it. Chair and signatory roles come from a separate Participants list (`GovernanceRoleScopeProjector`), while the written-round electorate comes from memberships, so every member must be entered twice. The Body picker once saved a participant with no body.

Source: ConductionNL/decidiq#3652, under epic ConductionNL/decidiq#3642. Found in a live test at 8364759. Related: #484.

## What changes

- The secretary adds a member in one dialog: the person, their Nextcloud account and their role on the body. One membership is stored.
- An existing person added with only a name and email can be linked to a Nextcloud account afterwards.
- The body's chair and signatory roles and the written-round electorate are both read from the body's memberships. Participants stay for one meeting's attendees and guests, if still needed.
- A repair step turns existing body-level participant roles into membership roles, without duplicates.
- A membership, or a participant role of a body, without a body is refused server-side with a plain message.

## Impact

- Capability `person-and-membership`: REQ-PMB-010 modified (Person carries `nextcloudUserId`), new REQ-PMB-014 and REQ-PMB-015.
- Capability `governance-bodies`: new REQ-GBD-014.
- Capability `authorization-via-or-rbac`: REQ-RBAC-001 modified (the scopes are projected from memberships).
- Register: `governanceBody` required on Membership and on Participant; `role` on Membership already exists.
- `GovernanceRoleScopeProjector` reads memberships; a repair step for existing participant roles.
- Add-member dialog: Nextcloud user picker (`NcSelect` with `inputLabel`) and role field; a link-account action on an existing person; the Body picker fixed.
- Board for the body's members page matched.
- `live-agenda-chair-rights` (#3647) and the written-round stories (#3649, #3651) read the roles and accounts this change puts in one place.
- Nothing specific to one body.
