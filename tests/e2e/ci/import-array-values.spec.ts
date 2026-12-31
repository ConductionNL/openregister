/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A CSV cell that holds a list is imported as a list. The "Import data into
 * register" dialog uploads a CSV whose `tags` column carries one cell in JSON
 * array syntax and one as plain comma-separated values; the schema property
 * is an array, so both become arrays on the stored object.
 *
 * @e2e data-import-export::array-value-parsing-from-csv
 *
 * Seeds one register and one schema (title, array `tags`), uploads the CSV
 * and reads the stored objects back. Everything is removed in afterAll.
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
const SCHEMA_TITLE = `Labels ${RUN.replace(/\D/g, '')}`

let target: SeededTarget

test.describe('import array values from csv', () => {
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
				tags: { type: 'array', title: 'Tags', items: { type: 'string' } },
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

	test('a JSON array cell and a comma-separated cell both become arrays on the stored objects', async ({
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
				'id,title,tags',
				',Json syntax,"[""tag1"", ""tag2"", ""tag3""]"',
				',Plain commas,"tag1, tag2, tag3"',
			].join('\n') + '\n'
		await dialog.locator('input[type="file"]').setInputFiles({
			name: 'labels.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from(csv, 'utf8'),
		})
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		const summary = dialog.locator('.sheetSummaryTable tbody tr').first()
		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toBeVisible({ timeout: 60_000 })
		await expect(summary.locator('td.created')).toHaveText('2')

		const { results: objects } = await listObjects(
			request,
			target.register.id,
			target.schema.id,
		)
		const byTitle = Object.fromEntries(
			objects.map((o: Record<string, any>) => [o.title, o.tags]),
		)
		expect(byTitle['Json syntax']).toEqual(['tag1', 'tag2', 'tag3'])
		expect(byTitle['Plain commas']).toEqual(['tag1', 'tag2', 'tag3'])
	})
})
