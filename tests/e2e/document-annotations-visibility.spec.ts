/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: who sees, changes, counts, exports and deletes which
 * annotation (change document-annotations, REQ-ANN-001/002/003/004/005/006).
 * The companion file document-annotations.spec.ts opens the annotator from
 * an agenda item and places a sticky note in the browser; this file walks the
 * server-side rules with four signed-in users and checks the panel, overlay
 * and agenda badge they drive.
 *
 * Seeds its own world through the OpenRegister object API and removes it
 * again, so no example set is needed:
 *   - a council and a faction under it;
 *   - users A and B (council members in the faction), C (council member, no
 *     faction) and D (no part of the council), each with a person record and
 *     a participant row where they belong;
 *   - a meeting with two agenda items, the first carrying the three-page
 *     fixture `three-page-paper.pdf` as its paper.
 *
 * Every user speaks through its own API context (its own cookie jar and basic
 * auth), so no request borrows the administrator's session.
 *
 * Covered below the browser: tests/Unit/Service/AnnotationVisibilityServiceTest.php
 * (who reads, who may share), tests/Unit/Controller/AnnotationControllerTest.php,
 * tests/vitest/documentAnnotations.spec.js (anchor geometry).
 *
 * @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { readFileSync } from 'node:fs'
import * as path from 'node:path'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ADMIN_USER = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const OR = `${BASE}/index.php/apps/openregister/api/objects/decidiq`
const API = `${BASE}/index.php/apps/decidiq/api`
const PAPER = 'three-page-paper.pdf'
const PASSWORD = 'Decidiq-Annotations-42x!'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const users = { a: `${tag}-a`, b: `${tag}-b`, c: `${tag}-c`, d: `${tag}-d` }
type Who = keyof typeof users

/** One API context per user: its own cookie jar and its own basic auth. */
const as: Partial<Record<Who, APIRequestContext>> = {}
const memberships: string[] = []
const world = { meeting: '', item: '', emptyItem: '', fileId: 0 }
/** Annotation ids by name, as created below. */
const ids: Record<string, string> = {}

/**
 * Basic-auth headers for the administrator.
 *
 * @return The headers.
 */
function admin(): Record<string, string> {
	return {
		Authorization:
			'Basic ' + Buffer.from(`${ADMIN_USER}:${ADMIN_PASS}`).toString('base64'),
		'OCS-APIRequest': 'true',
		Accept: 'application/json',
	}
}

/**
 * The id of an OpenRegister object as the API returns it.
 *
 * @param object The object.
 * @return The id.
 */
function idOf(object: any): string {
	return String(object?.id ?? object?.['@self']?.id ?? '')
}

/**
 * The paper context every call names, so the paper is read through decidiq's
 * paper view (decision 25 Nov 2026).
 *
 * @return The query string.
 */
function context(): string {
	return `agendaItem=${world.item}&meeting=${world.meeting}`
}

/**
 * The annotations a user sees on the paper.
 *
 * @param who The user.
 * @param extra More query parameters.
 * @return The list answer.
 */
async function list(who: Who, extra = ''): Promise<any> {
	const res = await as[who]!.get(
		`${API}/documents/${world.fileId}/annotations?${context()}${extra}`,
	)
	expect(res.status(), await res.text()).toBe(200)
	return res.json()
}

/**
 * Create an annotation as a user.
 *
 * @param who The user.
 * @param data The annotation.
 * @return The response.
 */
async function annotate(who: Who, data: Record<string, unknown>) {
	return as[who]!.post(`${API}/documents/${world.fileId}/annotations`, {
		data: { agendaItem: world.item, meeting: world.meeting, ...data },
	})
}

/**
 * Sign a seeded user in, with the first-run dialogs marked as seen.
 *
 * @param browser The browser.
 * @param who The user.
 * @return A signed-in page.
 */
async function signIn(browser: Browser, who: Who): Promise<Page> {
	const browserContext = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	await browserContext.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-walkthrough-seen:decidiq', '9999.0.0')
			window.localStorage.setItem('cn-support-dialog-shown:decidiq', '1')
			for (let v = 0; v <= 20; v++) {
				window.localStorage.setItem(
					`cn-setup-wizard-dismissed:decidiq:${v}`,
					'1',
				)
			}
		} catch {
			// No storage: the dialogs show, the tests below still find their targets.
		}
	})
	const page = await browserContext.newPage()
	await page.goto(`${BASE}/index.php/login`)
	await page.locator('input[name="user"]').fill(users[who])
	await page.locator('input[name="password"]').fill(PASSWORD)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL((url) => !url.pathname.includes('/login'))
	return page
}

