/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The video call of a digital meeting, launched from the meeting page
 * (p4-integration REQ-TALK-001 and REQ-TALK-002). Needs Talk (spreed).
 *
 * The meeting page draws the Video call widget: Create video call while no
 * room is linked, Join video call once one is. The test drives those two
 * buttons and reads the outcome from Talk itself, so a widget that drew a
 * Join link without a room behind it fails here.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON. A Join link pointing at a
 * room nobody can read, or a second room made on the second visit. So the
 * room is read back by its token (name and type), its participants are read
 * from Talk, and the number of rooms with the meeting's title is counted
 * after the second visit.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'
import { openVideoCall } from '../video-call-widget.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	objId,
	writeHeaders,
} from '../workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const OCS = '/ocs/v2.php'
const TALK = `${OCS}/apps/spreed/api/v4`
const OCS_HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

/** Two members of the body, and one account that is not a member. */
const MEMBERS = [`${tag}-m1`, `${tag}-m2`]
const OUTSIDER = `${tag}-out`
const PASSWORD = `Pw-${ledger.runId}-talk!`

/** Talk room tokens this run made, removed in afterAll. */
const rooms = new Set<string>()

/**
 * Create a Nextcloud account through the provisioning API.
 *
 * @param page An admin page.
 * @param uid The account id.
 */
async function addUser(page: Page, uid: string): Promise<void> {
	const res = await page.request.post(`${BASE}${OCS}/cloud/users`, {
		headers: { ...(await writeHeaders(page)), ...OCS_HEADERS },
		data: { userid: uid, password: PASSWORD },
	})
	expect(res.ok(), `create user ${uid} -> ${res.status()}`).toBeTruthy()
}

/**
 * Read a Talk room as one account.
 *
 * @param api A request context.
 * @param token The room token.
 * @return The HTTP status and the room data.
 */
async function readRoom(
	api: APIRequestContext,
	token: string,
): Promise<{ status: number; room: Record<string, any> }> {
	const res = await api.get(`${BASE}${TALK}/room/${token}`, {
		headers: OCS_HEADERS,
	})
	const body = await res.json().catch(() => ({}))
	return { status: res.status(), room: body?.ocs?.data ?? {} }
}

/**
 * The admin's Talk rooms whose name starts with a meeting title.
 *
 * @param page An admin page.
 * @param name The meeting title.
 * @return The tokens of those rooms.
 */
async function roomsNamed(page: Page, name: string): Promise<string[]> {
	const res = await page.request.get(`${BASE}${TALK}/room`, {
		headers: OCS_HEADERS,
	})
	expect(res.ok(), `list rooms -> ${res.status()}`).toBeTruthy()
	const list: Record<string, any>[] = (await res.json())?.ocs?.data ?? []
	return list
		.filter((r) => String(r.displayName).startsWith(name))
		.map((r) => String(r.token))
}

/**
 * The token in a Join video call link.
 *
 * @param page The meeting page.
 * @return The token.
 */
async function joinToken(page: Page): Promise<string> {
	const join = page.getByTestId('meeting-video-call-join')
	await expect(join).toBeVisible({ timeout: 30_000 })
	const href = String(await join.getAttribute('href'))
	const match = href.match(/\/call\/([A-Za-z0-9]+)$/)
	expect(match, `Join links to a Talk room: ${href}`).not.toBeNull()
	return match![1]
}

