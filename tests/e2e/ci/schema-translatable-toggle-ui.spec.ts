/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The property form offers a "Translatable" switch for a string property
 * (openspec/specs/register-i18n/spec.md, "Translatable flag in schema UI
 * editor"): turning it on stores `translatable: true` on the property in the
 * schema; a property saved without it carries no such flag.
 *
 * The test adds a property through the real form on the schema page and reads
 * the stored schema back over HTTP: the read-back is the assertion.
 *
 * SELF-CLEANING. The schema is created under a per-run slug, removed in afterAll.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN_ID = `e2e${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
}

/** The stored schema, read over the API. */
async function readSchema(
	request: APIRequestContext,
	id: string,
): Promise<Record<string, any>> {
	const resp = await request.get(`${API}/schemas/${id}`, {
		headers: { Accept: 'application/json' },
	})
	expect(resp.status(), 'the schema is readable').toBe(200)
	return resp.json()
}

test.describe.configure({ mode: 'serial' })

test.describe('schema-translatable-toggle-ui', () => {
	test.use({ storageState: STORAGE_STATE })
	test.setTimeout(150_000)

	let schemaId: string | null = null

	test.beforeAll(async ({ request }) => {
		const schema = await request.post(`${API}/schemas`, {
			headers: JSON_HEADERS,
			data: {
				title: `Vertaling ${RUN_ID}`,
				slug: `${RUN_ID}-vertaling`,
				properties: { code: { type: 'string' } },
			},
		})
		expect(schema.status(), 'the fixture schema is accepted').toBeLessThan(300)
		schemaId = String((await schema.json()).id)
	})

	test.afterAll(async ({ request }) => {
		if (schemaId !== null) {
			await request.delete(`${API}/schemas/${schemaId}`)
		}
	})

	/** Open the add-property form on the schema page, with a string type chosen and a title typed. */
	async function openFormFor(page, title: string) {
		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
			waitUntil: 'domcontentloaded',
		})
		const add = page.locator('[data-testid="add-schema-property"]').first()
		if (!(await add.isVisible().catch(() => false))) {
			await page
				.getByRole('button', { name: /actions/i })
				.first()
				.click()
		}
		await add.click()
		const dialog = page.getByRole('dialog', { name: /Add Property to/ })
		await expect(
			dialog.getByLabel('Title*'),
			'the property form opens',
		).toBeVisible({ timeout: 30_000 })
		await dialog.getByLabel('Title*').fill(title)
		const select = dialog
			.locator('.ASP-selectContainer')
			.first()
			.locator('.v-select')
			.first()
		await select.click()
		await page.getByRole('option', { name: 'string', exact: true }).click()
		return dialog
	}

	// @e2e register-i18n::translatable-flag-in-schema-ui-editor
	test('the Translatable switch stores translatable true; left off it stores no flag', async ({
		page,
		request,
	}) => {
		const on = await openFormFor(page, 'omschrijving')
		const toggle = on.getByText('Translatable', { exact: true })
		await expect(
			toggle,
			'a string property offers the Translatable switch',
		).toBeVisible()
		await toggle.click()
		await on.getByRole('button', { name: 'Add', exact: true }).click()
		await expect(on.getByText('Property successfully added')).toBeVisible({
			timeout: 30_000,
		})

		let stored = await readSchema(request, String(schemaId))
		expect(
			stored.properties.omschrijving.translatable,
			'the switched-on property is translatable',
		).toBe(true)

		const off = await openFormFor(page, 'opmerking')
		await off.getByRole('button', { name: 'Add', exact: true }).click()
		await expect(off.getByText('Property successfully added')).toBeVisible({
			timeout: 30_000,
		})

		stored = await readSchema(request, String(schemaId))
		expect(
			stored.properties.opmerking.translatable ?? false,
			'a property left alone is not translatable',
		).toBeFalsy()
		expect(
			stored.properties.omschrijving.translatable,
			'the first property keeps its flag',
		).toBe(true)
	})
})
