/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A decision put to a body in writing (voting-written-resolution): who may
 * open it, what each member answered, and the requests behind the widget.
 * The server decides every refusal; these helpers only shape what the page
 * shows.
 *
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md
 */

import axios from '@nextcloud/axios'
import { emit } from '@nextcloud/event-bus'
import { generateUrl } from '@nextcloud/router'

/** The answers a member can give; `objection` is "discuss this in a meeting". */
export const WRITTEN_ANSWERS = ['for', 'against', 'abstain', 'objection']

/** The membership roles that make up a body's signatory scope. */
export const PRESIDING_ROLES = ['chair', 'vice-chair', 'secretary']

/** The lifecycle states a decision can be put in writing from. */
export const OPEN_FROM = ['proposed', 'deliberating']

/**
 * The id a reference holds: a uuid string or an expanded object.
 *
 * @param {string|object|null|undefined} value The stored reference.
 * @return {string} The id, or ''.
 */
export function refId(value) {
	if (value && typeof value === 'object') {
		return String(value.id || value.uuid || '')
	}
	return value === null || value === undefined ? '' : String(value)
}

/**
 * Whether a membership is active on a day.
 *
 * @param {object} membership The membership.
 * @param {string} today The day, YYYY-MM-DD.
 * @return {boolean} True when started and not ended.
 */
export function isActiveOn(membership, today) {
	const start = String(membership?.startDate || '').slice(0, 10)
	const end = String(membership?.endDate || '').slice(0, 10)
	return (start === '' || start <= today) && (end === '' || end >= today)
}

/**
 * The bodies a person presides over today: the ids of the bodies of their
 * active chair, vice-chair and secretary memberships.
 *
 * @param {Array<object>} memberships The person's memberships.
 * @param {string} today The day, YYYY-MM-DD.
 * @return {Array<string>} The body ids, each once.
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
 */
export function presidingBodyIds(memberships, today) {
	const ids = (memberships || [])
		.filter((m) => PRESIDING_ROLES.includes(m?.role) && isActiveOn(m, today))
		.map((m) => refId(m.governanceBody))
		.filter((id) => id !== '')
	return [...new Set(ids)]
}

/** The body setting value that lets any member open a written round. */
export const OPENERS_MEMBERS = 'members'

/**
 * The bodies a person may put a decision to in writing today: the bodies they
 * preside over, plus every body they are an active member of whose setting
 * `writtenRoundOpeners` is `members`. The server decides; this only shows the button.
 *
 * @param {Array<object>} memberships The person's memberships.
 * @param {object} context The day and the body settings.
 * @param {string} context.today The day, YYYY-MM-DD.
 * @param {Object<string,string>} context.openers The `writtenRoundOpeners` value per body id; a missing body reads as `presiding`.
 * @return {Array<string>} The body ids, each once.
 * @spec openspec/changes/members-open-written-rounds/tasks.md
 */
export function openingBodyIds(memberships, { today, openers } = {}) {
	const ids = new Set(presidingBodyIds(memberships, today))
	for (const m of memberships || []) {
		const id = memberOpeningBodyId(m, { today, openers })
		if (id !== '') {
			ids.add(id)
		}
	}
	return [...ids]
}

/**
 * The body a membership lets its member open a written round on as a member:
 * an active membership of a body whose setting is `members`.
 *
 * @param {object} membership The membership.
 * @param {object} context The day and the body settings, as for openingBodyIds.
 * @param {string} context.today The day, YYYY-MM-DD.
 * @param {Object<string,string>} context.openers The `writtenRoundOpeners` value per body id.
 * @return {string} The body id, or '' when the membership does not let them.
 */
function memberOpeningBodyId(membership, { today, openers }) {
	const id = refId(membership?.governanceBody)
	const opens = id !== '' && isActiveOn(membership, today)
	return opens && openers?.[id] === OPENERS_MEMBERS ? id : ''
}

/**
 * Whether a decision can be put in writing: no meeting, proposed or deliberating,
 * or a draft of the signed-in user, which the open action moves to proposed.
 *
 * @param {object|null} decision The decision.
 * @param {string} uid The signed-in user's id.
 * @return {boolean} True when it can.
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
 */
