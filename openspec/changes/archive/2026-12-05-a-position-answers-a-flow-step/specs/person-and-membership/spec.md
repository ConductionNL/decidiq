## ADDED Requirements

### Requirement: A flow step can name a position

Decidiq SHALL contribute the `position` principal type to OpenRegister's flow engine (`IPrincipalResolver`, registered
on `RegisterPrincipalResolversEvent`), so a step's performer may be `{type: 'position', id}` where the id is a
`position-type` object. The reference SHALL resolve to the `nextcloudUserId` of the person behind every
`position-hold` on that position that runs on the day it is asked: its `startDate` has come and its `endDate`, when it
has one, has not passed. It SHALL be read at every question, never stored, so whoever holds the position now may
answer. A hold whose person carries no Nextcloud user id, an unknown position and an empty id SHALL resolve to nobody.
Holds, memberships and persons SHALL be read regardless of the caller, as a task is also created from a background job;
only user ids leave the resolver.

#### Scenario: The chair changes hands

- GIVEN the chair held by Joost until 4 December 2026 and by Fatima since 1 January 2026
- WHEN a step names `{type: 'position', id: <the chair>}` on 4 December
- THEN Joost and Fatima may answer it
- AND on 5 December only Fatima may answer it
