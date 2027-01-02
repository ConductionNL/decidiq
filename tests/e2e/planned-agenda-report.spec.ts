/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The planned agenda report is the engine template `planned-agenda`
 * (decidiq#3264). The old report code is gone, so parity is proven against the
 * list: for a fixture of items, the rows the report renders for each filter
 * are the rows the list returns for the same filter, ordered by planned period.
 *
 * Every test seeds its own items under a governance body made up for the run,
 * filters on it, and removes the items afterwards.
 *
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */

import type { Actor } from './support/api-actors.ts'

import { expect, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import { BASE_URL as BASE } from './base-url.ts'
import {
	adminActor,
	createObject,
	disposeActors,
	ObjectLedger,
	OR,
} from './support/api-actors.ts'

const GENERATE = `${BASE}/index.php/apps/openregister/api/reports/generate`
const ledger = new ObjectLedger(['planned-agenda-item'])
const body = randomUUID()
const holder = randomUUID()

let admin: Actor
let topic: string
let trackId: string

/**
 * Seed one planned agenda item of the run's governance body.
 *
 * @param subject  The subject.
 * @param period   The planned period.
 * @param parent   The topic it belongs to, if any.
 * @return The created object's id.
 *
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */
async function seed(subject: string, period: string, parent?: string): Promise<string> {
	const item = await createObject(admin, ledger, 'planned-agenda-item', {
		subject,
		governanceBody: body,
		plannedPeriod: period,
		expectedType: 'decision',
		ownerType: 'person',
		lifecycle: 'planned',
		owner: holder,
		...(parent === undefined ? {} : { parentItem: parent }),
	})
	return item.id ?? item['@self']?.id
}

/**
 * The subjects the report lists for a filter of the run's governance body.
 *
 * @param filter The extra template parameters.
 * @return The subjects, in report order.
 *
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */
async function reportSubjects(filter: Record<string, string>): Promise<string[]> {
	const resp = await admin.ctx.post(GENERATE, {
		data: {
			templateId: 'planned-agenda',
			format: 'json',
			year: new Date().getFullYear(),
			parameters: { governanceBody: body, ...filter },
		},
	})
	expect(resp.status(), await resp.text()).toBe(200)
	const report = await resp.json()
	return report.sections[0].table.rows.map((row: string[]) => row[0])
}

/**
 * The subjects the list returns for the same filter.
 *
 * @param filter The extra list filters.
 * @return The subjects, in no set order.
 *
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */
async function listSubjects(filter: Record<string, string>): Promise<string[]> {
	const query = new URLSearchParams({ governanceBody: body, _limit: '100', ...filter })
	const resp = await admin.ctx.get(`${OR}/planned-agenda-item?${query.toString()}`)
	expect(resp.status()).toBe(200)
	return (await resp.json()).results.map((item: { subject: string }) => item.subject)
}

test.beforeAll(async ({ playwright }) => {
	admin = await adminActor(playwright)
	topic = await seed('Budget topic', '2027-Q2')
	trackId = await seed('Budget track', '2027-Q1', topic)
	await seed('Housing topic', '2027-Q3')
})

test.afterAll(async () => {
	await ledger.cleanup(admin)
	await disposeActors(admin)
})

test.describe('planned agenda report on the engine', () => {
	test('lists the items ordered by planned period', async () => {
		expect(await reportSubjects({})).toEqual(['Budget track', 'Budget topic', 'Housing topic'])
	})

	test('a planned period filter gives the list rows', async () => {
		const filter = { plannedPeriod: '2027-Q2' }
		expect(await reportSubjects(filter)).toEqual(await listSubjects(filter))
	})

	test('a topic filter gives the tracks the list gives', async () => {
		const filter = { parentItem: topic }
		expect(trackId).not.toBe('')
		expect(await reportSubjects(filter)).toEqual(await listSubjects(filter))
	})

	test('a filter with several values is refused by the engine', async () => {
		const resp = await admin.ctx.post(GENERATE, {
			data: {
				templateId: 'planned-agenda',
				format: 'json',
				year: new Date().getFullYear(),
				parameters: { lifecycle: ['planned', 'postponed'] },
			},
		})
		expect(resp.status()).toBe(400)
	})

	test('a request without a period is refused, so the page always sends one', async () => {
		const resp = await admin.ctx.post(GENERATE, {
			data: { templateId: 'planned-agenda', format: 'json', parameters: {} },
		})
		expect(resp.status()).toBe(400)
	})

	test('the Topics only view gives the topics the list gives', async () => {
		const filter = { parentItem: 'IS NULL' }
		const fromList = await listSubjects(filter)
		expect(fromList.length).toBe(2)
		expect((await reportSubjects(filter)).sort()).toEqual(fromList.sort())
	})
})
