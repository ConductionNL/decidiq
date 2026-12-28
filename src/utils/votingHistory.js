/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Helpers for a member's voting history page: the endpoint, the donut
 * segments, the participation line and the 25-row pages of the table.
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */

/** Rows per page of the history table. */
export const PAGE_SIZE = 25

/**
 * The history endpoint of a member in a governance body, before generateUrl().
 *
 * @param {string} participantId The participant id
 * @param {string} governanceBodyId The governance body id
 * @param {string} format `json` or `csv`
 * @return {string}
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */
export function historyUrl(participantId, governanceBodyId, format = 'json') {
	const query = `governanceBodyId=${encodeURIComponent(governanceBodyId)}&format=${format}`
	return `/apps/decidiq/api/voting-behaviour/${encodeURIComponent(participantId)}/history?${query}`
}

/**
 * The statistics endpoint of a member in a governance body, before generateUrl().
 *
 * @param {string} participantId The participant id
 * @param {string} governanceBodyId The governance body id
 * @return {string}
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */
export function statsUrl(participantId, governanceBodyId) {
	return `/apps/decidiq/api/voting-behaviour/${encodeURIComponent(participantId)}?governanceBodyId=${encodeURIComponent(governanceBodyId)}`
}

/**
 * The participation line: `38/40 (95%)`.
 *
 * @param {{participated: number, totalRounds: number, participationRate: number}} stats The stats answer
 * @return {string}
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */
export function participationLine(stats) {
	return `${stats.participated}/${stats.totalRounds} (${Math.round(stats.participationRate)}%)`
}

/**
 * The donut's three segments with their share of the votes cast, in whole percent.
 *
 * @param {{votesFor: number, votesAgainst: number, votesAbstain: number}} stats The stats answer
 * @return {Array<{key: string, count: number, percent: number}>} for, against and abstain; percent is 0 when no vote was cast
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */
export function donutSegments(stats) {
	const parts = [
		['for', stats.votesFor],
		['against', stats.votesAgainst],
		['abstain', stats.votesAbstain],
	]
	const total = parts.reduce((sum, [, count]) => sum + count, 0)
	return parts.map(([key, count]) => ({
		key,
		count,
		percent: total === 0 ? 0 : Math.round((count / total) * 100),
	}))
}

/**
 * One page of rows.
 *
 * @param {Array} rows All rows
 * @param {number} page The 1-based page
 * @return {Array} At most PAGE_SIZE rows
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */
export function pageOf(rows, page) {
	return rows.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE)
}

/**
 * How many pages the rows fill; at least one.
 *
 * @param {number} total The number of rows
 * @return {number}
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */
export function pageCount(total) {
	return Math.max(1, Math.ceil(total / PAGE_SIZE))
}
