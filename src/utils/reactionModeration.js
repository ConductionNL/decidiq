// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Approve and reject row actions of the moderation queue (index page over
 * consultation-reaction). Both open the existing dialog for the clicked row;
 * App.vue renders it and calls the participation endpoints on confirm.
 *
 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
 */

/**
 * The row action handlers, keyed by the name the manifest gives them.
 *
 * @param {object} state The reactive dialog state App.vue renders from: `kind` (`approve`, `reject` or null) and `reaction`.
 * @return {object} `approveReaction` and `rejectReaction`.
 */
export function createReactionModerationHandlers(state) {
	const open =
		(kind) =>
		({ item = null } = {}) => {
			if (!item || !item.id) {
				return
			}
			state.reaction = item
			state.kind = kind
		}
	return {
		approveReaction: open('approve'),
		rejectReaction: open('reject'),
	}
}
