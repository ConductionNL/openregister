/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Mount-time soft refresh (openspec/specs/admin-list-views/spec.md, "Admin
 * index views MUST soft-refresh their list on mount via the owning store").
 *
 * The Sources list asks the sources API for its rows once when it mounts and
 * must not block its render on that call: the rows it already holds are drawn
 * while the request is still in flight, with no loading overlay, and the list
 * takes the response when it arrives. The test holds that one request open on
 * purpose, asserts the seeded source's card is on screen and nothing shows as
 * loading while the request is pending, then lets it through and asserts the
 * list still shows the source.
 *
 * Seeds one source; removed in afterAll.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'
import { makeRunId } from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const APP = '/index.php/apps/openregister'
const RUN_ID = makeRunId()
const SOURCES_API = /\/apps\/openregister\/api(\/v1)?\/sources(\?.*)?$/

test.use({ storageState: STORAGE_STATE })

let sourceId: number | string
const sourceTitle = `E2E source ${RUN_ID}`

test.beforeAll(async ({ playwright }) => {
	const api = await playwright.request.newContext({ storageState: STORAGE_STATE })
	const resp = await api.post(`${APP}/api/sources`, {
		headers: {
			'Content-Type': 'application/json',
			requesttoken: await tokenOf(api),
		},
		data: {
			title: sourceTitle,
			description: 'soft refresh fixture',
			type: 'internal',
			location: 'internal',
		},
	})
	expect(resp.status(), 'seed source').toBeLessThanOrEqual(201)
	sourceId = (await resp.json()).id
	await api.dispose()
})

test.afterAll(async ({ playwright }) => {
	const api = await playwright.request.newContext({ storageState: STORAGE_STATE })
	await api
		.delete(`${APP}/api/sources/${sourceId}`, {
			headers: { requesttoken: await tokenOf(api) },
		})
		.catch(() => {})
	await api.dispose()
})

/**
 * Read the CSRF request token the session needs for writes.
 *
 * @param api The API context.
 */
async function tokenOf(api: APIRequestContext): Promise<string> {
	const resp = await api.get('/index.php/csrftoken')
	return (await resp.json()).token
}

test('the Sources list draws its rows while the mount refresh is still in flight, then keeps them', async ({
	page,
}) => {
	let release: () => void = () => {}
	const gate = new Promise<void>((resolve) => {
		release = resolve
	})
	let refreshes = 0
	let heldOpen = false

	await page.route(SOURCES_API, async (route) => {
		if (route.request().method() !== 'GET') {
			await route.continue()
			return
		}
		refreshes++
		// The first read is the app's start-up load; hold every later one.
		if (refreshes > 1) {
			heldOpen = true
			await gate
		}
		await route.continue()
	})

	// Open Sources (its own mount loads the rows into the store).
	await page.goto(`${APP}/sources`, { waitUntil: 'domcontentloaded' })
	const card = page.getByText(sourceTitle, { exact: true }).first()
	await expect(card).toBeVisible({ timeout: 30_000 })
	expect(refreshes, 'the list asked the sources API').toBeGreaterThanOrEqual(1)

	// A second mount: leave the list and come back, with the refresh held open.
	// Client-side, so the store keeps the rows it loaded the first time.
	await page
		.getByRole('link', { name: /^Dashboard$/ })
		.first()
		.click()
	await expect(
		page.getByText('Manage your data sources and their configurations'),
	).toHaveCount(0)
	await page
		.getByRole('link', { name: /^Data sources$/ })
		.first()
		.click()
	await expect.poll(() => heldOpen, { timeout: 30_000 }).toBe(true)

	// The refresh has not resolved: the rows are on screen, and nothing is loading.
	await expect(page.getByText(sourceTitle, { exact: true }).first()).toBeVisible()
	await expect(
		page.locator('[aria-busy="true"], .loading-overlay, .cn-loading'),
	).toHaveCount(0)

	release()
	await expect(page.getByText(sourceTitle, { exact: true }).first()).toBeVisible()
})
