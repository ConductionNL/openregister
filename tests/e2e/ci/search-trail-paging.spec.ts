/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Paging through the search trail list (zoeken-filteren, "Saved searches and
 * search trails"), in a browser.
 *
 * Runs more searches than fit on one page, then opens the Search trails page:
 * - the first page shows a full page of entries and the total, and says how
 *   many pages the envelope counts;
 * - "Next" opens the second page, which shows the remaining entries and
 *   the same total.
 *
 * The page holds every trail of the instance, so the expected numbers come
 * from the statistics read taken after the searches. Seeds its own
 * register and schema and removes them in afterAll; the trail rows stay.
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeededTarget } from '../_fixtures.ts'

import { expect, test } from '@playwright/test'
import * as path from 'path'
import {
	createObject,
	createRegister,
	createSchema,
	linkSchemaToRegister,
	makeRunId,
	teardownTarget,
} from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const PAGE = '/index.php/apps/openregister/search-trails'
const RUN = makeRunId()
const DIGITS = RUN.replace(/\D/g, '')
const PAGE_SIZE = 50
const SEARCHES = 52

let target: SeededTarget

/**
 * The number of recorded searches, counted by the statistics read (not by the list under test).
 *
 * @param request The API context
 */
async function trailTotal(request: APIRequestContext): Promise<number> {
	const resp = await request.get(`${API}/search-trails/statistics`, {
		headers: { Accept: 'application/json' },
	})
	expect(resp.status()).toBe(200)
	const body = await resp.json()
	return (body.data ?? body).total_searches
}

test.describe('search-trail-paging', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async ({ request }) => {
		test.setTimeout(180_000)
		const register = await createRegister(request, RUN)
		const schema = await createSchema(request, RUN, `strpg${DIGITS}`)
		await linkSchemaToRegister(request, register, [schema.id])
		target = { register, schema }
		await createObject(request, register.id, schema.id, {
			title: `dossier ${DIGITS}`,
			count: 1,
		})
		const before = await trailTotal(request)
		for (let i = 0; i < SEARCHES; i++) {
			const resp = await request.get(
				`${API}/objects/${register.id}/${schema.id}?_search=dossier${DIGITS}x${i}`,
			)
			expect(resp.status()).toBe(200)
		}
		await expect
			.poll(() => trailTotal(request), { timeout: 60_000 })
			.toBeGreaterThanOrEqual(before + SEARCHES)
	})

	test.afterAll(async ({ request }) => {
		if (target) await teardownTarget(request, target)
	})

	// @e2e zoeken-filteren::list-search-trail-entries-with-pagination-envelope
	test('the list pages by fifty and "Next" opens the remaining entries under the same total', async ({
		page,
		request,
	}) => {
		const total = await trailTotal(request)
		const pages = Math.ceil(total / PAGE_SIZE)
		expect(total, 'more entries than one page holds').toBeGreaterThan(PAGE_SIZE)

		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		await expect(
			page.getByText(`Showing ${PAGE_SIZE} of ${total} search trail entries`),
		).toBeVisible({ timeout: 45_000 })
		await expect(page.locator('tr.searchTrailRow')).toHaveCount(PAGE_SIZE)
		await expect(page.getByText(`Page 1 of ${pages}`)).toBeVisible()

		await page.getByRole('button', { name: 'Next' }).click()
		const rest = Math.min(PAGE_SIZE, total - PAGE_SIZE)
		await expect(page.getByText(`Page 2 of ${pages}`)).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			page.getByText(`Showing ${rest} of ${total} search trail entries`),
		).toBeVisible()
		await expect(page.locator('tr.searchTrailRow')).toHaveCount(rest)
	})
})
