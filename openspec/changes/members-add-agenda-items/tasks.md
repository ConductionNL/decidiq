# Tasks

- [x] 1. Amend board DcMeeting with the member's "Add agenda item" action and the "agenda closed" state (design sub-agent).
- [x] 2. Register: `status` (`proposed`, `accepted`, `rejected`) on AgendaItem and `agendaSubmission` (`direct`, `proposal`, default `proposal`) on BodyGovernanceConfiguration, in `register.d` fragments.
- [x] 3. `POST /api/agendas/{meetingId}/items`: membership and lifecycle (`draft`, `scheduled`) guard, status from `agendaSubmission`, submitter recorded; `DELETE /api/agendas/{meetingId}/items/{itemId}` for the submitter's own item before the meeting opens, with renumbering.
- [x] 4. Tighten AgendaItem authorization `create` so the object API cannot bypass the guard or the cut-off.
- [x] 5. `AgendaBuilder.submitProposal` and the meeting page's agenda tab call the new route; "Add agenda item" for members (ProposeAgendaItemDialog reused), hidden once the meeting opened; "Open meeting" hidden for non-chairs; Dutch status values replaced.
- [x] 6. PHPUnit for the guard and the cut-off, Newman for the route (member, outsider, after opening), Playwright for REQ-BLD-008-S1 and S3.
