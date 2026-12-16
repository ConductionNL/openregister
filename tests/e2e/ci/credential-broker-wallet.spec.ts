import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE CREDENTIAL WALLET IN THE USER SETTINGS DIALOG (spec `credential-broker`).
 *
 * The person-facing half of the broker: the "Add credential" picker reads its
 * tiles from `GET /api/credentials/providers`, and a stored credential is listed
 * by its metadata only. Three things are driven in a real browser:
 *
 * 1. the picker shows every provider by a plain, dash-free title, and the
 *    identifiers the fleet relies on are still offered;
 * 2. a reader whose Nextcloud language is Dutch gets the Dutch titles, and an
 *    entry the Dutch bundle does not translate keeps its English title;
 * 3. a credential added through the wizard is listed by name and provider, and
 *    the secret typed into it appears nowhere on the page nor in the listing the
 *    page reads.
 *
 * The rest of the spec is broker behaviour with no screen of its own (guards,
 * custody, Doriath, minting, allow-rules); those scenarios carry an
 * `@e2e exclude` naming the PHPUnit method that asserts them.
 *
 * HERMETIC: the Dutch reader is a user this file creates and deletes, and the
 * credential it adds is deleted in afterAll.
 */
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)

// App.vue opens the user settings dialog on this hash.
const SETTINGS_PATH = '/apps/openregister/#user-settings'
const API = '/index.php/apps/openregister/api'
// The wallet's own listing and create call (`/api/v1/credentials`, with or without a query).
const LISTING = /\/api\/(v1\/)?credentials(\?|$)/

const DUTCH_USER = `wallet-nl-${RUN}`
const DUTCH_PASS = `Wallet-nl-${RUN}-pass!`

/** The shipped catalogue, read from disk so the test follows it. */
const CATALOGUE: Record<string, { title?: string }> = (() => {
	const file = path.resolve(
		__dirname,
		'../../../lib/Settings/credential-providers.json',
	)
	const raw = JSON.parse(fs.readFileSync(file, 'utf8'))
	const list = Array.isArray(raw.providers)
		? raw.providers
		: Object.values(raw.providers)
	const out: Record<string, { title?: string }> = {}
	for (const entry of list as Array<{ identifier: string; title?: string }>) {
		out[entry.identifier] = entry
	}
	return out
})()

/** Basic-auth headers for a user. */
function basic(user: string, pass: string): Record<string, string> {
	return {
		Authorization: `Basic ${Buffer.from(`${user}:${pass}`).toString('base64')}`,
		'OCS-APIRequest': 'true',
	}
}

/**
 * Keep the first-run wizard, the walkthrough and the support dialog (which
 * opens once for a user who has never seen it) from covering the dialog.
 */
async function quietFirstRun(page: Page): Promise<void> {
	await page.addInitScript(() => {
		window.localStorage.setItem('cn-walkthrough-seen:openregister', '999.0.0')
		window.localStorage.setItem('cn-support-dialog-shown:openregister', '1')
		for (let v = 0; v <= 20; v++) {
			window.localStorage.setItem(
				`cn-setup-wizard-dismissed:openregister:${v}`,
				'1',
			)
		}
	})
}

/** Open the wallet's add wizard and return the tile titles it offers. */
async function openPicker(page: Page): Promise<string[]> {
	await page.goto(SETTINGS_PATH)
	const wallet = page.locator('.cn-credentials')
	await expect(wallet).toBeVisible({ timeout: 30_000 })
	// The add button is the only button that sits directly in a wallet section;
	// it renders once the credentials and the catalogue have loaded.
	await wallet.locator('section.cn-credentials__section > button').click()
	const tiles = wallet.locator('.cn-credentials__grid-title')
	await expect(tiles.first()).toBeVisible()
	return (await tiles.allTextContents()).map((s) => s.trim())
}

