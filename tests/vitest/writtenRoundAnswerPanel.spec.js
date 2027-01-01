/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A member answers a written round in one step: the in-app link and the
 * Overview button open the tab with the answer buttons, and a stored answer
 * counts in the same tab without a reload.
 *
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 * @spec openspec/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page
 */

import * as path from 'path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { loadSfcScript } from './helpers/sfcScript.js'

vi.mock('@nextcloud/axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) =>
		url.replace(/\{(\w+)\}/g, (_, key) => params[key]),
}))

const { default: axios } = await import('@nextcloud/axios')
const written = await import('../../src/utils/writtenRound.js')
const {
	ANSWER_TAB,
	answerLinkTarget,
	fetchOwnAnswer,
	goToAnswerPanel,
	progressOf,
	recordRows,
	withStoredVote,
} = written

const TABS = path.resolve(__dirname, '../../src/components/tabs')
const DECISION = path.resolve(__dirname, '../../src/components/decision')

const round = {
	id: 'r-1',
	procedure: 'written',
	votingDeadline: '2099-01-08T16:00:00Z',
	closedAt: null,
	electorate: [
		{ membership: 'm-marleen', person: 'p-marleen', userId: 'marleen' },
		{ membership: 'm-ruben', person: 'p-ruben', userId: 'ruben' },
		{ membership: 'm-remco', person: 'p-remco', userId: 'remco' },
	],
	electorateUserIds: ['marleen', 'ruben', 'remco'],
}

class FakeHashChangeEvent {
	constructor(type) {
		this.type = type
	}
}

beforeEach(() => {
	vi.stubGlobal('window', { dispatchEvent: vi.fn() })
	vi.stubGlobal('HashChangeEvent', FakeHashChangeEvent)
	axios.get.mockReset()
	axios.post.mockReset()
})

afterEach(() => {
	vi.unstubAllGlobals()
})

describe('the in-app answer link opens the answer tab (REQ-WRS-008-S1)', () => {
	it('sends a decision page with ?answer=1 on to the route-and-voting tab', () => {
		const to = { name: 'DecisionDetail', path: '/decisions/d-1', query: { answer: '1' }, hash: '' }

		expect(answerLinkTarget(to)).toEqual({
			path: '/decisions/d-1',
			query: { answer: '1' },
			hash: '#decision-panel-route',
			replace: true,
		})
		expect(ANSWER_TAB).toBe('decision-panel-route')
	})

	it('leaves a link that already names a tab, another page and a plain visit alone', () => {
		expect(answerLinkTarget({ name: 'DecisionDetail', path: '/decisions/d-1', query: { answer: '1' }, hash: '#decision-files' })).toBe(true)
		expect(answerLinkTarget({ name: 'MeetingDetail', path: '/meetings/m-1', query: { answer: '1' }, hash: '' })).toBe(true)
		expect(answerLinkTarget({ name: 'DecisionDetail', path: '/decisions/d-1', query: {}, hash: '' })).toBe(true)
		expect(answerLinkTarget(undefined)).toBe(true)
	})

	it('opens the tab from elsewhere on the page through the hash the tab strip follows', async () => {
		const router = { replace: vi.fn(async () => {}) }

		await goToAnswerPanel(router, { path: '/decisions/d-1', query: { from: 'x' } })

		expect(router.replace).toHaveBeenCalledWith({
			path: '/decisions/d-1',
			query: { from: 'x', answer: '1' },
			hash: '#decision-panel-route',
		})
		expect(window.dispatchEvent).toHaveBeenCalledTimes(1)
		expect(window.dispatchEvent.mock.calls[0][0].type).toBe('hashchange')
	})
})

