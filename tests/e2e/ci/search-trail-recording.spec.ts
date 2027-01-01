/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Search trail recording as an administrator sees it (search-trail-recording),
 * in a browser.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The PHPUnit tests (SearchQueryHandlerRecordingModeTest,
 * SearchTrailDeferralTest) prove the mode gate and the deferred write against
 * mocks. This spec runs real searches on a real instance and proves on screen:
 * - picking "All searches" in the Retention and logs tab and saving persists
 *   the mode, and a list call with no search term is then recorded and shown
 *   on the search trail page;
 * - recorded text searches show up under the page's popular search terms with
 *   their count, and the "Total searches" figure is the recorded total;
 * - a search that found nothing is marked on the search trail page, one that
 *   found something is not.
 *
 * Seeds its own register, schema and objects over the API and removes them in
 * afterAll; afterAll also puts the retention settings back as they were.
 * Every search term carries the run id, so other tests' trails never match.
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
const TRAILS_PAGE = '/index.php/apps/openregister/search-trails'
const SETTINGS_PAGE = '/index.php/settings/admin/openregister'
const RUN = makeRunId()
// Search terms are lower-case words the full-text search can match.
const FOUND = `paspoort${RUN.replace(/\D/g, '')}`
const EMPTY = `afvalkalender${RUN.replace(/\D/g, '')}`

let target: SeededTarget
// The retention settings before the mode test, put back in afterAll.
let retentionBefore: Record<string, any> | null = null

/**
 * Run one paginated object search, as the object list does.
 *
 * @param request The API context
 * @param query The query string, without the leading `?`
 * @return The total the search reported
 */
async function search(request: APIRequestContext, query: string): Promise<number> {
	const resp = await request.get(
		`${API}/objects/${target.register.id}/${target.schema.id}?${query}`,
		{ headers: { Accept: 'application/json' } },
	)
	expect(resp.status(), `search ${query}`).toBe(200)
	return (await resp.json()).total ?? 0
}

/**
 * Read the retention settings.
 *
 * @param request The API context
 * @return The retention settings
 */
async function retention(request: APIRequestContext): Promise<Record<string, any>> {
	const resp = await request.get(`${API}/settings/retention`, {
		headers: { Accept: 'application/json' },
	})
	expect(resp.status(), 'GET settings/retention').toBe(200)
	return resp.json()
}

/**
 * Wait until the trail holds an entry for `term` (the write is deferred to
 * after the response).
 *
 * @param request The API context
 * @param term The search term
 * @param count How many entries to wait for
 */
async function waitForTrail(
	request: APIRequestContext,
	term: string,
	count = 1,
): Promise<void> {
	await expect
		.poll(
			async () => {
				const resp = await request.get(
					`${API}/search-trails?search=${encodeURIComponent(term)}&_limit=50`,
				)
				if (!resp.ok()) return -1
				const body = await resp.json()
				return (body.results ?? []).filter(
					(row: any) => row.searchTerm === term,
				).length
			},
			{ timeout: 20_000 },
		)
		.toBeGreaterThanOrEqual(count)
}

