import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The column-header checkbox of an admin index selects every row and clears
 * them again, and one row can be taken out of a full selection.
 *
 * @e2e admin-list-views::selecting-all-rows-populates-the-selection-set-from-the-store-list
 * @e2e admin-list-views::clearing-the-header-checkbox-empties-the-selection-set
 * @e2e admin-list-views::selection-set-is-keyed-off-the-same-id-property-the-per-row-toggle-uses
 *
 * The scenarios name the Agents, Configurations and Entities index views; the
 * Sources index is the same CnIndexPage + toggleSelectAll wiring and is the
 * one this spec drives, with its own three seeded sources.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own sources and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'

let admin: APIRequestContext
const sourceIds: string[] = []
const titles = [`Selall A ${RUN}`, `Selall B ${RUN}`, `Selall C ${RUN}`]

test.describe('the header checkbox of an admin index', () => {
	test.describe.configure({ mode: 'serial', timeout: 120_000 })

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		for (const title of titles) {
			const res = await admin.post(`${API}/sources`, {
				data: {
					title,
					type: 'json',
					location: 'http://example.invalid/selall',
				},
			})
			expect(res.status(), await res.text()).toBeLessThan(300)
			sourceIds.push(String((await res.json()).id))
		}
	})

	test.afterAll(async () => {
		for (const id of sourceIds) {
			await admin.delete(`${API}/sources/${id}`).catch(() => undefined)
		}
		await admin.dispose()
	})

	test('ticking selects every row, unticking clears them, and one row can leave a full selection', async ({
		page,
	}) => {
		await page.goto(`${APP}/sources`, { waitUntil: 'domcontentloaded' })
		await page.getByRole('button', { name: 'Table' }).click()
		const rows = page.locator('table tbody tr')
		await expect(rows.filter({ hasText: titles[0] })).toBeVisible({
			timeout: 30_000,
		})
		const rowBoxes = page.locator('table tbody tr input[type="checkbox"]')
		const headerBox = page.locator('table thead input[type="checkbox"]').first()
		const total = await rowBoxes.count()
		expect(total).toBeGreaterThanOrEqual(3)

		// Nothing is selected to begin with, so the change below is the test's own.
		await expect(
			page.locator('table tbody tr input[type="checkbox"]:checked'),
		).toHaveCount(0)

		// Selecting all ticks every row on the page.
		await headerBox.check({ force: true })
		await expect(
			page.locator('table tbody tr input[type="checkbox"]:checked'),
		).toHaveCount(total)

		// One row leaves the selection; the other rows stay.
		const mine = rows
			.filter({ hasText: titles[1] })
			.locator('input[type="checkbox"]')
		await mine.uncheck({ force: true })
		await expect(mine).not.toBeChecked()
		await expect(
			page.locator('table tbody tr input[type="checkbox"]:checked'),
		).toHaveCount(total - 1)

		// Clearing the header empties the selection.
		await headerBox.check({ force: true })
		await headerBox.uncheck({ force: true })
		await expect(
			page.locator('table tbody tr input[type="checkbox"]:checked'),
		).toHaveCount(0)
	})
})
