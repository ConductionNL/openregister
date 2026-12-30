/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The modal host builds no modal on a page load
 * (openspec/specs/entity-management-modals/spec.md, "The modal host SHALL
 * mount a modal only while it is open").
 *
 * A page load with nothing open must mount no dialog and fetch no modal
 * chunk (webpack names them `…src_modals_<dir>_<Name>_vue…`). On its own
 * that is an absence a broken page would satisfy, so the same test is its
 * own control: opening "Add source" on the same page must THEN fetch the
 * EditSource chunk and mount its dialog, and Cancel must take the dialog
 * out of the DOM again.
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.describe('modal host — modals are built only while open', () => {
	test.use({ storageState: STORAGE_STATE })

	/**
	 * @e2e entity-management-modals::no-modal-is-built-on-a-page-load
	 */
	test('a page load mounts no modal and loads no modal code; opening one does both, closing unmounts it', async ({
		page,
	}) => {
		const modalChunks: string[] = []
		page.on('response', (response) => {
			if (/src_modals_/.test(response.url())) {
				modalChunks.push(response.url())
			}
		})

		await page.goto('/index.php/apps/openregister/sources', {
			waitUntil: 'domcontentloaded',
		})
		const add = page.getByRole('button', { name: /Add source/ })
		await expect(add).toBeVisible({ timeout: 30_000 })
		await page.waitForLoadState('domcontentloaded')

		// The requirement: nothing open, nothing built, no modal code fetched.
		await expect(page.getByRole('dialog')).toHaveCount(0)
		expect(
			modalChunks,
			`modal chunks loaded with the page: ${modalChunks.join(', ')}`,
		).toHaveLength(0)

		// THE CONTROL, direction 1: opening a modal loads its code and mounts it.
		await add.click()
		const dialog = page.getByRole('dialog', { name: 'Add source' })
		await expect(dialog).toBeVisible()
		expect(
			modalChunks.some((url) => /src_modals_source_EditSource_vue/.test(url)),
		).toBe(true)

		// Direction 2: closing unmounts it, it is not merely hidden.
		await page
			.getByRole('button', { name: /^\s*Cancel\s*$/ })
			.last()
			.click()
		await expect(page.getByRole('dialog')).toHaveCount(0)
		await expect(page.locator('.modal-mask')).toHaveCount(0)
	})
})
