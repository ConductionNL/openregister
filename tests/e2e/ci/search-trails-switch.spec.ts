/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Search trails enabled" switch of the Retention settings (zoeken-filteren,
 * "Search trails disabled"), in a browser.
 *
 * An administrator switches search trails off on the Retention tab and saves.
 * A search run afterwards leaves no trail entry; with the switch on again the
 * same kind of search is recorded, so the empty result is the switch and not a
 * trail that never records.
 *
 * Seeds its own register, schema and objects, restores the original setting
 * and removes the seed in afterAll. Every search term carries the run id.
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
const SETTINGS_PAGE = '/index.php/settings/admin/openregister#retention'
const RUN = makeRunId()
const DIGITS = RUN.replace(/\D/g, '')
const OFF_TERM = `zwijgplicht${DIGITS}`
const ON_TERM = `meldplicht${DIGITS}`

let target: SeededTarget
let original: Record<string, unknown> = {}

/**
 * Run one paginated object search, as the object list does.
 *
 * @param request The API context
 * @param term The free-text term
 */
async function search(request: APIRequestContext, term: string): Promise<void> {
	const resp = await request.get(
		`${API}/objects/${target.register.id}/${target.schema.id}?_search=${term}`,
		{ headers: { Accept: 'application/json' } },
	)
	expect(resp.status(), `search ${term}`).toBe(200)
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
 * The stored value of the switch.
 *
 * @param request The API context
 */
async function storedSwitch(request: APIRequestContext): Promise<boolean> {
	const resp = await request.get(`${API}/settings/retention`, {
		headers: { Accept: 'application/json' },
	})
	expect(resp.status()).toBe(200)
	const body = await resp.json()
	return (
		(body.searchTrailsEnabled ?? body.retention?.searchTrailsEnabled) !== false
	)
}

/**
 * Flip the switch (on to off) on the Retention tab and save it.
 *
 * @param page The page
 */
async function setSwitchInUi(page: Page): Promise<void> {
	await page.goto(SETTINGS_PAGE, { waitUntil: 'domcontentloaded' })
	const toggle = page
		.getByRole('switch', { name: 'Search trails enabled' })
		.or(page.getByLabel('Search trails enabled'))
		.first()
	await expect(toggle).toBeVisible({ timeout: 45_000 })
	const saved = page.waitForResponse(
		(r) =>
			/settings\/retention/.test(r.url())
			&& ['PATCH', 'PUT'].includes(r.request().method()),
	)
	await page.getByText('Search trails enabled', { exact: true }).click()
	const section = page
		.locator('section, .settings-section')
		.filter({ has: page.getByText('Search trails enabled', { exact: true }) })
		.first()
	await section.getByRole('button', { name: 'Save' }).first().click()
	expect((await saved).status(), 'the switch is saved').toBeLessThan(300)
}

test.describe('search-trails-switch', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(150_000)

	test.beforeAll(async ({ request }) => {
		const register = await createRegister(request, RUN)
		const schema = await createSchema(request, RUN, `strsw${DIGITS}`)
		await linkSchemaToRegister(request, register, [schema.id])
		target = { register, schema }
		await createObject(request, register.id, schema.id, {
			title: `${OFF_TERM} dossier`,
			count: 1,
		})
		await createObject(request, register.id, schema.id, {
			title: `${ON_TERM} dossier`,
			count: 2,
		})
		const resp = await request.get(`${API}/settings/retention`, {
			headers: { Accept: 'application/json' },
		})
		original = resp.ok() ? await resp.json() : {}
	})

	test.afterAll(async ({ request }) => {
		const wasOn =
			(original.searchTrailsEnabled
				?? (original as any).retention?.searchTrailsEnabled) !== false
		await request.patch(`${API}/settings/retention`, {
			data: { searchTrailsEnabled: wasOn },
		})
		if (target) await teardownTarget(request, target)
	})

	// @e2e zoeken-filteren::search-trails-disabled
	test('with search trails switched off in Settings a search leaves no trail, and switched on it does', async ({
		page,
		request,
	}) => {
		await request.patch(`${API}/settings/retention`, {
			data: { searchTrailsEnabled: true },
		})
		expect(
			await storedSwitch(request),
			'the run starts with the switch on',
		).toBe(true)

		await setSwitchInUi(page)
		await expect
			.poll(() => storedSwitch(request), {
				timeout: 15_000,
				message: 'the switch is off after saving',
			})
			.toBe(false)

		await search(request, OFF_TERM)
		await new Promise((resolve) => setTimeout(resolve, 6_000))
		expect(
			await trailsFor(request, OFF_TERM),
			'no trail while the switch is off',
		).toHaveLength(0)

		await request.patch(`${API}/settings/retention`, {
			data: { searchTrailsEnabled: true },
		})
		await search(request, ON_TERM)
		await expect
			.poll(async () => (await trailsFor(request, ON_TERM)).length, {
				timeout: 20_000,
				message: 'trail recorded with the switch on',
			})
			.toBeGreaterThanOrEqual(1)
	})
})
