/*!
 * SPDX-FileCopyrightText: 2026 Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage: the governance body detail page (governance-body-crud
 * REQ "detail view" and the organisation facets). Each test builds its own
 * bodies and child objects through the OpenRegister API, opens the body's
 * page in the browser and reads the outcome the scenario describes off the
 * screen, then deletes what it made.
 *
 * Fresh bodies, not seed data: the seeded bodies carry slug references that
 * never match the `@objectId` (UUID) filters of the facet widgets (see
 * facets-organisation-detail.spec.ts), and a fresh body is the only way to
 * know a facet is really empty for the empty-state scenario.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON. An empty-state text also
 * shows when a widget's query failed silently, so the empty-state test first
 * proves the page rendered the body's own data, and every list test asserts a
 * name only the fixture carries.
 *
 * @e2e openspec/specs/governance-body-crud/spec.md#user-opens-a-governance-body-detail-page
 * @e2e openspec/specs/governance-body-crud/spec.md#related-meetings-shown-in-detail
 * @e2e openspec/specs/governance-body-crud/spec.md#related-participants-shown-in-detail
 * @e2e openspec/specs/governance-body-crud/spec.md#integrity-declarations-shown-on-the-body-detail-page
 * @e2e openspec/specs/governance-body-crud/spec.md#shared-body-participation-shown-on-the-body-detail-page
 * @e2e openspec/specs/governance-body-crud/spec.md#a-bodys-own-participations-in-shared-bodies-are-shown
 * @e2e openspec/specs/governance-body-crud/spec.md#no-retirement-schedule-yet
 * @e2e openspec/specs/governance-body-crud/spec.md#no-facet-widget-errors-when-its-register-is-empty-for-this-body
 */

import type {
	APIRequestContext,
	Locator,
	Page,
	PlaywrightWorkerArgs,
} from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'

const OR = `${BASE}/index.php/apps/openregister/api/objects/decidiq`
const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'

/** Widget queries on this page are many and slow on a test instance. */
const SLOW = { timeout: 45_000 }

/** What a test created, deleted in reverse order afterwards. */
type Created = Array<{ schema: string; id: string }>

async function newApiContext(
	playwright: PlaywrightWorkerArgs['playwright'],
): Promise<APIRequestContext> {
	return playwright.request.newContext({
		extraHTTPHeaders: {
			Authorization:
				'Basic '
				+ Buffer.from(`${ADMIN_USER}:${ADMIN_PASS}`).toString('base64'),
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
			'Content-Type': 'application/json',
		},
	})
}

/**
 * Create one object and remember it for clean-up; fails the test on a
 * refused write, because every assertion below depends on the fixture.
 */
async function create(
	api: APIRequestContext,
	created: Created,
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const resp = await api.post(`${OR}/${schema}`, { data })
	expect(
		resp.ok(),
		`create ${schema}: HTTP ${resp.status()} ${await resp.text()}`,
	).toBe(true)
	const body = await resp.json()
	const id = body?.id ?? body?.['@self']?.id
	expect(id, `create ${schema}: no id`).toBeTruthy()
	created.push({ schema, id })
	return String(id)
}

async function cleanUp(api: APIRequestContext, created: Created): Promise<void> {
	for (const { schema, id } of [...created].reverse()) {
		await api.delete(`${OR}/${schema}/${id}`).catch(() => null)
	}
	await api.dispose()
}

function stamp(label: string): string {
	return `E2E ${label} ${Date.now()}-${Math.floor(Math.random() * 1e4)}`
}

/**
 * The widget with manifest id `id` (each renders as a group named by its id),
 * scrolled into view: widgets below the fold only mount once they are seen.
 */
async function widget(page: Page, id: string): Promise<Locator> {
	const group = page.getByRole('group', { name: id, exact: true })
	await group.scrollIntoViewIfNeeded(SLOW)
	return group
}

/** Open a body's page and wait until its own data has rendered. */
async function openBody(page: Page, id: string, name: string): Promise<void> {
	await page.goto(`${BASE}/apps/decidiq/governance-bodies/${id}`)
	await expect(page.getByText(name, { exact: true }).first()).toBeVisible(SLOW)
}

