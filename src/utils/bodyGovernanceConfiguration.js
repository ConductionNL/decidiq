// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * A body's governance configuration as its body page shows it: the settings
 * a chair or secretary chooses, with the default a body without the setting
 * gets (generic-body-configuration).
 *
 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
 */

/**
 * The body's configuration among those read, or null when it has none.
 *
 * @param {?Array<object>} configurations The configurations read for the body.
 * @param {string} bodyId The body.
 * @return {?object}
 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
 */
export function configurationOf(configurations, bodyId) {
	return (
		(configurations || []).find((configuration) => {
			const ref = configuration?.governanceBody
			const id = typeof ref === 'object' && ref !== null ? ref.id : ref
			return String(id || '') === String(bodyId)
		}) || null
	)
}

/**
 * How members' items reach the agenda: `direct`, or `proposal` when not set.
 *
 * @param {?object} configuration The body's configuration.
 * @return {string}
 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
 */
export function agendaSubmissionOf(configuration) {
	return configuration?.agendaSubmission === 'direct' ? 'direct' : 'proposal'
}

/**
 * Who opens a written round: `members`, or `presiding` when not set.
 *
 * @param {?object} configuration The body's configuration.
 * @return {string}
 * @spec openspec/changes/members-open-written-rounds/specs/generic-body-configuration/spec.md
 */
export function writtenRoundOpenersOf(configuration) {
	return configuration?.writtenRoundOpeners === 'members'
		? 'members'
		: 'presiding'
}

/**
 * A new configuration for a body, with the defaults written out.
 *
 * @param {string} bodyId The body.
 * @return {object}
 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
 */
export function newConfiguration(bodyId) {
	return {
		governanceBody: String(bodyId),
		agendaSubmission: 'proposal',
		writtenRoundOpeners: 'presiding',
	}
}
