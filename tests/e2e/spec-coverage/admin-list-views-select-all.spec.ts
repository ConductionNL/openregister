/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The column-header checkbox of an admin list view
 * (openspec/specs/admin-list-views/spec.md, "toggleSelectAll"), driven on the
 * Configurations page: checking it selects every row currently in the store
 * list and the action bar says so; unchecking it empties the selection again;
 * and picking one row after selecting all leaves every other row selected.
 *
 * Hermetic: it seeds its own configurations over the API and removes them in
 * afterAll. The page's own total is read from the "Showing x of y" summary, so
 * the test does not depend on what else the instance holds.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const APP = '/index.php/apps/openregister'
const RUN = Math.random().toString(36).slice(2, 10)

let api: APIRequestContext
const ids: number[] = []

test.use({ storageState: STORAGE_STATE })

test.beforeAll(async () => {
	api = await pwRequest.newContext({
		baseURL: BASE,
		httpCredentials: { username: ADMIN, password: ADMIN_PASS },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	for (let i = 1; i <= 3; i++) {
		const res = await api.post(`${APP}/api/configurations`, {
			data: {
				title: `E2E select ${RUN} ${i}`,
				description: 'seeded',
				type: 'manual',
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		ids.push(Number((await res.json()).id))
	}
})

test.afterAll(async () => {
	for (const id of ids) {
		await api.delete(`${APP}/api/configurations/${id}`)
	}
	await api.dispose()
})

/**
 * Open the Configurations page as a table and wait for the seeded rows.
 *
 * @param page The page.
 */
async function openTable(page: Page): Promise<void> {
	await page.goto(`${APP}/configurations`, { waitUntil: 'domcontentloaded' })
	await page
		.getByRole('radio', { name: 'Table', exact: true })
		.check({ force: true })
	await expect(page.getByText(`E2E select ${RUN} 1`)).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * The number of rows the page lists in total, from its own summary line.
 *
 * @param page The page.
 */
async function pageTotal(page: Page): Promise<number> {
	const text = await page
		.getByText(/Showing \d+ of \d+ configurations/)
		.first()
		.innerText()
	return Number(/of (\d+)/.exec(text)![1])
}

/**
 * The number of rows the page shows.
 *
 * @param page The page.
 */
async function rowsShown(page: Page): Promise<number> {
	const text = await page
		.getByText(/Showing \d+ of \d+ configurations/)
		.first()
		.innerText()
	return Number(/Showing (\d+)/.exec(text)![1])
}

test.describe('admin-list-views select all', () => {
	/**
	 * @e2e admin-list-views::selecting-all-rows-populates-the-selection-set-from-the-store-list
	 * @e2e admin-list-views::clearing-the-header-checkbox-empties-the-selection-set
	 */
	test('selecting all rows populates the selection from the list, and clearing empties it', async ({
		page,
	}) => {
		await openTable(page)
		const shown = await rowsShown(page)
		expect(shown).toBeGreaterThanOrEqual(3)
		await expect(page.getByText(/\d+ selected/)).toHaveCount(0)

		const header = page.getByRole('checkbox', { name: /^Select all$/ })
		await header.check({ force: true })
		await expect(page.getByText(`${shown} selected`)).toBeVisible()
		// The list itself is untouched.
		expect(await pageTotal(page)).toBeGreaterThanOrEqual(shown)

		await header.uncheck({ force: true })
		await expect(page.getByText(/\d+ selected/)).toHaveCount(0)
		await expect(page.getByText(`E2E select ${RUN} 1`)).toBeVisible()
	})

	/**
	 * @e2e admin-list-views::selection-set-is-keyed-off-the-same-id-property-the-per-row-toggle-uses
	 */
	test('one row picked after select-all leaves every other row selected', async ({
		page,
	}) => {
		await openTable(page)
		const shown = await rowsShown(page)
		await page
			.getByRole('checkbox', { name: /^Select all$/ })
			.check({ force: true })
		await expect(page.getByText(`${shown} selected`)).toBeVisible()

		const row = page.getByRole('row', {
			name: new RegExp(`E2E select ${RUN} 2`),
		})
		await row.getByRole('checkbox').uncheck({ force: true })
		await expect(page.getByText(`${shown - 1} selected`)).toBeVisible()
	})
})
