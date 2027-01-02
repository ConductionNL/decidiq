// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The comparison a recount writes on a voting round: the stored counts beside
// the recounted ones (vote-review-and-recount, REQ-VRR-002).
//
// @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-002-discrepancy-sets-votinground-result-to-disputed-and-creates-a-comparison-note

const COUNTS = ['For', 'Against', 'Abstain']

/**
 * Whether a recount left the round's result disputed.
 *
 * @param {object|null|undefined} round The voting round
 * @return {boolean}
 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-002-discrepancy-sets-votinground-result-to-disputed-and-creates-a-comparison-note
 */
export function isDisputed(round) {
	return round?.result === 'disputed'
}

/**
 * The counts of a recount note that differ, as rows for the banner.
 * A note that is missing, not JSON or without counts gives no rows.
 *
 * @param {string|null|undefined} raw The round's `recountNote`
 * @return {Array<{key: string, original: number, recount: number}>}
 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-002-discrepancy-sets-votinground-result-to-disputed-and-creates-a-comparison-note
 */
export function recountRows(raw) {
	let note
	try {
		note = JSON.parse(raw || '')
	} catch {
		return []
	}

	if (!note || typeof note !== 'object') {
		return []
	}

	return COUNTS
		.filter((key) => Number.isFinite(note['original' + key]) && Number.isFinite(note['recount' + key]))
		.filter((key) => note['original' + key] !== note['recount' + key])
		.map((key) => ({ key, original: note['original' + key], recount: note['recount' + key] }))
}
