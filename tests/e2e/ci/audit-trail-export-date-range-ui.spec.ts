/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An auditor exports the audit trail for a date range, from the Audit trails page.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The cursor-list spec calls the export endpoint. These tests set the date range
 * in the page's address (what the sidebar's From and To fields write), press
 * Export in the page's Actions menu and read the file the browser downloads:
 * every entry inside the range is in it with its chain fields, and a range that
 * holds none of the run's entries leaves them out.
 *
 * SELF-CLEANING. The register, schema and object are created under a per-run
 * slug and removed in `afterAll`.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { execSync } from 'child_process'
import * as fs from 'fs'
import * as path from 'path'
import { occPrefix } from '../occ-prefix.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const AUDIT_PAGE = '/index.php/apps/openregister/audit-trails'
const RUN_ID = `e2e${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}

/** POST one entity and answer its id (schemas, registers) or uuid (objects). */
async function create(
	request: APIRequestContext,
	url: string,
	data: Record<string, unknown>,
): Promise<string> {
	const resp = await request.post(url, { headers: JSON_HEADERS, data })
	expect(
		resp.status(),
		`POST ${url} is accepted: ${await resp.text()}`,
	).toBeLessThan(300)
	const body = await resp.json()
	return String(body['@self']?.id ?? body.id)
}

/** Run an occ command on the instance under test, or null when none is reachable. */
function occ(args: string): string | null {
	const prefix = occPrefix()
	if (prefix === null) {
		return null
	}
	return execSync(`${prefix} ${args}`, {
		encoding: 'utf8',
		maxBuffer: 32 * 1024 * 1024,
	})
}

/** Run the audit seal job once, so the entries of the run carry their hash. */
function sealTrail(): void {
	const listing = occ(
		"background-job:list --class='OCA\\OpenRegister\\BackgroundJob\\AuditSealJob' --output=json",
	)
	if (listing === null) {
		return
	}
	for (const job of JSON.parse(listing.slice(listing.indexOf('[')))) {
		occ(`background-job:execute ${job.id} --force-execute`)
	}
}

/** Parse a CSV the export writes (quoted fields, commas inside quotes). */
function parseCsv(text: string): string[][] {
	const rows: string[][] = []
	let row: string[] = []
	let field = ''
	let quoted = false
	for (let i = 0; i < text.length; i++) {
		const c = text[i]
		if (quoted) {
			if (c === '"' && text[i + 1] === '"') {
				field += '"'
				i++
			} else if (c === '"') {
				quoted = false
			} else {
				field += c
			}
		} else if (c === '"') {
			quoted = true
		} else if (c === ',') {
			row.push(field)
			field = ''
		} else if (c === '\n' || c === '\r') {
			if (c === '\r' && text[i + 1] === '\n') {
				i++
			}
			row.push(field)
			if (row.some((f) => f !== '')) {
				rows.push(row)
			}
			row = []
			field = ''
		} else {
			field += c
		}
	}
	row.push(field)
	if (row.some((f) => f !== '')) {
		rows.push(row)
	}
	return rows
}

/**
 * Open the audit trails page for a scope and period, press Export and read the CSV it downloads.
 *
 * @param page The page
 * @param query The address query: register, schema, dateFrom, dateTo
 * @return The header and the data rows of the downloaded file
 */
async function exportFromPage(
	page: Page,
	query: Record<string, string>,
): Promise<{ header: string[]; rows: string[][] }> {
	const listed = page.waitForResponse(
		(resp) =>
			/\/api\/(v1\/)?audit-trails\?/.test(resp.url())
			&& resp.request().method() === 'GET',
	)
	await page.goto(`${AUDIT_PAGE}?${new URLSearchParams(query).toString()}`, {
		waitUntil: 'domcontentloaded',
	})
	expect((await listed).status(), 'the list answers').toBe(200)
	await page.getByRole('button', { name: 'Actions', exact: true }).first().click()
	const downloading = page.waitForEvent('download')
	await page
		.getByRole('menuitem', { name: 'Export' })
		.or(page.getByRole('button', { name: 'Export', exact: true }))
		.first()
		.click()
	const download = await downloading
	expect(download.suggestedFilename()).toMatch(/\.csv$/)
	const [header, ...rows] = parseCsv(
		fs.readFileSync((await download.path()) as string, 'utf8'),
	)
	return { header, rows }
}

test.describe.configure({ mode: 'serial' })

test.describe('audit-trail-export-date-range-ui', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
		acceptDownloads: true,
	})
	test.setTimeout(150_000)

	let registerId = ''
	let schemaId = ''
	let objectUuid = ''

	test.beforeAll(async ({ playwright }) => {
		const request = await playwright.request.newContext({
			storageState: STORAGE_STATE,
			baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost:8080',
		})
		schemaId = await create(request, `${API}/schemas`, {
			title: `Range ${RUN_ID}`,
			slug: `range-${RUN_ID}`,
			version: '1.0.0',
			properties: { name: { type: 'string' } },
		})
		registerId = await create(request, `${API}/registers`, {
			title: `Range ${RUN_ID}`,
			slug: `range-reg-${RUN_ID}`,
			schemas: [Number(schemaId)],
		})
		objectUuid = await create(
			request,
			`${API}/objects/${registerId}/${schemaId}`,
			{ name: 'first' },
		)
		const update = await request.put(
			`${API}/objects/${registerId}/${schemaId}/${objectUuid}`,
			{ headers: JSON_HEADERS, data: { name: 'second' } },
		)
		expect(update.status(), 'the object is updated').toBeLessThan(300)
		sealTrail()
		await request.dispose()
	})

	test.afterAll(async ({ playwright }) => {
		const request = await playwright.request.newContext({
			storageState: STORAGE_STATE,
			baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost:8080',
		})
		await request.delete(
			`${API}/objects/${registerId}/${schemaId}/${objectUuid}`,
			{ headers: JSON_HEADERS },
		)
		await request.delete(`${API}/registers/${registerId}`, {
			headers: JSON_HEADERS,
		})
		await request.delete(`${API}/schemas/${schemaId}`, { headers: JSON_HEADERS })
		await request.dispose()
	})

	// @e2e audit-trail-immutable::export-audit-trail-for-date-range
	test('the export of a period holds the entries inside it, with their chain fields', async ({
		page,
	}) => {
		const from = new Date(Date.now() - 3_600_000)
		const to = new Date(Date.now() + 3_600_000)
		const { header, rows } = await exportFromPage(page, {
			register: registerId,
			schema: schemaId,
			dateFrom: from.toISOString(),
			dateTo: to.toISOString(),
		})
		const col = (name: string) => header.indexOf(name)
		for (const name of ['hash', 'previousHash', 'action', 'created']) {
			expect(
				col(name),
				`the file has a ${name} column`,
			).toBeGreaterThanOrEqual(0)
		}
		const actions = rows.map((r) => r[col('action')])
		expect(
			actions,
			'the creation and the update of the object are in the file',
		).toEqual(expect.arrayContaining(['create', 'update']))
		for (const row of rows) {
			const created = new Date(
				row[col('created')].replace(' ', 'T')
					+ (/[zZ]|[+-]\d\d:?\d\d$/.test(row[col('created')]) ? '' : 'Z'),
			)
			expect(
				created.getTime(),
				'every entry lies inside the period',
			).toBeGreaterThanOrEqual(from.getTime() - 3_600_000)
			expect(created.getTime()).toBeLessThanOrEqual(to.getTime() + 3_600_000)
			expect(
				row[col('hash')],
				'the chain hash travels with the entry',
			).toMatch(/^[0-9a-f]{64}$/)
			expect(row[col('previousHash')]).not.toBe('')
		}
	})

	// @e2e audit-trail-immutable::export-audit-trail-for-date-range
	test('a period before the entries were written leaves them out of the export', async ({
		page,
	}) => {
		const { rows } = await exportFromPage(page, {
			register: registerId,
			schema: schemaId,
			dateFrom: '2025-01-01T00:00:00.000Z',
			dateTo: '2025-12-31T23:59:59.000Z',
		})
		expect(rows, 'no entry of this run was written in 2025').toHaveLength(0)
	})
})
