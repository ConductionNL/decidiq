# Proposal: admin-settings-tabs

## Why

The admin page at /settings/admin/decidiq is one long page: five sections in `Settings.vue`, the menu structure and twelve child components that each draw a bare `<h3>`, with the version card at the end. The fleet change admin-settings-tabs (hydra, ADR-004 Settings amended; decision 29 Nov 2026) makes every Conduction admin page with more than one section one `CnAdminSettingsShell` with tabs: the board look, the underline strip, the open tab in the URL fragment, only the open tab mounted, and the version card first. hydra's adoption table (row 14) gives decidiq six tabs; board DcBeheerSysteem draws them.

## What changes

- The shell draws a tab strip (`look="board"`, `tabsVariant="underline"`, `lazyTabs`, `tabInFragment`) and the version card moves to the front (no `versionCardPosition="end"`).
- **General**: version card, Organisation, process templates, Organization defaults, Menu structure, Decision types.
- **Meetings and voting**: Email voting, Voting groups, Forward motions, Office papers as PDF.
- **People and rights**: Member provisioning, Rights per record type.
- **Publication**: Public publication, ORI endpoint, Citizen participation defaults, Export all data.
- **Documents**: Confidential papers on the portal, Document accessibility check, Case system.
- **Accessibility**: Accessibility.
- `Settings.vue` takes a `part` prop (`general`, `meetings`, `publication`) so its sections sit on their tabs.
- The twelve children sit in a `CnSettingsSection` named by their former `<h3>`, which they no longer draw.
- The ORI connection in `lib/Settings/connections.json` links to `#publication`.
- `@conduction/nextcloud-vue` ^2.259.0, the first release whose shell takes `tabInFragment`.

## Out of scope

- Section contents; the buildiq square on the admin head (hydra 1.4).