export function canPutInWriting(decision, uid = '') {
	if (!decision || refId(decision.meeting) !== '') {
		return false
	}
	return OPEN_FROM.includes(decision.lifecycle) || isOwnDraft(decision, uid)
}

/**
 * Whether a decision is a draft the signed-in user owns.
 *
 * @param {object} decision The decision.
 * @param {string} uid The signed-in user's id.
 * @return {boolean} True when it is.
 */
function isOwnDraft(decision, uid) {
	const owner = String(decision['@self']?.owner || decision.owner || '')
	return decision.lifecycle === 'draft' && uid !== '' && owner === uid
}

/**
 * The latest written round of a list, by its opening time.
 *
 * @param {Array<object>} rounds The rounds.
 * @return {object|null} The round, or null.
 */
export function latestWrittenRound(rounds) {
	const written = (rounds || []).filter((r) => r?.procedure === 'written')
	written.sort((a, b) =>
		String(b.openedAt || '').localeCompare(String(a.openedAt || '')),
	)
	return written[0] || null
}

/**
 * Whether a round is still open.
 *
 * @param {object|null} round The round.
 * @return {boolean} True while it has no close time.
 */
export function isOpen(round) {
	return Boolean(round) && !round.closedAt
}

/**
 * Whether an open round's deadline has passed: it waits for the deadline close.
 *
 * @param {object|null} round The round.
 * @param {Date} now Now.
 * @return {boolean} True when open and past its deadline.
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure
 */
export function waitsToClose(round, now) {
	if (!isOpen(round) || !round.votingDeadline) return false
	return new Date(round.votingDeadline).getTime() <= now.getTime()
}

/**
 * Each entitled member with their answer and its time, in electorate order.
 * A member who did not answer has `value` null.
 *
 * @param {object} round The round with its electorate.
 * @param {Array<object>} votes The round's votes.
 * @param {Record<string, string>} names Person names by person id.
 * @return {Array<{membership: string, userId: string, name: string, value: string|null, castAt: string|null}>} The rows.
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-005-the-decision-keeps-a-readable-record-of-the-written-procedure
 */
export function recordRows(round, votes, names) {
	const byMembership = {}
	for (const vote of votes || []) {
		const membership = refId(vote?.membership)
		if (membership === '') continue
		const earlier = byMembership[membership]
		if (!earlier || String(vote.castAt || '') >= String(earlier.castAt || '')) {
			byMembership[membership] = vote
		}
	}
	return (round?.electorate || []).map((member) => {
		const vote = byMembership[member.membership]
		return {
			membership: member.membership,
			userId: member.userId,
			name: (names || {})[member.person] || member.userId || member.membership,
			value: vote ? vote.value : null,
			castAt: vote ? vote.castAt || null : null,
		}
	})
}

/**
 * How many of the electorate answered.
 *
 * @param {Array<{value: string|null}>} rows The record rows.
 * @return {{answered: number, total: number}} The progress.
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page
 */
export function progressOf(rows) {
	return {
		answered: (rows || []).filter(
			(row) => row.value !== null && row.value !== undefined,
		).length,
		total: (rows || []).length,
	}
}

/**
 * Put a decision to a body in writing.
 *
 * @param {object} request decisionId, governanceBodyId, votingDeadline, writtenRule, voteThreshold.
 * @return {Promise<object>} The stored round.
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
 */
export async function openWrittenRound(request) {
	const { data } = await axios.post(
		generateUrl('/apps/decidiq/api/voting-rounds'),
		{
			...request,
			procedure: 'written',
		},
	)
	return data
}

/**
 * Answer a written round as the signed-in member.
 *
 * @param {string} roundId The round.
 * @param {string} value One of WRITTEN_ANSWERS.
 * @return {Promise<{vote: object, round: object}>} The stored vote and the round after it.
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page
 */
export async function answerWrittenRound(roundId, value) {
	const { data } = await axios.post(
		generateUrl('/apps/decidiq/api/voting-rounds/{id}/cast', { id: roundId }),
		{ value },
	)
	return data
}

