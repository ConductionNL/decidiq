// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { reactive } from 'vue'

/**
 * Approve and reject row actions of the moderation queue (index page over
 * consultation-reaction). Both open the existing dialog for the clicked row;
 * App.vue renders it and calls the participation endpoints on confirm.
 *
 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
 */

/** The dialog state the row actions fill and App.vue renders from: `kind` and `reaction`. */
export const reactionModerationState = reactive({ kind: null, reaction: null })

/**
 * The row action handlers, keyed by the name the manifest gives them.
 *
 * @param {object} state The reactive dialog state: `kind` (`approve`, `reject` or null) and `reaction`.
 * @return {object} `approveReaction` and `rejectReaction`.
 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
 */
export function createReactionModerationHandlers(state) {
	/**
	 * @param {string} kind `approve` or `reject`.
	 * @return {Function} The row action handler for that kind.
	 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
	 */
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

export const reactionModerationHandlers = createReactionModerationHandlers(
	reactionModerationState,
)

/**
 * The messages shown after an approval or a rejection: done, then failed.
 *
 * @return {object} Messages by kind.
 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
 */
function messagesByKind() {
	return {
		approve: [
			t('decidiq', 'Reaction approved'),
			t('decidiq', 'Could not approve the reaction'),
		],
		reject: [
			t('decidiq', 'Reaction rejected'),
			t('decidiq', 'Could not reject the reaction'),
		],
	}
}

/**
 * Send the moderation to its endpoint and tell the user how it went.
 *
 * @param {object} moderation What to send.
 * @param {string} moderation.kind `approve` or `reject`.
 * @param {string} moderation.id The reaction id.
 * @param {string} moderation.text The approval note or the rejection reason.
 * @param {object} moderation.api The `approve` and `reject` calls.
 * @return {Promise<boolean>} Whether it was saved.
 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
 */
export async function moderateReaction({ kind, id, text, api }) {
	const [done, failed] = messagesByKind()[kind]
	try {
		await api[kind](id, text)
		showSuccess(done)
		return true
	} catch {
		showError(failed)
		return false
	}
}
