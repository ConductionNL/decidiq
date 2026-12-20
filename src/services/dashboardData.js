/*!
 * dashboardData — centralised OpenRegister fetch helpers for the v2
 * dashboard widgets (Decision 3).
 *
 * Each named helper wraps `useObjectStore().fetchCollection(type, params)`
 * with the OR filter parameters that widget needs, so the eleven widget
 * SFCs never hand-roll OR query conventions and unit tests can mock this
 * single module instead of the Pinia store. Every helper resolves to the
 * results array (fetchCollection returns `data.results || data`).
 *
 * Identical reads share one request while it is in flight: the KPI card and
 * the list widget of the same subject (upcoming meetings, pending votes,
 * decisions) mount together and ask OpenRegister the same question, so the
 * first screen used to send each of those reads twice. Only the pending
 * promise is shared; once it settles the next call reads afresh, so nothing
 * is ever served stale.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

import { ensureRelationType } from '../components/tabs/useRelationStore.js'
import { useObjectStore } from '../store/store.js'
import {
	isOpenVotingRound,
	pendingVotingRounds,
	resolveParticipantId,
} from '../views/dashboard/widgets/widgetLogic.js'

/** Pending reads by `<type>?<params>`, dropped as soon as they settle. */
const pendingReads = new Map()

/**
 * Run `read` for (type, params), or join the identical read already in flight.
 *
 * @param {string} type Logical OpenRegister type.
 * @param {object} params Filter params of the read.
 * @param {() => Promise<Array<object>>} read Starts the read; resolves to the results array.
 *
 * @return {Promise<Array<object>>} The read's results.
 */
export function sharedRead(type, params, read) {
	const key = type + '?' + JSON.stringify(params ?? {})
	if (pendingReads.has(key)) {
		return pendingReads.get(key)
	}
	const promise = Promise.resolve()
		.then(read)
		.finally(() => pendingReads.delete(key))
	pendingReads.set(key, promise)
	return promise
}

/**
 * Fetch a collection through the shared object store, joining an identical
 * read that is still in flight.
 *
 * @param {string} type Logical OpenRegister type.
 * @param {object} params Filter params.
 *
 * @return {Promise<Array<object>>} The collection.
 */
function fetchShared(type, params) {
	return sharedRead(type, params, () =>
		useObjectStore().fetchCollection(type, params),
	)
}

/**
 * Fetch meetings, optionally narrowed by lifecycle.
 *
 * @param {object} [params] Extra OR filter params (e.g. { lifecycle: 'scheduled' }).
 *
 * @return {Promise<Array<object>>} Meeting objects.
 */
export function getMeetings(params = {}) {
	return fetchShared('meeting', params)
}

/**
 * Fetch agenda items, e.g. those of a set of meetings ({ meeting: [ids] }).
 * The Meeting schema holds no list of its items; an item points at its meeting.
 *
 * @param {object} [params] Extra OR filter params.
 *
 * @return {Promise<Array<object>>} Agenda-item objects.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-upcoming-meetings-list-widget
 */
export function getAgendaItems(params = {}) {
	return fetchShared('agenda-item', params)
}

/**
 * Fetch voting rounds, optionally narrowed by lifecycle (e.g. "open").
 *
 * @param {object} [params] Extra OR filter params.
 *
 * @return {Promise<Array<object>>} Voting-round objects.
 */
export function getVotingRounds(params = {}) {
	return fetchShared('voting-round', params)
}

/**
 * Fetch votes, optionally narrowed by participant.
 *
 * @param {object} [params] Extra OR filter params (e.g. { participant: id }).
 *
 * @return {Promise<Array<object>>} Vote objects.
 */
export function getVotes(params = {}) {
	return fetchShared('vote', params)
}

/**
 * Fetch action items, optionally narrowed by assignee / status.
 *
 * @param {object} [params] Extra OR filter params.
 *
 * @return {Promise<Array<object>>} Action-item objects.
 */
export function getActionItems(params = {}) {
	return fetchShared('action-item', params)
}

/**
 * Fetch motions, optionally narrowed by lifecycle.
 *
 * @param {object} [params] Extra OR filter params.
 *
 * @return {Promise<Array<object>>} Motion objects.
 */
export function getMotions(params = {}) {
	return fetchShared('motion', params)
}

/**
 * Fetch decisions, optionally sorted / paginated.
 *
 * @param {object} [params] Extra OR filter params (e.g. { _order: ..., _limit: 10 }).
 *
 * @return {Promise<Array<object>>} Decision objects.
 */
export function getDecisions(params = {}) {
	return fetchShared('decision', params)
}

/**
 * Fetch participants (used to resolve the current NC user → participant id).
 *
 * @param {object} [params] Extra OR filter params.
 *
 * @return {Promise<Array<object>>} Participant objects.
 */
export function getParticipants(params = {}) {
	return fetchShared('participant', params)
}

/**
 * Fetch minutes, optionally narrowed by lifecycle (e.g. "review").
 *
 * @param {object} [params] Extra OR filter params.
 *
 * @return {Promise<Array<object>>} Minutes objects.
 */
export function getMinutes(params = {}) {
	return fetchShared('minutes', params)
}

/**
 * Fetch governance bodies (used by the empty-state detection).
 *
 * @param {object} [params] Extra OR filter params.
 *
 * @return {Promise<Array<object>>} Governance-body objects.
 */
export function getGovernanceBodies(params = {}) {
	return fetchShared('governance-body', params)
}

/**
 * Fetch long-term agenda items, optionally narrowed by lifecycle.
 *
 * @param {object} [params] Extra OR filter params (e.g. { lifecycle: ['planned', 'postponed'] }).
 *
 * @return {Promise<Array<object>>} Planned-agenda items.
 *
 * @spec openspec/changes/archive/2026-11-24-termijnagenda/specs/termijnagenda-register/spec.md#requirement-req-lta-010-dashboard-kpi-for-overdue-termijnagenda-items
 */
export function getPlannedAgendaItems(params = {}) {
	return sharedRead('planned-agenda-item', params, () =>
		ensureRelationType('planned-agenda-item').fetchCollection(
			'planned-agenda-item',
			params,
		),
	)
}

/**
 * The open voting rounds the current user still has to vote in, read with as
 * little as the dashboard needs: only the user's own participant record (not
 * every participant), and only that participant's votes, which are not read
 * at all when the user is no voting member.
 *
 * @param {string|null|undefined} uid Nextcloud user id of the current user.
 *
 * @return {Promise<Array<object>>} The open rounds awaiting the user's vote.
 */
export function getPendingVotingRounds(uid) {
	if (!uid) {
		return Promise.resolve([])
	}
	return sharedRead('pending-voting-rounds', { uid }, () =>
		readPendingVotingRounds(uid),
	)
}

/**
 * The reads behind getPendingVotingRounds.
 *
 * @param {string} uid Nextcloud user id of the current user.
 *
 * @return {Promise<Array<object>>} The open rounds awaiting the user's vote.
 */
async function readPendingVotingRounds(uid) {
	const [participants, rounds] = await Promise.all([
		getParticipants({ nextcloudUserId: uid }),
		getVotingRounds(),
	])
	const participantId = resolveParticipantId(participants, uid)
	// A round has no lifecycle to filter on: it is open from openedAt to closedAt.
	const openRounds = (rounds ?? []).filter(isOpenVotingRound)
	if (
		participantId === null
		|| participantId === undefined
		|| !openRounds.length
	) {
		return []
	}
	const votes = await getVotes({ participant: participantId })
	return pendingVotingRounds(openRounds, votes, participantId)
}
