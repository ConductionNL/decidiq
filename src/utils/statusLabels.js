/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Words for the stored values a status badge shows. CnStatusBadge renders its
 * `label`; it has no `status` prop, so a badge given only the raw value
 * rendered empty.
 *
 * @spec openspec/specs/agenda-builder/spec.md
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * An agenda item's type (`itemType`) in words.
 *
 * @param {string} itemType The stored value: informational, discussion or decision
 * @return {string} The label, or the value itself when it is not one of those
 * @spec openspec/specs/agenda-builder/spec.md
 */
export function itemTypeLabel(itemType) {
	const labels = {
		informational: t('decidiq', 'Informational'),
		discussion: t('decidiq', 'Discussion'),
		decision: t('decidiq', 'Decision'),
	}
	return labels[itemType] ?? String(itemType ?? '')
}

/**
 * A meeting's lifecycle state in words.
 *
 * @param {string} lifecycle The stored value
 * @return {string} The label, or the value itself when it is not a known state
 * @spec openspec/specs/meeting-core/spec.md
 */
export function meetingLifecycleLabel(lifecycle) {
	const labels = {
		draft: t('decidiq', 'Draft'),
		scheduled: t('decidiq', 'Scheduled'),
		opened: t('decidiq', 'Opened'),
		paused: t('decidiq', 'Paused'),
		adjourned: t('decidiq', 'Adjourned'),
		closed: t('decidiq', 'Closed'),
		cancelled: t('decidiq', 'Cancelled'),
	}
	return labels[lifecycle] ?? String(lifecycle ?? '')
}
