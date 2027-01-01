# Tasks

- [ ] 1. Amend board DcWrittenDecision: "Submitted by", the opener's own pending answer, the written-round next-step text (design sub-agent).
- [x] 2. Body setting `writtenRoundOpeners` (`presiding`, `members`) in a `register.d` fragment and in the body's settings form.
- [x] 3. `WrittenRoundOpener` reads the setting server-side; `PRESIDING_ROLES` and `canPutInWriting` in `src/utils/writtenRound.js` and `WrittenResolutionTab.canOpen` follow it.
- [x] 4. Draft to proposed inside the open action for the decision's creator; Decision `update` authorization allows the creator while the decision is `draft` or `proposed`. OpenRegister gives an object's owner update rights on it (auth-system spec, "Object owner has full CRUD"), so no schema change was needed; the opener saves the draft as the creator.
- [x] 5. Next-step text on the decision page during an open written round (the decision carries `writtenRoundState`; the text shows the round is decided in writing. it names the round's deadline from `writtenRoundDeadline`, and its checklist reads the member's own answer from `GET /api/decisions/{id}/written-round/own-answer`).
- [ ] 6. PHPUnit for the guard and the opener-is-not-an-answer rule (REQ-WRS-007-S3 as a regression test), Newman as a non-admin member, Playwright: a member opens, all three answer, the decision is adopted.
