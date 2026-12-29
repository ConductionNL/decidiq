// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'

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

/**
 * Send the moderation to its endpoint and tell the user how it went.
 *
 * @param {string} kind `approve` or `reject`.
 * @param {object} reaction The reaction the dialog was opened for.
 * @param {string} text The approval note or the rejection reason.
 * @param {object} api The `approve` and `reject` calls.
 * @return {Promise<boolean>} Whether it was saved.
 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
 */
export async function moderateReaction(kind, reaction, text, api) {
	const messages = {
		approve: [
			t('decidiq', 'Reaction approved'),
			t('decidiq', 'Could not approve the reaction'),
		],
		reject: [
			t('decidiq', 'Reaction rejected'),
			t('decidiq', 'Could not reject the reaction'),
		],
	}[kind]
	try {
		await api[kind](reaction.id, text)
		showSuccess(messages[0])
		return true
	} catch {
		showError(messages[1])
		return false
	}
}
