/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the "Export objects" dialog hands the user as JSON and as XML
 * (data-import-export, "The system MUST support export to multiple formats").
 *
 * Seeds one register and one schema with three objects, one of whose titles
 * carries characters outside ASCII, opens the schema's row menu on the
 * registers page, picks the format in the dialog and reads the file the
 * browser saves. The register, schema and objects are removed in afterAll.
 */

import type { Page } from '@playwright/test'
import type { SeededTarget } from '../_fixtures.ts'

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import {
	createObject,
	createRegister,
	createSchema,
	linkSchemaToRegister,
	makeRunId,
	teardownTarget,
} from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const APP = '/index.php/apps/openregister'
const RUN = makeRunId()
const SCHEMA_TITLE = `Meldingen ${RUN.replace(/\D/g, '')}`
const TITLES = [
	'Losliggende stoeptegel',
	'Kapotte lantaarnpaal',
	'Überlaufende Mülltonne in de Ĳsselstraat',
]

let target: SeededTarget

/**
 * Export the seeded schema in one format through the dialog and read the saved file.
 *
 * @param page   The page.
 * @param format The option label in the dialog.
 * @return The saved file's name and text.
 */
async function exportAs(
	page: Page,
	format: string,
): Promise<{ name: string; text: string }> {
	await page.goto(`${APP}/registers`, { waitUntil: 'domcontentloaded' })
	await expect(
		page.getByText(/Showing \d+ of \d+/).first(),
		'the register cards have loaded',
	).toBeVisible({ timeout: 30_000 })
	const row = page.locator('tr').filter({ hasText: SCHEMA_TITLE }).first()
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
	await page.getByRole('menuitem', { name: 'Export' }).click()
	const dialog = page.getByRole('dialog', { name: 'Export objects' })
	await expect(dialog).toBeVisible()
	await dialog.getByRole('combobox').click()
	await page.getByRole('option', { name: format, exact: true }).click()

	const [download] = await Promise.all([
		page.waitForEvent('download'),
		dialog.getByRole('button', { name: 'Export', exact: true }).click(),
	])
	await expect(dialog).toBeHidden()
	return {
		name: download.suggestedFilename(),
		text: fs.readFileSync(await download.path(), 'utf8'),
	}
}

test.describe('export dialog JSON and XML', () => {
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
		for (const [index, title] of TITLES.entries()) {
			await createObject(request, register.id, schema.id, {
				title,
				count: index + 1,
			})
		}
	})

	test.afterAll(async ({ request }) => {
		if (target) {
			await teardownTarget(request, target)
		}
	})

	// @e2e data-import-export::export-to-json
	test("JSON is an array of the schema's objects in the API shape, with its characters intact", async ({
		page,
	}) => {
		const file = await exportAs(page, 'JSON')
		expect(file.name).toMatch(/\.json$/)

		const objects = JSON.parse(file.text) as Array<Record<string, any>>
		expect(Array.isArray(objects)).toBe(true)
		expect(objects).toHaveLength(TITLES.length)
		expect(objects.map((o) => o.title).sort()).toEqual([...TITLES].sort())

		// The API's object shape: its own properties beside the @self metadata.
		for (const object of objects) {
			expect(
				object['@self']?.id,
				'each object carries its @self id',
			).toBeTruthy()
			expect(typeof object.count).toBe('number')
		}

		// Written as characters, not as \u escapes.
		expect(file.text).toContain('Überlaufende Mülltonne in de Ĳsselstraat')
		expect(file.text).not.toContain('\\u00dc')
	})

	// @e2e data-import-export::export-to-xml
	test('XML has an objects root with one object element per object, each property its own element', async ({
		page,
	}) => {
		const file = await exportAs(page, 'XML')
		expect(file.name).toMatch(/\.xml$/)

		const doc = await page.evaluate((xml) => {
			const parsed = new DOMParser().parseFromString(xml, 'application/xml')
			const error = parsed.getElementsByTagName('parsererror').length > 0
			const root = parsed.documentElement
			const objects = Array.from(root.children).filter(
				(child) => child.tagName === 'object',
			)
			return {
				error,
				root: root.tagName,
				objects: objects.length,
				titles: objects.map(
					(object) =>
						object.querySelector(':scope > title')?.textContent ?? null,
				),
				counts: objects.map(
					(object) =>
						object.querySelector(':scope > count')?.textContent ?? null,
				),
			}
		}, file.text)

		expect(doc.error, 'the file is well-formed XML').toBe(false)
		expect(doc.root).toBe('objects')
		expect(doc.objects).toBe(TITLES.length)
		expect([...doc.titles].sort()).toEqual([...TITLES].sort())
		expect([...doc.counts].sort()).toEqual(['1', '2', '3'])
	})
})
