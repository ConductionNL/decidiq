/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The tabs of the decidiq admin page (board DcBeheerSysteem, hydra
 * admin-settings-tabs). The shell keeps the open tab in the fragment
 * (`#<id>`), so these ids are also the addresses other screens and
 * lib/Settings/connections.json link to.
 */

/** The tab ids, in the order the strip draws them; the first is General. */
export const ADMIN_TAB_IDS = Object.freeze([
	'general',
	'meetings',
	'people',
	'publication',
	'documents',
	'accessibility',
])

/**
 * The tab strip of the admin page.
 *
 * The labels are literal catalogue keys so the l10n scanners find them.
 *
 * @param {function(string, string): string} t - the Nextcloud translate function
 * @return {Array<{id: string, label: string}>} the tabs, General first
 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */
export function adminTabs(t) {
	return [
		{ id: 'general', label: t('decidiq', 'General') },
		{ id: 'meetings', label: t('decidiq', 'Meetings and voting') },
		{ id: 'people', label: t('decidiq', 'People and rights') },
		{ id: 'publication', label: t('decidiq', 'Publication') },
		{ id: 'documents', label: t('decidiq', 'Documents') },
		{ id: 'accessibility', label: t('decidiq', 'Accessibility') },
	]
}
