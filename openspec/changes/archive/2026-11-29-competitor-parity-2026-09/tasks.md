# Tasks: competitor-parity-2026-09

- [x] 1.1 Build `the-decision-as-a-walked-process` (discovery cluster 22, decisions D6 and D21). Archive it on merge and tick it here.
  Built and archived as `archive/2026-11-29-the-decision-as-a-walked-process` (all tasks ticked; spec synced to `openspec/specs/decision-as-a-walked-process`, 10 requirements).
- [x] 2.1 Hand dossiq its half of cluster 22: the approval outcome on the case, the admissibility verdict that can end intake, and the remedy clause printed on the decision. Give the lane the candidate ids with it.
  Done: dossiq opened, built and archived `decision-outcomes-on-the-case` (dossiq `openspec/changes/archive/2026-10-07-decision-outcomes-on-the-case`, candidates C-decisions-1, C-decisions-13 and C-decisions-25 in its competitor-parity index; checked 2026-11-29 on dossiq development bf21cea8).
- [x] 2.2 Ask the filinq lane whether a document released on a future date needs anything of its own, or whether decidiq's scheduler is enough.
  Settled by the walked-process change itself (archived 2026-11-29): its proposal's Out of scope says a future effective date releases a decidiq governing document, not a filinq template, and REQ-DWP-006 is met by decidiq's `GoverningDocumentReleaseJob` (GoverningDocumentReleaseJobTest, GoverningDocumentReleaseTest). filinq stores the file and needs nothing of its own.
- [x] 3.1 Confirm row 3.13 stays covered by `document-approval-chain-leaf` when that change lands, and record it here if the scope moves.
  Confirmed (2026-11-24): the change landed and is archived as `archive/2026-10-10-document-approval-chain-leaf`; its proposal still cites M1 row 3.13 (finding B23) and its screens name row 3.13 on DqUwWachtrij and DqZaakDocumenten. The scope did not move. Its one open box is the journeydoc screenshots (live pass).
- [x] 3.2 Add any later decidiq change that cites the gap register or the discovery sweep to the index above, in the same PR that opens it.
  Checked 2026-11-29 on decidiq development e1da1f7e: the only decidiq changes that cite the gap register or the discovery sweep are the two indexed in proposal.md (`the-decision-as-a-walked-process`, `approval-routes-resolve-a-manager-and-declare-silence`), both built and archived; no open change cites either. A later change that does cites this archived umbrella in its own proposal.
- [x] 4.1 Build `approval-routes-resolve-a-manager-and-declare-silence` (gap-register rows 3.24 and 3.31). Archive it on merge and tick it here.
  Built and archived as `archive/2026-10-09-approval-routes-resolve-a-manager-and-declare-silence` (all tasks ticked; rows 3.24 and 3.31 in its proposal).
- [x] 4.2 Hand dossiq its half of rows 3.24 and 3.31: refuse to close a case while a required approval route on it is unconcluded, reading the clearance answer from decidiq.
  Done in dossiq `decision-outcomes-on-the-case` REQ-DEC-01: a case type declares which of its acts wait for an approval (`caseType.approvalGates`), the approval guard runs on every transition including the close, and dossiq reads the outcome from decidiq's clearance answer (ApprovalGate), refusing when it cannot read it.
- [x] 4.3 Ask the walked-process lane whether an approval action needs its own due date next to the stage due date the lapse sweep reads.
  Answered by the walked-process change, task 1.3 (decidiq#2350): an approval action's inbox task carries its stage's own `dueAt` as its due date, so the inbox sorts and flags it overdue on that date; no second due date on the action.
