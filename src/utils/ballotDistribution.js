// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Ballot distribution of an open voting round: how many invited members have
 * voted, and the reminder the chair or secretary sends to the others.
 *
 * GET /api/voting-rounds/{id}/distribution answers `{ invited, voted }` and
 * nothing else; POST /api/voting-rounds/{id}/remind answers `{ reminded }`.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */

/** Seconds the reminder button stays disabled after a reminder went out. */
export const REMIND_COOLDOWN_SECONDS = 60

/** How often the counter is read, in milliseconds. */
export const DISTRIBUTION_POLL_MS = 5000

/**
 * The app-relative path of a round's distribution read.
 *
 * @param {string} roundId Voting round UUID.
 *
 * @return {string} The path to pass to generateUrl().
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
export function distributionPath(roundId) {
	return `/apps/decidiq/api/voting-rounds/${encodeURIComponent(roundId)}/distribution`
}

/**
 * The app-relative path of a round's manual reminder.
 *
 * @param {string} roundId Voting round UUID.
 *
 * @return {string} The path to pass to generateUrl().
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
export function remindPath(roundId) {
	return `/apps/decidiq/api/voting-rounds/${encodeURIComponent(roundId)}/remind`
}

/**
 * Read the server's answer as two non-negative whole numbers, or null when it
 * is not one.
 *
 * @param {?object} payload The JSON body of the distribution read.
 *
 * @return {?{invited: number, voted: number}} The counts.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
export function readDistribution(payload) {
	const invited = payload?.invited
	const voted = payload?.voted
	if (
		!Number.isInteger(invited)
		|| !Number.isInteger(voted)
		|| invited < 0
		|| voted < 0
	) {
		return null
	}
	return { invited, voted }
}

/**
 * Whole seconds left before the reminder button is enabled again.
 *
 * @param {number} disabledUntil When the button is enabled again, in epoch milliseconds (0 when it never was disabled).
 * @param {number} now The current time, in epoch milliseconds.
 *
 * @return {number} Seconds left, 0 when the button is enabled.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
export function cooldownSecondsLeft(disabledUntil, now) {
	return Math.max(0, Math.ceil((disabledUntil - now) / 1000))
}

/**
 * Whether the reminder carries the notice that, on a secret round, it also reaches members who have already voted.
 *
 * The server cannot tell who voted on a secret round without breaking its secrecy, so the chair is told before sending.
 *
 * @param {boolean} canRemind Whether the reader may send the reminder.
 * @param {boolean} secretRound Whether the round is a secret ballot.
 *
 * @return {boolean} True when the notice is shown.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
export function showsSecretRoundNotice(canRemind, secretRound) {
	return canRemind === true && secretRound === true
}

/**
 * The participation of a closed round, read from its stored ballot counts (for, against, abstain).
 *
 * @param {object} row The closed voting round object.
 *
 * @return {{voted: number, invited: number, closed: boolean}|null} The counts, or null without a number of eligible voters.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
function closedParticipation(row) {
	const invited = row.eligibleVoters === null ? NaN : Number(row.eligibleVoters)
	if (!Number.isInteger(invited) || invited < 0) {
		return null
	}
	const voted = ['votesFor', 'votesAgainst', 'votesAbstain']
		.map((key) => Number(row[key]) || 0)
		.reduce((sum, count) => sum + count, 0)
	return { voted, invited, closed: true }
}

/**
 * The participation of a voting round as shown in the voting round list.
 *
 * A closed round reads its stored ballot counts against its eligible voters; an open round reads the live counts the distribution endpoint answered.
 *
 * @param {object|null} row The voting round object.
 * @param {{invited: number, voted: number}|null} distribution The live counts of an open round, or null when not read yet.
 *
 * @return {{voted: number, invited: number, closed: boolean}|null} The counts, or null when they are not known.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
export function participationOf(row, distribution) {
	if (row?.closedAt) {
		return closedParticipation(row)
	}
	if (!row || !distribution) {
		return null
	}
	return { voted: distribution.voted, invited: distribution.invited, closed: false }
}

/**
 * Read the live counts of a round from the distribution endpoint.
 *
 * @param {(path: string) => string} generateUrl The Nextcloud URL builder.
 * @param {string} roundId UUID of the voting round.
 *
 * @return {Promise<{invited: number, voted: number}|null>} The counts, or null when the read failed.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
export async function fetchDistribution(generateUrl, roundId) {
	try {
		const resp = await fetch(generateUrl(distributionPath(roundId)), {
			headers: { Accept: 'application/json', requesttoken: OC.requestToken },
		})
		return resp.ok ? readDistribution(await resp.json()) : null
	} catch {
		return null
	}
}

/**
 * The UUID of a voting round whose live counts are worth reading: an open round with an id.
 *
 * @param {object|null} row The voting round object.
 *
 * @return {string|null} The UUID, or null for a closed round, a round without an id or no round.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
export function openRoundId(row) {
	if (!row || row.closedAt) {
		return null
	}
	return row.id ?? row['@self']?.id ?? null
}
