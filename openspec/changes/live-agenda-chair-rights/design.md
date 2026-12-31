# Design

## Decisions

- **Route: chair-guarded decidiq endpoints, not an OpenRegister RBAC rule.** Two routes were on the table. An OpenRegister RBAC rule on AgendaItem could grant update and delete to the body's projected `decidesk:body:{bodyId}:signatory` group (REQ-RBAC-001), but it cannot see the meeting's lifecycle, and the members story (#3646) needs exactly that: members add only while the meeting is `draft` or `scheduled`, the chair changes items while it is `opened`. One guard that reads the item's meeting, its lifecycle and the caller's role answers both stories in one place. `AgendaAuthorizationGuard::requireChairOrAdmin` already resolves the meeting's chair and secretary; every new route calls it before it reads or writes anything else.
- **The object API stays closed.** AgendaItem update and delete through OpenRegister's object API stay limited to the administrator and secretariat groups, and the owner loses that right, so neither a member nor anyone else can change an item outside the guard. The routes write with the app's own authority after the guard has passed. This answers the story's point that the schema alone must no longer decide who may change an item: the chair's right comes from the role, checked by the guard.
- **Roles, not groups.** The chair and secretary are the meeting's body roles. Once `one-place-for-body-members` (#3652) lands, they come from the body's active memberships; the guard does not change, only its source.
- **Reorder.** `PUT /api/agendas/{meetingId}/reorder` answers 500 today because it saves each item through the user's object API rights. After the guard it saves with the app's authority, so the same request answers 200.
- **Proposals.** `PUT /api/agendas/{meetingId}/items/{itemId}/proposal` with `{ "decision": "accept" | "reject", "reason"? }` replaces the frontend's direct object-store save. Accept sets `status: accepted` and the next `orderNumber`; reject sets `status: rejected` and notifies the proposer with the reason (REQ-BLD-006).
- **Admins keep access.** A Nextcloud admin still passes the guard, as today.

## Risks

- The guard becomes the only gate for agenda writes. A route that forgets it is an open write; the hydra gates `route-auth`, `no-admin-idor` and `orphan-auth` are the backstop, and the PHPUnit suite tests each route as chair, member and admin.
