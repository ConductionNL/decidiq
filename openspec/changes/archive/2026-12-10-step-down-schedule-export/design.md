# Design: step-down-schedule-export

## D1. The lines come from one place

The schedule lines are computed today in `src/utils/stepDownSchedule.js` (union of memberships and position holds in the window, sorted by end date, Herbenoembaar per REQ-TOS-003). The server-side export must produce the same lines, so the computation gets a PHP twin `StepDownSchedule` with a parity fixture shared by Vitest and PHPUnit (`tests/fixtures/step-down-schedule.json`: input rows, window, expected lines). A drift between the two fails both suites.

## D2. The dates live on the request and the document only

`publicationDate` (required, ISO date, defaults to today in the dialog) and `depublicationDate` (optional, ISO date, not before `publicationDate`) are query parameters of the export call and are printed in the PDF header. They are not written to any object; a later export with other dates is simply another document. This is the "export artifact" design D3 of `configurable-types-domain-model` names.

## D3. PDF rendering

The schedule is a generated document, not a merge of existing files, so it renders HTML through filinq's PDF service (`Support\FilinqPdf::fromHtml`), the path the minutes, the decision list and the destruction certificate use. (`ExportBundleController::pdfAvailable()` checks filinq's merge service, which this export does not need.) When filinq cannot render, the endpoint answers 503 with a message naming filinq, and the export dialog shows that message; the Export action stays visible, since asking the server is the only way to know whether rendering works.

## D4. Access

Same as reading the body's memberships: a caller who can read the body and its memberships may export; the controller is `#[NoAdminRequired]` with the body read check in the method (no IDOR: the body id is resolved through the object service with RBAC).
