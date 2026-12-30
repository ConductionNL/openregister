/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MEETINGS ON A SHARED RECORD SHOW ONLY THE CALENDARS YOU CAN SEE
 * (integration-calendar, permission inheritance).
 *
 * Two users can both read one record. Each links a meeting from their own
 * calendar to it. The record's link table holds both rows, but a calendar is
 * personal: on the record's Meetings tab each user sees their own meeting and
 * not the other's. Before the fix the tab listed both, so the other user's
 * meeting title (and its time) leaked to anyone who could read the record.
 *
 * Needs the Calendar app and the non-admin account e2e-other (tests/e2e/ci/seed.sh).
 *
 * SELF-CLEANING: both events, the object, register and schema are removed.
 */

import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Page,
} from '@playwright/test'

import { seedFirstVisitOverlaysSeen } from '@conduction/nextcloud-vue/testing/playwright'
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const OTHER = 'e2e-other'
const OTHER_PASS = 'E2e-Share-Pass-123'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const MINE = {
	[ADMIN]: `Overleg van beheer ${RUN}`,
	[OTHER]: `Overleg van collega ${RUN}`,
}

const clients: Record<string, APIRequestContext> = {}
/** The CalDAV href of each user's event, removed in afterAll. */
const davHrefs: Record<string, string> = {}
let registerId = ''
let schemaId = ''
let objectId = ''

/** A local date-time string `days` from now at `hour`:00, as the API takes it. */
function at(days: number, hour: number): string {
	const d = new Date()
	d.setDate(d.getDate() + days)
	const pad = (n: number) => String(n).padStart(2, '0')
	return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(hour)}:00`
}

/** An API client signed in as `user` with basic auth. */
async function client(user: string, password: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/** A browser context signed in through the login form. */
async function signedIn(
	browser: Browser,
	user: string,
	password: string,
): Promise<BrowserContext> {
	const context = await browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {},
		viewport: { width: 1600, height: 1000 },
	})
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.fill('#user', user)
	await page.fill('#password', password)
	await page.locator('#password').press('Enter')
	await page.waitForURL((url) => !url.pathname.includes('/login'), {
		timeout: 30_000,
		waitUntil: 'commit',
	})
	await page.close()
	return context
}

/** Open the record's Integrations tab and its Meetings tab; answers the titles shown. */
async function meetingTitles(page: Page): Promise<string[]> {
	await page.goto(
		`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${objectId}`,
		{ waitUntil: 'domcontentloaded' },
	)
	const integrations = page.getByRole('tab', { name: 'Integrations', exact: true })
	await expect(integrations).toBeVisible({ timeout: 30_000 })
	await expect(async () => {
		await integrations.click()
		await expect(integrations).toHaveAttribute('aria-selected', 'true', {
			timeout: 2_000,
		})
		await expect(
			page.getByTestId('cn-integration-widget-tab-calendar'),
		).toBeVisible({ timeout: 5_000 })
	}).toPass({ timeout: 40_000 })
	await page.getByTestId('cn-integration-widget-tab-calendar').click()
	const tab = page.locator('.cn-calendar-tab')
	await expect(tab).toBeVisible()
	await expect(tab.locator('.loading-icon')).toHaveCount(0, { timeout: 20_000 })
	// The tab is read once its own meeting is on it; then the list is complete.
	await expect(tab.locator('.cn-calendar-tab__title').first()).toBeVisible({
		timeout: 20_000,
	})
	return tab.locator('.cn-calendar-tab__title').allInnerTexts()
}

test.describe.configure({ mode: 'serial', timeout: 120_000 })

test.describe('meetings on a record two users can read', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})

	test.beforeAll(async () => {
		clients[ADMIN] = await client(ADMIN, ADMIN_PASS)
		clients[OTHER] = await client(OTHER, OTHER_PASS)
		const admin = clients[ADMIN]

		const apps = await admin.get(
			'/ocs/v2.php/cloud/apps?filter=enabled&format=json',
		)
		expect(
			(await apps.json()).ocs?.data?.apps ?? [],
			'the Calendar app must be enabled (tests/e2e/ci/seed.sh)',
		).toContain('calendar')

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Gedeeld overleg ${RUN}`,
				slug: `gedeeld-overleg-${RUN}`,
				properties: { titel: { type: 'string' } },
				configuration: { linkedTypes: ['calendar', 'files'] },
			},
		})
		expect(schema.ok(), await schema.text()).toBe(true)
		schemaId = String((await schema.json()).id)
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Gedeeld overleg ${RUN}`,
				slug: `gedeeld-overleg-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)
		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: 'Wijkoverleg' },
		})
		expect(object.ok(), await object.text()).toBe(true)
		const body = await object.json()
		objectId = body.id ?? body['@self'].id

		// Each user puts a meeting from their own calendar on the record.
		for (const [user, days] of [
			[ADMIN, 3],
			[OTHER, 4],
		] as const) {
			const event = await clients[user].post(
				`${API}/objects/${registerId}/${schemaId}/${objectId}/events`,
				{
					data: {
						summary: MINE[user],
						dtstart: at(days, 10),
						dtend: at(days, 11),
					},
				},
			)
			expect(
				event.ok(),
				`${user} event create: ${event.status()} ${await event.text()}`,
			).toBe(true)
			const created = await event.json()
			davHrefs[user] =
				`/remote.php/dav/calendars/${user}/${created.calendarUri}/${created.id}`
		}
	})

	test.afterAll(async () => {
		for (const [user, href] of Object.entries(davHrefs)) {
			await clients[user]?.delete(href).catch(() => {})
		}
		const admin = clients[ADMIN]
		if (objectId) {
			await admin
				.delete(`${API}/objects/${registerId}/${schemaId}/${objectId}`)
				.catch(() => {})
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		for (const c of Object.values(clients)) {
			await c.dispose()
		}
	})

	/**
	 * @e2e integration-calendar::user-with-object-access-but-restricted-calendar-still-works
	 */
	test("the administrator sees the meeting from their own calendar and not the colleague's", async ({
		page,
	}) => {
		const titles = await meetingTitles(page)
		expect(titles).toContain(MINE[ADMIN])
		expect(titles, `${ADMIN} must not see ${OTHER}'s meeting`).not.toContain(
			MINE[OTHER],
		)
		await expect(page.getByText(MINE[OTHER])).toHaveCount(0)
	})

	test("the colleague sees the meeting from their own calendar and not the administrator's", async ({
		browser,
	}) => {
		const context = await signedIn(browser, OTHER, OTHER_PASS)
		const page = await context.newPage()
		await seedFirstVisitOverlaysSeen(page)
		try {
			const titles = await meetingTitles(page)
			expect(titles).toContain(MINE[OTHER])
			expect(titles, `${OTHER} must not see ${ADMIN}'s meeting`).not.toContain(
				MINE[ADMIN],
			)
			await expect(page.getByText(MINE[ADMIN])).toHaveCount(0)
		} finally {
			await context.close()
		}
	})
})
