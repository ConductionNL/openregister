import type { FakeCall } from './_fake-provider.ts'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * IMPORT A SCHEMA FROM A PROVIDER THROUGH THE WIZARD.
 *
 * openspec/changes/schema-import-external-sources task 6.5. An administrator
 * opens the schemas list, clicks "Import from provider", picks the provider,
 * searches and picks `api`, unchecks one property, keeps the reference set to
 * import too, sets the slug and imports. The result step shows the
 * count-in, count-out line and a row per outcome.
 *
 * The provider is a fake (./_fake-provider.ts): no request leaves the test
 * machine. So this spec proves the wizard's steps, gating and the body it
 * sends; the backend mapping of a live DON document is PHPUnit's
 * (ProviderSchemaImportTest) and the manual acceptance in tasks.md L1/L2.
 *
 * @e2e openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#import-a-don-schema-through-the-wizard
 */
import { expect, test } from '@playwright/test'
import * as path from 'path'
import { SchemasIndex } from '../_page-routes.ts'
import {
	apiPreview,
	axeViolations,
	BROWSE,
	PROVIDERS,
	serveFake,
} from './_fake-provider.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const RUN = Math.random().toString(36).slice(2, 8)
const SLUG = `fake-api-${RUN}`

test.describe('the import wizard against a fake provider', () => {
	test.use({ storageState: STORAGE_STATE })

	test('walks provider, find, preview, target and result', async ({ page }) => {
		const calls: FakeCall[] = await serveFake(page, (call) => {
			if (call.method === 'GET' && call.path === '/schema-providers') {
				return { status: 200, body: PROVIDERS }
			}
			if (
				call.method === 'GET'
				&& call.path.startsWith('/schema-providers/fake-don/browse')
			) {
				return { status: 200, body: BROWSE }
			}
			if (
				call.method === 'POST'
				&& call.path === '/schema-providers/fake-don/preview'
			) {
				return { status: 200, body: apiPreview('fake-api') }
			}
			if (
				call.method === 'POST'
				&& call.path === '/schema-providers/fake-don/import'
			) {
				return {
					status: 207,
					body: {
						requested: 2,
						created: [{ id: 999999, slug: SLUG, title: 'API' }],
						updated: [],
						skipped: [],
						dropped: [
							{ reference: 'organisation', reason: 'invalid format' },
						],
					},
				}
			}
			return null
		})

		await page.goto(`/index.php/apps/openregister${SchemasIndex}`)
		const opener = page.getByRole('button', { name: 'Import from provider' })
		await expect(opener).toBeVisible({ timeout: 30_000 })
		await opener.click()

		const dialog = page.getByRole('dialog', { name: 'Import from provider' })
		await expect(dialog).toBeVisible()
		const next = dialog.getByRole('button', { name: 'Next', exact: true })

		// Step 1: no next without a pick; a switched-off provider cannot be picked.
		await expect(dialog.locator('[data-step="provider"]')).toBeVisible()
		await expect(next).toBeDisabled()
		await expect(
			dialog.getByRole('button', { name: /Fake switched-off source/ }),
		).toBeDisabled()
		await dialog.getByRole('button', { name: /Fake developer register/ }).click()
		await expect(
			dialog.getByRole('button', { name: /Fake developer register/ }),
		).toHaveAttribute('aria-pressed', 'true')
		expect(
			await axeViolations(page, '.or-import-wizard'),
			'axe on step 1',
		).toEqual([])
		await next.click()

		// Step 2: search, then pick `api`.
		await expect(dialog.locator('[data-step="find"]')).toBeVisible()
		await expect(next).toBeDisabled()
		await dialog.getByRole('textbox', { name: 'Search' }).fill('api')
		await dialog.getByRole('button', { name: 'Search', exact: true }).click()
		const apiRow = dialog.getByRole('button', { name: /^API/ })
		await expect(apiRow).toBeVisible()
		await apiRow.click()
		await expect(apiRow).toHaveAttribute('aria-pressed', 'true')
		await next.click()

		// Step 3: preview with include toggles, warnings and the reference plan.
		const preview = dialog.locator('[data-step="preview"]')
		await expect(preview).toBeVisible()
		await expect(preview.locator('[data-property="owner"]')).toContainText(
			'nullable dropped',
		)
		await expect(preview.locator('[data-reference="owner"]')).toBeVisible()
		await preview
			.locator('[data-property="url"]')
			.getByRole('checkbox', { name: 'Include url' })
			.uncheck({ force: true })
		expect(
			await axeViolations(page, '.or-import-wizard'),
			'axe on step 3',
		).toEqual([])
		await next.click()

		// Step 4: slug proposed with the provider prefix, editable.
		await expect(dialog.locator('[data-step="target"]')).toBeVisible()
		const slug = dialog.getByRole('textbox', { name: 'Slug' })
		await expect(slug).toHaveValue('fake-api')
		await slug.fill(SLUG)
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		// Step 5: count-in, count-out and a row per outcome.
		const result = dialog.locator('[data-step="result"]')
		await expect(result).toBeVisible()
		await expect(result).toContainText(
			'2 requested, 1 created, 0 skipped, 1 dropped',
		)
		await expect(result.locator('[data-outcome="created"]')).toContainText(SLUG)
		await expect(result.locator('[data-outcome="dropped"]')).toContainText(
			'invalid format',
		)

		// The body the wizard sent: url left out, the reference imported too.
		const sent = calls.find(
			(c) => c.path === '/schema-providers/fake-don/import',
		)
		expect(sent, 'the wizard posted the import').toBeTruthy()
		expect(sent?.body?.reference).toBe('api')
		expect(sent?.body?.slug).toBe(SLUG)
		expect(sent?.body?.include).toEqual(['name', 'owner'])
		expect(JSON.stringify(sent?.body?.referencePlan)).toContain('imported')

		// The footer's Close, not the dialog's own close button in its header.
		await dialog
			.getByRole('button', { name: 'Close', exact: true })
			.last()
			.click()
		await expect(dialog).toBeHidden()
		await expect(opener).toBeFocused()
	})
})