test.describe('governance body detail page', () => {
	test.describe.configure({ timeout: 180_000 })

	test('clicking a body in the list opens its detail page with its properties', async ({
		page,
		playwright,
	}) => {
		const api = await newApiContext(playwright)
		const created: Created = []
		try {
			const name = stamp('body list')
			const id = await create(api, created, 'governance-body', {
				name,
				bodyType: 'advisory-body',
				domain: 'municipality',
				jurisdiction: 'E2E jurisdiction',
			})
			await page.goto(
				`${BASE}/apps/decidiq/governance-bodies?_search=${encodeURIComponent(name)}`,
			)
			const row = page.getByRole('row').filter({ hasText: name }).first()
			await expect(row).toBeVisible(SLOW)
			await row.getByRole('link', { name }).first().click()

			await expect(page).toHaveURL(
				new RegExp(`/governance-bodies/${id}(\\?|$)`),
				SLOW,
			)
			const data = await widget(page, 'body-data')
			await expect(data.getByText(name, { exact: true })).toBeVisible(SLOW)
			await expect(
				data.getByText('E2E jurisdiction', { exact: true }),
			).toBeVisible()
		} finally {
			await cleanUp(api, created)
		}
	})

	test('the Meetings widget lists a meeting of this body, not one of another body', async ({
		page,
		playwright,
	}) => {
		const api = await newApiContext(playwright)
		const created: Created = []
		try {
			const name = stamp('body meetings')
			const id = await create(api, created, 'governance-body', {
				name,
				bodyType: 'advisory-body',
				domain: 'municipality',
			})
			const otherId = await create(api, created, 'governance-body', {
				name: stamp('other body'),
				bodyType: 'advisory-body',
				domain: 'municipality',
			})
			const mine = stamp('meeting mine')
			const theirs = stamp('meeting theirs')
			for (const [title, body] of [
				[mine, id],
				[theirs, otherId],
			]) {
				await create(api, created, 'meeting', {
					title,
					governanceBody: body,
					meetingType: 'regular',
					meetingMode: 'in-person',
					lifecycle: 'scheduled',
					scheduledDate: new Date(Date.now() + 7 * 864e5).toISOString(),
				})
			}

			await openBody(page, id, name)
			const meetings = await widget(page, 'body-meetings')
			await expect(meetings.getByText(mine, { exact: true })).toBeVisible(SLOW)
			await expect(meetings.getByText(theirs, { exact: true })).toHaveCount(0)
		} finally {
			await cleanUp(api, created)
		}
	})

	test('the Members widget lists a member of this body with name and role', async ({
		page,
		playwright,
	}) => {
		const api = await newApiContext(playwright)
		const created: Created = []
		try {
			const name = stamp('body members')
			const id = await create(api, created, 'governance-body', {
				name,
				bodyType: 'advisory-body',
				domain: 'municipality',
			})
			const person = stamp('person')
			const personId = await create(api, created, 'person', { name: person })
			await create(api, created, 'membership', {
				person: personId,
				governanceBody: id,
				role: 'secretary',
				startDate: '2025-01-01T00:00:00Z',
			})

			await openBody(page, id, name)
			const members = (await widget(page, 'body-members')).getByTestId(
				'body-members-tab',
			)
			const row = members.getByRole('row').filter({ hasText: person })
			await expect(row).toBeVisible(SLOW)
			await expect(row).toContainText(/secretary/i)
			await expect(
				members.getByRole('heading', { name: /Members \(1\)/ }),
			).toBeVisible()
		} finally {
			await cleanUp(api, created)
		}
	})

	test("Other positions and Gifts list the body's declarations and open their own detail page", async ({
		page,
		playwright,
	}) => {
		const api = await newApiContext(playwright)
		const created: Created = []
		try {
			const name = stamp('body integrity')
			const id = await create(api, created, 'governance-body', {
				name,
				bodyType: 'advisory-body',
				domain: 'municipality',
			})
			const personId = await create(api, created, 'person', {
				name: stamp('declarant'),
			})
			const organisation = stamp('organisation')
			const positionId = await create(api, created, 'ancillary-position', {
				person: personId,
				governanceBody: id,
				organisation,
				role: 'bestuurslid',
				remunerated: false,
				startDate: '2025-03-01T00:00:00Z',
				declaredAt: '2025-03-02T00:00:00Z',
				lifecycle: 'reported',
			})
			const gift = stamp('giver')
			const giftId = await create(api, created, 'declared-gift', {
				recipient: personId,
				governanceBody: id,
				type: 'gift',
				giver: gift,
				description: 'E2E gift',
				estimatedValue: 25,
				receivedOn: '2025-04-01T00:00:00Z',
				decision: 'accepted',
				declaredAt: '2025-04-02T00:00:00Z',
			})

			await openBody(page, id, name)
			const gifts = await widget(page, 'body-gifts')
			await expect(gifts.getByText(gift, { exact: true })).toBeVisible(SLOW)
			const positions = await widget(page, 'body-ancillary-positions')
			await expect(
				positions.getByText(organisation, { exact: true }),
			).toBeVisible(SLOW)

			await positions.getByText(organisation, { exact: true }).click()
			await expect(page).toHaveURL(
				new RegExp(`/ancillary-positions/${positionId}(\\?|$)`),
				SLOW,
			)

			await openBody(page, id, name)
			await (
				await widget(page, 'body-gifts')
			)
				.getByText(gift, { exact: true })
				.click(SLOW)
			await expect(page).toHaveURL(
				new RegExp(`/declared-gifts/${giftId}(\\?|$)`),
				SLOW,
			)
		} finally {
			await cleanUp(api, created)
		}
	})

	test('a shared body lists its participating organisations and its consultations', async ({
		page,
		playwright,
	}) => {
		const api = await newApiContext(playwright)
		const created: Created = []
		try {
			const name = stamp('shared body')
			const id = await create(api, created, 'governance-body', {
				name,
				bodyType: 'shared-body',
				domain: 'municipality',
			})
			const member = stamp('member org')
			const memberId = await create(api, created, 'governance-body', {
				name: member,
				bodyType: 'legislative',
				domain: 'municipality',
			})
			// The Participating organisations widget reads the body's
			// compositions of type `representation` (configurable-types).
			await create(api, created, 'governance-body-composition', {
				composite: id,
				component: memberId,
				compositionType: 'representation',
				seats: 2,
				accessionDate: '2025-01-01T00:00:00Z',
			})
			const subject = stamp('zienswijze')
			await create(api, created, 'governance-consultation', {
				subject,
				askingBody: id,
				deadline: new Date(Date.now() + 30 * 864e5).toISOString(),
				lifecycle: 'open',
			})

			await openBody(page, id, name)
			const orgs = (await widget(page, 'body-participating-orgs')).getByTestId(
				'body-participations-table',
			)
			await expect(
				orgs.getByRole('row').filter({ hasText: member }),
			).toBeVisible(SLOW)
			await expect(
				(await widget(page, 'body-consultations')).getByText(subject, {
					exact: true,
				}),
			).toBeVisible(SLOW)
		} finally {
			await cleanUp(api, created)
		}
	})

	test('a body that takes part in a shared body lists that participation', async ({
		page,
		playwright,
	}) => {
		const api = await newApiContext(playwright)
		const created: Created = []
		try {
			const name = stamp('participant body')
			const id = await create(api, created, 'governance-body', {
				name,
				bodyType: 'legislative',
				domain: 'municipality',
			})
			const shared = stamp('regeling')
			const sharedId = await create(api, created, 'governance-body', {
				name: shared,
				bodyType: 'shared-body',
				domain: 'municipality',
			})
			const label = stamp('participation')
			await create(api, created, 'body-participation', {
				sharedBody: sharedId,
				participant: id,
				label,
				seats: 1,
				accessionDate: '2025-01-01T00:00:00Z',
			})

			await openBody(page, id, name)
			const list = await widget(page, 'body-shared-participations')
			await expect(
				list
					.getByRole('row')
					.filter({
						hasText: new RegExp(`${label}|${shared}|${sharedId}`),
					})
					.first(),
			).toBeVisible(SLOW)
			await expect(
				list.getByText(
					'This body does not participate in any shared bodies yet.',
				),
			).toHaveCount(0)
		} finally {
			await cleanUp(api, created)
		}
	})

	test("a body with nothing under it shows every facet's own empty state and no error", async ({
		page,
		playwright,
	}) => {
		const api = await newApiContext(playwright)
		const created: Created = []
		try {
			const name = stamp('empty body')
			const id = await create(api, created, 'governance-body', {
				name,
				bodyType: 'advisory-body',
				domain: 'municipality',
			})

			await openBody(page, id, name)
			for (const [id, text] of [
				['body-members', 'No members linked to this body yet.'],
				['body-meetings', 'No meetings scheduled for this body yet.'],
				[
					'body-ancillary-positions',
					'No other positions declared for this body yet.',
				],
				[
					'body-gifts',
					'No gifts or invitations declared for this body yet.',
				],
				[
					'body-shared-participations',
					'This body does not participate in any shared bodies yet.',
				],
				['body-factions', 'No factions registered under this body yet.'],
			]) {
				await expect(
					(await widget(page, id)).getByText(text, { exact: true }),
				).toBeVisible(SLOW)
			}
			// The step-down (retirement) schedule: its own empty state, not an error.
			const schedule = (
				await widget(page, 'body-step-down-schedule')
			).getByTestId('step-down-schedule')
			await expect(
				schedule.getByText('No terms end in this period.'),
			).toBeVisible(SLOW)
			await expect(schedule.getByRole('alert')).toHaveCount(0)
			await expect(
				page.getByRole('alert').filter({ hasText: /could not load/i }),
			).toHaveCount(0)
		} finally {
			await cleanUp(api, created)
		}
	})
})
