/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What an OpenRegister page carries for its reader, so the shell does not ask
 * for it after load (openspec/specs/apphost-boilerplate/spec.md, requirements
 * "The shell's boot reads are carried on the page" and "An app page carries the
 * reader's preferences"):
 *
 * 1. an administrator who has seen walkthrough 2.1.0 opens Registers: the page
 *    carries `walkthrough_preferences` {seen: "2.1.0", progress: null} and
 *    `setup_status`, and the browser asks neither `/api/setup/status` nor the
 *    walkthrough preference;
 * 2. a user who is not an administrator opens Registers: the page carries
 *    `walkthrough_preferences` but no `setup_status`, and the shell asks
 *    `/api/setup/status` itself;
 * 3. a reader with a saved column layout: `user_preferences.values` carries it.
 *
 * Each test stores what it needs through the preferences API as the reader
 * and puts the earlier value back in `finally`. Uses the seeded non-admin
 * account e2e-other (tests/e2e/ci/seed.sh).
 */

import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Page,
} from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const READER = 'e2e-other'
const READER_PASS = 'E2e-Share-Pass-123'
const API = '/index.php/apps/openregister/api'
const REGISTERS = '/index.php/apps/openregister/registers'
// The shell reaches both routes with and without the `/v1` segment.
const SETUP_STATUS = /\/api\/(v1\/)?setup\/status$/
const WALKTHROUGH_PREFERENCE = /\/api\/(v1\/)?preferences\/walkthrough_seen_version/

/**
 * An API client signed in as one account.
 *
 * @param user The account.
 * @param password Its password.
 */
async function apiAs(user: string, password: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/**
 * Read one preference, store a value, and return the earlier value.
 *
 * @param api The reader's API client.
 * @param key The preference key.
 * @param value The value to store ('' clears it).
 */
async function swapPreference(
	api: APIRequestContext,
	key: string,
	value: string,
): Promise<string> {
	const before = await api.get(`${API}/preferences/${key}`)
	expect(before.status(), await before.text()).toBe(200)
	const earlier = (await before.json()).value ?? ''
	const put = await api.put(`${API}/preferences/${key}`, { data: { value } })
	expect(put.status(), await put.text()).toBe(200)
	return earlier
}

/**
 * A browser context signed in through the login form, with the first-visit
 * overlays marked seen so they cannot cover the page.
 *
 * @param browser The browser.
 * @param user The account.
 * @param password Its password.
 */
async function signedIn(
	browser: Browser,
	user: string,
	password: string,
): Promise<BrowserContext> {
	const context = await browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {},
	})
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.fill('#user', user)
	await page.fill('#password', password)
	await page.locator('#password').press('Enter')
	await page.waitForURL((url) => !url.pathname.includes('/login'), {
		timeout: 30_000,
	})
	await page.close()
	return context
}

/**
 * Open Registers and collect every request the page sends while it settles.
 *
 * @param page The page.
 */
async function openRegisters(page: Page): Promise<string[]> {
	const requests: string[] = []
	page.on('request', (req) => requests.push(new URL(req.url()).pathname))
	await page.goto(REGISTERS)
	await expect(
		page.locator('#initial-state-openregister-walkthrough_preferences'),
	).toHaveCount(1)
	await page.waitForLoadState('domcontentloaded')
	return requests
}

/**
 * The value the page carries for one initial-state key, or undefined when the
 * page does not carry it.
 *
 * @param page The page.
 * @param key The initial-state key.
 */
async function carried(page: Page, key: string): Promise<unknown> {
	const input = page.locator(`#initial-state-openregister-${key}`)
	if ((await input.count()) === 0) {
		return undefined
	}
	const encoded = await input.getAttribute('value')
	return JSON.parse(Buffer.from(encoded ?? '', 'base64').toString('utf8'))
}

test.describe.configure({ mode: 'serial', timeout: 120_000 })

test.describe('the page carries the shell boot reads', () => {
	/**
	 * @e2e apphost-boilerplate::an-administrator-opens-registers
	 */
	test('an administrator gets the walkthrough preferences and setup status on the page, and asks for neither', async ({
		browser,
	}) => {
		const api = await apiAs(ADMIN, ADMIN_PASS)
		const earlierSeen = await swapPreference(
			api,
			'walkthrough_seen_version',
			'2.1.0',
		)
		const earlierProgress = await swapPreference(
			api,
			'walkthrough_seen_version-progress',
			'',
		)
		const context = await signedIn(browser, ADMIN, ADMIN_PASS)
		try {
			const page = await context.newPage()
			const requests = await openRegisters(page)

			expect(await carried(page, 'walkthrough_preferences')).toEqual({
				seen: '2.1.0',
				progress: null,
			})
			expect(await carried(page, 'setup_status')).toEqual(expect.any(Object))
			expect(requests.filter((p) => SETUP_STATUS.test(p))).toEqual([])
			expect(requests.filter((p) => WALKTHROUGH_PREFERENCE.test(p))).toEqual(
				[],
			)
		} finally {
			await context.close()
			await swapPreference(api, 'walkthrough_seen_version', earlierSeen)
			await swapPreference(
				api,
				'walkthrough_seen_version-progress',
				earlierProgress,
			)
			await api.dispose()
		}
	})

	/**
	 * @e2e apphost-boilerplate::a-user-who-is-not-an-administrator-opens-registers
	 */
	test('a user who is not an administrator gets the walkthrough preferences but no setup status, and the shell asks for it', async ({
		browser,
	}) => {
		const api = await apiAs(READER, READER_PASS)
		const earlierSeen = await swapPreference(
			api,
			'walkthrough_seen_version',
			'2.1.0',
		)
		const context = await signedIn(browser, READER, READER_PASS)
		try {
			const page = await context.newPage()
			const requests = await openRegisters(page)

			expect(await carried(page, 'walkthrough_preferences')).toMatchObject({
				seen: '2.1.0',
			})
			expect(await carried(page, 'setup_status')).toBeUndefined()
			await expect
				.poll(() => requests.filter((p) => SETUP_STATUS.test(p)).length, {
					timeout: 15_000,
				})
				.toBeGreaterThan(0)
		} finally {
			await context.close()
			await swapPreference(api, 'walkthrough_seen_version', earlierSeen)
			await api.dispose()
		}
	})

	/**
	 * @e2e apphost-boilerplate::a-reader-with-a-saved-column-layout
	 */
	test('a reader with a saved column layout finds it in user_preferences', async ({
		browser,
	}) => {
		const layout = '{"columns":["title"],"pinned":1}'
		const api = await apiAs(READER, READER_PASS)
		const earlier = await swapPreference(api, 'columnsregisters', layout)
		const context = await signedIn(browser, READER, READER_PASS)
		try {
			const page = await context.newPage()
			await openRegisters(page)

			const preferences = (await carried(page, 'user_preferences')) as {
				values: Record<string, string>
			}
			expect(preferences.values.columnsregisters).toBe(layout)
		} finally {
			await context.close()
			await swapPreference(api, 'columnsregisters', earlier)
			await api.dispose()
		}
	})
})
