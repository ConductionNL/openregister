import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE SCHEMAS LIST SORTS BY TITLE (audit-trail-immutable, "Sortable headers
 * on OpenRegister's own lists sort").
 *
 * Three schemas titled "Zaak", "adres" and "Besluit" (each with this run's
 * suffix, so the Title header filter narrows the list to them) are listed
 * newest first. Clicking the Title header sorts them adres, Besluit, Zaak,
 * case-insensitively, with `aria-sort` ascending; a second click reverses it.
 *
 * @e2e audit-trail-immutable::sort-schemas-by-title
 *
 * HERMETIC. It creates its own schemas and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = `srt${Date.now().toString(36)}`
const TITLES = [`Zaak ${RUN}`, `adres ${RUN}`, `Besluit ${RUN}`]

test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })

/**
 * The titles of the table's rows, top to bottom.
 *
 * @param page The page
 * @return The row titles that carry this run's suffix
 */
async function rowTitles(page: Page): Promise<string[]> {
	const cells = await page.locator('table tbody tr').allInnerTexts()
	return cells
		.map((text) => TITLES.find((title) => text.includes(title)))
		.filter((title): title is string => title !== undefined)
}

test.describe('the schemas list', () => {
	let admin: APIRequestContext
	const ids: string[] = []

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		for (const title of TITLES) {
			const response = await admin.post(`${API}/schemas`, {
				data: {
					title,
					properties: { naam: { type: 'string', title: 'Naam' } },
				},
			})
			expect(
				response.ok(),
				`schema ${title}: ${await response.text()}`,
			).toBeTruthy()
			ids.push(String((await response.json()).id))
		}
	})

	test.afterAll(async () => {
		for (const id of ids) {
			await admin.delete(`${API}/schemas/${id}`).catch(() => undefined)
		}
		await admin.dispose()
	})

	test('clicking the Title header sorts by title, a second click reverses it', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await page.goto('/index.php/apps/openregister/schemas', {
			waitUntil: 'domcontentloaded',
		})
		const tableToggle = page.getByRole('button', { name: 'Table', exact: true })
		if (await tableToggle.isVisible({ timeout: 30_000 }).catch(() => false)) {
			await tableToggle.click()
		}

		// Narrow the list to this run's schemas with the Title header filter.
		const titleHeader = page.locator('table thead th', { hasText: 'Title' })
		await titleHeader.getByTestId('cn-table-header-filter').click()
		const popover = page.getByTestId('cn-column-filter')
		await expect(popover).toBeVisible()
		await popover.getByTestId('cn-column-filter-text').fill(RUN)
		await popover.getByTestId('cn-column-filter-apply').click()
		await expect
			.poll(() => rowTitles(page), {
				message: 'the filter does not narrow the list to the three schemas',
				timeout: 30_000,
			})
			.toHaveLength(3)

		// Newest first until a header is chosen.
		expect(await rowTitles(page)).toEqual([...TITLES].reverse())

		const sortButton = titleHeader.getByRole('button', { name: /Title/ }).first()
		await sortButton.click()
		await expect
			.poll(() => rowTitles(page), {
				message: 'the first click does not sort by title ascending',
			})
			.toEqual([`adres ${RUN}`, `Besluit ${RUN}`, `Zaak ${RUN}`])
		await expect(titleHeader).toHaveAttribute('aria-sort', 'ascending')

		await sortButton.click()
		await expect
			.poll(() => rowTitles(page), {
				message: 'the second click does not reverse the order',
			})
			.toEqual([`Zaak ${RUN}`, `Besluit ${RUN}`, `adres ${RUN}`])
		await expect(titleHeader).toHaveAttribute('aria-sort', 'descending')
	})
})
