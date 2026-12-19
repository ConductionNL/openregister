import { expect, test } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A FIELD NAMED PER LANGUAGE IN THE PROPERTY EDITOR (schema-property-exploration).
 *
 * In the schema's property dialog an administrator gives property
 * `contractEnd` the names "Einddatum contract" (nl) and "Contract end date"
 * (en) under "Names per language" and saves. The stored property holds them as
 * `titles` beside its own `title`. The read side (`_lang`) is covered by
 * field-names-per-language.spec.ts; this spec drives the editor.
 *
 * @e2e schema-property-exploration::an-administrator-names-a-field-in-dutch-and-english
 *
 * HERMETIC. It creates its own schema and removes it.
 */
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}
const RUN = Date.now().toString(36)

test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })

test.describe('names per language in the property editor', () => {
	let schemaId = 0

	test.beforeAll(async ({ request }) => {
		const response = await request.post(`${API}/schemas`, {
			headers: JSON_HEADERS,
			data: {
				title: `klant ${RUN}`,
				slug: `klant-${RUN}`,
				properties: { naam: { type: 'string', title: 'Naam' } },
			},
		})
		expect(response.ok(), await response.text()).toBeTruthy()
		schemaId = (await response.json()).id
	})

	test.afterAll(async ({ request }) => {
		if (schemaId) {
			await request.delete(`${API}/schemas/${schemaId}`, {
				headers: JSON_HEADERS,
			})
		}
	})

	test('the Dutch and English names are stored as the property titles', async ({
		page,
		request,
	}) => {
		test.setTimeout(120_000)
		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
			waitUntil: 'domcontentloaded',
		})
		await page
			.getByRole('button', { name: 'Actions', exact: true })
			.first()
			.click()
		await page.locator('[data-testid="add-schema-property"]').first().click()

		const dialog = page.getByRole('dialog', { name: /Add Property to/ })
		const names = dialog.locator('[data-testid="property-titles"]')
		await expect(names, 'the form has a names per language section').toBeVisible(
			{
				timeout: 30_000,
			},
		)

		await dialog.getByLabel('Title*').fill('contractEnd')
		await dialog
			.locator('.ASP-selectContainer')
			.first()
			.locator('.v-select')
			.first()
			.click()
		await page.getByRole('option', { name: 'string', exact: true }).click()

		const add = names.getByRole('button', {
			name: 'Add a name in another language',
		})
		const rows = names.locator('.property-titles__row')
		for (const [index, [language, name]] of [
			['nl', 'Einddatum contract'],
			['en', 'Contract end date'],
		].entries()) {
			await add.click()
			await expect(rows).toHaveCount(index + 1)
			const row = rows.nth(index)
			await row.getByLabel('Language code').fill(language)
			await row.getByLabel('Name').fill(name)
		}

		await dialog.getByRole('button', { name: 'Add', exact: true }).click()
		await expect(dialog.getByText('Property successfully added')).toBeVisible({
			timeout: 30_000,
		})

		const stored = await (
			await request.get(`${API}/schemas/${schemaId}`, {
				headers: { Accept: 'application/json' },
			})
		).json()
		const property = stored.properties?.contractEnd
		expect(property, 'the property is stored').toBeTruthy()
		expect(
			property.titles,
			'the names are stored per language beside the title',
		).toEqual({ nl: 'Einddatum contract', en: 'Contract end date' })
	})
})
