// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Sync conflict resolution: the URL the resolve panel posts to, the body it
 * sends for each choice, and whether the conflict can still be resolved.
 * Pure, so the panel's choices are tested without a browser.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */

/** The three choices the secretariat has. */
export const RESOLUTIONS = ['local', 'external', 'merged']

/**
 * The resolve URL of a conflict.
 *
 * @param {string} id The conflict
 * @return {string}
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
export function resolveUrl(id) {
	return `/apps/decidiq/api/sync-conflicts/${encodeURIComponent(id)}/resolve`
}

/**
 * Whether the conflict is still open.
 *
 * @param {object} conflict The conflict
 * @return {boolean}
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
export function isOpen(conflict) {
	return (conflict?.status ?? 'open') === 'open'
}

/**
 * The request body for a choice, or null when it cannot be sent: an unknown
 * choice, or a merge without a value.
 *
 * @param {string} resolution  local, external or merged
 * @param {string} mergedValue The merged value
 * @param {string} note        Why, in the secretariat's words
 * @return {object|null}
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
export function resolveBody(resolution, mergedValue = '', note = '') {
	if (!RESOLUTIONS.includes(resolution)) return null
	const body = { resolution }
	if (resolution === 'merged') {
		const value = String(mergedValue ?? '').trim()
		if (value === '') return null
		body.mergedValue = value
	}
	const reason = String(note ?? '').trim()
	if (reason !== '') body.note = reason
	return body
}

/**
 * A value as the panel shows it: text as is, anything else as JSON, and an
 * empty value as a dash.
 *
 * @param {unknown} value The value
 * @return {string}
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
export function shownValue(value) {
	if (value === null || value === undefined || value === '') return '–'
	if (typeof value === 'string') return value
	return JSON.stringify(value)
}
