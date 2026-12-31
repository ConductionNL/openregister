/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The archiving page (openspec/specs/archival-destruction-workflow/spec.md):
 * pressing "Create destruction list" on an instance with nothing past its
 * disposal date is refused with 422 and writes no list.
 *
 * The list count is read over HTTP before and after the press, so the read-back
 * is the assertion that no list was written. Read-only on a fresh instance: the
 * refused press changes nothing.
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const PAGE = '/index.php/apps/openregister/archival'
const OVERVIEW = '/index.php/apps/openregister/api/v1/archival/overview'

test.describe('archival-draw-up-ui', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(90_000)

	// @e2e archival-destruction-workflow::nothing-is-eligible
	test('pressing Create destruction list with nothing past its disposal date is refused and writes no list', async ({
		page,
		request,
	}) => {
		const before = (
			await (
				await request.get(OVERVIEW, {
					headers: { Accept: 'application/json' },
				})
			).json()
		).destructionLists

		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		const create = page.getByRole('button', {
			name: 'Create destruction list',
		})
		await expect(create).toBeVisible({ timeout: 30_000 })
		await create.click()

		const answer = page.waitForResponse((res) =>
			res.url().includes('/destruction-lists/draw-up'),
		)
		await page
			.getByRole('dialog')
			.getByRole('button', { name: 'Confirm' })
			.click()
		expect((await answer).status(), 'nothing is eligible, so 422').toBe(422)
		await expect(
			page.getByText('Nothing may be destroyed now, so no list was drawn up.'),
			'the page says why no list was drawn up',
		).toBeVisible()

		const after = (
			await (
				await request.get(OVERVIEW, {
					headers: { Accept: 'application/json' },
				})
			).json()
		).destructionLists
		expect(after, 'no list was written').toEqual(before)
	})
})
