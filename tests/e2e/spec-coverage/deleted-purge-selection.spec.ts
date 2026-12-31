/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The purge dialog on the Deleted page takes the rows the user selected
 * (openspec/specs/entity-management-modals/spec.md, the bulk-action
 * requirement): five ticked rows open it as "Purge 5 objects", listing exactly
 * those five; removing one leaves four and the purge sends those four ids;
 * removing every object closes the dialog instead of offering an empty purge.
 *
 * The Deleted page's list and the purge request are answered by
 * `page.route()`, so nothing on the instance is purged.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const DELETED_API = /\/apps\/openregister\/api\/(v1\/)?deleted(\?|$)/
const TITLES = [
	'Bankje',
	'Dakgoot',
	'Fietsrek',
	'Lantaarnpaal',
	'Stoeptegel',
	'Afvalbak',
]

const ITEMS = TITLES.map((title, i) => ({
	id: `00000000-0000-4000-8000-00000000000${i + 1}`,
	title,
	'@self': {
		id: `00000000-0000-4000-8000-00000000000${i + 1}`,
		name: title,
		register: 1,
		schema: 1,
		deleted: {
			deleted: '2026-12-01T10:00:00Z',
			deletedBy: 'admin',
			retentionPeriod: 30,
			purgeDate: '2026-12-31T10:00:00Z',
		},
	},
}))

/**
 * Answer the Deleted page's list with the six items and record purge bodies.
 *
 * @param page The page.
 * @param purges Where each purge body goes.
 */
async function stubDeleted(
	page: Page,
	purges: Array<Record<string, unknown>>,
): Promise<void> {
	await page.route(DELETED_API, (route) => {
		const req = route.request()
		if (req.method() === 'GET') {
			return route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					results: ITEMS,
					total: ITEMS.length,
					page: 1,
					pages: 1,
					limit: 20,
				}),
			})
		}
		if (req.method() === 'DELETE') {
			purges.push(req.postDataJSON())
			const ids = (req.postDataJSON()?.ids ?? []) as string[]
			return route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					success: true,
					deleted: ids.length,
					failed: 0,
				}),
			})
		}
		return route.fulfill({ status: 500, body: 'unexpected request' })
	})
}

/**
 * Open the Deleted page, tick the rows with these titles, and open Purge.
 *
 * @param page The page.
 * @param titles The rows to tick.
 */
async function purgeSelection(page: Page, titles: string[]) {
	await page.goto('/index.php/apps/openregister/deleted', {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.locator('table tbody tr')).toHaveCount(ITEMS.length, {
		timeout: 30_000,
	})
	for (const title of titles) {
		await page
			.locator('table tbody tr', { hasText: title })
			.getByRole('checkbox')
			.check({ force: true })
	}
	await page
		.getByRole('button', { name: `Mass actions (${titles.length})` })
		.click()
	await page.getByRole('menuitem', { name: 'Purge' }).click()
	const dialog = page.getByRole('dialog', {
		name: /^Purge \d+ objects? from database$/,
	})
	await expect(dialog).toBeVisible()
	return dialog
}

test.describe('purge dialog takes the selection', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	/**
	 * @e2e entity-management-modals::initialize-purge-selection-from-store
	 */
	test('five selected rows open the purge dialog with those five; it purges what is left after a removal', async ({
		page,
	}) => {
		const purges: Array<Record<string, unknown>> = []
		await stubDeleted(page, purges)
		const chosen = TITLES.slice(0, 5)
		const dialog = await purgeSelection(page, chosen)

		await expect(dialog).toHaveAccessibleName('Purge 5 objects from database')
		for (const title of chosen) {
			await expect(
				dialog.getByRole('button', { name: `Remove ${title}` }),
			).toBeVisible()
		}
		await expect(dialog.getByText(TITLES[5])).toHaveCount(0)

		await dialog.getByRole('button', { name: `Remove ${chosen[0]}` }).click()
		await expect(dialog).toHaveAccessibleName('Purge 4 objects from database')
		await dialog.getByRole('button', { name: 'Purge', exact: true }).click()
		await expect.poll(() => purges.length).toBe(1)
		expect((purges[0].ids as string[]).slice().sort()).toEqual(
			ITEMS.slice(1, 5)
				.map((item) => item.id)
				.sort(),
		)
	})

	/**
	 * The selection emptied in the dialog closes it: there is no purge of
	 * nothing to confirm.
	 *
	 * @e2e entity-management-modals::initialize-purge-selection-from-store
	 */
	test('removing every object from the selection closes the purge dialog', async ({
		page,
	}) => {
		const purges: Array<Record<string, unknown>> = []
		await stubDeleted(page, purges)
		const chosen = TITLES.slice(0, 2)
		const dialog = await purgeSelection(page, chosen)

		await dialog.getByRole('button', { name: `Remove ${chosen[0]}` }).click()
		await expect(dialog).toHaveAccessibleName('Purge 1 object from database')
		await dialog.getByRole('button', { name: `Remove ${chosen[1]}` }).click()
		await expect(
			page.getByRole('dialog', { name: /^Purge \d+ objects? from database$/ }),
		).toHaveCount(0)
		expect(purges).toHaveLength(0)
	})
})
