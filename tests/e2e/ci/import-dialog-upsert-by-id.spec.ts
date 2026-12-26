/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A CSV imported through the "Import data into register" dialog updates the
 * objects its `id` column names and creates the rows without one
 * (data-import-export, "Import MUST support duplicate detection and upsert").
 *
 * Seeds one register and one schema with two objects, opens the schema row's
 * Import menu on the registers page, uploads a three-row CSV (one existing
 * object with a new title, two rows with an empty id) and reads the dialog's
 * import summary, then the objects themselves. Everything is removed in
 * afterAll.
 *
 * Not claimed: data-import-export::skip-unchanged-duplicates. A row identical
 * to its stored object is counted as updated, because the bulk upsert stamps
 * `_updated = NOW()` on every conflicting row (MagicBulkUpsertSql::touchClause)
 * and the read-back classifies by `_updated`.
 */

import type { SeededTarget } from '../_fixtures.ts'

import { expect, test } from '@playwright/test'
import * as path from 'path'
import {
	createObject,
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
const SCHEMA_TITLE = `Personen ${RUN.replace(/\D/g, '')}`

let target: SeededTarget
let changedId = ''
let sameId = ''

test.describe('import dialog upsert by id', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	test.beforeAll(async ({ request }) => {
		const register = await createRegister(request, RUN, 'reg', {
			title: `Register ${RUN.replace(/\D/g, '')}`,
		})
		const schema = await createSchema(request, RUN, 'sch', undefined, {
			title: SCHEMA_TITLE,
		})
		await linkSchemaToRegister(request, register, [schema.id])
		target = { register, schema }
		changedId = (
			await createObject(request, register.id, schema.id, {
				title: 'Jan de Vries',
				count: 1,
			})
		).id
		sameId = (
			await createObject(request, register.id, schema.id, {
				title: 'Fatima el Amrani',
				count: 2,
			})
		).id
	})

	test.afterAll(async ({ request }) => {
		if (target) {
			await teardownTarget(request, target)
		}
	})

	// @e2e data-import-export::detect-duplicates-by-uuid
	test('rows with a known id update their object, rows without one are created', async ({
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
				'id,title,count',
				`${changedId},Jan de Vries-Bakker,1`,
				',Pieter Jansen,3',
				',Ilse Mulder,4',
			].join('\n') + '\n'
		await dialog.locator('input[type="file"]').setInputFiles({
			name: 'personen.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from(csv, 'utf8'),
		})
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		const summary = dialog.locator('.sheetSummaryTable tbody tr').first()
		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toBeVisible({ timeout: 60_000 })
		await expect(summary.locator('td.found')).toHaveText('3')
		await expect(summary.locator('td.created')).toHaveText('2')
		await expect(summary.locator('td.updated')).toHaveText('1')
		await expect(summary.locator('td.errors')).toContainText('0')

		// What the register holds now: four objects, the named one renamed, no duplicate of it.
		const { results: objects } = await listObjects(
			request,
			target.register.id,
			target.schema.id,
		)
		const titles = objects.map((o: Record<string, any>) => o.title).sort()
		expect(titles).toEqual([
			'Fatima el Amrani',
			'Ilse Mulder',
			'Jan de Vries-Bakker',
			'Pieter Jansen',
		])
		const ids = objects.map((o: Record<string, any>) => o['@self']?.id ?? o.id)
		expect(ids).toContain(sameId)
		const changed = objects.find(
			(o: Record<string, any>) => (o['@self']?.id ?? o.id) === changedId,
		)
		expect(changed?.title).toBe('Jan de Vries-Bakker')
	})
})
