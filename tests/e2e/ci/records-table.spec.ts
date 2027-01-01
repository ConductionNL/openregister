/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE RECORDS TABLE SORTS ACROSS PAGES AND KEEPS THE COLUMNS YOU PICKED.
 *
 * records-api-and-table-stated task 2.2 (REQ-RAT-002). Thirty records of a
 * schema of its own fill two pages of twenty. A click on the Nummer header
 * sorts ascending, a second click descending, and the second page continues
 * the descending order instead of starting over. Then the Columns tab of the
 * sidebar narrows the table to Naam and Nummer, and a reload of the page keeps
 * that choice for this schema (searchColumnMemory.js).
 *
 * SELF-CLEANING: the schema, register and records are created per run and
 * removed in afterAll.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const COUNT = 30

test.use({ storageState: STORAGE_STATE })
test.describe.configure({ mode: 'serial' })

test.describe('records table', () => {
	// Wide enough for the Tables page to render a table beside its open filter
	// sidebar; at 1280px it falls back to stacked cards without a header row.
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.setTimeout(180_000)

	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	const ids: string[] = []

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Lantaarnpaal ${RUN}`,
				slug: `lantaarnpaal${RUN}`,
				properties: {
					naam: { type: 'string', title: 'Naam' },
					nummer: { type: 'integer', title: 'Nummer' },
					wijk: { type: 'string', title: 'Wijk' },
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBe(true)
		schemaId = String((await schema.json()).id)
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Verlichting ${RUN}`,
				slug: `verlichting${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)
		for (let i = 1; i <= COUNT; i++) {
			const record = await admin.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{
					data: { naam: `Paal ${i}`, nummer: i, wijk: `Wijk ${i % 3}` },
				},
			)
			expect(record.status(), await record.text()).toBe(201)
			ids.push((await record.json())['@self'].id)
		}
	})

	test.afterAll(async () => {
		for (const id of ids) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${id}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.dispose()
	})

	/** Open the records table of this run's schema. */
	async function openTable(page: Page): Promise<void> {
		await page.goto(
			`/index.php/apps/openregister/tables?register=${registerId}&schema=${schemaId}`,
			{ waitUntil: 'domcontentloaded' },
		)
		await expect(
			page.locator('tbody tr').first(),
			'the records are listed',
		).toBeVisible({ timeout: 60_000 })
	}

	/** The Naam cell of the first row. */
	function firstName(page: Page) {
		return page.locator('tbody tr').first()
	}

	// @e2e records-api-and-table-stated::a-second-click-sorts-descending-across-pages
	test('a header sorts ascending, then descending, and the next page continues the order', async ({
		page,
	}) => {
		await openTable(page)
		const nummer = page.getByRole('columnheader', { name: /Nummer/ })

		await nummer.click()
		await expect(nummer, 'one click sorts ascending').toHaveAttribute(
			'aria-sort',
			'ascending',
		)
		await expect(firstName(page)).toContainText('Paal 1')

		await nummer.click()
		await expect(nummer, 'a second click sorts descending').toHaveAttribute(
			'aria-sort',
			'descending',
		)
		await expect(firstName(page)).toContainText(`Paal ${COUNT}`)

		await page.getByRole('button', { name: /^Next/ }).first().click()
		await expect(
			page.getByText('Page 2 of 2').first(),
			'the second page opens',
		).toBeVisible()
		await expect(
			firstName(page),
			'page two continues the descending order',
		).toContainText(`Paal ${COUNT - 20}`)
		await expect(nummer, 'the order is kept on page two').toHaveAttribute(
			'aria-sort',
			'descending',
		)
	})

	// @e2e records-api-and-table-stated::picked-columns-survive-a-reload
	test('columns picked in the sidebar survive a reload', async ({ page }) => {
		await openTable(page)
		await expect(
			page.getByRole('columnheader', { name: 'Wijk' }),
			'every property is a column at first',
		).toBeVisible()

		await page.getByRole('tab', { name: 'Columns' }).click()
		const columns = page.locator('.cn-sidebar-columns')
		await columns
			.getByRole('checkbox', { name: 'Naam', exact: true })
			.check({ force: true })
		await columns
			.getByRole('checkbox', { name: 'Nummer', exact: true })
			.check({ force: true })
		await expect(
			page.getByRole('columnheader', { name: 'Wijk' }),
			'Wijk is left out once a pick is made',
		).toHaveCount(0)
		await expect(
			page.getByRole('columnheader', { name: /Nummer/ }),
		).toBeVisible()

		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(page.locator('tbody tr').first()).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			page.getByRole('columnheader', { name: /Nummer/ }),
			'Nummer is still shown after the reload',
		).toBeVisible()
		await expect(
			page.getByRole('columnheader', { name: 'Wijk' }),
			'Wijk stays left out after the reload',
		).toHaveCount(0)
	})
})
