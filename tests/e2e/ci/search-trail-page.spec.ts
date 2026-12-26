/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The search trail page as an administrator uses it (zoeken-filteren,
 * "Saved searches and search trails"), in a browser.
 *
 * Runs real searches over the API, then drives the Search trails page:
 * - a saved entry shows the term, its register and schema names and the result
 *   count, and carries the filters the search was run with;
 * - the "View details" entry of a row names the term, the register and schema;
 * - selected entries are removed through "Delete (n)" and stay gone after a reload;
 * - "Cleanup old trails" reports its outcome and leaves entries of today alone.
 *
 * Seeds its own register, schema and objects and removes them in afterAll.
 * Every search term carries the run id, so other tests' trails never match.
 */

import type { APIRequestContext, Page } from '@playwright/test'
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
const RUN = makeRunId()
const DIGITS = RUN.replace(/\D/g, '')
const TERM = `bouwvergunning${DIGITS}`
const GONE_A = `kapvergunning${DIGITS}`
const GONE_B = `sloopmelding${DIGITS}`
const KEPT = `evenementvergunning${DIGITS}`

let target: SeededTarget

/**
 * Run one paginated object search, as the object list does.
 *
 * @param request The API context
 * @param query The query string, without the leading `?`
 */
async function search(request: APIRequestContext, query: string): Promise<void> {
	const resp = await request.get(
		`${API}/objects/${target.register.id}/${target.schema.id}?${query}`,
		{ headers: { Accept: 'application/json' } },
	)
	expect(resp.status(), `search ${query}`).toBe(200)
}

/**
 * The trail entries recorded for a term.
 *
 * @param request The API context
 * @param term The search term
 */
async function trailsFor(request: APIRequestContext, term: string): Promise<any[]> {
	const resp = await request.get(
		`${API}/search-trails?search=${encodeURIComponent(term)}&_limit=50`,
	)
	if (!resp.ok()) return []
	const body = await resp.json()
	return (body.results ?? []).filter((row: any) => row.searchTerm === term)
}

/**
 * Wait until the trail holds an entry for `term` (the write is deferred to after the response).
 *
 * @param request The API context
 * @param term The search term
 */
async function waitForTrail(
	request: APIRequestContext,
	term: string,
): Promise<void> {
	await expect
		.poll(async () => (await trailsFor(request, term)).length, {
			timeout: 20_000,
		})
		.toBeGreaterThanOrEqual(1)
}

/**
 * The page row of a term.
 *
 * @param page The page
 * @param term The search term
 */
function rowOf(page: Page, term: string) {
	return page
		.locator('tr.searchTrailRow')
		.filter({ has: page.locator('.searchTermText', { hasText: term }) })
		.first()
}

/**
 * Open a menu entry of the row of a term.
 *
 * @param page The page
 * @param term The search term
 * @param name The entry label
 */
async function rowAction(page: Page, term: string, name: string): Promise<void> {
	await rowOf(page, term).locator('.tableColumnActions button').first().click()
	await page.getByRole('menuitem', { name }).click()
}

test.describe('search-trail-page', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async ({ request }) => {
		const register = await createRegister(request, RUN)
		const schema = await createSchema(request, RUN, `strail${DIGITS}`)
		await linkSchemaToRegister(request, register, [schema.id])
		target = { register, schema }
		await createObject(request, register.id, schema.id, {
			title: `${TERM} aanvraag`,
			count: 1,
		})
		await createObject(request, register.id, schema.id, {
			title: `${TERM} bezwaar`,
			count: 2,
		})
		await search(request, `_search=${TERM}&count=1`)
		await search(request, `_search=${GONE_A}`)
		await search(request, `_search=${GONE_B}`)
		await search(request, `_search=${KEPT}`)
		for (const term of [TERM, GONE_A, GONE_B, KEPT])
			await waitForTrail(request, term)
	})

	test.afterAll(async ({ request }) => {
		if (target) await teardownTarget(request, target)
	})

	// @e2e zoeken-filteren::save-a-search-trail-entry
	// @e2e zoeken-filteren::search-trail-includes-context-metadata
	test('a saved search shows its term, register, schema and result count, and keeps its filters', async ({
		page,
		request,
	}) => {
		const [entry] = await trailsFor(request, TERM)
		expect(
			entry.queryParameters,
			'the filter the search ran with is kept',
		).toMatchObject({ count: '1' })

		await page.goto(TRAILS_PAGE, { waitUntil: 'domcontentloaded' })
		const row = rowOf(page, TERM)
		await expect(row, 'the saved search is on the page').toBeVisible({
			timeout: 30_000,
		})
		await expect(row).toContainText(target.register.title)
		await expect(row).toContainText(target.schema.title.slice(0, 12))
		await expect(row.locator('.success-text')).toHaveText('1')
	})

	// @e2e zoeken-filteren::crud-operations-on-search-trails
	test('"View details" of a row names the term, register and schema', async ({
		page,
	}) => {
		await page.goto(TRAILS_PAGE, { waitUntil: 'domcontentloaded' })
		await expect(rowOf(page, TERM)).toBeVisible({ timeout: 30_000 })
		await rowAction(page, TERM, 'View details')
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Search trail details' })
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await expect(dialog).toContainText(TERM)
		await expect(dialog).toContainText(target.register.title)
	})

	// @e2e zoeken-filteren::retention-operations-prune-the-trail
	test('selected entries are deleted through "Delete (n)" and stay gone', async ({
		page,
		request,
	}) => {
		await page.goto(TRAILS_PAGE, { waitUntil: 'domcontentloaded' })
		for (const term of [GONE_A, GONE_B]) {
			await expect(rowOf(page, term)).toBeVisible({ timeout: 30_000 })
			await rowOf(page, term)
				.locator('.tableColumnCheckbox input')
				.check({ force: true })
		}
		page.once('dialog', (d) => d.accept())
		await page.getByRole('button', { name: 'Delete (2)' }).click()
		await expect(rowOf(page, GONE_A)).toHaveCount(0, { timeout: 20_000 })
		await expect(rowOf(page, GONE_B)).toHaveCount(0)
		await expect(rowOf(page, TERM), 'unselected entries stay').toBeVisible()

		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(rowOf(page, TERM)).toBeVisible({ timeout: 30_000 })
		await expect(rowOf(page, GONE_A)).toHaveCount(0)
		expect(await trailsFor(request, GONE_A)).toHaveLength(0)
		expect(await trailsFor(request, GONE_B)).toHaveLength(0)
	})

	// @e2e zoeken-filteren::retention-operations-prune-the-trail
	test('"Cleanup old trails" leaves the entries of today alone', async ({
		page,
		request,
	}) => {
		await page.goto(TRAILS_PAGE, { waitUntil: 'domcontentloaded' })
		await expect(rowOf(page, KEPT)).toBeVisible({ timeout: 30_000 })
		let asked = ''
		page.once('dialog', async (d) => {
			asked = d.message()
			await d.accept()
		})
		const cleaned = page.waitForResponse((r) =>
			/search-trails\/cleanup/.test(r.url()),
		)
		await page.getByRole('button', { name: 'Cleanup old trails' }).click()
		expect((await cleaned).status(), 'the cleanup is accepted').toBe(200)
		expect(asked).toContain('older than 30 days')
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(rowOf(page, KEPT)).toBeVisible({ timeout: 30_000 })
		expect(await trailsFor(request, KEPT)).toHaveLength(1)
	})
})
