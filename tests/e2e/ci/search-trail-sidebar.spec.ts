import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SEARCH TRAIL SIDEBAR — the analytics an administrator reads on /search-trails.
 *
 * @e2e zoeken-filteren::mounting-the-sidebar-loads-every-analytics-dataset
 * @e2e zoeken-filteren::changing-the-activity-period-reloads-bucketed-activity
 *
 * The spec searches its own object a dozen times under a per-run word, opens
 * the Search trails page and reads the sidebar: the statistics equal the
 * statistics endpoint read at the same moment, the run's word is in the
 * popular terms with its count, the run's register/schema is in the usage
 * list, and the Analytics tab holds activity and a browser. Picking Monthly
 * reads the monthly buckets, shows this month, and puts `period=monthly` in
 * the URL, which a reload keeps.
 *
 * Hermetic: register, schema and object per run, removed in afterAll. The
 * search-trail rows the searches wrote are left (they are the log).
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const WORD = `spoor${RUN}`
const SEARCHES = 12

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let objectUuid = ''

/** Close the first-time setup wizard and the support dialog when either opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	if (await wizard.isVisible({ timeout: 3_000 }).catch(() => false)) {
		await wizard
			.getByRole('button', { name: 'Cancel' })
			.click()
			.catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible().catch(() => false)) {
		await support
			.getByRole('button', { name: 'Close' })
			.click()
			.catch(() => {})
		await support.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
}

/** The number a statistics card shows above its label. */
function stat(page: Page, label: string) {
	return page
		.locator('.statCard', {
			has: page.locator('.statLabel', {
				hasText: new RegExp(`^\\s*${label}\\s*$`),
			}),
		})
		.locator('.statNumber')
}

test.describe.configure({ mode: 'serial' })

test.describe('search trail sidebar', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Spoor ${RUN}`,
				slug: `spoor-${RUN}`,
				properties: { title: { type: 'string' } },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Spoor register ${RUN}`,
				slug: `spoor-register-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
		const object = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: `Melding ${WORD}` },
		})
		expect(object.status(), await object.text()).toBe(201)
		const body = await object.json()
		objectUuid = String(body['@self']?.id ?? body.id)

		for (let i = 0; i < SEARCHES; i++) {
			const res = await api.get(
				`${API}/objects/${registerId}/${schemaId}?_search=${WORD}`,
			)
			expect(res.status(), await res.text()).toBe(200)
		}
		// The searches were logged: the trail holds exactly this many rows for the word.
		const trail = await api.get(
			`${API}/search-trails?_limit=50&searchTerm=${WORD}`,
		)
		expect(trail.status()).toBe(200)
		const rows = ((await trail.json()).results ?? []).filter(
			(row: { searchTerm?: string }) => row.searchTerm === WORD,
		)
		expect(rows.length, 'every search wrote a trail row').toBe(SEARCHES)
	})

	test.afterAll(async () => {
		if (objectUuid) {
			await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectUuid}`,
			)
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('opening the page fills every analytics panel of the sidebar', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::mounting-the-sidebar-loads-every-analytics-dataset
		const panels = page.waitForResponse((res) =>
			/\/search-trails\/panels\?interval=daily/.test(res.url()),
		)
		await page.goto('/index.php/apps/openregister/search-trails')
		await clearDialogs(page)
		const read = await (await panels).json()
		const stats = read.statistics.data

		await page.getByRole('tab', { name: 'Statistics' }).click()
		await expect(stat(page, 'Total searches')).toHaveText(
			String(stats.total_searches),
		)
		expect(stats.total_searches).toBeGreaterThanOrEqual(SEARCHES)
		await expect(stat(page, 'Unique search terms')).toHaveText(
			String(stats.unique_search_terms),
		)
		// The endpoint sends a percentage; the card shows it with one decimal.
		await expect(stat(page, 'Success rate')).toHaveText(
			`${(((stats.success_rate || 0) / 100) * 100).toFixed(1)}%`,
		)

		const popular = page.locator('.popularTermsSection')
		await expect(popular.getByText(WORD, { exact: true })).toBeVisible()
		await expect(popular.locator('li', { hasText: WORD })).toContainText(
			`${SEARCHES} searches`,
		)

		await expect(page.locator('.registerSchemaSection li').first()).toBeVisible()
		await expect(page.locator('.complexityBar')).toHaveCount(3)

		await page.getByRole('tab', { name: 'Analytics' }).click()
		await expect(
			page.locator('.activityList .activityItem').first(),
		).toBeVisible()
		await expect(page.locator('.userAgentList li').first()).toBeVisible()
	})

	test('picking Monthly reads monthly buckets and keeps the period in the URL', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::changing-the-activity-period-reloads-bucketed-activity
		await page.goto('/index.php/apps/openregister/search-trails')
		await clearDialogs(page)
		await page.getByRole('tab', { name: 'Analytics' }).click()
		await expect(
			page.locator('.activityList .activityItem').first(),
		).toBeVisible()

		const monthly = page.waitForRequest((req) =>
			/\/search-trails\/activity\?(.*&)?interval=monthly|\/search-trails\/panels\?interval=monthly/.test(
				req.url(),
			),
		)
		const select = page
			.locator('.analyticsSection')
			.getByRole('combobox')
			.first()
		await select.click()
		await page.getByRole('option', { name: 'Monthly' }).click()
		await monthly

		await expect(page).toHaveURL(/[?&]period=monthly\b/)
		const thisMonth = new Date().toLocaleString('en', { month: 'long' })
		await expect(
			page.locator('.activityList .activityItem').first(),
		).toContainText(thisMonth)

		// A reload (or a shared link) opens the same bucketing.
		const again = page.waitForRequest((req) =>
			/interval=monthly/.test(req.url()),
		)
		await page.reload()
		await clearDialogs(page)
		await again
		await page.getByRole('tab', { name: 'Analytics' }).click()
		await expect(page.locator('.analyticsSection .filterGroup')).toContainText(
			'Monthly',
		)
		await expect(
			page.locator('.activityList .activityItem').first(),
		).toContainText(thisMonth)
	})
})
