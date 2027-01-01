# Design

## Decisions

- **The setting lives on the body's configuration.** `writtenRoundOpeners` is a property of BodyGovernanceConfiguration with values `presiding` and `members`, default `presiding`. A body without a configuration or without the property keeps today's rule. No role name or body name is hard-coded beyond the existing presiding roles.
- **The guard is server-side, in `WrittenRoundOpener`.** Before anything is stored, `assertSignatory` becomes an opener check: with `presiding`, the caller must be in the body's `signatory` scope (unchanged); with `members`, the caller must hold an active membership of the body that day whose role is not `observer` or `guest`, and must have a Nextcloud account. The frontend's `canOpen` reads the same setting, for presentation only.
- **Opening is not answering.** The round's electorate is the snapshot REQ-WRS-001 already takes. The opener is in it like anyone else, gets no automatic vote, and gets the same notification. Under `unanimous`, the round cannot close as adopted until the opener has answered for.
- **Draft to proposed inside the open action.** When the decision is in `draft` and the caller is its creator, the open action first moves it to `proposed` through the decision's own lifecycle transition, then opens the round. If the round cannot open (for example, a member has no Nextcloud account), the decision stays `draft`: the two steps succeed or fail together. Decision `update` authorization allows the creator while the decision is `draft` or `proposed`, so this works for a non-admin.
- **Next-step text.** While a written round is open on the decision, the decision page's next-step text is "This decision is being decided in writing", with the member's own answer state ("You have not answered yet" or their answer) and the deadline. It replaces "What now? Bring it to a meeting" in that state only.

## Risks

- With `members`, any member can put any decision of the body in writing. That is the point for a small body; a large council keeps `presiding`.
