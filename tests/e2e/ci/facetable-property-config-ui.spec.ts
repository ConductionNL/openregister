/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The property form's "Facetable" switch (openspec/specs/faceting-configuration/spec.md):
 * the config fields follow the switch, a date property also offers a facet type,
 * and the property is stored as `facetable: true` for the defaults and as a
 * config object when a type and interval are chosen.
 *
 * The test drives the real add-property form on the schema page and reads the
 * stored schema back over HTTP: the read-back is the assertion.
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

test.describe('facetable-property-config-ui', () => {
	test.use({ storageState: STORAGE_STATE })
	test.setTimeout(150_000)

	let schemaId: string | null = null

	test.beforeAll(async ({ request }) => {
		const schema = await request.post(`${API}/schemas`, {
			headers: JSON_HEADERS,
			data: {
				title: `Facetten ${RUN_ID}`,
				slug: `${RUN_ID}-facetten`,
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

	/** Open the add-property form on the schema page with a title typed and the given type chosen. */
	async function openFormFor(page, title: string, type: string) {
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
		await dialog
			.locator('.ASP-selectContainer')
			.first()
			.locator('.v-select')
			.first()
			.click()
		await page.getByRole('option', { name: type, exact: true }).click()
		return dialog
	}

	/** Choose a string format in the form's Format select. */
	async function chooseFormat(page, dialog, format: string) {
		await dialog.getByLabel('Format', { exact: true }).click()
		await page.getByRole('option', { name: format, exact: true }).click()
	}

	/** Submit the form and wait for its success message. */
	async function submit(dialog) {
		await dialog.getByRole('button', { name: 'Add', exact: true }).click()
		await expect(dialog.getByText('Property successfully added')).toBeVisible({
			timeout: 30_000,
		})
	}

	// @e2e faceting-configuration::facetable-toggle-enables-config-fields
	// @e2e faceting-configuration::facetable-toggle-disabled-hides-config-fields
	test('the config fields follow the Facetable switch; a date format adds the facet type', async ({
		page,
	}) => {
		const dialog = await openFormFor(page, 'geboortedatum', 'string')
		await chooseFormat(page, dialog, 'date')
		const facetable = dialog.getByText('Facetable', { exact: true })
		await expect(facetable, 'the form offers the Facetable switch').toBeVisible()

		// Off: no faceting field is shown.
		await facetable.click()
		await expect(
			dialog.getByLabel('Facet title'),
			'switched off, the facet title is hidden',
		).toHaveCount(0)
		await expect(dialog.getByLabel('Facet description')).toHaveCount(0)
		await expect(dialog.getByLabel('Facet order')).toHaveCount(0)
		await expect(dialog.getByLabel('Facet type')).toHaveCount(0)

		// On: aggregated (checked), title, description, order and, for a date, the type.
		await facetable.click()
		await expect(
			dialog.getByText('Aggregated', { exact: false }).first(),
			'switched on, the aggregated switch appears',
		).toBeVisible()
		await expect(dialog.getByLabel('Facet title')).toBeVisible()
		await expect(dialog.getByLabel('Facet description')).toBeVisible()
		await expect(dialog.getByLabel('Facet order')).toBeVisible()
		await expect(
			dialog.getByLabel('Facet type'),
			'a date property also offers the facet type',
		).toBeVisible()
	})

	// @e2e faceting-configuration::saving-property-with-faceting-config-including-type
	test('a date histogram by year is stored as a facetable config object', async ({
		page,
		request,
	}) => {
		const dialog = await openFormFor(page, 'ingangsdatum', 'string')
		await chooseFormat(page, dialog, 'date')
		// The select shows the histogram before any choice is stored, so
		// picking it first emits nothing: pick another type, then the histogram.
		await dialog.getByLabel('Facet type').click()
		await page.getByRole('option', { name: /Terms/ }).click()
		await dialog.getByLabel('Facet type').click()
		await page.getByRole('option', { name: /Date histogram/ }).click()
		await dialog.getByLabel('Interval', { exact: false }).click()
		await page.getByRole('option', { name: 'Year', exact: true }).click()
		await submit(dialog)

		const stored = await readSchema(request, String(schemaId))
		expect(
			stored.properties.ingangsdatum.facetable,
			'the facet type and interval are stored as a config object',
		).toMatchObject({ type: 'date_histogram', options: { interval: 'year' } })
	})

	// @e2e faceting-configuration::saving-property-with-default-faceting-config-produces-boolean
	test('a property left at the facet defaults is stored as facetable true', async ({
		page,
		request,
	}) => {
		const dialog = await openFormFor(page, 'plaats', 'string')
		await submit(dialog)

		const stored = await readSchema(request, String(schemaId))
		expect(
			stored.properties.plaats.facetable,
			'defaults are stored as the plain boolean',
		).toBe(true)
	})
})
