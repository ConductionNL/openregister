/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the search-trail statistics say about a known set of searches
 * (zoeken-filteren, "Saved searches and search trails"), in a browser.
 *
 * Runs searches of its own over the API, then reads the Statistics and
 * Analytics tabs of the search trails page:
 * - the totals grow by exactly the searches run, the unique-term count by the
 *   distinct terms among them, and the success rate follows the searches that
 *   found nothing;
 * - searches sent by a Firefox client show up under that browser, with their
 *   count, in the user-agent list.
 *
 * The page holds every trail of the instance, so each check works on the
 * difference to a reading taken before the searches. Seeds its own register
 * and schema and removes them in afterAll; the trail rows stay (they are the log).
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededTarget } from '../_fixtures.ts'

import { expect, request as pwRequest, test } from '@playwright/test'
import {
	createObject,
	createRegister,
	createSchema,
	linkSchemaToRegister,
	makeRunId,
	teardownTarget,
} from '../_fixtures.ts'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const PAGE = '/index.php/apps/openregister/search-trails'
const RUN = makeRunId()
const DIGITS = RUN.replace(/\D/g, '')
const HIT = `zaakstuk${DIGITS}`
const HIT_AGAIN = `zaakmap${DIGITS}`
const MISS = `nietsgevonden${DIGITS}`
const FIREFOX =
	'Mozilla/5.0 (X11; Linux x86_64; rv:121.0) Gecko/20100101 Firefox/121.0'
const FIREFOX_SEARCHES = 4

let target: SeededTarget
let api: APIRequestContext
let firefox: APIRequestContext
let before: { total: number; unique: number; withResults: number }

/**
 * The aggregate statistics as the endpoint reports them.
 *
 * @param request The API context
 */
async function readStatistics(
	request: APIRequestContext,
): Promise<{ total: number; unique: number; withResults: number }> {
	const resp = await request.get(`${API}/search-trails/panels?interval=daily`)
	expect(resp.status()).toBe(200)
	const stats = (await resp.json()).statistics.data
	return {
		total: stats.total_searches,
		unique: stats.unique_search_terms,
		withResults: stats.searches_with_results,
	}
}

/**
 * Run one search over the API.
 *
 * @param request The API context
 * @param term The free-text term
 */
async function search(request: APIRequestContext, term: string): Promise<void> {
	const resp = await request.get(
		`${API}/objects/${target.register.id}/${target.schema.id}?_search=${term}`,
	)
	expect(resp.status(), `search ${term}`).toBe(200)
}

/**
 * Close the first-time setup wizard and the support dialog when either opens over the page.
 *
 * @param page The page
 */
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

/**
 * The number a statistics card shows above its label.
 *
 * @param page The page
 * @param label The card label
 */
function stat(page: Page, label: string) {
	return page
		.locator('.statCard', {
			has: page.locator('.statLabel', {
				hasText: new RegExp(`^\\s*${label}\\s*$`),
			}),
		})
		.locator('.statNumber')
}

test.describe('search-trail-statistics', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		const headers = {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		}
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: headers,
		})
		firefox = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: { ...headers, 'User-Agent': FIREFOX },
		})
		const register = await createRegister(api, RUN)
		const schema = await createSchema(api, RUN, `strst${DIGITS}`)
		await linkSchemaToRegister(api, register, [schema.id])
		target = { register, schema }
		await createObject(api, register.id, schema.id, {
			title: `${HIT} ${HIT_AGAIN}`,
			count: 1,
		})

		before = await readStatistics(api)
		// Two distinct terms that find the object (one of them twice) and one that finds nothing.
		await search(api, HIT)
		await search(api, HIT)
		await search(api, HIT_AGAIN)
		await search(api, MISS)
		for (let i = 0; i < FIREFOX_SEARCHES; i++) await search(firefox, HIT)
		await expect
			.poll(async () => (await readStatistics(api)).total - before.total, {
				timeout: 30_000,
			})
			.toBe(4 + FIREFOX_SEARCHES)
	})

	test.afterAll(async () => {
		if (target) await teardownTarget(api, target)
		await firefox?.dispose()
		await api?.dispose()
	})

	// @e2e zoeken-filteren::aggregate-statistics-include-success-rate-and-uniqueness-counts
	test('the statistics tab counts the searches, the distinct terms and the share that found something', async ({
		page,
	}) => {
		const total = before.total + 4 + FIREFOX_SEARCHES
		const withResults = before.withResults + 3 + FIREFOX_SEARCHES
		const unique = before.unique + 3

		await page.goto(PAGE)
		await clearDialogs(page)
		await page.getByRole('tab', { name: 'Statistics' }).click()
		await expect(stat(page, 'Total searches')).toHaveText(String(total))
		await expect(stat(page, 'Unique search terms')).toHaveText(String(unique))
		await expect(stat(page, 'Success rate')).toHaveText(
			`${((withResults / total) * 100).toFixed(1)}%`,
		)
	})

	// @e2e zoeken-filteren::user-agent-statistics-aggregate-by-browser
	test('searches from a Firefox client are listed under that browser with their count', async ({
		page,
	}) => {
		await page.goto(PAGE)
		await clearDialogs(page)
		await page.getByRole('tab', { name: 'Analytics' }).click()
		const row = page.locator('.userAgentList li', { hasText: 'Firefox 121.0' })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText(`${FIREFOX_SEARCHES} searches`)
	})
})
