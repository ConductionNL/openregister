import type { FakeCall } from './_fake-provider.ts'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * IMPORT A PASTED TURTLE DOCUMENT THROUGH THE WIZARD'S "OWN FILE" CARD.
 *
 * openspec/changes/schema-import-external-sources task 6.5. An administrator
 * picks "Own file", pastes a Turtle document with a missing dot, and sees the
 * parse error as "Line 3: ..." under the text field, the wizard staying on
 * the find step. After fixing the document the preview shows the class, the
 * target step offers the label language (RDF only), and the import posts the
 * pasted content with format `auto` (no file name to go by).
 *
 * The upload routes are answered by the fake (./_fake-provider.ts). Parsing
 * the Turtle and writing `importSource.provider: upload` with
 * `upstream.sha256` is PHPUnit's (the L5 RdfImporter tests).
 *
 * @e2e openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#an-uploaded-turtle-file-is-imported
 */
import { expect, test } from '@playwright/test'
import * as path from 'path'
import { SchemasIndex } from '../_page-routes.ts'
import {
	axeViolations,
	BROKEN_TURTLE,
	PROVIDERS,
	serveFake,
	turtlePreview,
	VALID_TURTLE,
} from './_fake-provider.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const RUN = Math.random().toString(36).slice(2, 8)
const SLUG = `bicycle-${RUN}`

test.describe('the import wizard with a pasted Turtle document', () => {
	test.use({ storageState: STORAGE_STATE })

	test('shows the parse position, then previews and imports', async ({ page }) => {
		const calls: FakeCall[] = await serveFake(page, (call) => {
			if (call.method === 'GET' && call.path === '/schema-providers') {
				return { status: 200, body: PROVIDERS }
			}
			if (
				call.method === 'POST'
				&& call.path === '/schema-import/upload/preview'
			) {
				if (String(call.body?.content ?? '').includes('rdfs:Class .')) {
					return { status: 200, body: turtlePreview('bicycle') }
				}
				return {
					status: 422,
					body: {
						error: 'rdf_parse_failed',
						message: 'The document could not be read.',
						detail: {
							line: 3,
							column: 24,
							message: "expected '.' after the statement",
						},
					},
				}
			}
			if (
				call.method === 'POST'
				&& call.path === '/schema-import/upload/import'
			) {
				return {
					status: 200,
					body: {
						requested: 1,
						created: [{ id: 999998, slug: SLUG, title: 'Bicycle' }],
						updated: [],
						skipped: [],
						dropped: [],
					},
				}
			}
			return null
		})

		await page.goto(`/index.php/apps/openregister${SchemasIndex}`)
		await page
			.getByRole('button', { name: 'Import from provider' })
			.click({ timeout: 30_000 })
		const dialog = page.getByRole('dialog', { name: 'Import from provider' })
		await expect(dialog).toBeVisible()
		const next = dialog.getByRole('button', { name: 'Next', exact: true })

		await dialog.getByRole('button', { name: /Own file/ }).click()
		await next.click()

		// Step 2: nothing pasted, no next.
		const find = dialog.locator('[data-step="find"]')
		await expect(find).toBeVisible()
		await expect(next).toBeDisabled()
		const pasted = dialog.getByRole('textbox', { name: 'Or paste the document' })
		await pasted.fill(BROKEN_TURTLE)
		await next.click()

		// The parse error under the field, the wizard still on "find".
		await expect(find).toContainText("Line 3: expected '.' after the statement")
		await expect(find).toBeVisible()
		expect(
			await axeViolations(page, '.or-import-wizard'),
			'axe with the parse error',
		).toEqual([])

		await pasted.fill(VALID_TURTLE)
		await next.click()

		// Step 3: the class's properties.
		const preview = dialog.locator('[data-step="preview"]')
		await expect(preview).toBeVisible()
		await expect(preview.locator('[data-property="frameNumber"]')).toContainText(
			'Yes',
		)
		await expect(preview.locator('[data-property="wheelCount"]')).toContainText(
			'integer',
		)
		await next.click()

		// Step 4: an RDF source offers the label language.
		await expect(dialog.locator('[data-step="target"]')).toBeVisible()
		await expect(dialog.getByText('Language for titles')).toBeVisible()
		await dialog.getByRole('textbox', { name: 'Slug' }).fill(SLUG)
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		const result = dialog.locator('[data-step="result"]')
		await expect(result).toBeVisible()
		await expect(result.locator('[data-outcome="created"]')).toContainText(SLUG)

		const sent = calls.find((c) => c.path === '/schema-import/upload/import')
		expect(sent, 'the wizard posted the upload import').toBeTruthy()
		expect(sent?.body?.content).toBe(VALID_TURTLE)
		expect(sent?.body?.format).toBe('auto')
		expect(sent?.body?.slug).toBe(SLUG)
		expect(sent?.body?.include).toEqual(['frameNumber', 'wheelCount'])
	})
})
