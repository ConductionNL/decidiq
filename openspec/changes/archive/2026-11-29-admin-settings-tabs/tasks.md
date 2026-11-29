# Tasks: admin-settings-tabs

- [x] 1. The admin page splits into six tabs, version card first
  - Code: `src/views/settings/AdminRoot.vue`, `src/views/settings/adminTabs.js`, `src/views/settings/Settings.vue` (`part`)
  - Tests: `tests/vitest/adminSettingsTabs.spec.js`
- [x] 2. Each child sits in a named `CnSettingsSection` (the twelve `<h3>` titles removed from the children)
  - Tests: `tests/vitest/adminSettingsTabs.spec.js` (wraps each child)
- [x] 3. The ORI connection links to the Publication tab
  - Code: `lib/Settings/connections.json`
  - Tests: `tests/Unit/Settings/ConnectionsDeclarationTest.php::testEverySettingsLinkPointsAtAnExistingSection`, `tests/vitest/adminSettingsTabs.spec.js`
- [x] 4. Tab labels in the catalogue (en, nl; `l10n/nl.js` regenerated)
- [x] 5. `@conduction/nextcloud-vue` ^2.259.0 (`tabInFragment`)
