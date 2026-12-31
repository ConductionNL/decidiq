# Design

## Decisions

- **The membership is the one source.** A body's roles (chair, vice-chair, secretary, member, observer, guest) live on its Membership rows, as REQ-PMB-011 already defines. The Nextcloud account lives on the Person (`nextcloudUserId`), so one person who sits on two bodies links their account once. The written-round electorate (`WrittenElectorateResolver`) already reads memberships; the role projection now does too.
- **The projector reads memberships.** `GovernanceRoleScopeProjector` builds the body's `chair` and `signatory` scope groups from the active memberships of the body whose person has a `nextcloudUserId`: role `chair` to both scopes, `vice-chair` and `secretary` to the signatory scope. The legacy participant values `chairman` and `vice-chairman` are read as `chair` and `vice-chair` while the repair step runs. The write listener that triggers a reconcile listens to Membership and Person writes (a newly linked account changes the scopes).
- **Participants remain for meetings.** A Participant stays the record of who attends one meeting, including guests. It no longer decides who chairs a body.
- **The repair step.** For each participant with a body and a body-level role, find the person (by `nextcloudUserId`, then by email), and the membership of that person in that body. If a membership exists, set its role when it has none or a weaker one; if none exists, create one with the participant's role and the person's account. Running it twice changes nothing, and it never deletes a participant. It reports counts of memberships updated, created and participants it could not match.
- **Body required, server-side.** Membership and Participant declare `governanceBody` as required in the register, so OpenRegister refuses a save without a body through any path. The message names the missing body in plain words: "Choose the body this member belongs to".
- **The picker.** The add-member dialog uses `NcSelect` with `inputLabel` for the Nextcloud account, searching Nextcloud users; choosing one fills the name and email when they are empty.

## Risks

- A body whose chair is only in the participant list loses chair rights until the repair step has run. The step runs on upgrade (post-migration), before anyone opens the app.
- Two participants for one person in one body with different roles: the step keeps the highest role (chair over secretary over member) and reports it.
