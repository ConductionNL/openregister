/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin section "Schema providers" on Settings, Integrations: an
 * administrator adds an Objecttypen API provider with a base URL and a token,
 * tests it from its row, and finds the token write-only on reopening.
 *
 * THE PROBE IS REAL. The provider points at a host under the reserved
 * `.invalid` top-level domain (RFC 2606), so the server's probe goes out
 * through SafeFetchUrl and fails the same way on every machine, CI included:
 * the row must show "Not reachable", which is the probe result this scenario
 * asks for. Nothing is mocked in the browser.
 *
 * HERMETIC: the provider id carries a random suffix and is removed afterwards,
 * through the row's Remove action and, if the test stopped before that,
 * through the API with the page's request token.
 *
 * @e2e openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#an-administrator-adds-and-tests-a-provider
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const ADMIN_SETTINGS = '/index.php/settings/admin/openregister#integrations'
const PROVIDERS_API = '/index.php/apps/openregister/api/schema-providers'
const RUN = Math.random().toString(36).slice(2, 8)
const PROVIDER_ID = `e2e-objecttypen-${RUN}`
const PROVIDER_NAME = `E2E Objecttypen ${RUN}`
const BASE_URL = `https://objecttypen-${RUN}.invalid/api/v2`

/**
 * The Schema providers section on the admin settings page.
 *
 * @param page The page
 * @return The section
 */
function section(page: Page): Locator {
	return page
		.locator('.settings-section')
		.filter({ has: page.getByRole('heading', { name: 'Schema providers' }) })
		.first()
}

/**
 * The provider's row in the section's table.
 *
 * @param page The page
 * @return The row
 */
function row(page: Page): Locator {
	return section(page).locator('tbody tr').filter({ hasText: PROVIDER_NAME })
}

/**
 * Remove the provider through the API when a test left it behind.
 *
 * @param page A page on the Nextcloud origin
 */
async function removeLeftover(page: Page): Promise<void> {
	await page.evaluate(
		async ({ url }) => {
			const token = (window as unknown as { OC?: { requestToken?: string } })
				.OC?.requestToken
			await fetch(url, {
				method: 'DELETE',
				headers: { requesttoken: token ?? '' },
			})
		},
		{ url: `${PROVIDERS_API}/${PROVIDER_ID}` },
	)
}

test.describe('schema providers: the admin section', () => {
	test.use({ storageState: STORAGE_STATE })
	// Two full loads of the admin settings page and one outbound probe that
	// has to fail on DNS: more than the config-wide budget on a loaded box.
	test.describe.configure({ timeout: 180_000 })

	test.afterEach(async ({ page }) => {
		if (page.url().startsWith('http')) {
			await removeLeftover(page).catch(() => undefined)
		}
	})

	test('an administrator adds and tests a provider', async ({ page }) => {
		await page.goto(ADMIN_SETTINGS, {
			waitUntil: 'domcontentloaded',
			timeout: 60_000,
		})
		await expect(
			section(page),
			'the Schema providers section must render on the Integrations tab',
		).toBeVisible({ timeout: 45_000 })

		// Add an Objecttypen API provider with a base URL and a token.
		await section(page).getByRole('button', { name: 'Add provider' }).click()
		const dialog = page.getByRole('dialog', { name: 'Add provider' })
		await expect(dialog).toBeVisible()

		await dialog.getByLabel('Kind').click()
		await page.getByRole('option').filter({ hasText: 'Objecttypen API' }).click()
		await dialog
			.getByLabel('Id (lowercase letters, digits and dashes)')
			.fill(PROVIDER_ID)
		await dialog.getByLabel('Name').fill(PROVIDER_NAME)
		await dialog.getByLabel('URL', { exact: true }).fill(BASE_URL)
		await dialog.getByLabel('Key or token (optional)').fill(`token-${RUN}`)

		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toBeHidden()

		// The new row says a credential is stored and has not been tested.
		await expect(row(page)).toBeVisible()
		await expect(row(page)).toContainText('Credential stored')
		await expect(row(page)).toContainText('Not tested yet')

		// "Test" asks the server to probe; the .invalid host cannot answer.
		await row(page).getByRole('button', { name: 'Test' }).click()
		await expect(row(page)).toContainText('Not reachable', { timeout: 60_000 })

		// Reopen: the token is never sent back, the field offers Replace.
		await row(page).getByRole('button', { name: 'Edit' }).click()
		const editor = page.getByRole('dialog', { name: 'Edit provider' })
		await expect(editor).toBeVisible()
		await expect(editor).toContainText('A credential is stored')
		await expect(editor.getByLabel('Key or token (optional)')).toHaveCount(0)
		await editor.getByRole('button', { name: 'Replace' }).click()
		await expect(editor.getByLabel('Key or token (optional)')).toHaveValue('')
		await editor.getByRole('button', { name: 'Cancel' }).click()
		await expect(editor).toBeHidden()

		// After a reload the credential state still comes from the server.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(row(page)).toContainText('Credential stored', {
			timeout: 45_000,
		})

		// Remove the provider through its row.
		await row(page).getByRole('button', { name: 'Remove' }).click()
		await expect(row(page)).toHaveCount(0)
	})
})
