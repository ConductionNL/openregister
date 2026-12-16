import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE RECORD IMPORT, THROUGH THE BROWSER: DROP, MAP, DRY RUN, IMPORT, FAILED ROWS.
 *
 * widget-record-import (openspec/specs/widget-record-import/spec.md), every
 * scenario driven the way a person does it: a CSV dropped on the object list of
 * a register + schema opens the "Import records" dialog, the column mapping is
 * confirmed there, a dry run or the import is started with its buttons, and the
 * outcome is read off the dialog. The register's object count is read back
 * through the API to prove what was (not) written.
 *
 * The reference-cache scenario needs reference validation for the importing
 * administrator, so the suite switches the app setting
 * `reference_validation_admin_bypass` off for its own run and deletes it again
 * afterwards (back to the shipped default).
 *
 * HERMETIC: it creates its own register, schemas and objects, and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const API = '/index.php/apps/openregister/api'
const BYPASS =
	'/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/openregister/reference_validation_admin_bypass'
const RUN = Math.random().toString(36).slice(2, 8)

type Row = [string, string, string]

let api: APIRequestContext
let registerId: string
let targetSchemaId: string
let rowSchemaId: string
let anchorObjectId: string
const targets: string[] = []

/** A CSV with the given header and rows. */
function csv(header: string[], rows: string[][]): string {
	return [header.join(','), ...rows.map((row) => row.join(','))].join('\n') + '\n'
}

/** A CSV of `code,naam,doel` rows. */
function rowsCsv(rows: Row[]): string {
	return csv(['code', 'naam', 'doel'], rows)
}

/** How many objects the row schema holds. */
async function rowCount(): Promise<number> {
	const res = await api.get(`${API}/objects/${registerId}/${rowSchemaId}?_limit=1`)
	expect(res.ok(), await res.text()).toBe(true)
	return Number((await res.json()).total)
}

/** Open the object list of the test register + row schema. */
async function openList(page: Page): Promise<Locator> {
	await page.goto(
		`/index.php/apps/openregister/objects/${registerId}/${rowSchemaId}/${anchorObjectId}`,
		{ waitUntil: 'domcontentloaded' },
	)
	const target = page.locator('.recordFileDropTarget')
	await expect(target).toBeVisible({ timeout: 30_000 })
	return target
}

/**
 * Drop a file on the object list the way the browser does: dragenter with
 * files, then drop. Answers the "Import records" dialog.
 */
async function dropFile(
	page: Page,
	name: string,
	content: string,
	type = 'text/csv',
): Promise<Locator> {
	const target = await openList(page)
	const transfer = await page.evaluateHandle(
		({ name, content, type }) => {
			const data = new DataTransfer()
			data.items.add(new File([content], name, { type }))
			return data
		},
		{ name, content, type },
	)
	await target.dispatchEvent('dragenter', { dataTransfer: transfer })
	await expect(target.getByRole('status')).toHaveText(
		'Drop a CSV, TSV, XLSX or JSON-lines file to import its rows as objects',
	)
	await target.dispatchEvent('drop', { dataTransfer: transfer })
	const dialog = page.getByRole('dialog', { name: 'Import records' })
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	await expect(
		dialog.getByRole('heading', { name: 'Column mapping' }),
	).toBeVisible({ timeout: 60_000 })
	return dialog
}

/** The select of a file column in the mapping table. */
function columnSelect(dialog: Locator, column: string): Locator {
	return dialog.getByLabel(column, { exact: true })
}

/** The result counts the dialog shows, as label => value. */
async function counts(dialog: Locator): Promise<Record<string, string>> {
	const list = dialog.locator('.recordImport__counts')
	await expect(list).toBeVisible({ timeout: 240_000 })
	const labels = await list.locator('dt').allInnerTexts()
	const values = await list.locator('dd').allInnerTexts()
	return Object.fromEntries(
		labels.map((label, i) => [label.trim(), values[i].trim()]),
	)
}

/** Pick the identifying property (or '' for none). */
async function identify(dialog: Locator, property: string): Promise<void> {
	await dialog.getByLabel('Identifying property').selectOption(property)
}

/** Start the dry run or the import and wait for its result. */
async function run(
	dialog: Locator,
	action: 'Dry run' | 'Import',
): Promise<Record<string, string>> {
	const button = dialog.getByRole('button', { name: action, exact: true })
	await expect(button).toBeEnabled()
	await button.click()
	await expect(
		dialog.getByRole('heading', {
			name:
				action === 'Import'
					? 'Import finished'
					: 'Dry run: nothing was written',
		}),
	).toBeVisible({ timeout: 240_000 })
	return counts(dialog)
}