test.describe('the credential wallet in the user settings dialog', () => {
	test.describe.configure({ mode: 'serial', timeout: 90_000 })

	let admin: APIRequestContext
	const createdCredentials: string[] = []

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: basic(ADMIN, ADMIN_PASS),
		})
		const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			form: { userid: DUTCH_USER, password: DUTCH_PASS },
		})
		expect(made.status(), await made.text()).toBe(200)
		const lang = await admin.put(
			`/ocs/v2.php/cloud/users/${DUTCH_USER}?format=json`,
			{
				form: { key: 'language', value: 'nl' },
			},
		)
		expect(lang.status(), await lang.text()).toBe(200)
	})

	test.afterAll(async () => {
		for (const id of createdCredentials) {
			await admin.delete(`${API}/credentials/${encodeURIComponent(id)}`)
		}
		await admin.delete(`/ocs/v2.php/cloud/users/${DUTCH_USER}?format=json`)
		await admin.dispose()
	})

	test.beforeEach(async ({ page }) => {
		await quietFirstRun(page)
	})

	/**
	 * @e2e credential-broker::the-picker-receives-dash-free-titles-with-unchanged-identifiers
	 */
	test('the picker offers every provider by a dash-free title, the fleet identifiers included', async ({
		page,
	}) => {
		const titles = await openPicker(page)

		expect(titles.length).toBeGreaterThan(10)
		for (const title of titles) {
			expect(title, `tile "${title}" carries a dash`).not.toMatch(/[–—]/)
		}
		// The identifiers the fleet relies on are still offered, under their catalogue title.
		for (const id of [
			'anthropic',
			'anthropic-oauth',
			'anthropic-cli',
			'github-push',
			'bluesky',
		]) {
			const title = CATALOGUE[id]?.title
			expect(title, `catalogue entry ${id} is gone`).toBeTruthy()
			expect(titles, `no tile for ${id}`).toContain(title)
		}
	})

	/**
	 * @e2e credential-broker::a-dutch-reader-gets-dutch-titles
	 */
	test('a Dutch reader gets Dutch titles, and an untranslated entry keeps its English title', async ({
		browser,
	}) => {
		const context = await browser.newContext({
			baseURL: BASE,
			extraHTTPHeaders: basic(DUTCH_USER, DUTCH_PASS),
		})
		const page = await context.newPage()
		await quietFirstRun(page)

		const titles = await openPicker(page)

		expect(titles).toContain('Anthropic Claude API-sleutel')
		expect(titles).not.toContain(CATALOGUE.anthropic.title)
		// The Dutch bundle has no entry for the outside-vault title: English stays.
		expect(titles).toContain(CATALOGUE['outside-vault'].title)

		await context.close()
	})

	/**
	 * @e2e credential-broker::metadata-never-carries-a-secret
	 */
	test('a credential added in the wizard is listed by its metadata, and its secret is shown nowhere', async ({
		page,
	}) => {
		const name = `Wallet e2e ${RUN}`
		const secret = `sk-wallet-${RUN}-do-not-show`

		await openPicker(page)
		const wallet = page.locator('.cn-credentials')
		await wallet
			.locator('.cn-credentials__grid-tile', {
				hasText: CATALOGUE.anthropic.title as string,
			})
			.click()

		const form = wallet.locator('form.cn-credentials__form')
		await expect(form).toBeVisible()
		await form.locator('input').nth(0).fill(name)
		await form.locator('input[type="password"]').fill(secret)

		const listed = page.waitForResponse(
			(res) => LISTING.test(res.url()) && res.request().method() === 'GET',
		)
		const created = page.waitForResponse(
			(res) => LISTING.test(res.url()) && res.request().method() === 'POST',
		)
		await form.locator('button[type="submit"]').click()
		const createdRes = await created
		expect(createdRes.status(), await createdRes.text()).toBeLessThan(300)
		const createdBody = await createdRes.json()
		createdCredentials.push(
			String(createdBody.id ?? createdBody.uuid ?? createdBody['@self']?.id),
		)

		// The listing the page reloads carries the metadata, never the secret.
		const listing = await (await listed).text()
		expect(listing).toContain(name)
		expect(listing).not.toContain(secret)

		// On screen: the new row names the credential and its provider.
		const row = wallet.locator('.cn-credentials__item', { hasText: name })
		await expect(row).toBeVisible()
		await expect(row.locator('.cn-credentials__item-provider')).toHaveText(
			CATALOGUE.anthropic.title as string,
		)

		// The secret is nowhere on the page: not as text, not in any input.
		await expect(page.locator('body')).not.toContainText(secret)
		const values = await page
			.locator('input')
			.evaluateAll((els) => els.map((el) => (el as HTMLInputElement).value))
		expect(values).not.toContain(secret)
	})
})
