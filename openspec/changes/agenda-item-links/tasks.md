# Tasks

- [ ] 1. Amend boards DcMeeting, DcLiveMeeting and DcEditSeries with the links block: add with the picker or by pasting, the label field, the new-tab option, the preview, the plain link and the "No access" state (drawn separately on identity.conduction.nl/screens).
- [x] 2. Register: `links` (`label`, `path`, `newTab`, at most 20) on AgendaItem and on the items of AgendaTemplate, in a `register.d` fragment with a schema version bump.
- [x] 3. `AgendaItemLinks` validator (same-instance check against `overwrite.cli.url`, `trusted_domains` and the web root; normalise to a path; label default and length; limit), called by the agenda item routes of #3646 and #3647 and by a listener on `ObjectCreatingEvent` and `ObjectUpdatingEvent` that refuses an invalid save.
- [x] 4. Add `links` to `AgendaItemCopier::KEPT_FIELDS` and `src/utils/agendaCopy.js`, so the standing agenda, templates and copies from an earlier meeting keep links.
- [ ] 5. Leave `links` out of every public surface: agenda publication payload and record, catalogue publication, portal reads, ORI mapping, documents made for publication; list label and address in the members' meeting pack and minutes document.
- [ ] 6. `CnPlaceLinks` in `@conduction/nextcloud-vue`: `NcReferencePickerModal` and paste, label from the resolved reference title, `NcReferenceWidget` preview or plain link, resolved as the viewer, "No access" mark, same tab by default with an "Open in new tab" action.
- [ ] 7. Use `CnPlaceLinks` on the meeting agenda, the live meeting view (current item, for chair and members), the agenda item page, the members' agenda and minutes, and the series' standing agenda editor; editing shown only to those the item's edit check allows.
- [ ] 8. PHPUnit for the validator, the listener, the copier and each public projection; Newman for the refusals (other site, object API, outsider); Playwright for REQ-AIL-001-S1, REQ-AIL-004-S1 and REQ-AIL-005-S1.