/** Close the dialog. */
async function close(dialog: Locator): Promise<void> {
	await dialog.getByRole('button', { name: 'Close', exact: true }).last().click()
	await expect(dialog).toBeHidden()
}

test.describe.configure({ mode: 'serial', timeout: 360_000 })

test.describe('record import dialog', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		// Reference validation on for the administrator, for this suite only.
		const bypass = await api.post(BYPASS, { form: { value: 'false' } })
		expect(bypass.status(), await bypass.text()).toBe(200)

		const target = await api.post(`${API}/schemas`, {
			data: {
				title: `Import target ${RUN}`,
				slug: `dlgtarget${RUN}`,
				properties: { naam: { type: 'string' } },
			},
		})
		expect(target.ok(), await target.text()).toBe(true)
		targetSchemaId = String((await target.json()).id)

		const rows = await api.post(`${API}/schemas`, {
			data: {
				title: `Import row ${RUN}`,
				slug: `dlgrow${RUN}`,
				required: ['naam'],
				properties: {
					code: { type: 'string' },
					naam: { type: 'string', minLength: 1, maxLength: 40 },
					doel: {
						type: 'string',
						$ref: targetSchemaId,
						validateReference: true,
					},
				},
			},
		})
		expect(rows.ok(), await rows.text()).toBe(true)
		rowSchemaId = String((await rows.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Import dialog ${RUN}`,
				slug: `dlgimport${RUN}`,
				schemas: [Number(targetSchemaId), Number(rowSchemaId)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)

		for (const naam of ['a', 'b', 'c']) {
			const res = await api.post(
				`${API}/objects/${registerId}/${targetSchemaId}`,
				{ data: { naam } },
			)
			expect(res.status(), await res.text()).toBe(201)
			targets.push((await res.json())['@self'].id)
		}

		// The register starts with 10 objects; the first is the list's deep link.
		for (let i = 0; i < 10; i++) {
			const res = await api.post(
				`${API}/objects/${registerId}/${rowSchemaId}`,
				{
					data: {
						code: `seed-${i}`,
						naam: `seed ${i}`,
						doel: targets[i % 3],
					},
				},
			)
			expect(res.status(), await res.text()).toBe(201)
			if (i === 0) {
				anchorObjectId = (await res.json())['@self'].id
			}
		}
	})

	test.afterAll(async () => {
		await api.delete(BYPASS)
		if (registerId !== undefined) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		for (const schemaId of [rowSchemaId, targetSchemaId]) {
			if (schemaId !== undefined) {
				await api.delete(`${API}/schemas/${schemaId}`)
			}
		}
		await api.dispose()
	})

	/**
	 * @e2e widget-record-import::a-dropped-record-file-reaches-the-import-surface
	 */
	test("a dropped CSV opens the import dialog with the server's column proposal, and writes nothing", async ({
		page,
	}) => {
		const writes: string[] = []
		page.on('request', (req) => {
			// Object creates, updates and bulk saves; the detail panel's read-state mark is not one.
			if (
				['POST', 'PUT', 'PATCH'].includes(req.method())
				&& /\/api\/(v1\/)?(objects|bulk)\//.test(req.url())
				&& !req.url().endsWith('/read-state')
			) {
				writes.push(req.url())
			}
		})
		const before = await rowCount()
		const proposal = page.waitForRequest(
			(req) =>
				req.method() === 'POST'
				&& /\/record-import\/[^/]+\/[^/]+\/mapping$/.test(req.url()),
		)

		const dialog = await dropFile(
			page,
			`drop-${RUN}.csv`,
			rowsCsv([['d-1', 'een', targets[0]]]),
		)

		// The file went to the import surface as an upload; the column proposal below is the server's.
		const sent = await proposal
		expect(sent.headers()['content-type']).toContain('multipart/form-data')
		await expect(dialog).toContainText(`File: drop-${RUN}.csv`)
		for (const column of ['code', 'naam', 'doel']) {
			await expect(columnSelect(dialog, column)).toHaveValue(column)
		}
		await close(dialog)
		expect(writes).toEqual([])
		expect(await rowCount()).toBe(before)

		// A file that is not a record file is left to the surface underneath.
		const target = await openList(page)
		const other = await page.evaluateHandle(() => {
			const data = new DataTransfer()
			data.items.add(
				new File(['%PDF-1.4'], 'brief.pdf', { type: 'application/pdf' }),
			)
			return data
		})
		await target.dispatchEvent('drop', { dataTransfer: other })
		await expect(
			page.getByRole('dialog', { name: 'Import records' }),
		).toHaveCount(0)
	})

	/**
	 * @e2e widget-record-import::an-unmatched-column-is-surfaced-not-dropped
	 */
	test('a postcode column the schema lacks is listed as undecided and blocks the import until ignored', async ({
		page,
	}) => {
		const dialog = await dropFile(
			page,
			`postcode-${RUN}.csv`,
			csv(
				['code', 'naam', 'doel', 'postcode'],
				[['p-1', 'een', targets[0], '1234AB']],
			),
		)

		const postcode = columnSelect(dialog, 'postcode')
		await expect(postcode).toHaveValue('')
		await expect(postcode.locator('option:checked')).toHaveText(
			'Choose a property or ignore',
		)
		await expect(dialog).toContainText(
			'Map or ignore every column before importing. Undecided: postcode',
		)
		await expect(
			dialog.getByRole('button', { name: 'Import', exact: true }),
		).toBeDisabled()
		await expect(
			dialog.getByRole('button', { name: 'Dry run', exact: true }),
		).toBeDisabled()

		await postcode.selectOption({ label: 'Ignore this column' })
		await expect(dialog).not.toContainText('Undecided: postcode')
		await expect(
			dialog.getByRole('button', { name: 'Import', exact: true }),
		).toBeEnabled()
		await expect(
			dialog.getByRole('button', { name: 'Dry run', exact: true }),
		).toBeEnabled()
		await close(dialog)
	})

	/**
	 * @e2e widget-record-import::no-identifier-means-create-only-said-out-loud
	 */
	test('with no identifying property the dialog says every row is created, and picks none itself', async ({
		page,
	}) => {
		const dialog = await dropFile(
			page,
			`noid-${RUN}.csv`,
			rowsCsv([
				['seed-1', 'seed 1', targets[1]],
				['n-2', 'twee', targets[2]],
			]),
		)

		// A `code` column is mapped, yet the dialog does not nominate it.
		await expect(columnSelect(dialog, 'code')).toHaveValue('code')
		await expect(dialog.getByLabel('Identifying property')).toHaveValue('')
		await expect(dialog).toContainText(
			'No identifying column is nominated: every row will be created as a new object.',
		)

		await identify(dialog, 'code')
		await expect(dialog).not.toContainText(
			'every row will be created as a new object',
		)
		await identify(dialog, '')
		await expect(dialog).toContainText(
			'No identifying column is nominated: every row will be created as a new object.',
		)

		// And it does: a dry run of a row whose code already exists counts it as created.
		const result = await run(dialog, 'Dry run')
		expect(result.Created).toBe('2')
		expect(result.Updated).toBe('0')
		await close(dialog)
	})

	/**
	 * @e2e widget-record-import::a-dry-run-leaves-the-register-untouched
	 */
	test('a dry run of 50 rows over a register of 10 reports would-be counts and writes nothing', async ({
		page,
	}) => {
		expect(await rowCount()).toBe(10)
		// 5 rows carry an existing code with a new name (would update), 45 are new.
		const rows: Row[] = Array.from({ length: 50 }, (_, i) =>
			i < 5
				? [`seed-${i}`, `nieuw ${i}`, targets[i % 3]]
				: [`dry-${i}`, `naam ${i}`, targets[i % 3]],
		)
		const dialog = await dropFile(page, `dry-${RUN}.csv`, rowsCsv(rows))
		await identify(dialog, 'code')

		const result = await run(dialog, 'Dry run')
		expect(result.Created).toBe('45')
		expect(result.Updated).toBe('5')
		expect(result.Failed).toBe('0')
		await close(dialog)
		expect(await rowCount()).toBe(10)
	})

	/**
	 * @e2e widget-record-import::one-bad-row-does-not-lose-the-import
	 */
	test('of 1,000 rows the invalid row 400 fails alone, with its reason, and the other 999 are written', async ({
		page,
	}) => {
		const before = await rowCount()
		const rows: Row[] = Array.from({ length: 1000 }, (_, i) => [
			`bad-${i + 1}`,
			`naam ${i + 1}`,
			targets[i % 3],
		])
		// Row 400 is longer than the schema's maxLength of 40.
		rows[399] = ['bad-400', 'x'.repeat(60), targets[0]]
		const dialog = await dropFile(page, `bad-${RUN}.csv`, rowsCsv(rows))

		const result = await run(dialog, 'Import')
		expect(result.Created).toBe('999')
		expect(result.Failed).toBe('1')
		const failures = dialog.locator('.recordImport__failures li')
		await expect(failures).toHaveCount(1)
		// Line 401 of the file: the header is line 1.
		await expect(failures.first()).toContainText(/^Line 401: \S/)
		await close(dialog)
		expect(await rowCount()).toBe(before + 999)
	})

	/**
	 * @e2e widget-record-import::failures-round-trip
	 */
	test('37 failed rows of 4,000 download with their columns and a reason, and the corrected file adds only those 37', async ({
		page,
	}) => {
		const before = await rowCount()
		const failing = new Set(Array.from({ length: 37 }, (_, i) => 50 + i * 100))
		const rows: Row[] = Array.from({ length: 4000 }, (_, i) => [
			`rt-${i}`,
			failing.has(i) ? 'y'.repeat(50) : `naam ${i}`,
			targets[i % 3],
		])
		let dialog = await dropFile(page, `roundtrip-${RUN}.csv`, rowsCsv(rows))
		await identify(dialog, 'code')

		const result = await run(dialog, 'Import')
		expect(result.Created).toBe('3963')
		expect(result.Failed).toBe('37')
		expect(await rowCount()).toBe(before + 3963)

		const download = page.waitForEvent('download')
		await dialog.getByRole('button', { name: 'Download failed rows' }).click()
		const file = await download
		expect(file.suggestedFilename()).toBe(`roundtrip-${RUN}-failed.csv`)
		const text = (await (await file.createReadStream()).toArray())
			.map(String)
			.join('')
		const lines = text.trim().split(/\r?\n/)
		expect(lines[0]).toBe('code,naam,doel,reason')
		expect(lines).toHaveLength(38)
		expect(
			lines
				.slice(1)
				.map((line) => line.split(',')[0])
				.sort(),
		).toEqual([...failing].map((i) => `rt-${i}`).sort())
		await close(dialog)

		// Correct the names and drop the file again; the reason column is ignored.
		const corrected =
			lines
				.map((line, i) =>
					i === 0
						? line
						: line.replace(/^(rt-\d+),y{50},/, '$1,gecorrigeerd,'),
				)
				.join('\n') + '\n'
		dialog = await dropFile(page, `roundtrip-${RUN}-failed.csv`, corrected)
		await columnSelect(dialog, 'reason').selectOption({
			label: 'Ignore this column',
		})
		await identify(dialog, 'code')
		const again = await run(dialog, 'Import')
		expect(again.Created).toBe('37')
		expect(again.Updated).toBe('0')
		expect(again.Unchanged).toBe('0')
		expect(again.Failed).toBe('0')
		await close(dialog)
		expect(await rowCount()).toBe(before + 4000)
	})

	/**
	 * @e2e widget-record-import::a-re-dropped-file-updates
	 */
	test('dropping the same file again with one changed value creates 0, updates 1, leaves the rest unchanged', async ({
		page,
	}) => {
		const rows: Row[] = Array.from({ length: 20 }, (_, i) => [
			`again-${i}`,
			`naam ${i}`,
			targets[i % 3],
		])
		let dialog = await dropFile(page, `again-${RUN}.csv`, rowsCsv(rows))
		await identify(dialog, 'code')
		const first = await run(dialog, 'Import')
		expect(first.Created).toBe('20')
		await close(dialog)
		const before = await rowCount()

		rows[7] = ['again-7', 'gewijzigd', targets[7 % 3]]
		dialog = await dropFile(page, `again-${RUN}.csv`, rowsCsv(rows))
		await identify(dialog, 'code')
		const second = await run(dialog, 'Import')
		expect(second.Created).toBe('0')
		expect(second.Updated).toBe('1')
		expect(second.Unchanged).toBe('19')
		await close(dialog)
		expect(await rowCount()).toBe(before)
	})

	/**
	 * @e2e widget-record-import::an-import-of-cross-referencing-rows-resolves-each-target-once
	 */
	test('5,000 rows over 3 targets show 3 reference-cache misses and 4,997 hits', async ({
		page,
	}) => {
		const rows: Row[] = Array.from({ length: 5000 }, (_, i) => [
			`ref-${i}`,
			`naam ${i}`,
			targets[i % 3],
		])
		const dialog = await dropFile(page, `refs-${RUN}.csv`, rowsCsv(rows))

		const result = await run(dialog, 'Import')
		expect(result.Created).toBe('5000')
		expect(result.Failed).toBe('0')
		expect(result['Reference cache misses']).toBe('3')
		expect(result['Reference cache hits']).toBe('4997')
		await close(dialog)
	})
})
