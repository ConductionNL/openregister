/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the "Import data into register" dialog does with rows that do not fit
 * the schema (data-import-export): with validation on, the valid rows of a
 * CSV land and the rows with a missing required title or a status outside the
 * enum are left out and listed under "Error details" with their row number;
 * with validation switched off, the same rows are all stored; and a CSV cell
 * for an array property, written as a JSON array or as comma-separated
 * values, becomes a list on the object.
 *
 * Seeds one register with two schemas over the API, drives the dialog from
 * the schema row on the registers page, and reads the objects back over the
 * API. Everything is removed in afterAll.
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededRegister, SeededSchema } from '../_fixtures.ts'

import { expect, test } from '@playwright/test'
import * as path from 'path'
import {
	createRegister,
	createSchema,
	deleteRegister,
	deleteSchema,
	linkSchemaToRegister,
	listObjects,
	makeRunId,
} from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const APP = '/index.php/apps/openregister'
const RUN = makeRunId()
const DIGITS = RUN.replace(/\D/g, '')

let register: SeededRegister
let reports: SeededSchema
let labels: SeededSchema

/**
 * Open the import dialog from the row menu of a schema on the registers page.
 *
 * @param page        The page.
 * @param schemaTitle The schema's title.
 */
async function openImport(page: Page, schemaTitle: string) {
	await page.goto(`${APP}/registers`, { waitUntil: 'domcontentloaded' })
	await expect(
		page.getByText(/Showing \d+ of \d+/).first(),
		'the register cards have loaded',
	).toBeVisible({ timeout: 30_000 })
	const row = page.locator('tr').filter({ hasText: schemaTitle }).first()
	for (let pageTurn = 0; pageTurn < 10 && (await row.count()) === 0; pageTurn++) {
		const next = page.getByRole('button', { name: 'Next' }).last()
		if ((await next.count()) === 0 || (await next.isDisabled())) {
			break
		}
		await next.scrollIntoViewIfNeeded()
		await next.click()
		await page.waitForTimeout(1000)
	}
	await expect(row, 'the schema row is on the registers page').toBeVisible({
		timeout: 15_000,
	})
	await row.getByRole('button').last().click()
	await page.getByRole('menuitem', { name: 'Import' }).click()
	const dialog = page.getByRole('dialog', { name: 'Import data into register' })
	await expect(dialog).toBeVisible()
	return dialog
}

/**
 * The objects of a schema in the seeded register.
 *
 * @param request The API context.
 * @param schema  The schema.
 * @return The objects, sorted by title.
 */
async function objectsOf(
	request: APIRequestContext,
	schema: SeededSchema,
): Promise<Array<Record<string, any>>> {
	const { results } = await listObjects(request, register.id, schema.id)
	return [...results].sort((a: Record<string, any>, b: Record<string, any>) =>
		String(a.title ?? '').localeCompare(String(b.title ?? '')),
	)
}

/**
 * The summary row of the single sheet a CSV import reports.
 *
 * @param page   The page.
 * @param dialog The import dialog.
 * @return The row locator.
 */
function summaryRow(page: Page, dialog: ReturnType<Page['getByRole']>) {
	return dialog
		.locator('.sheetSummaryTable tbody tr')
		.filter({ has: page.locator('td.found') })
		.first()
}

// Rows 2 and 4 of the data (file lines 3 and 5) break the schema: an empty
// required title and a status outside the enum.
const MIXED_CSV =
	[
		'id,title,status',
		',Lantaarnpaal kapot,nieuw',
		',,nieuw',
		',Losse stoeptegel,afgehandeld',
		',Zwerfafval,ongeldig',
		',Kapotte bank,in_behandeling',
	].join('\n') + '\n'