test.describe('search-trail-recording', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async ({ request }) => {
		// A schema title of this run's own, so its rows on the trail page are ours.
		const register = await createRegister(request, RUN)
		const schema = await createSchema(
			request,
			RUN,
			`trail${RUN.replace(/\D/g, '')}`,
		)
		await linkSchemaToRegister(request, register, [schema.id])
		target = { register, schema }
		await createObject(request, target.register.id, target.schema.id, {
			title: `${FOUND} one`,
			count: 1,
		})
		await createObject(request, target.register.id, target.schema.id, {
			title: `${FOUND} two`,
			count: 2,
		})
	})

	test.afterAll(async ({ request }) => {
		if (retentionBefore) {
			const resp = await request.put(`${API}/settings/retention`, {
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
				},
				data: {
					...retentionBefore,
					searchTrailRecordingMode:
						retentionBefore.searchTrailRecordingMode ?? '_search',
				},
			})
			expect(resp.status(), 'the recording mode is put back').toBe(200)
		}
		if (target) await teardownTarget(request, target)
	})

	// @e2e search-trail-recording::changing-the-mode-in-admin-changes-which-searches-are-recorded
	test('picking All searches records a list call without a search term', async ({
		page,
		request,
	}) => {
		retentionBefore = await retention(request)
		await page.goto(`${SETTINGS_PAGE}#retention`, {
			waitUntil: 'domcontentloaded',
		})
		const select = page.locator('.recording-mode-select')
		await expect(select).toBeVisible({ timeout: 30_000 })
		await select.locator('input').click()
		await page
			.locator('.vs__dropdown-option', { hasText: 'All searches' })
			.click({ timeout: 15_000 })
		await expect(select).toContainText('All searches')
		const saved = page.waitForResponse(
			(r) =>
				/\/settings\/retention$/.test(new URL(r.url()).pathname)
				&& r.request().method() === 'PUT',
		)
		await select
			.locator('xpath=ancestor::*[contains(@class,"settings-section")][1]')
			.getByRole('button', { name: /^Save/ })
			.first()
			.click()
		expect((await saved).status(), 'the retention save is accepted').toBe(200)

		// The setting persists: a fresh page load shows it.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(page.locator('.recording-mode-select')).toContainText(
			'All searches',
			{ timeout: 30_000 },
		)
		expect((await retention(request)).searchTrailRecordingMode).toBe('all')

		// A plain list call (no _search) is now recorded for this schema.
		const listed = await search(request, '_limit=5&_page=2')
		expect(listed).toBe(2)
		await expect
			.poll(
				async () => {
					const resp = await request.get(
						`${API}/search-trails?schema=${target.schema.id}&_limit=50`,
					)
					const body = await resp.json()
					return (body.results ?? []).filter(
						(row: any) =>
							String(row.schema) === String(target.schema.id)
							&& !row.searchTerm,
					).length
				},
				{ timeout: 20_000 },
			)
			.toBeGreaterThanOrEqual(1)

		await page.goto(TRAILS_PAGE, { waitUntil: 'domcontentloaded' })
		const rows = page
			.locator('tr.searchTrailRow')
			.filter({ hasText: target.schema.title })
		await expect(
			rows.first(),
			'the list call is on the search trail page',
		).toBeVisible({ timeout: 30_000 })
		await expect(rows.first().locator('.searchTermText')).toHaveText('-')
	})

	// @e2e search-trail-recording::an-empty-search-stands-out
	test('a search that found nothing is marked, one that found something is not', async ({
		page,
		request,
	}) => {
		expect(await search(request, `_search=${EMPTY}`)).toBe(0)
		expect(await search(request, `_search=${FOUND}`)).toBe(2)
		await waitForTrail(request, EMPTY)
		await waitForTrail(request, FOUND)

		await page.goto(TRAILS_PAGE, { waitUntil: 'domcontentloaded' })
		const empty = page
			.locator('tr.searchTrailRow')
			.filter({ has: page.locator('.searchTermText', { hasText: EMPTY }) })
			.first()
		const found = page
			.locator('tr.searchTrailRow')
			.filter({ has: page.locator('.searchTermText', { hasText: FOUND }) })
			.first()
		await expect(empty).toBeVisible({ timeout: 30_000 })
		await expect(found).toBeVisible()

		await expect(empty, 'the empty search is marked').toHaveClass(/\bfailed\b/)
		await expect(empty.locator('.error-text')).toHaveText('0')
		await expect(empty.locator('.searchResultsBadge')).toHaveCount(0)

		await expect(found, 'the search with results is not marked').not.toHaveClass(
			/\bfailed\b/,
		)
		await expect(found.locator('.success-text')).toHaveText('2')
		await expect(found.locator('.searchResultsBadge')).toContainText('2')
	})

	// @e2e search-trail-recording::recorded-entries-surface-in-popular-terms-and-the-searches-kpi
	test('recorded searches show up as a popular term and in the Total searches figure', async ({
		page,
		request,
	}) => {
		// FOUND was searched once above; four more make it the most searched term of this run.
		for (let i = 0; i < 4; i++) {
			await search(request, `_search=${FOUND}`)
		}
		await waitForTrail(request, FOUND, 5)

		await page.goto(TRAILS_PAGE, { waitUntil: 'domcontentloaded' })
		await page.getByRole('tab', { name: 'Statistics' }).click()
		const term = page
			.locator('.popularTermsList')
			.getByText(FOUND, { exact: true })
		await expect(term, 'the recorded term is a popular term').toBeVisible({
			timeout: 30_000,
		})
		const item = page.locator('.popularTermsList > *').filter({ hasText: FOUND })
		await expect(item).toContainText('5 searches')

		const stats = await (
			await request.get(`${API}/search-trails/statistics`)
		).json()
		const total = stats.total ?? stats.total_searches
		expect(Number(total)).toBeGreaterThanOrEqual(7)
		const card = page.locator('.statCard').filter({ hasText: 'Total searches' })
		await expect(card.locator('.statNumber')).toHaveText(String(total))
	})
})
