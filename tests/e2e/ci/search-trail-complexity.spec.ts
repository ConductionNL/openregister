/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The query-complexity bars and the failing-loader fallback of the search trail
 * sidebar (zoeken-filteren, "Search-trail analytics dashboard"), in a browser.
 *
 * The statistics reading is answered by the real endpoint and then rewritten to
 * a known complexity split, so the bar widths can be checked against numbers
 * the test chose:
 * - 3 simple, 1 medium and 0 complex searches draw bars of 75%, 25% and 0%;
 * - an empty split draws no bar and shows no NaN;
 * - when every statistics read fails the cards fall back to zero and the page
 *   still opens.
 */

import type { Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const PAGE = '/index.php/apps/openregister/search-trails'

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
 * Answer the panels read with the real answer, its complexity split replaced.
 *
 * @param page The page
 * @param split The complexity split to show
 */
async function withComplexity(
	page: Page,
	split: { simple: number; medium: number; complex: number },
): Promise<void> {
	await page.route(/\/search-trails\/panels\?/, async (route: Route) => {
		const real = await route.fetch()
		const body = await real.json()
		body.statistics.data.query_complexity = split
		await route.fulfill({ response: real, json: body })
	})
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

/**
 * The width of each complexity bar, in order.
 *
 * @param page The page
 */
async function barWidths(page: Page): Promise<string[]> {
	return page
		.locator('.complexityProgressBar')
		.evaluateAll((bars) => bars.map((bar) => (bar as HTMLElement).style.width))
}

test.describe('search-trail-complexity', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(90_000)

	// @e2e zoeken-filteren::complexity-percentage-is-computed-against-the-bucket-total
	test('bars are drawn as the share of the bucket total, and empty buckets draw none', async ({
		page,
	}) => {
		await withComplexity(page, { simple: 3, medium: 1, complex: 0 })
		await page.goto(PAGE)
		await clearDialogs(page)
		await page.getByRole('tab', { name: 'Statistics' }).click()
		await expect(page.locator('.complexityBar')).toHaveCount(3)
		expect(await barWidths(page)).toEqual(['75%', '25%', '0%'])

		await page.unroute(/\/search-trails\/panels\?/)
		await withComplexity(page, { simple: 0, medium: 0, complex: 0 })
		await page.reload()
		await clearDialogs(page)
		await page.getByRole('tab', { name: 'Statistics' }).click()
		await expect(page.locator('.complexityBar')).toHaveCount(3)
		expect(await barWidths(page)).toEqual(['0%', '0%', '0%'])
	})

	// @e2e zoeken-filteren::a-failing-analytics-loader-degrades-to-safe-defaults
	test('when the statistics cannot be read the cards show zero and the page still opens', async ({
		page,
	}) => {
		const errors: string[] = []
		page.on('pageerror', (error) => errors.push(error.message))
		await page.route(
			/\/search-trails\/(panels|statistics|popular-terms|register-schema-stats|user-agent-stats|activity)(\?|$)/,
			(route) => route.fulfill({ status: 500, json: { message: 'boom' } }),
		)
		await page.goto(PAGE)
		await clearDialogs(page)
		await page.getByRole('tab', { name: 'Statistics' }).click()
		await expect(stat(page, 'Total searches')).toHaveText('0')
		await expect(stat(page, 'Unique search terms')).toHaveText('0')
		await expect(stat(page, 'Success rate')).toHaveText('0.0%')
		expect(await barWidths(page)).toEqual(['0%', '0%', '0%'])
		expect(errors, 'no exception reaches the page').toEqual([])
	})
})
