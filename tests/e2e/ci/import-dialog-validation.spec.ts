/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Import data into register" dialog sends the options it shows. With
 * "Enable validation" on (its default) a CSV's valid rows are imported and
 * each row the schema refuses is reported with its reason, instead of the
 * whole import failing on the first row the table cannot store.
 *
 * Before the fix the dialog posted only the file and the schema, so the
 * server used its own defaults (validation off): a row without the required
 * title reached the database and the import died on a NOT NULL violation.
 *
 * Not anchored to data-import-export::validation-errors-with-partial-success
 * yet: the scenario's error entries carry the row number, and the import's
 * validation errors do not (the Row column stays empty). The row is known at
 * parse time (ImportService parsed['rows']) but the bulk save's invalid
 * entries carry no index to map it back.
 *
 * Seeds one register and one schema (required title, status enum), uploads a
 * four-row CSV with one row missing its title and one with a status outside
 * the enum, and reads the summary, the error details and the register.
 * Everything is removed in afterAll.
 */

import type { SeededTarget } from '../_fixtures.ts'

import { expect, test } from '@playwright/test'
import * as path from 'path'
import {
	createRegister,
	createSchema,
	linkSchemaToRegister,
	listObjects,
	makeRunId,
	teardownTarget,
} from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const APP = '/index.php/apps/openregister'
const RUN = makeRunId()
const SCHEMA_TITLE = `Meldingen ${RUN.replace(/\D/g, '')}`

let target: SeededTarget

test.describe('import dialog validation', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	test.beforeAll(async ({ request }) => {
		const register = await createRegister(request, RUN, 'reg', {
			title: `Register ${RUN.replace(/\D/g, '')}`,
		})
		const schema = await createSchema(
			request,
			RUN,
			'sch',
			{
				title: {
					type: 'string',
					title: 'Title',
					minLength: 1,
					required: true,
				},
				status: {
					type: 'string',
					title: 'Status',
					enum: ['nieuw', 'in_behandeling', 'afgehandeld'],
				},
			},
			{ title: SCHEMA_TITLE, required: ['title'] },
		)
		await linkSchemaToRegister(request, register, [schema.id])
		target = { register, schema }
	})

	test.afterAll(async ({ request }) => {
		if (target) {
			await teardownTarget(request, target)
		}
	})

	test('with validation on, the valid rows are imported and each refused row is reported with its reason', async ({
		page,
		request,
	}) => {
		await page.goto(`${APP}/registers`, { waitUntil: 'domcontentloaded' })
		await expect(
			page.getByText(/Showing \d+ of \d+/).first(),
			'the register cards have loaded',
		).toBeVisible({ timeout: 30_000 })
		const row = page.locator('tr').filter({ hasText: SCHEMA_TITLE }).first()
		for (
			let pageTurn = 0;
			pageTurn < 10 && (await row.count()) === 0;
			pageTurn++
		) {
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
		const dialog = page.getByRole('dialog', {
			name: 'Import data into register',
		})
		await expect(dialog).toBeVisible()

		const csv =
			[
				'id,title,status',
				',Losliggende stoeptegel,nieuw',
				',,nieuw',
				',Kapotte lantaarnpaal,afgehandeld',
				',Volle prullenbak,ongeldig',
			].join('\n') + '\n'
		await dialog.locator('input[type="file"]').setInputFiles({
			name: 'meldingen.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from(csv, 'utf8'),
		})
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		const summary = dialog.locator('.sheetSummaryTable tbody tr').first()
		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toBeVisible({ timeout: 60_000 })
		await expect(summary.locator('td.found')).toHaveText('4')
		await expect(summary.locator('td.created')).toHaveText('2')
		await expect(summary.locator('td.errors')).toContainText('2')

		// Each refused row is listed with what was wrong with it.
		await summary.getByRole('button', { name: 'Error details' }).click()
		const errors = dialog.locator('.errorTable tbody tr.errorRow')
		await expect(errors).toHaveCount(2)
		const messages = await errors.locator('.errorMessage').allTextContents()
		expect(
			messages.some((m) => /required property \(title\) is missing/.test(m)),
		).toBe(true)
		expect(
			messages.some((m) =>
				/'status' should be one of: 'nieuw', 'in_behandeling', 'afgehandeld', but is 'ongeldig'/.test(
					m,
				),
			),
		).toBe(true)

		// The valid rows are in the register, the refused ones are not.
		const { results: objects } = await listObjects(
			request,
			target.register.id,
			target.schema.id,
		)
		expect(objects.map((o: Record<string, any>) => o.title).sort()).toEqual([
			'Kapotte lantaarnpaal',
			'Losliggende stoeptegel',
		])
	})
})
