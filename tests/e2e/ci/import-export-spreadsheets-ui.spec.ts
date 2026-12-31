/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spreadsheets through the register dialogs (data-import-export): an Excel
 * workbook whose sheets are named after two schemas lands each sheet in its
 * own schema, a file type the import does not read is refused before
 * anything is sent, a clean CSV reports no errors, and the Excel export of a
 * schema with relations carries the id column first, the property keys as
 * headers, the names its relations point at and the admin's @self columns.
 *
 * Seeds one register with three schemas (people, addresses, tasks) and a few
 * objects over the API, drives the "Import data into register" and "Export
 * objects" dialogs from the schema rows on the registers page, and reads the
 * register and the saved workbook. Everything is removed in afterAll.
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededRegister, SeededSchema } from '../_fixtures.ts'

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import {
	createObject,
	createRegister,
	createSchema,
	deleteRegister,
	deleteSchema,
	linkSchemaToRegister,
	listObjects,
	makeRunId,
} from '../_fixtures.ts'
import { readXlsx, writeXlsx } from '../_xlsx.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const APP = '/index.php/apps/openregister'
const RUN = makeRunId()
const DIGITS = RUN.replace(/\D/g, '')

let register: SeededRegister
let people: SeededSchema
let addresses: SeededSchema
let tasks: SeededSchema
const staff: Record<string, string> = {}

/**
 * Open a dialog from the row menu of a schema on the registers page.
 *
 * @param page        The page.
 * @param schemaTitle The schema's title.
 * @param action      The menu item.
 */
async function openFromSchemaRow(
	page: Page,
	schemaTitle: string,
	action: 'Import' | 'Export',
): Promise<void> {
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
	await page.getByRole('menuitem', { name: action }).click()
}

/**
 * The titles of a schema's objects in the seeded register.
 *
 * @param request The API context.
 * @param schema  The schema.
 * @return The titles, sorted.
 */
async function titlesOf(
	request: APIRequestContext,
	schema: SeededSchema,
): Promise<string[]> {
	const { results } = await listObjects(request, register.id, schema.id)
	return results.map((o: Record<string, any>) => String(o.title)).sort()
}

