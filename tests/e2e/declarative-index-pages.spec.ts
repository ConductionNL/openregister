/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The objects and organisation pages are declared index pages (#21665). These
 * checks drive both through the real UI: the objects page asks for a register
 * and schema when the address names none and lists one when it does, with the
 * list's Add button; the organisation page shows the active organisation, the
 * status column and the admin's Edit row action.
 *
 * Asserts shells and the seeded default organisation, never other data rows:
 * a fresh instance holds no objects.
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 * @e2e openregister-app-manifest::the-objects-page-asks-for-a-register-and-schema
 * @e2e openregister-app-manifest::the-objects-page-takes-its-register-and-schema-from-the-address
 * @e2e openregister-app-manifest::the-organisations-page-is-an-index-with-quota-and-status-columns
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '.auth/admin.json')
const APP_BASE = '/index.php/apps/openregister'

/**
 * Close the app's setup dialog when a fresh instance opens it over the page.
 *
 * @param page The page
 */
async function closeSetupDialog(page: Page): Promise<void> {
	const setup = page.getByRole('dialog', { name: 'Set up Open Register' })
	// It opens a moment after the page, so wait briefly instead of only peeking.
	if (await setup.waitFor({ state: 'visible', timeout: 5_000 }).then(() => true, () => false)) {
		await setup.getByRole('button', { name: 'Cancel' }).click()
		await expect(setup).toBeHidden()
	}
}

test.describe('declared index pages (#21665)', () => {
	test.use({ storageState: STORAGE_STATE })

	test.beforeEach(() => {
		test.skip(!fs.existsSync(STORAGE_STATE), 'storageState not present, run the full suite first')
	})

	test('the objects page asks for a register and schema on /objects', async ({ page }) => {
		await page.goto(`${APP_BASE}/objects`)

		await expect(page.getByText('Choose a register and schema')).toBeVisible({ timeout: 25_000 })
		await expect(page.getByText('Register', { exact: true }).first()).toBeVisible()
		await expect(page.getByText('Schema', { exact: true }).first()).toBeVisible()
	})

	test('the objects page lists the register and schema in the address, with its Add button', async ({ page, request }) => {
		const response = await request.get(`${APP_BASE}/api/registers?_limit=50`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(response.ok()).toBe(true)
		const body = await response.json()
		const registers = (body.results ?? body) as Array<{ slug: string, schemas?: Array<number | { id: number }> }>
		const register = registers.find((candidate) => (candidate.schemas ?? []).length > 0)
		test.skip(register === undefined, 'no register with a schema on this instance')
		const schema = register!.schemas![0]
		const schemaId = typeof schema === 'object' ? schema.id : schema

		await page.goto(`${APP_BASE}/objects/${register!.slug}/${schemaId}`)

		await expect(page.getByRole('button', { name: /^Add/ }).first()).toBeVisible({ timeout: 25_000 })
		await expect(page.getByText('Choose a register and schema')).toHaveCount(0)
	})

	test('the organisation page shows the active organisation, its status and the admin\'s Edit action', async ({ page }) => {
		await page.goto(`${APP_BASE}/organisation`)

		await expect(page.getByText('Active organisation:')).toBeVisible({ timeout: 25_000 })
		await expect(page.getByRole('columnheader', { name: 'Status' })).toBeVisible()
		await expect(page.getByRole('columnheader', { name: 'Quota' })).toBeVisible()

		const row = page.getByRole('row').filter({ hasText: 'Default Organisation' })
		await expect(row).toBeVisible()
		await closeSetupDialog(page)
		await row.getByRole('button', { name: 'Actions' }).click()
		await expect(page.getByRole('menuitem', { name: 'Edit' })).toBeVisible()
	})
})
