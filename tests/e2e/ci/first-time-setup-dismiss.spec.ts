import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Page,
} from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Closing "Set up Open Register" is remembered on the server, not in one
 * browser's localStorage.
 *
 * The CI seed (global-setup.ts) marks the wizard dismissed in localStorage so
 * it stops covering every other test. These tests take that crutch away: each
 * browser context here starts with the dismissal keys removed, so the only
 * thing that can keep the wizard shut is the server's setup status.
 *
 * @e2e first-time-setup::closed-in-one-browser-closed-everywhere
 * @e2e first-time-setup::example-data-was-declined
 *
 * The test resets the example-data decision through Nextcloud's provisioning
 * API (an admin's app config) and puts the values it found back afterwards.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister/'
const CONFIG = '/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/openregister'
const KEYS = ['demo_data_decided', 'demo_dataset']
const WIZARD = '[data-testid-modal="cn-wizard-dialog"]'
/** The dismiss action, under the API's current or versioned prefix. */
const DISMISS = /\/api\/(v1\/)?setup\/action\/dismiss-setup$/

/** A browser context signed in as the admin, with no local wizard dismissal. */
async function freshBrowser(browser: Browser): Promise<BrowserContext> {
	const context = await browser.newContext({
		baseURL: BASE,
		...(fs.existsSync(STORAGE_STATE)
			? { storageState: STORAGE_STATE }
			: { httpCredentials: { username: ADMIN, password: ADMIN_PASS } }),
	})
	await context.addInitScript(() => {
		try {
			for (const key of Object.keys(window.localStorage)) {
				if (key.startsWith('cn-setup-wizard-dismissed:')) {
					window.localStorage.removeItem(key)
				}
			}
			// The walkthrough is a different overlay; keep it out of the way.
			window.localStorage.setItem(
				'cn-walkthrough-seen:openregister',
				'999.0.0',
			)
		} catch {
			// No localStorage: nothing to remove.
		}
	})

	return context
}

/** Open the app and wait until its navigation has rendered. */
async function openApp(page: Page): Promise<void> {
	if (!fs.existsSync(STORAGE_STATE)) {
		await page.goto('/index.php/login')
		await page.locator('#user').fill(ADMIN)
		await page.locator('#password').fill(ADMIN_PASS)
		await page
			.locator('button[type="submit"], input[type="submit"]')
			.first()
			.click()
	}
	await page.goto(APP, { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator('#app-navigation-vue, .app-navigation').first(),
	).toBeVisible({ timeout: 30_000 })
}

test.describe('the setup wizard remembers being closed on the server', () => {
	test.describe.configure({ mode: 'serial' })

	let admin: APIRequestContext
	const found: Record<string, string> = {}

	/** The setup status the endpoint answers. */
	async function status(): Promise<Record<string, any>> {
		const res = await admin.get(`${API}/setup/status`)
		expect(res.status(), await res.text()).toBe(200)

		return res.json()
	}

	/** Remove the example-data decision, so the step is open again. */
	async function forgetTheDecision(): Promise<void> {
		for (const key of KEYS) {
			const res = await admin.delete(`${CONFIG}/${key}`)
			expect(res.status(), await res.text()).toBe(200)
		}
		expect((await status()).steps['demo-data'].done).toBe(false)
	}

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		// Nextcloud's own welcome (the firstrunwizard app) shows once per user on
		// a fresh instance and sits on top of everything; mark it seen, as its
		// own Close does. Not installed: a 404, which changes nothing.
		await admin.delete('/index.php/apps/firstrunwizard/wizard')

		for (const key of KEYS) {
			const res = await admin.get(`${CONFIG}/${key}?format=json`)
			found[key] = String((await res.json())?.ocs?.data?.data ?? '')
		}
	})

	test.afterAll(async () => {
		if (!admin) {
			return
		}
		for (const key of KEYS) {
			if (found[key] === '') {
				await admin.delete(`${CONFIG}/${key}`)
			} else {
				await admin.post(`${CONFIG}/${key}`, { form: { value: found[key] } })
			}
		}
		await admin.dispose()
	})

	test('closing the wizard in one browser keeps it closed in another', async ({
		browser,
	}) => {
		await forgetTheDecision()

		const first = await freshBrowser(browser)
		const page = await first.newPage()
		const dismissals: string[] = []
		page.on('request', (req) => {
			if (
				req.method() === 'POST'
				&& DISMISS.test(new URL(req.url()).pathname)
			) {
				dismissals.push(req.url())
			}
		})

		await openApp(page)
		const wizard = page.locator(WIZARD)
		await expect(wizard).toBeVisible({ timeout: 30_000 })

		const answered = page.waitForResponse((res) =>
			DISMISS.test(new URL(res.url()).pathname),
		)
		await wizard.getByRole('button', { name: 'Close' }).first().click()
		expect((await answered).status()).toBe(200)
		await expect(wizard).toBeHidden()
		expect(dismissals).toHaveLength(1)
		await first.close()

		expect((await status()).steps['demo-data'].done).toBe(true)

		// Another browser: no localStorage dismissal, only the server remembers.
		const second = await freshBrowser(browser)
		const elsewhere = await second.newPage()
		await openApp(elsewhere)
		// Give the app the moment it needs to decide on the wizard, then look.
		await elsewhere.waitForLoadState('domcontentloaded')
		await expect(elsewhere.locator(WIZARD)).toHaveCount(0)
		await second.close()
	})

	test('a page opened after declining the example data carries the endpoint status and no wizard', async ({
		browser,
	}) => {
		await forgetTheDecision()
		const declined = await admin.post(`${API}/setup/action/skip-demo-data`, {
			data: {},
		})
		expect(declined.status(), await declined.text()).toBe(200)

		const context = await freshBrowser(browser)
		const page = await context.newPage()
		await openApp(page)
		await page.waitForLoadState('domcontentloaded')

		const carried = await page.evaluate(() => {
			const el = document.querySelector(
				'#initial-state-openregister-setup_status',
			) as HTMLInputElement | null

			return el ? JSON.parse(atob(el.value)) : null
		})
		expect(carried, 'the page carries setup_status').not.toBeNull()
		expect(carried.steps['demo-data'].done).toBe(true)
		expect(carried).toEqual(await status())

		await expect(page.locator(WIZARD)).toHaveCount(0)
		await context.close()
	})
})
