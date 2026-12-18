/*!
 * SPDX-FileCopyrightText: 2026 Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage: the proxy-authorizations facet on the meeting detail
 * page (meeting-detail-view). The test makes two fresh meetings with their
 * own volmachten through the OpenRegister API, opens one meeting in the
 * browser and reads the facet: exactly this meeting's two authorizations,
 * each with its signature and countersign status, and not the other
 * meeting's. It deletes what it made.
 *
 * @e2e openspec/specs/meeting-detail-view/spec.md#proxy-authorizations-scoped-to-the-current-meeting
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

test("the proxy-authorizations facet lists this meeting's two authorizations with their signature statuses", async ({
	page,
	playwright,
}) => {
	test.setTimeout(180_000)
	const api = await newApiContext(playwright)
	const created: Created = []
	try {
		const title = stamp('proxy meeting')
		const meeting = {
			meetingType: 'regular',
			meetingMode: 'in-person',
			lifecycle: 'scheduled',
			scheduledDate: new Date(Date.now() + 7 * 864e5).toISOString(),
		}
		const id = await create(api, created, 'meeting', { ...meeting, title })
		const otherId = await create(api, created, 'meeting', {
			...meeting,
			title: stamp('other meeting'),
		})
		const people = []
		for (const label of ['grantor a', 'holder a', 'grantor b', 'holder b']) {
			people.push(await create(api, created, 'person', { name: stamp(label) }))
		}
		await create(api, created, 'proxy-authorization', {
			grantor: people[0],
			holder: people[1],
			meeting: id,
			signatureStatus: 'unsigned',
			countersignStatus: 'unsigned',
		})
		await create(api, created, 'proxy-authorization', {
			grantor: people[2],
			holder: people[3],
			meeting: id,
			signatureStatus: 'unsigned',
		})
		await create(api, created, 'proxy-authorization', {
			grantor: people[0],
			holder: people[3],
			meeting: otherId,
			signatureStatus: 'unsigned',
		})

		await page.goto(`${BASE}/apps/decidiq/meetings/${id}`)
		await expect(
			page.getByRole('heading', { level: 1, name: title }),
		).toBeVisible(SLOW)
		const facet = await widget(page, 'meeting-proxy-authorizations')
		await expect(
			facet.getByRole('columnheader', { name: 'Signature', exact: true }),
		).toBeVisible(SLOW)
		await expect(
			facet.getByRole('columnheader', { name: 'Countersign', exact: true }),
		).toBeVisible()
		const rows = facet.getByRole('rowgroup').nth(1).getByRole('row')
		await expect(rows).toHaveCount(2, SLOW)
		// Per row: both have a signature status, one also a countersign status.
		await expect(
			rows.getByRole('cell', { name: 'unsigned', exact: true }),
		).toHaveCount(3)
		await expect(
			facet.getByText(
				'No proxy authorizations registered for this meeting yet.',
			),
		).toHaveCount(0)
	} finally {
		await cleanUp(api, created)
	}
})