describe('a stored answer counts without a reload (REQ-WRS-002)', () => {
	it('puts the stored vote in place of the member\'s earlier one', () => {
		const earlier = [
			{ membership: 'm-ruben', value: 'against', castAt: '2027-01-01T10:00:00Z' },
			{ membership: 'm-remco', value: 'for', castAt: '2027-01-01T10:00:00Z' },
		]
		const stored = { membership: 'm-ruben', value: 'for', castAt: '2027-01-01T11:00:00Z' }

		expect(withStoredVote(earlier, stored)).toEqual([earlier[1], stored])
		expect(withStoredVote(null, stored)).toEqual([stored])
		expect(withStoredVote(earlier, null)).toBe(earlier)
	})

	/**
	 * The written round tab's script, with the real helpers and `answerWrittenRound` answered by `cast`.
	 *
	 * @param {Function} cast The double of answerWrittenRound.
	 * @return {object} The component options.
	 */
	function tab(cast) {
		return loadSfcScript(path.join(TABS, 'WrittenResolutionTab.vue'), {
			'@conduction/nextcloud-vue': {},
			'@nextcloud/auth': { getCurrentUser: () => ({ uid: 'ruben' }) },
			'@nextcloud/vue': {},
			'../../modals/WrittenResolutionModal.vue': { default: {} },
			'./WrittenRoundLinksBlock.vue': { default: {} },
			'../../utils/writtenRound.js': { ...written, answerWrittenRound: cast },
			'./objectIdRefresher.js': { objectIdRefresher: {} },
			'./useRelationStore.js': { ensureRelationType: () => ({}) },
		})
	}

	it('shows 1 of 3 and the member\'s answer, and reads the answer links again, even when the read after the save lists no vote yet', async () => {
		const vote = { membership: 'm-ruben', value: 'for', castAt: '2027-01-01T18:13:27Z', votingRound: 'r-1' }
		const cast = vi.fn(async () => ({ vote, round: { ...round, result: null } }))
		const component = tab(cast)
		const links = { load: vi.fn() }
		const vm = {
			round: { ...round },
			votes: [],
			names: {},
			saving: false,
			answerError: '',
			$refs: { links },
			t: (_app, text) => text,
			// The read right after the save does not list the new vote yet.
			refresh: vi.fn(async function() {
				this.votes = []
			}),
		}
		vm.applyStored = component.methods.applyStored.bind(vm)

		await component.methods.answerWith.call(vm, 'for')

		expect(cast).toHaveBeenCalledWith('r-1', 'for')
		expect(vm.refresh).toHaveBeenCalledTimes(1)
		const rows = recordRows(vm.round, vm.votes, vm.names)
		expect(progressOf(rows)).toEqual({ answered: 1, total: 3 })
		expect(rows.find((row) => row.userId === 'ruben').value).toBe('for')
		expect(links.load).toHaveBeenCalledTimes(1)
		expect(vm.answerError).toBe('')
		expect(vm.saving).toBe(false)
	})

	it('takes the settled round the server answered with, so a closed round shows closed', () => {
		const component = tab(vi.fn())
		const vm = { round: { ...round }, votes: [], $refs: {} }

		component.methods.applyStored.call(vm, {
			vote: { membership: 'm-remco', value: 'for' },
			round: { id: 'r-1', closedAt: '2027-01-01T18:20:00Z', result: 'adopted', closedReason: 'all-answered' },
		})

		expect(vm.round.closedAt).toBe('2027-01-01T18:20:00Z')
		expect(vm.round.result).toBe('adopted')
		expect(vm.round.electorate).toHaveLength(3)
		expect(vm.votes).toHaveLength(1)
	})

	it('ignores a round that is not the one on the page', () => {
		const component = tab(vi.fn())
		const vm = { round: { ...round }, votes: [], $refs: {} }

		component.methods.applyStored.call(vm, { round: { id: 'r-other', result: 'rejected' } })

		expect(vm.round.result).toBeUndefined()
	})
})

describe('the Overview offers the answer as a button (REQ-WRS-007-S5)', () => {
	/**
	 * The Overview prompt's script, with `goTo` answering goToAnswerPanel.
	 *
	 * @param {Function} goTo The double of goToAnswerPanel.
	 * @return {object} The component options.
	 */
	function prompt(goTo) {
		return loadSfcScript(path.join(DECISION, 'WrittenRoundAnswerPrompt.vue'), {
			'@nextcloud/vue': {},
			'../../utils/writtenRound.js': { fetchOwnAnswer, goToAnswerPanel: goTo },
		})
	}

	it('reads the member\'s own state only while a written round is open', async () => {
		axios.get.mockResolvedValue({ data: { open: true, inElectorate: true, answered: false } })
		const component = prompt(vi.fn())
		const open = { objectId: 'd-1', objectData: { writtenRoundState: 'open' }, state: null }
		const none = { objectId: 'd-1', objectData: { writtenRoundState: 'closed' }, state: { open: true } }

		await component.methods.load.call(open)
		await component.methods.load.call(none)

		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(axios.get).toHaveBeenCalledWith('/apps/decidiq/api/decisions/d-1/written-round/own-answer')
		expect(open.state).toEqual({ open: true, inElectorate: true, answered: false })
		expect(none.state).toBeNull()
	})

	it('shows nothing when the own state cannot be read', async () => {
		axios.get.mockRejectedValue(new Error('offline'))

		expect(await fetchOwnAnswer('d-1')).toBeNull()
	})

	it('opens the answer tab on a press', async () => {
		const goTo = vi.fn(async () => {})
		const component = prompt(goTo)
		const vm = { $router: { name: 'router' }, $route: { path: '/decisions/d-1', query: {} } }

		await component.methods.openAnswerPanel.call(vm)

		expect(goTo).toHaveBeenCalledWith(vm.$router, vm.$route)
	})
})