test.describe('A digital meeting launches its video call in Talk', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	let meetingId = ''
	const title = `${tag}-digitale-raad`

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		for (const uid of [...MEMBERS, OUTSIDER]) {
			await addUser(page, uid)
		}
		const body = await createObject(page, ledger, 'governance-body', {
			name: `${tag}-body`,
			bodyType: 'legislative',
			domain: `${tag} council`,
		})
		for (const uid of MEMBERS) {
			await createObject(page, ledger, 'participant', {
				displayName: uid,
				role: 'member',
				governanceBody: objId(body),
				nextcloudUserId: uid,
			})
		}
		const meeting = await createObject(page, ledger, 'meeting', {
			title,
			meetingMode: 'digital',
			scheduledDate: '2027-03-04T19:30:00Z',
			governanceBody: objId(body),
		})
		meetingId = objId(meeting)
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		const headers = { ...(await writeHeaders(page)), ...OCS_HEADERS }
		for (const token of rooms) {
			await page.request.delete(`${BASE}${TALK}/room/${token}`, { headers })
		}
		for (const uid of [...MEMBERS, OUTSIDER]) {
			await page.request.delete(`${BASE}${OCS}/cloud/users/${uid}`, {
				headers,
			})
		}
		await cleanupAll(page, ledger)
		await page.close()
	})

	// @e2e p4-integration::launch-video-call-creates-talk-room
	// @e2e p4-integration::participants-granted-talk-room-access
	test('launching the call creates a Talk room named after the meeting, with the members in it', async ({
		page,
		playwright,
	}) => {
		const widget = await openVideoCall(page, meetingId)
		const create = widget.getByTestId('meeting-video-call-create')
		await expect(create).toBeVisible({ timeout: 30_000 })
		await expect(page.getByTestId('meeting-video-call-join')).toHaveCount(0)

		await create.click()
		const token = await joinToken(page)
		rooms.add(token)

		// The room behind the link carries the meeting's title and is a group
		// room: only invited accounts are in it.
		const { status, room } = await readRoom(page.request, token)
		expect(status).toBe(200)
		// OpenRegister appends its link marker, ` [or:<object id>]`, to the name.
		expect(
			String(room.displayName).startsWith(title),
			String(room.displayName),
		).toBe(true)
		expect(room.type, 'a group room, not a public one').toBe(2)

		// The token is stored with the meeting: OpenRegister's Talk link for it.
		const links = await page.request.get(
			`${BASE}/index.php/apps/openregister/api/objects/decidiq/meeting/${meetingId}/talk`,
			{ headers: { Accept: 'application/json' } },
		)
		expect(links.ok()).toBeTruthy()
		expect(JSON.stringify(await links.json())).toContain(token)

		// The body's members are in the room.
		const listed = await page.request.get(
			`${BASE}${TALK}/room/${token}/participants`,
			{ headers: OCS_HEADERS },
		)
		expect(listed.ok()).toBeTruthy()
		const actors = ((await listed.json())?.ocs?.data ?? []).map(
			(p: Record<string, any>) => String(p.actorId),
		)
		expect(actors).toEqual(expect.arrayContaining(MEMBERS))
		expect(actors).not.toContain(OUTSIDER)

		// An account that was not invited cannot open the room.
		// An empty storage state: the suite's admin session would otherwise
		// come along and answer as the admin.
		const outsider = await playwright.request.newContext({
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${OUTSIDER}:${PASSWORD}`).toString('base64')}`,
			},
		})
		const self = await outsider.get(`${BASE}${OCS}/cloud/user`, {
			headers: OCS_HEADERS,
		})
		expect(
			(await self.json())?.ocs?.data?.id,
			'the request runs as the outsider',
		).toBe(OUTSIDER)
		expect((await readRoom(outsider, token)).status).toBe(404)
		await outsider.dispose()

		// Following Join opens Talk on that room in a new tab.
		const [tab] = await Promise.all([
			page.context().waitForEvent('page'),
			page.getByTestId('meeting-video-call-join').click(),
		])
		await tab.waitForLoadState('domcontentloaded')
		expect(tab.url()).toContain(`/call/${token}`)
		await tab.close()
	})

	// @e2e p4-integration::subsequent-launch-reuses-existing-room
	test('coming back to the meeting offers the same room and makes no new one', async ({
		page,
	}) => {
		await openVideoCall(page, meetingId)
		const token = await joinToken(page)
		expect(rooms.has(token), 'the room made by the first launch').toBe(true)
		await expect(page.getByTestId('meeting-video-call-create')).toHaveCount(0)
		expect(await roomsNamed(page, title)).toEqual([token])
	})
})
