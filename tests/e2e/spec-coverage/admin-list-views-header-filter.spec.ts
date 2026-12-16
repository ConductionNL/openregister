import type { Page } from '@playwright/test'
import type { SeededRegister, SeededSchema } from '../_fixtures.ts'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The schemas and registers lists filter and sort from their column headers
 * (openspec/specs/admin-list-views/spec.md, "OpenRegister's schemas and
 * registers lists MUST filter from their column headers").
 *
 * Seeds three schemas and three registers whose titles carry this run's id,
 * switches each list to its table view and drives the Title header: the
 * filter popover's text field and Apply/Clear on the schemas list, the
 * sort on the registers list. The run id keeps the assertions to this run's
 * rows on an instance that holds other schemas and registers.
 */
import { expect, test } from '@playwright/test'
import * as path from 'path'
import {
	createRegister,
	createSchema,
	deleteRegister,
	deleteSchema,
	makeRunId,
} from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const APP = '/index.php/apps/openregister'
const RUN_ID = makeRunId()

const schemas: SeededSchema[] = []
const registers: SeededRegister[] = []

/**
 * Open a list page in its table view.
 *
 * @param page The page.
 * @param route The list route.
 */
async function openTable(page: Page, route: string): Promise<void> {
	await page.goto(`${APP}${route}`, { waitUntil: 'domcontentloaded' })
	await page.getByRole('button', { name: 'Table', exact: true }).click()
	await expect(page.locator('table thead th').first()).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * Apply a text filter in the Title column header.
 *
 * @param page The page.
 * @param value The text to filter on.
 */
async function filterTitle(page: Page, value: string): Promise<void> {
	const header = page.locator('table thead th', { hasText: 'Title' }).first()
	await header.getByTestId('cn-table-header-filter').click()
	const filter = page.getByTestId('cn-column-filter')
	await filter.getByTestId('cn-column-filter-text').fill(value)
	await filter.getByTestId('cn-column-filter-apply').click()
}

/**
 * The titles of this run's rows, in the order the table draws them.
 *
 * @param page The page.
 * @return The trimmed first-cell texts of the rows that carry the run id.
 */
async function runRows(page: Page): Promise<string[]> {
	const rows = page.locator('table tbody tr', { hasText: RUN_ID })
	const texts = await rows.allInnerTexts()
	return texts.map(
		(t) =>
			t
				.split('\n')
				.map((s) => s.trim())
				.find((s) => s.includes(RUN_ID)) ?? '',
	)
}

test.describe('admin list views — header filter and sort', () => {
	// Wide enough that the tables keep their header row with the sidebar open.
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1920, height: 1080 },
	})

	test.beforeAll(async ({ request }) => {
		for (const [suffix, title] of [
			['case', 'Case Type'],
			['client', 'Client'],
			['lead', 'Lead Product'],
		]) {
			schemas.push(
				await createSchema(request, RUN_ID, `hf-${suffix}`, undefined, {
					title: `${title} ${RUN_ID}`,
				}),
			)
		}
		for (const title of ['pipelinq', 'dossiq', 'Tasks']) {
			registers.push(
				await createRegister(request, RUN_ID, `hf-${title.toLowerCase()}`, {
					title: `${title} ${RUN_ID}`,
				}),
			)
		}
	})

	test.afterAll(async ({ request }) => {
		for (const schema of schemas) {
			await deleteSchema(request, schema.id)
		}
		for (const register of registers) {
			await deleteRegister(request, register.id)
		}
	})

	/**
	 * @e2e admin-list-views::a-title-filter-narrows-the-schemas-list
	 */
	test('a title filter narrows the schemas list and clearing it lists all three again', async ({
		page,
	}) => {
		await openTable(page, '/schemas')

		// This run's three schemas, found through the same header filter.
		await filterTitle(page, RUN_ID)
		await expect(
			page.locator('table tbody tr', { hasText: RUN_ID }),
		).toHaveCount(3)

		// Contains, case-insensitive: lower case narrows to "Case Type" only.
		await filterTitle(page, `case type ${RUN_ID}`.toLowerCase())
		await expect(
			page.locator('table tbody tr', { hasText: RUN_ID }),
		).toHaveCount(1)
		expect(await runRows(page)).toEqual([`Case Type ${RUN_ID}`])

		// Back to the run's filter: all three are listed again.
		await filterTitle(page, RUN_ID)
		await expect(
			page.locator('table tbody tr', { hasText: RUN_ID }),
		).toHaveCount(3)

		// Clearing the filter shows the full list: more than this run's rows.
		const header = page.locator('table thead th', { hasText: 'Title' }).first()
		await header.getByTestId('cn-table-header-filter').click()
		await page
			.getByTestId('cn-column-filter')
			.getByTestId('cn-column-filter-clear')
			.click()
		await expect
			.poll(async () => page.locator('table tbody tr').count())
			.toBeGreaterThan(3)
	})

	/**
	 * @e2e admin-list-views::the-registers-list-sorts-by-title
	 */
	test('clicking the Title header sorts the registers list by title', async ({
		page,
	}) => {
		await openTable(page, '/registers')
		await filterTitle(page, RUN_ID)
		await expect(
			page.locator('table tbody tr', { hasText: RUN_ID }),
		).toHaveCount(3)
		// Seeded as pipelinq, dossiq, Tasks: not yet in title order.
		const titleOrder = [
			`dossiq ${RUN_ID}`,
			`pipelinq ${RUN_ID}`,
			`Tasks ${RUN_ID}`,
		]
		expect(await runRows(page)).not.toEqual(titleOrder)

		const header = page.locator('table thead th', { hasText: 'Title' }).first()
		await header.getByText('Title', { exact: true }).click()
		await expect.poll(() => runRows(page)).toEqual(titleOrder)
	})
})
