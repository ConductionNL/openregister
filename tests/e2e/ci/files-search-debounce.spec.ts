/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Files page's search waits for the typing to stop: the list is asked
 * for again half a second after the last keystroke, once, with what was
 * typed last.
 *
 * Read off the requests the page makes to the files list
 * (GET /api/v1/files?search=...), which is what the search field's
 * debounced update:search ends in.
 *
 * @e2e files-sidebar-tabs::single-keystroke-emits-after-500ms
 * @e2e files-sidebar-tabs::rapid-keystrokes-only-emit-the-final-value
 */
import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const APP = '/index.php/apps/openregister'

/** Every search term the page asks the files list for, with the moment it asked. */
function recordSearches(page: Page): Array<{ term: string, at: number }> {
	const asked: Array<{ term: string, at: number }> = []
	page.on('request', (req) => {
		const url = new URL(req.url())
		if (req.method() === 'GET' && /\/apps\/openregister\/api\/v1\/files$/.test(url.pathname)) {
			const term = url.searchParams.get('search')
			if (term) {
				asked.push({ term, at: Date.now() })
			}
		}
	})

	return asked
}

/** Open the Files page and return its search field. */
async function searchField(page: Page) {
	await page.goto(`${APP}/files`, { waitUntil: 'domcontentloaded' })
	// The filters live in a sidebar the page opens on request.
	await page.getByRole('button', { name: 'Toggle search sidebar' }).click()
	const field = page.getByRole('textbox', { name: 'Search by file name or path' })
	await expect(field).toBeVisible({ timeout: 30_000 })
	// Let the first, unfiltered load finish so it cannot be mistaken for a search.
	await page.waitForLoadState('networkidle')

	return field
}

test.describe('the files search waits for the typing to stop', () => {
	test('one keystroke asks the list once, not before half a second', async ({ page }) => {
		const asked = recordSearches(page)
		const field = await searchField(page)

		const typedAt = Date.now()
		await field.press('q')
		await expect.poll(() => asked.length, { timeout: 5_000 }).toBe(1)

		expect(asked[0].term).toBe('q')
		// The timer is 500 ms; allow a little for the clock read around the keypress.
		expect(asked[0].at - typedAt).toBeGreaterThanOrEqual(450)

		await page.waitForTimeout(1_000)
		expect(asked).toHaveLength(1)
	})

	test('a quickly typed word asks the list once, with the whole word', async ({ page }) => {
		const asked = recordSearches(page)
		const field = await searchField(page)

		await field.pressSequentially('besluit', { delay: 50 })
		await expect.poll(() => asked.length, { timeout: 5_000 }).toBe(1)
		await page.waitForTimeout(1_000)

		expect(asked.map((a) => a.term)).toEqual(['besluit'])
	})
})
