# Tasks

- [ ] 1. Match board DcLiveMeeting ("Add item", remove) (design sub-agent if the board lacks them).
- [x] 2. `POST /api/agendas/{meetingId}/items` for the chair while `opened`, `PATCH` and `DELETE /api/agendas/{meetingId}/items/{itemId}` with renumbering, `PUT /api/agendas/{meetingId}/items/{itemId}/proposal` (accept or reject), all behind `AgendaAuthorizationGuard`.
- [x] 3. Fix `PUT /api/agendas/{meetingId}/reorder` so a non-admin chair can reorder (200, not 500).
- [x] 4. AgendaItem authorization: update and delete through the object API limited to the administrator and secretariat groups.
- [ ] 5. AgendaBuilder: direct "Add item" for the chair, remove with `CnDeleteDialog`; accept and reject call the guarded route; status value `rejected`.
- [ ] 6. PHPUnit for the guard, Newman for each route as chair, member and admin, Playwright for add, remove and reorder in the live view as a non-admin chair (replaces the REQ-LIV-001 @e2e exclusion).