test.describe('import validation and array cells through the register dialog', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async ({ request }) => {
		register = await createRegister(request, RUN, 'reg', {
			title: `Meldingen ${DIGITS}`,
		})
		reports = await createSchema(
			request,
			RUN,
			'meld',
			{
				title: { type: 'string', title: 'Title', minLength: 1 },
				status: {
					type: 'string',
					title: 'Status',
					enum: ['nieuw', 'in_behandeling', 'afgehandeld'],
				},
			},
			{ title: `Meldingen ${DIGITS}`, required: ['title'] },
		)
		labels = await createSchema(
			request,
			RUN,
			'etik',
			{
				title: { type: 'string', title: 'Title' },
				tags: { type: 'array', items: { type: 'string' }, title: 'Tags' },
			},
			{ title: `Etiketten ${DIGITS}` },
		)
		await linkSchemaToRegister(request, register, [reports.id, labels.id])
	})

	test.afterAll(async ({ request }) => {
		for (const schema of [reports, labels]) {
			if (schema) {
				await deleteSchema(request, schema.id)
			}
		}
		if (register) {
			await deleteRegister(request, register.id)
		}
	})

	// @e2e data-import-export::validation-errors-with-partial-success
	test('with validation on, the valid rows land and the two broken rows are listed with their row and reason', async ({
		page,
		request,
	}) => {
		const dialog = await openImport(page, reports.title)
		await dialog.locator('input[type="file"]').setInputFiles({
			name: 'meldingen.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from(MIXED_CSV, 'utf8'),
		})
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toBeVisible({ timeout: 60_000 })
		const summary = summaryRow(page, dialog)
		await expect(summary.locator('td.found')).toHaveText('5')
		await expect(summary.locator('td.created')).toHaveText('3')
		await expect(summary.locator('td.errors')).toContainText('2')

		await dialog.getByRole('button', { name: 'Error details' }).first().click()
		const errorRows = dialog.locator('tr.errorRow')
		await expect(errorRows).toHaveCount(2)
		const rowNumbers = (
			await errorRows.locator('td.errorRowNumber').allInnerTexts()
		)
			.map((s) => s.trim())
			.sort()
		expect(rowNumbers, 'the two broken file lines are named').toEqual(['3', '5'])
		await expect(
			errorRows.filter({ hasText: 'ongeldig' }),
			'the enum breach names the value it refused',
		).toHaveCount(1)

		// Only the three valid rows were stored, the broken ones were skipped.
		const stored = await objectsOf(request, reports)
		expect(stored.map((o) => [o.title, o.status])).toEqual([
			['Kapotte bank', 'in_behandeling'],
			['Lantaarnpaal kapot', 'nieuw'],
			['Losse stoeptegel', 'afgehandeld'],
		])
	})

	// @e2e data-import-export::import-with-validation-disabled-fast-mode
	test('with validation switched off, the same rows are all stored, the broken ones included', async ({
		page,
		request,
	}) => {
		const before = (await objectsOf(request, reports)).length
		const dialog = await openImport(page, reports.title)
		await dialog.getByText('Enable validation', { exact: true }).click()
		await dialog.locator('input[type="file"]').setInputFiles({
			name: 'meldingen.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from(MIXED_CSV, 'utf8'),
		})
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toBeVisible({ timeout: 60_000 })
		const summary = summaryRow(page, dialog)
		await expect(summary.locator('td.found')).toHaveText('5')
		await expect(summary.locator('td.created')).toHaveText('5')

		const stored = await objectsOf(request, reports)
		expect(stored.length, 'all five rows were stored').toBe(before + 5)
		expect(
			stored.some((o) => o.status === 'ongeldig'),
			'the out-of-enum status was stored as given',
		).toBe(true)
	})

	// @e2e data-import-export::array-value-parsing-from-csv
	test('an array cell becomes a list, written as a JSON array or as comma-separated values', async ({
		page,
		request,
	}) => {
		const dialog = await openImport(page, labels.title)
		const csv =
			[
				'id,title,tags',
				',Json-vorm,"[""groen"", ""rood"", ""blauw""]"',
				',Komma-vorm,"geel, paars"',
			].join('\n') + '\n'
		await dialog.locator('input[type="file"]').setInputFiles({
			name: 'etiketten.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from(csv, 'utf8'),
		})
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toBeVisible({ timeout: 60_000 })
		await expect(summaryRow(page, dialog).locator('td.created')).toHaveText('2')

		const stored = await objectsOf(request, labels)
		expect(stored.map((o) => [o.title, o.tags])).toEqual([
			['Json-vorm', ['groen', 'rood', 'blauw']],
			['Komma-vorm', ['geel', 'paars']],
		])
	})
})