test.describe('import and export spreadsheets through the register dialogs', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async ({ request }) => {
		register = await createRegister(request, RUN, 'reg', {
			title: `Register ${DIGITS}`,
		})
		people = await createSchema(
			request,
			RUN,
			'pers',
			{
				title: { type: 'string', title: 'Name', minLength: 1 },
			},
			{ title: `Personen ${DIGITS}`, required: ['title'] },
		)
		addresses = await createSchema(
			request,
			RUN,
			'adr',
			{
				title: { type: 'string', title: 'Street', minLength: 1 },
				plaats: { type: 'string', title: 'Town' },
			},
			{ title: `Adressen ${DIGITS}`, required: ['title'] },
		)
		tasks = await createSchema(
			request,
			RUN,
			'taak',
			{
				title: { type: 'string', title: 'Title' },
				aantal: { type: 'integer', title: 'Count' },
				toegewezen_aan: {
					type: 'string',
					format: 'uuid',
					title: 'Assigned to',
				},
				teamleden: {
					type: 'array',
					items: { type: 'string', format: 'uuid' },
					title: 'Team',
				},
			},
			{ title: `Taken ${DIGITS}` },
		)
		await linkSchemaToRegister(request, register, [
			people.id,
			addresses.id,
			tasks.id,
		])
	})

	test.afterAll(async ({ request }) => {
		for (const schema of [people, addresses, tasks]) {
			if (schema) {
				await deleteSchema(request, schema.id)
			}
		}
		if (register) {
			await deleteRegister(request, register.id)
		}
	})

	// @e2e data-import-export::import-a-multi-sheet-excel-file-with-per-sheet-schema-mapping
	test('an Excel workbook lands each sheet in the schema the sheet is named after, with a summary per sheet', async ({
		page,
		request,
	}) => {
		await openFromSchemaRow(page, people.title, 'Import')
		const dialog = page.getByRole('dialog', {
			name: 'Import data into register',
		})
		await expect(dialog).toBeVisible()

		const workbook = writeXlsx([
			[
				people.slug,
				[
					['id', 'title'],
					['', 'Jan de Vries'],
					['', 'Piet Bakker'],
				],
			],
			[
				addresses.slug,
				[
					['id', 'title', 'plaats'],
					['', 'Kerkstraat 1', 'Zuiddrecht'],
				],
			],
		])
		await dialog.locator('input[type="file"]').setInputFiles({
			name: 'gemeente.xlsx',
			mimeType:
				'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			buffer: workbook,
		})
		await expect(dialog.getByText('gemeente.xlsx')).toBeVisible()
		await expect(dialog.getByText('Excel Spreadsheet')).toBeVisible()
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toBeVisible({ timeout: 60_000 })
		const rows = dialog
			.locator('.sheetSummaryTable tbody tr')
			.filter({ has: page.locator('td.found') })
		await expect(rows).toHaveCount(2)
		const peopleRow = rows.filter({ hasText: people.slug })
		await expect(peopleRow).toContainText(`Schema: ${people.title}`)
		await expect(peopleRow.locator('td.found')).toHaveText('2')
		await expect(peopleRow.locator('td.created')).toHaveText('2')
		const addressRow = rows.filter({ hasText: addresses.slug })
		await expect(addressRow).toContainText(`Schema: ${addresses.title}`)
		await expect(addressRow.locator('td.found')).toHaveText('1')
		await expect(addressRow.locator('td.created')).toHaveText('1')

		// Each sheet's rows went into its own schema, none into the other.
		expect(await titlesOf(request, people)).toEqual([
			'Jan de Vries',
			'Piet Bakker',
		])
		const { results: addressObjects } = await listObjects(
			request,
			register.id,
			addresses.id,
		)
		expect(
			addressObjects.map((o: Record<string, any>) => [o.title, o.plaats]),
		).toEqual([['Kerkstraat 1', 'Zuiddrecht']])
	})

	// @e2e data-import-export::reject-unsupported-file-type
	test('a PDF is refused in the dialog with the types it does read, and nothing is imported', async ({
		page,
		request,
	}) => {
		const before = await titlesOf(request, addresses)
		await openFromSchemaRow(page, addresses.title, 'Import')
		const dialog = page.getByRole('dialog', {
			name: 'Import data into register',
		})
		await expect(dialog).toBeVisible()

		await dialog.locator('input[type="file"]').setInputFiles({
			name: 'data.pdf',
			mimeType: 'application/pdf',
			buffer: Buffer.from(
				'%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n',
				'latin1',
			),
		})
		await expect(
			dialog.getByText(
				'Invalid file type: data.pdf. Please select a .json, .xlsx, .xls, .csv file.',
			),
		).toBeVisible()
		await expect(
			dialog.getByRole('button', { name: 'Import', exact: true }),
		).toBeDisabled()
		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toHaveCount(0)
		expect(await titlesOf(request, addresses)).toEqual(before)
	})

	// @e2e data-import-export::import-with-zero-errors
	test('a CSV whose rows all pass validation reports no errors and offers no error details', async ({
		page,
		request,
	}) => {
		await openFromSchemaRow(page, addresses.title, 'Import')
		const dialog = page.getByRole('dialog', {
			name: 'Import data into register',
		})
		await expect(dialog).toBeVisible()

		const csv =
			[
				'id,title,plaats',
				',Dorpsweg 4,Zuiddrecht',
				',Markt 12,Vaartveld',
			].join('\n') + '\n'
		await dialog.locator('input[type="file"]').setInputFiles({
			name: 'adressen.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from(csv, 'utf8'),
		})
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toBeVisible({ timeout: 60_000 })
		const summary = dialog
			.locator('.sheetSummaryTable tbody tr')
			.filter({ has: page.locator('td.found') })
			.first()
		await expect(summary.locator('td.found')).toHaveText('2')
		await expect(summary.locator('td.created')).toHaveText('2')
		await expect(summary.locator('td.errors')).toHaveText('0')
		await expect(
			dialog.getByRole('button', { name: 'Error details' }),
		).toHaveCount(0)
		await expect(dialog.getByText('Import completed with errors')).toHaveCount(0)
		expect(await titlesOf(request, addresses)).toEqual([
			'Dorpsweg 4',
			'Kerkstraat 1',
			'Markt 12',
		])
	})

	// @e2e data-import-export::export-to-excel-with-schema-aware-formatting
	// @e2e data-import-export::export-with-single-uuid-relation
	// @e2e data-import-export::export-with-array-of-uuid-relations
	test("the Excel export has id first, the property keys as headers, relation names beside the UUIDs and the admin's @self columns", async ({
		page,
		request,
	}) => {
		for (const name of ['Jan de Vries', 'Piet Bakker', 'Anna Smit']) {
			staff[name] = (
				await createObject(request, register.id, people.id, { title: name })
			).id
		}
		const task = await createObject(request, register.id, tasks.id, {
			title: 'Stoep herstellen',
			aantal: 3,
			toegewezen_aan: staff['Jan de Vries'],
			teamleden: [
				staff['Jan de Vries'],
				staff['Piet Bakker'],
				staff['Anna Smit'],
			],
		})

		await openFromSchemaRow(page, tasks.title, 'Export')
		const dialog = page.getByRole('dialog', { name: 'Export objects' })
		await expect(dialog).toBeVisible()
		await dialog.getByRole('combobox').click()
		await page.getByRole('option', { name: 'Excel', exact: true }).click()
		const [download] = await Promise.all([
			page.waitForEvent('download'),
			dialog.getByRole('button', { name: 'Export', exact: true }).click(),
		])
		expect(download.suggestedFilename()).toMatch(/\.xlsx$/)
		const sheets = readXlsx(fs.readFileSync(await download.path()))
		expect(sheets).toHaveLength(1)
		const [header, ...rows] = sheets[0][1]

		// id first, then the property keys (not their titles), a companion per relation.
		expect(header.slice(0, 7)).toEqual([
			'id',
			'title',
			'aantal',
			'toegewezen_aan',
			'_toegewezen_aan',
			'teamleden',
			'_teamleden',
		])
		// The admin's metadata columns follow.
		expect(header).toEqual(
			expect.arrayContaining([
				'@self.created',
				'@self.updated',
				'@self.owner',
				'@self.organisation',
			]),
		)
		expect(header.indexOf('@self.created')).toBeGreaterThan(
			header.indexOf('_teamleden'),
		)

		expect(rows).toHaveLength(1)
		const cell = (name: string) => rows[0][header.indexOf(name)]
		expect(cell('id')).toBe(task.id)
		expect(cell('title')).toBe('Stoep herstellen')
		expect(cell('aantal')).toBe('3')
		expect(cell('toegewezen_aan')).toBe(staff['Jan de Vries'])
		expect(cell('_toegewezen_aan')).toBe('Jan de Vries')
		expect(JSON.parse(cell('teamleden'))).toEqual([
			staff['Jan de Vries'],
			staff['Piet Bakker'],
			staff['Anna Smit'],
		])
		expect(JSON.parse(cell('_teamleden'))).toEqual([
			'Jan de Vries',
			'Piet Bakker',
			'Anna Smit',
		])
		expect(cell('@self.owner')).toBe('admin')
	})
})