/**
 * Tell the page an answer was saved. The answer lands on the round, not on the
 * decision, so the "What now?" card reads the member's own answer again on the
 * page refresh rather than on a change of the decision.
 *
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#scenario-req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
 */
export function announceAnswer() {
	emit('cn:page:refresh', {})
}

/**
 * The per-member answer links of a written round, for its opener or a signatory of its body (REQ-WRS-008).
 *
 * Resolves to null when the server refuses the list (403) or knows no such
 * round (404): only the opener and the chair, vice-chair or secretary see every member's links.
 *
 * @param {string} roundId The voting round id.
 * @return {Promise<{roundId: string, open: boolean, links: Array<object>}|null>} The list, or null.
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */
export async function fetchAnswerLinks(roundId) {
	try {
		const { data } = await axios.get(
			generateUrl('/apps/decidiq/api/voting-rounds/{id}/answer-links', {
				id: roundId,
			}),
		)
		return data
	} catch (error) {
		if ([403, 404].includes(error?.response?.status)) {
			return null
		}
		throw error
	}
}

/**
 * Whether the page was opened through a member's in-app answer link (`?answer=1`).
 *
 * @param {object|undefined} route The current vue-router route.
 * @return {boolean} True when the answer panel should open.
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */
export function opensAnswerPanel(route) {
	return String(route?.query?.answer ?? '') === '1'
}

/** The id of the decision page's tab that holds the written round and its answer buttons. */
export const ANSWER_TAB = 'decision-panel-route'

/**
 * Where an in-app answer link lands: the decision page on the tab with the answer
 * buttons. A link without a tab in its hash (every notification and mail carries
 * `?answer=1` only) is sent on to that tab; any other route goes on unchanged.
 *
 * @param {object} to The vue-router target route.
 * @return {true|object} `true` to go on, or the same route with the tab in its hash.
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */
export function answerLinkTarget(to) {
	if (to?.name !== 'DecisionDetail' || !opensAnswerPanel(to) || to.hash) {
		return true
	}
	return { path: to.path, query: to.query, hash: `#${ANSWER_TAB}`, replace: true }
}

/**
 * Open the answer panel from elsewhere on the decision page: mark the address as an
 * answer link and switch the tab strip to the tab with the answer buttons. The tab
 * strip follows the hash on `hashchange`, which a router navigation does not fire.
 *
 * @param {object} router The vue-router instance.
 * @param {object} route The current route.
 * @return {Promise<void>}
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else
 */
export async function goToAnswerPanel(router, route) {
	await router.replace({
		path: route.path,
		query: { ...(route.query || {}), answer: '1' },
		hash: `#${ANSWER_TAB}`,
	})
	window.dispatchEvent(new HashChangeEvent('hashchange'))
}

/**
 * The signed-in member's own state in the decision's open written round.
 *
 * @param {string} decisionId The decision.
 * @return {Promise<{open: boolean, inElectorate: boolean, answered: boolean}|null>} The state, or null when it cannot be read.
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else
 */
export async function fetchOwnAnswer(decisionId) {
	try {
		const { data } = await axios.get(
			generateUrl('/apps/decidiq/api/decisions/{id}/written-round/own-answer', {
				id: decisionId,
			}),
		)
		return data
	} catch {
		return null
	}
}

/**
 * The round's votes with a just-stored vote in place of the member's earlier one,
 * so the page counts an answer the moment the server stored it, even when a read
 * right after the save does not list it yet.
 *
 * @param {Array<object>} votes The votes the page holds.
 * @param {object|null|undefined} vote The vote the server stored.
 * @return {Array<object>} The votes.
 * @spec openspec/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page
 */
export function withStoredVote(votes, vote) {
	const membership = refId(vote?.membership)
	if (membership === '') {
		return votes || []
	}
	return [
		...(votes || []).filter((earlier) => refId(earlier?.membership) !== membership),
		vote,
	]
}

/**
 * The server's message of a refused request, or the fallback.
 *
 * @param {Error|object} error The axios error.
 * @param {string} fallback The fallback text.
 * @return {string} The message.
 */
export function refusalOf(error, fallback) {
	return error?.response?.data?.message || error?.message || fallback
}
