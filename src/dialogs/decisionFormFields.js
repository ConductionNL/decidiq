/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Decision fields the decision form never offers, because the server or
 * a flow writes them and the schema refuses a direct write from a member.
 *
 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
 */

/**
 * Motion fields the server writes when an amendment is adopted (#1394).
 *
 * @type {string[]}
 */
export const AMENDMENT_WRITTEN_FIELDS = ['originalText', 'amendmentHistory']

/**
 * Publication fields owned by the publish flow. The form used to send
 * `isPublished: "internal"` and `publishedAt: null` on every create, which
 * the property authorization refused with a 403 for a member who is not an
 * administrator (decidiq#3648).
 *
 * @type {string[]}
 */
export const PUBLICATION_FLOW_FIELDS = ['isPublished', 'publishedAt']

/**
 * Every field the decision form leaves out.
 *
 * @return {string[]} Field keys, in a fresh array.
 */
export function decisionFormExcludedFields() {
	return [...AMENDMENT_WRITTEN_FIELDS, ...PUBLICATION_FLOW_FIELDS]
}
