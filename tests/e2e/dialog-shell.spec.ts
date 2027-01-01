/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The shared dialog shell in OpenRegister (nextcloud-vue openspec change
 * dialog-shell, task 4.3: one confirm and one form dialog per app).
 *
 * Both dialogs live on the Registers index: Add register is the generic
 * CnFormDialog and a register row's Delete is DeleteRegister on the shared
 * ConfirmDialogFrame. The spec seeds one empty register through the API,
 * opens Delete on it and cancels (nothing is deleted), and removes the
 * register afterwards.
 *
 * Checks, as the shell's own e2e (nextcloud-vue e2e/dialog-shell.e2e.js):
 * title in the shell header with the close button on its line, the dialog
 * named by its title alone, Cancel then the primary at the footer end, and
 * a destructive confirm that opens on Cancel with the error fill.
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'
import { makeRunId } from './_fixtures.ts'
import { listRowByText } from './_list-assertions.ts'

const STORAGE_STATE = path.resolve(__dirname, '.auth', 'admin.json')
const REGISTERS_ROUTE = '/index.php/apps/openregister/registers'
const API = '/index.php/apps/openregister/api'

const RUN_ID = makeRunId()
const REG_TITLE = `E2E dialog shell ${RUN_ID}`
const REG_SLUG = `${RUN_ID}-dialog-shell`

/**
 * Vertical middle of a box.
 *
 * @param box A bounding box.
 * @return The y of its middle.
 */
function middle(box: { y: number; height: number }): number {
	return box.y + box.height / 2
}

/**
 * The title in the shell header, the close button on its line and to its
 * right, and the dialog named by the title.
 *
 * @param page The page.
 * @param dialog The open dialog.
 * @param name The expected title.
 */
async function expectShellHeader(
	page: Page,
	dialog: Locator,
	name: string,
): Promise<void> {
	const title = dialog.getByTestId('cn-dialog-title')
	await expect(title).toHaveText(name)
	const close = dialog.locator('.cn-dialog-header__close')
	const titleBox = await title.boundingBox()
	const closeBox = await close.boundingBox()
	expect(titleBox).not.toBeNull()
	expect(closeBox).not.toBeNull()
	expect(closeBox!.y).toBeLessThan(middle(titleBox!))
	expect(closeBox!.y + closeBox!.height).toBeGreaterThan(middle(titleBox!))
	expect(closeBox!.x).toBeGreaterThan(titleBox!.x + titleBox!.width)
	await expect(page.getByRole('dialog', { name, exact: true })).toBeVisible()
}

/**
 * Cancel then the primary, on one line, at the end of the footer.
 *
 * @param page The page.
 * @param cancel The Cancel button.
 * @param primary The primary button.
 */
async function expectFooterOrder(
	page: Page,
	cancel: Locator,
	primary: Locator,
): Promise<void> {
	const cancelBox = await cancel.boundingBox()
	const primaryBox = await primary.boundingBox()
	const dialogBox = await page.locator('.modal-container').last().boundingBox()
	expect(cancelBox).not.toBeNull()
	expect(primaryBox).not.toBeNull()
	expect(dialogBox).not.toBeNull()
	expect(cancelBox!.x + cancelBox!.width).toBeLessThanOrEqual(primaryBox!.x + 1)
	expect(Math.abs(middle(cancelBox!) - middle(primaryBox!))).toBeLessThan(2)
	expect(
		dialogBox!.x + dialogBox!.width - (primaryBox!.x + primaryBox!.width),
	).toBeLessThan(48)
}

test.describe('dialog shell (nextcloud-vue dialog-shell 4.3)', () => {
	test.use({ storageState: STORAGE_STATE })

	let registerId: number | string | null = null

	test.beforeAll(async ({ request }) => {
		// Up to three tries: a sqlite sandbox can answer 'database is locked'.
		let response = null
		for (let attempt = 0; attempt < 3; attempt++) {
			response = await request.post(`${API}/registers`, {
				headers: { 'OCS-APIRequest': 'true' },
				data: {
					title: REG_TITLE,
					slug: REG_SLUG,
					description: 'dialog-shell e2e',
				},
			})
			if (response.ok()) {
				break
			}
			await new Promise((resolve) => setTimeout(resolve, 1_000))
		}
		expect(response!.ok(), await response!.text()).toBeTruthy()
		registerId = (await response!.json()).id ?? null
	})

	test.afterAll(async ({ request }) => {
		if (registerId !== null) {
			await request.delete(`${API}/registers/${registerId}`, {
				headers: { 'OCS-APIRequest': 'true' },
			})
		}
	})

	test.beforeEach(async ({ page }) => {
		await page.goto(REGISTERS_ROUTE, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('[data-testid="cn-index-page"]')).toBeVisible({
			timeout: 30_000,
		})
	})

	test('Add register is the shell: header, title name, Cancel then Create', async ({
		page,
	}) => {
		await page.locator('[data-testid="cn-cta-primary"]').click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible()
		const title =
			(await dialog.getByTestId('cn-dialog-title').textContent())?.trim() ?? ''
		expect(title).toMatch(/register/i)
		await expectShellHeader(page, dialog, title)

		const cancel = dialog
			.locator('.dialog__actions')
			.getByRole('button', { name: 'Cancel', exact: true })
		const primary = dialog.locator('.dialog__actions button').last()
		await expect(cancel).toBeVisible()
		await expect(primary).toHaveText('Create')
		await expectFooterOrder(page, cancel, primary)

		await cancel.click()
		await expect(dialog).toHaveCount(0)
	})

	test('Delete register opens on Cancel with the error fill and cancels without deleting', async ({
		page,
		request,
	}) => {
		const cell = await listRowByText(page, REG_TITLE)
		// The register's own Actions menu is the first one after its title, in
		// the card view (the default) as in the table view.
		await cell
			.locator('xpath=following::button[normalize-space()="Actions"][1]')
			.click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()

		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible()
		await expectShellHeader(page, dialog, 'Delete register')

		const cancel = dialog.locator('[data-cn-dialog-cancel]')
		const primary = dialog.locator('.dialog__actions button').last()
		await expect(cancel).toHaveText('Cancel')
		await expect(primary).toHaveText('Delete')
		await expect(cancel).toBeFocused()
		await expect(primary).toHaveClass(/error/)
		await expectFooterOrder(page, cancel, primary)

		await cancel.click()
		await expect(dialog).toHaveCount(0)
		const still = await request.get(`${API}/registers/${registerId}`, {
			headers: { Accept: 'application/json' },
		})
		expect(still.ok(), 'the cancelled delete left the register').toBeTruthy()
	})
})