/**
 * Open the annotator on the seeded paper.
 *
 * @param page A signed-in page.
 */
async function openAnnotator(page: Page): Promise<void> {
	await page.goto(
		`${BASE}/index.php/apps/decidiq/annotate/${world.fileId}?${context()}`,
	)
	await expect(page.getByTestId('annotation-view')).toBeVisible()
	await expect(page.getByTestId('annotation-overlay')).toHaveCount(3)
	await expect(page.getByTestId('annotation-panel')).toBeVisible()
}

test.describe.configure({ mode: 'serial' })

test.beforeAll(async ({ browser }) => {
	for (const who of Object.keys(users) as Who[]) {
		const created = await (
			await playwrightRequest.newContext({
				storageState: { cookies: [], origins: [] },
			})
		).post(`${BASE}/ocs/v2.php/cloud/users?format=json`, {
			headers: admin(),
			data: { userid: users[who], password: PASSWORD },
		})
		expect(created.ok(), await created.text()).toBe(true)
		as[who] = await playwrightRequest.newContext({
			// Empty on purpose: the suite's storageState is the administrator's session.
			storageState: { cookies: [], origins: [] },
			httpCredentials: {
				username: users[who],
				password: PASSWORD,
				send: 'always',
			},
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	}

	const page = await browser.newPage()
	await page.goto(`${BASE}/index.php/apps/decidiq/`)
	const council = idOf(
		await createObject(page, ledger, 'governance-body', {
			name: `${tag}-raad`,
			bodyType: 'legislative',
			domain: 'municipality',
		}),
	)
	const faction = idOf(
		await createObject(page, ledger, 'governance-body', {
			name: `${tag}-Groen Perspectief`,
			bodyType: 'faction',
			domain: 'municipality',
			parentBody: council,
		}),
	)
	for (const who of ['a', 'b', 'c'] as Who[]) {
		const person = idOf(
			await createObject(page, ledger, 'person', {
				name: `${tag}-${who}`,
				nextcloudUserId: users[who],
			}),
		)
		const membership = await page.request.post(`${OR}/membership`, {
			headers: await writeHeaders(page),
			data: {
				person,
				governanceBody: council,
				role: 'member',
				startDate: '2022-03-01T00:00:00Z',
				...(who === 'c' ? {} : { faction }),
			},
		})
		expect(membership.status(), await membership.text()).toBeLessThan(300)
		memberships.push(idOf(await membership.json()))
		await createObject(page, ledger, 'participant', {
			displayName: `${tag}-${who}`,
			role: 'member',
			nextcloudUserId: users[who],
			governanceBody: council,
		})
	}
	await createObject(page, ledger, 'person', {
		name: `${tag}-d`,
		nextcloudUserId: users.d,
	})
	world.meeting = idOf(
		await createObject(page, ledger, 'meeting', {
			title: `${tag} Raadsvergadering`,
			meetingType: 'regular',
			meetingMode: 'in-person',
			scheduledDate: '2026-12-09T19:30:00Z',
			governanceBody: council,
		}),
	)
	world.item = idOf(
		await createObject(page, ledger, 'agenda-item', {
			title: `${tag} Bestemmingsplan Centrum`,
			itemType: 'decision',
			orderNumber: 1,
			meeting: world.meeting,
		}),
	)
	world.emptyItem = idOf(
		await createObject(page, ledger, 'agenda-item', {
			title: `${tag} Rondvraag`,
			itemType: 'informational',
			orderNumber: 2,
			meeting: world.meeting,
		}),
	)
	const attached = await page.request.post(
		`${OR}/agenda-item/${world.item}/files`,
		{
			headers: await writeHeaders(page),
			// base64: the PDF carries binary streams, which a latin1 string would
			// store UTF-8 encoded (and filinq could then not watermark it).
			data: {
				name: `${tag}-raadsvoorstel.pdf`,
				content: readFileSync(
					path.resolve(__dirname, 'fixtures', PAPER),
				).toString('base64'),
			},
		},
	)
	expect(attached.status(), await attached.text()).toBeLessThan(300)
	world.fileId = Number((await attached.json()).id)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	for (const who of Object.keys(users) as Who[]) {
		await as[who]?.delete(`${API}/annotations/own`).catch(() => undefined)
	}
	const page = await browser.newPage()
	await page.goto(`${BASE}/index.php/apps/decidiq/`)
	const headers = await writeHeaders(page)
	for (const id of memberships) {
		await page.request
			.delete(`${OR}/membership/${id}`, { headers })
			.catch(() => undefined)
	}
	if (world.fileId > 0) {
		await page.request
			.delete(`${OR}/agenda-item/${world.item}/files/${world.fileId}`, {
				headers,
			})
			.catch(() => undefined)
	}
	await cleanupAll(page, ledger)
	for (const who of Object.keys(users) as Who[]) {
		await page.request
			.delete(
				`${BASE}/ocs/v2.php/cloud/users/${encodeURIComponent(users[who])}?format=json`,
				{ headers: admin() },
			)
			.catch(() => undefined)
		await as[who]?.dispose()
	}
	await page.close()
})

test.describe('annotations: storage and visibility', () => {
	// @e2e document-annotations::highlight-is-persisted-with-full-anchor
	test('a highlight is stored with its file, version, page, quads and quote, private and authored', async () => {
		const res = await annotate('a', {
			annotationType: 'highlight',
			page: 2,
			quads: [[0.1, 0.1, 0.6, 0.1, 0.1, 0.14, 0.6, 0.14]],
			quote: 'maximale bouwhoogte van 12 meter',
		})
		expect(res.status(), await res.text()).toBe(201)
		const saved = (await res.json()).annotation
		ids.highlight = saved.id
		const current = await list('a')
		expect(saved).toMatchObject({
			annotationType: 'highlight',
			fileId: world.fileId,
			fileVersion: current.fileVersion,
			page: 2,
			quads: [[0.1, 0.1, 0.6, 0.1, 0.1, 0.14, 0.6, 0.14]],
			quote: 'maximale bouwhoogte van 12 meter',
			author: users.a,
			visibility: 'private',
		})
	})

	// @e2e document-annotations::freehand-drawing-stores-its-stroke-path
	test('a drawing is stored with its stroke path in page coordinates', async () => {
		const res = await annotate('a', {
			annotationType: 'drawing',
			page: 3,
			path: [
				[0.1, 0.2],
				[0.4, 0.2],
				[0.4, 0.5],
				[0.1, 0.5],
			],
		})
		expect(res.status(), await res.text()).toBe(201)
		const saved = (await res.json()).annotation
		ids.drawing = saved.id
		expect(saved).toMatchObject({
			annotationType: 'drawing',
			page: 3,
			path: [
				[0.1, 0.2],
				[0.4, 0.2],
				[0.4, 0.5],
				[0.1, 0.5],
			],
		})
	})

	// @e2e document-annotations::private-annotation-invisible-to-a-colleague
	test('a private note never reaches a colleague of the same body, whatever the query', async () => {
		const res = await annotate('a', {
			annotationType: 'sticky-note',
			page: 1,
			point: { x: 0.3, y: 0.4 },
			bodyText: `${tag} alleen voor mij`,
		})
		expect(res.status(), await res.text()).toBe(201)
		ids.privateNote = (await res.json()).annotation.id
		for (const extra of [
			'',
			`&author=${users.a}`,
			'&visibility=private',
			`&id=${ids.privateNote}`,
			'&_rbac=false',
		]) {
			const seen = await list('b', extra)
			expect(JSON.stringify(seen), `query "${extra}"`).not.toContain(
				ids.privateNote,
			)
			expect(JSON.stringify(seen)).not.toContain('alleen voor mij')
		}
	})

	// @e2e document-annotations::faction-shared-annotation-visible-to-faction-members-only
	test('a faction share reaches the faction colleague, labelled with its author, and not the member outside it', async () => {
		const res = await as.a!.put(`${API}/annotations/${ids.highlight}`, {
			data: { visibility: 'faction' },
		})
		expect(res.status(), await res.text()).toBe(200)
		const forB = (await list('b')).results.find(
			(row: any) => row.id === ids.highlight,
		)
		expect(forB).toMatchObject({ author: users.a, visibility: 'faction' })
		expect((await list('c')).results.map((row: any) => row.id)).not.toContain(
			ids.highlight,
		)
		expect((await list('d')).results.map((row: any) => row.id)).not.toContain(
			ids.highlight,
		)
	})

	// @e2e document-annotations::body-shared-annotation-visible-to-the-whole-body
	test('a body share reaches every participant of the body, attributed to its author', async () => {
		const res = await annotate('a', {
			annotationType: 'sticky-note',
			page: 1,
			point: { x: 0.6, y: 0.4 },
			bodyText: `${tag} voor het hele orgaan`,
			visibility: 'body',
		})
		expect(res.status(), await res.text()).toBe(201)
		ids.bodyNote = (await res.json()).annotation.id
		for (const who of ['b', 'c'] as Who[]) {
			const row = (await list(who)).results.find(
				(r: any) => r.id === ids.bodyNote,
			)
			expect(row, who).toMatchObject({
				author: users.a,
				visibility: 'body',
				bodyText: `${tag} voor het hele orgaan`,
			})
		}
		expect((await list('d')).results.map((row: any) => row.id)).not.toContain(
			ids.bodyNote,
		)
	})

	// @e2e document-annotations::non-author-cannot-modify-a-shared-annotation
	test('only the author changes or deletes a shared annotation', async () => {
		const update = await as.b!.put(`${API}/annotations/${ids.bodyNote}`, {
			data: { bodyText: 'overschreven' },
		})
		expect(update.status()).toBe(403)
		const remove = await as.b!.delete(`${API}/annotations/${ids.bodyNote}`)
		expect(remove.status()).toBe(403)
		const row = (await list('a')).results.find((r: any) => r.id === ids.bodyNote)
		expect(row?.bodyText).toBe(`${tag} voor het hele orgaan`)
	})

	// @e2e document-annotations::faction-option-absent-without-faction-data
	test('without a faction the selector offers Private and Whole body only, and the server refuses a faction share', async ({
		browser,
	}) => {
		expect((await list('c')).canShareWithFaction).toBe(false)
		expect((await list('a')).canShareWithFaction).toBe(true)
		const refused = await annotate('c', {
			annotationType: 'sticky-note',
			page: 1,
			point: { x: 0.2, y: 0.2 },
			visibility: 'faction',
		})
		expect(refused.status()).toBe(422)

		const page = await signIn(browser, 'c')
		await openAnnotator(page)
		await page.getByTestId('annotation-mode-note').click()
		await page
			.getByTestId('annotation-overlay')
			.first()
			.click({ position: { x: 120, y: 160 } })
		await page.getByTestId('annotation-composer-visibility').click()
		const options = page.getByRole('option')
		await expect(options).toHaveText(['Private', 'Whole body'])
		await page.context().close()
	})
})

test.describe('annotations: panel, counts, versions, export and delete', () => {
	// @e2e document-annotations::panel-entry-navigates-to-the-mark
	test('a panel entry scrolls to its page and emphasises the mark', async ({
		browser,
	}) => {
		const page = await signIn(browser, 'a')
		await openAnnotator(page)
		const mark = page.getByTestId(`annotation-mark-${ids.drawing}`)
		await page.getByTestId(`annotation-panel-entry-${ids.drawing}`).click()
		await expect(mark).toHaveClass(/annotation-overlay__mark--emphasized/)
		await expect(mark).toBeInViewport()
		await expect(page.getByTestId('annotation-overlay').nth(2)).toBeInViewport()
		await page.context().close()
	})

	// @e2e document-annotations::badge-reflects-own-and-shared-annotations
	test('the agenda badge counts what the reader may see, and an item without any shows none', async ({
		browser,
	}) => {
		// B: two own private notes. Others' private notes (A's) never count.
		for (const x of [0.2, 0.5]) {
			const res = await annotate('b', {
				annotationType: 'sticky-note',
				page: 1,
				point: { x, y: 0.8 },
			})
			expect(res.status(), await res.text()).toBe(201)
		}
		const counts = async (who: Who) => {
			const res = await as[who]!.get(
				`${API}/meetings/${world.meeting}/annotation-counts`,
			)
			expect(res.status()).toBe(200)
			return (await res.json()).counts ?? {}
		}
		// B: 2 own + A's faction highlight + A's body note = 4; A's private note and drawing are not counted.
		expect((await counts('b'))[world.item]).toBe(4)
		// C: only A's body note.
		expect((await counts('c'))[world.item]).toBe(1)
		expect((await counts('b'))[world.emptyItem] ?? 0).toBe(0)

		const page = await signIn(browser, 'b')
		await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${world.meeting}`)
		const badge = page.getByTestId(`agenda-annotation-count-${world.item}`)
		await badge.scrollIntoViewIfNeeded()
		await expect(badge).toContainText('4')
		await expect(
			page.getByTestId(`agenda-annotation-count-${world.emptyItem}`),
		).toHaveCount(0)
		await page.context().close()
	})

	// @e2e document-annotations::export-own-annotations
	test("the CSV export holds the author's own annotations only, with every column", async () => {
		const res = await as.a!.get(`${API}/annotations/export?format=csv`)
		expect(res.status()).toBe(200)
		const lines = (await res.text()).trim().split(/\r?\n/)
		expect(lines[0]).toBe('document,page,type,text,visibility,version,date')
		const rows = lines
			.slice(1)
			.filter((line) => line.includes(`${tag}-raadsvoorstel.pdf`))
		// A made four: the highlight, the drawing, the private note and the body note. B's two are not A's.
		expect(rows).toHaveLength(4)
		expect(rows.join('\n')).toContain('maximale bouwhoogte van 12 meter')
		expect(rows.join('\n')).toContain(`${tag} alleen voor mij`)
		const forB = await as.b!.get(`${API}/annotations/export?format=csv`)
		const bRows = (await forB.text())
			.trim()
			.split(/\r?\n/)
			.slice(1)
			.filter((line) => line.includes(`${tag}-raadsvoorstel.pdf`))
		expect(bRows).toHaveLength(2)
	})

	// @e2e document-annotations::new-upload-does-not-orphan-existing-notes
	test('a new version of the paper keeps every annotation, labelled with its version and not drawn on the new pages', async ({
		browser,
	}) => {
		const before = await list('a')
		const admin = await browser.newPage()
		await admin.goto(`${BASE}/index.php/apps/decidiq/`)
		// base64, as for the upload; OpenRegister's update also fails on raw bytes (its base64 check).
		const bytes = Buffer.concat([
			readFileSync(path.resolve(__dirname, 'fixtures', PAPER)),
			Buffer.from('\n% corrected\n'),
		])
		const updated = await admin.request.put(
			`${OR}/agenda-item/${world.item}/files/${world.fileId}`,
			{
				headers: await writeHeaders(admin),
				data: { content: bytes.toString('base64') },
			},
		)
		expect(updated.status(), await updated.text()).toBe(200)
		await admin.close()

		const after = await list('a')
		expect(after.fileVersion).not.toBe(before.fileVersion)
		expect(after.results).toHaveLength(before.results.length)
		for (const row of after.results) {
			expect(row.current, row.id).toBe(false)
			expect(row.versionLabel).toBe('v1')
		}

		const page = await signIn(browser, 'a')
		await openAnnotator(page)
		await expect(
			page.getByTestId(`annotation-panel-entry-${ids.drawing}`),
		).toContainText('made on v1')
		await expect(page.locator('[data-testid^="annotation-mark-"]')).toHaveCount(
			0,
		)
		await page.context().close()
	})

	// @e2e document-annotations::a-prior-version-annotation-on-a-paper-openregister-stores-shows-its-label-only
	test('on a stored paper a v1 annotation keeps its label and offers no view of version 1', async ({
		browser,
	}) => {
		const page = await signIn(browser, 'a')
		await openAnnotator(page)
		const entry = page.getByTestId(`annotation-panel-entry-${ids.drawing}`)
		await expect(entry).toContainText('made on v1')
		await entry.click()
		await expect(page.getByTestId('annotation-other-version')).toHaveCount(0)
		expect(new URL(page.url()).searchParams.get('version')).toBeNull()
		await expect(page.getByTestId('annotation-overlay')).toHaveCount(3)
		await page.context().close()
	})

	// @e2e document-annotations::bulk-delete-clears-every-surface
	test('deleting all own annotations removes them for every reader and from the counts', async () => {
		const res = await as.a!.delete(`${API}/annotations/own`)
		expect(res.status(), await res.text()).toBe(200)
		expect((await res.json()).deleted).toBe(4)
		expect(
			(await list('a')).results.filter((row: any) => row.author === users.a),
		).toHaveLength(0)
		const forB = (await list('b')).results.map((row: any) => row.id)
		expect(forB).not.toContain(ids.highlight)
		expect(forB).not.toContain(ids.bodyNote)
		expect((await list('c')).results).toHaveLength(0)
		const counts = await as.b!.get(
			`${API}/meetings/${world.meeting}/annotation-counts`,
		)
		expect((await counts.json()).counts[world.item]).toBe(2)
	})
})

test.describe("annotations: an earlier version of a file in the user's own files", () => {
	const own = { fileId: 0, name: '' }

	/**
	 * Put the fixture into A's own files through WebDAV, with a marker so
	 * each upload is a new version.
	 *
	 * @param marker Bytes that make this upload differ.
	 */
	async function upload(marker: string): Promise<void> {
		const bytes = Buffer.concat([
			readFileSync(path.resolve(__dirname, 'fixtures', PAPER)),
			Buffer.from(`\n% ${marker}\n`),
		])
		const res = await as.a!.put(
			`${BASE}/remote.php/dav/files/${encodeURIComponent(users.a)}/${own.name}`,
			{
				data: bytes,
				headers: { 'Content-Type': 'application/pdf' },
			},
		)
		expect(res.status(), await res.text()).toBeLessThan(300)
	}

	// @e2e document-annotations::viewing-a-prior-version-annotation-in-context
	test('a v1 annotation on an own file opens version 1 with the mark in place', async ({
		browser,
	}) => {
		own.name = `${tag}-eigen-stuk.pdf`
		await upload('v1')
		const found = await as.a!.fetch(
			`${BASE}/remote.php/dav/files/${encodeURIComponent(users.a)}/${own.name}`,
			{
				method: 'PROPFIND',
				headers: { Depth: '0', 'Content-Type': 'application/xml' },
				data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
			},
		)
		own.fileId = Number(
			/<oc:fileid>(\d+)<\/oc:fileid>/.exec(await found.text())?.[1] ?? 0,
		)
		expect(own.fileId).toBeGreaterThan(0)

		const made = await as.a!.post(`${API}/documents/${own.fileId}/annotations`, {
			data: {
				annotationType: 'drawing',
				page: 2,
				path: [
					[0.2, 0.2],
					[0.5, 0.2],
					[0.5, 0.4],
				],
			},
		})
		expect(made.status(), await made.text()).toBe(201)
		const note = (await made.json()).annotation
		// Versions are named by modification time in seconds: the next upload must land in a later second.
		await new Promise((resolve) => setTimeout(resolve, 1500))
		await upload('v2')
		const listed = await as.a!.get(`${API}/documents/${own.fileId}/annotations`)
		expect(listed.status(), await listed.text()).toBe(200)
		const answer = await listed.json()
		expect(answer.fileVersion).not.toBe(note.fileVersion)
		expect(answer.versionLabel).toBe('v2')
		expect(answer.results.find((row: any) => row.id === note.id)).toMatchObject({
			current: false,
			versionLabel: 'v1',
		})

		const page = await signIn(browser, 'a')
		await page.goto(`${BASE}/index.php/apps/decidiq/annotate/${own.fileId}`)
		await expect(page.getByTestId('annotation-view')).toBeVisible()
		await expect(page.getByTestId('annotation-overlay')).toHaveCount(3)
		await expect(page.getByTestId(`annotation-mark-${note.id}`)).toHaveCount(0)
		const entry = page.getByTestId(`annotation-panel-entry-${note.id}`)
		await expect(entry).toContainText('made on v1')
		await entry.click()
		await expect(page.getByTestId('annotation-other-version')).toBeVisible()
		expect(new URL(page.url()).searchParams.get('version')).toBe(
			String(note.fileVersion),
		)
		await expect(page.getByTestId('annotation-overlay')).toHaveCount(3)
		await expect(page.getByTestId(`annotation-mark-${note.id}`)).toBeVisible()
		await page
			.getByRole('button', { name: 'Back to the current version' })
			.click()
		await expect(page.getByTestId('annotation-other-version')).toHaveCount(0)
		await expect(page.getByTestId(`annotation-mark-${note.id}`)).toHaveCount(0)
		await page.context().close()
	})
})
