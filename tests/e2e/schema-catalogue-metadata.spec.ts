import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A SCHEMA'S CATALOGUE CLASSIFICATION, SET IN THE DIALOG AND FILTERED ON.
 *
 * openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata task 4.2. The
 * administrator opens a schema in the edit dialog, picks "Internal" on the
 * Catalogue tab and saves; the schemas table shows the label in its
 * Classification column, and the column's header filter on "Internal" keeps
 * that schema and drops one without a classification.
 *
 * The first run found the Catalogue tab's two selects empty: the template bound
 * the imported vocabulary function, which shares the computed's name, instead
 * of the computed's object (EditSchema.vue now imports it under another name).
 *
 * Hermetic: two schemas of its own, removed at the end.
 *
 * @e2e schema-catalogue-metadata::a-functional-administrator-classifies-a-record-type
 * @e2e schema-catalogue-metadata::a-data-steward-lists-the-internal-record-types
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from './base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
/** The administrator's session from global setup: it carries the dismissed tour and setup wizard. */
const STORAGE_STATE = path.resolve(__dirname, '.auth', 'admin.json')
const RUN = Math.random().toString(36).slice(2, 10)
const CLASSIFIED = `Catalogued ${RUN}`
const PLAIN = `Undescribed ${RUN}`

let api: APIRequestContext
const schemaIds: string[] = []

/** Create one schema through the API and remember it for removal. */
async function createSchema(title: string): Promise<string> {
	const res = await api.post(`${API}/schemas`, {
		data: {
			title,
			slug: title.toLowerCase().replace(/\s+/g, '-'),
			properties: { title: { type: 'string' } },
		},
	})
	expect(res.status(), await res.text()).toBe(201)
	const id = String((await res.json()).id)
	schemaIds.push(id)
	return id
}

/** Narrow the schemas list to this run, so both schemas are on the first page. */
async function searchThisRun(page: Page): Promise<void> {
	const search = page
		.getByRole('searchbox')
		.or(page.getByPlaceholder('Search'))
		.first()
	if (await search.isVisible().catch(() => false)) {
		await search.fill(RUN)
	}
}

test.describe.configure({ mode: 'serial' })

test.describe('a schema classified for a catalogue', () => {
	test.use({ storageState: STORAGE_STATE })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		await createSchema(CLASSIFIED)
		await createSchema(PLAIN)
	})

	test.afterAll(async () => {
		for (const id of schemaIds) {
			await api.delete(`${API}/schemas/${id}`)
		}
		await api.dispose()
	})

	// @e2e schema-catalogue-metadata::a-functional-administrator-classifies-a-record-type
	test('the classification is set on the Catalogue tab and saved', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/openregister/schemas')
		await searchThisRun(page)
		const card = page
			.locator('.registerSchemaCard')
			.filter({ hasText: CLASSIFIED })
		await card.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Edit' }).click()

		const dialog = page.getByRole('dialog', { name: 'Edit schema' })
		await dialog.getByRole('tab', { name: 'Catalogue' }).click()
		await dialog.getByRole('combobox').first().click()
		await expect(
			page.getByRole('option'),
			'the four classifications are offered',
		).toHaveCount(4)
		await page.getByRole('option', { name: 'Internal' }).click()
		await dialog.getByRole('button', { name: 'Save' }).click()

		await expect
			.poll(async () => {
				const res = await api.get(`${API}/schemas/${schemaIds[0]}`)
				return (await res.json()).classification
			})
			.toBe('internal')
	})

	// @e2e schema-catalogue-metadata::a-data-steward-lists-the-internal-record-types
	test('the table shows the label and its header filter keeps only that classification', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/openregister/schemas')
		await page.getByRole('button', { name: 'Table', exact: true }).click()
		await searchThisRun(page)

		const classified = page.locator('table tbody tr', { hasText: CLASSIFIED })
		const plain = page.locator('table tbody tr', { hasText: PLAIN })
		await expect(classified).toContainText('Internal')
		await expect(plain).toHaveCount(1)

		const header = page.locator('table thead th', { hasText: 'Classification' })
		await header.getByTestId('cn-table-header-filter').click()
		const filter = page.getByTestId('cn-column-filter')
		// The option reads the stored value until nextcloud-vue shows a column's enumLabels there too.
		await filter.getByRole('checkbox', { name: /^(Internal|internal)$/ }).check()
		const apply = filter.getByTestId('cn-column-filter-apply')
		if (await apply.isVisible().catch(() => false)) {
			await apply.click()
		}

		await expect(classified).toHaveCount(1)
		await expect(plain).toHaveCount(0)
	})
})
