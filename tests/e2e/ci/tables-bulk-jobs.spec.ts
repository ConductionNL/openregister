import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TABLES PAGE BULK JOBS: change one field on many records as one previewed job.
 *
 * openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search task 2.3. A reader opens the
 * Tables page, picks a register and schema, ticks every row, chooses Change a
 * field, sets `prioriteit` to `hoog` and reads the preview: the rows that already
 * carry `hoog` are skipped and nothing is written yet. Applying it writes the
 * rest, and the API then reads `hoog` on every record. The browser sends one bulk
 * job, never a save per row. The outcome report downloads with every record
 * once: the two already at `hoog` skipped, the rest applied.
 *
 * Export runs the same way: with every row ticked and "Select all N matching"
 * on, Export sends one bulk job whose selection is the page's query (not the
 * ids on screen), and the CSV under Exports in the user's Files fills with
 * every matching record, not only the page.
 *
 * Hermetic: it creates its own schema, register and records through the API
 * and removes them. Runs as the administrator from the shared storage state.
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { readFile } from 'node:fs/promises'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const SCHEMA_TITLE = `Bulk ${RUN}`
const REGISTER_TITLE = `Bulk register ${RUN}`
const ROWS = [
	{ title: 'Dakgoot', prioriteit: 'laag' },
	{ title: 'Lantaarnpaal', prioriteit: 'hoog' },
	{ title: 'Stoeptegel', prioriteit: 'laag' },
	{ title: 'Bankje', prioriteit: 'midden' },
	{ title: 'Afvalbak', prioriteit: 'hoog' },
	{ title: 'Fietsrek', prioriteit: 'laag' },
]

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const uuids: string[] = []

/** Close the support dialog and the first-time setup wizard when either opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	if (
		await wizard
			.waitFor({ state: 'visible', timeout: 5_000 })
			.then(() => true)
			.catch(() => false)
	) {
		await wizard
			.getByRole('button', { name: 'Cancel' })
			.click()
			.catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible().catch(() => false)) {
		await support
			.getByRole('button', { name: 'Close' })
			.click()
			.catch(() => {})
		await support.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
}

/** Pick one option in a sidebar select by typing its label. */
async function pick(page: Page, index: number, label: string): Promise<void> {
	const select = page.locator('#tab-search-tab').getByRole('combobox').nth(index)
	await select.click()
	await page.keyboard.type(label)
	await expect(page.getByRole('option', { name: label })).toBeVisible()
	await page.keyboard.press('Enter')
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('Tables page bulk jobs', () => {
	// Wide enough for the table to render as a table beside the open filter
	// sidebar. At 1280px the list falls back to its stacked cards, which have
	// no header checkbox, so "select all" selected one record.
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: SCHEMA_TITLE,
				slug: `bulk-${RUN}`,
				properties: {
					title: { type: 'string', order: 1 },
					prioriteit: {
						type: 'string',
						enum: ['laag', 'midden', 'hoog'],
						order: 2,
					},
					id: { type: 'string', format: 'uuid' },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `bulk-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		for (const row of ROWS) {
			const created = await api.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: row },
			)
			expect(created.status(), await created.text()).toBe(201)
			const body = await created.json()
			uuids.push(String(body['@self']?.id ?? body.id))
		}
	})

	test.afterAll(async () => {
		for (const uuid of uuids) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	// @e2e bulk-action-jobs::set-a-field-on-forty-records
	test('Change a field sets one value on every selected record as one previewed job', async ({
		page,
	}) => {
		const jobPosts: unknown[] = []
		const rowSaves: string[] = []
		page.on('request', (req) => {
			if (req.method() === 'POST' && /\/bulk-jobs(\?.*)?$/.test(req.url())) {
				jobPosts.push(req.postDataJSON())
			}
			if (
				['PUT', 'PATCH'].includes(req.method())
				&& /\/objects\//.test(req.url())
			) {
				rowSaves.push(req.url())
			}
		})

		await page.goto('/index.php/apps/openregister/tables')
		await clearDialogs(page)
		await pick(page, 0, REGISTER_TITLE)
		await pick(page, 1, SCHEMA_TITLE)
		await expect(page.locator('table tbody tr')).toHaveCount(ROWS.length)

		await page
			.locator('table thead input[type="checkbox"]')
			.first()
			.check({ force: true })
		const strip = page.locator('[data-testid="cn-selection-strip"]')
		await expect(strip).toBeVisible()
		await strip.locator('[data-testid="cn-bulk-action-edit-field"]').click()

		const dialog = page.locator('[data-testid="cn-bulk-edit-dialog"]')
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await expect(dialog).toContainText(`${ROWS.length} selected items`)
		// Only the plain, writable values are offered: never the uuid.
		const offered = (
			await dialog
				.locator('[data-testid="cn-bulk-edit-field"] option')
				.allInnerTexts()
		).map((o) => o.trim().toLowerCase())
		expect(offered).toEqual(['title', 'prioriteit'])
		await dialog
			.locator('[data-testid="cn-bulk-edit-field"]')
			.selectOption({ index: 1 })
		const value = dialog.locator('[data-testid="cn-bulk-edit-value"]')
		const nativeSelect = value.locator('select')
		if ((await nativeSelect.count()) > 0) {
			await nativeSelect.selectOption('hoog')
		} else {
			await value.getByRole('combobox').first().click()
			await page.getByRole('option', { name: 'hoog' }).click()
		}
		await page.locator('[data-testid="cn-bulk-edit-preview"]').click()

		const panel = page.locator('[data-testid="cn-bulk-edit-job"]')
		await expect(panel).toContainText('Nothing has been written yet', {
			timeout: 30_000,
		})
		// The preview counts what would happen: the rows already at hoog are skipped, the rest change.
		const alreadyHoog = ROWS.filter((row) => row.prioriteit === 'hoog').length
		await expect(
			panel.locator('[data-testid="bulk-job-count-applied"]'),
		).toHaveText(`${ROWS.length - alreadyHoog} changed`)
		await expect(
			panel.locator('[data-testid="bulk-job-count-skipped"]'),
		).toHaveText(`${alreadyHoog} skipped`)
		expect(jobPosts).toHaveLength(1)
		expect(jobPosts[0]).toMatchObject({
			action: 'openregister:set-properties',
			parameters: { properties: { prioriteit: 'hoog' } },
		})
		const before = await api.get(
			`${API}/objects/${registerId}/${schemaId}?_limit=50`,
		)
		const unchanged = ((await before.json()).results ?? []).filter(
			(o: { prioriteit?: string }) => o.prioriteit === 'hoog',
		)
		expect(unchanged, 'the preview writes nothing').toHaveLength(2)

		await panel.locator('[data-testid="bulk-job-commit"]').click()
		await expect(panel.locator('[data-testid="bulk-job-state"]')).toContainText(
			'Finished',
			{ timeout: 90_000 },
		)

		await expect
			.poll(
				async () => {
					const after = await api.get(
						`${API}/objects/${registerId}/${schemaId}?_limit=50`,
					)
					return ((await after.json()).results ?? []).map(
						(o: { prioriteit?: string }) => o.prioriteit,
					)
				},
				{ timeout: 30_000 },
			)
			.toEqual(ROWS.map(() => 'hoog'))
		expect(rowSaves, 'one job, never a save per row').toHaveLength(0)

		// The outcome lists the skipped records, each with the reason it was skipped.
		await panel.locator('[data-testid="bulk-job-count-skipped"]').click()
		const skippedRows = panel.locator('[data-testid="bulk-job-rows"] li')
		await expect(skippedRows).toHaveCount(alreadyHoog, { timeout: 15_000 })
		for (const reason of await skippedRows
			.locator('.cn-bulk-job__reason')
			.allTextContents()) {
			expect(reason.trim(), 'a skipped record says why').not.toBe('')
			expect(reason.trim(), 'a skipped record says why').not.toBe(
				'No reason recorded.',
			)
		}

		// The outcome report: every selected record once, the two that already read hoog skipped.
		const [download] = await Promise.all([
			page.waitForEvent('download'),
			panel.locator('[data-testid="bulk-job-download"]').click(),
		])
		expect(download.suggestedFilename()).toMatch(/^bulk-job-.+\.csv$/)
		const report = (await readFile(await download.path(), 'utf8'))
			.trim()
			.split('\n')
		expect(report[0]).toBe(
			'object,outcome,reason,schema version,added at commit',
		)
		// Cells are quoted; the object and outcome come first, before any reason that may hold a comma.
		const cell = (raw: string) =>
			raw.replace(/^"(.*)"$/, '$1').replace(/""/g, '"')
		const outcomes = new Map(
			report
				.slice(1)
				.map((line) => [cell(line.split(',')[0]), cell(line.split(',')[1])]),
		)
		expect([...outcomes.keys()].sort()).toEqual([...uuids].sort())
		const skipped = uuids.filter((uuid, i) => ROWS[i].prioriteit === 'hoog')
		expect(
			uuids.filter((uuid) => outcomes.get(uuid) === 'skipped').sort(),
		).toEqual(skipped.sort())
		expect(
			uuids.filter((uuid) => outcomes.get(uuid) === 'applied'),
		).toHaveLength(ROWS.length - skipped.length)
	})

	test('Export sends the filtered set as one job and fills one CSV in Files', async ({
		page,
	}) => {
		// More records than one page, so "Select all N matching" is offered.
		for (let i = 0; i < 30; i++) {
			const created = await api.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: { title: `Extra ${i}`, prioriteit: 'laag' } },
			)
			expect(created.status(), await created.text()).toBe(201)
			const body = await created.json()
			uuids.push(String(body['@self']?.id ?? body.id))
		}
		const total = uuids.length
		const jobPosts: Array<Record<string, unknown>> = []
		page.on('request', (req) => {
			if (req.method() === 'POST' && /\/bulk-jobs(\?.*)?$/.test(req.url())) {
				jobPosts.push(req.postDataJSON())
			}
		})

		await page.goto('/index.php/apps/openregister/tables')
		await clearDialogs(page)
		await pick(page, 0, REGISTER_TITLE)
		await pick(page, 1, SCHEMA_TITLE)
		await expect(page.getByText(`of ${total}`).first()).toBeVisible({
			timeout: 30_000,
		})
		expect(await page.locator('table tbody tr').count()).toBeLessThan(total)

		await page
			.locator('table thead input[type="checkbox"]')
			.first()
			.check({ force: true })
		const strip = page.locator('[data-testid="cn-selection-strip"]')
		await strip.locator('[data-testid="cn-select-all-matching"]').click()
		await expect(
			strip.locator('[data-testid="cn-select-page-only"]'),
		).toBeVisible()

		// Export sits in the Actions menu beside Import.
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByRole('menuitem', { name: 'Export' }).click()
		const dialog = page.getByRole('dialog').filter({
			has: page.locator('[data-testid-modal="cn-mass-export-dialog"]'),
		})
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await dialog.getByRole('button', { name: 'Export', exact: true }).click()
		await expect(
			page.locator(
				'[data-testid-modal="cn-mass-export-dialog"][data-testid-phase="result"]',
			),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByText(/fills Exports\/.+\.csv in your Files/).first(),
		).toBeVisible()

		expect(jobPosts).toHaveLength(1)
		const job = jobPosts[0]
		expect(job.action).toBe('openregister:export-selection')
		expect(
			job.selection,
			'the selection is the query, not the ids on screen',
		).toHaveProperty('query')
		expect(job.selection).not.toHaveProperty('ids')
		const fileName = String((job.parameters as { fileName: string }).fileName)

		const dav = `/remote.php/dav/files/${ADMIN}/Exports/${fileName}.csv`
		await expect
			.poll(
				async () => {
					const file = await api.get(dav)
					if (file.status() !== 200) {
						return -1
					}
					const csv = await file.text()
					return uuids.filter((uuid) => csv.includes(uuid)).length
				},
				{
					timeout: 90_000,
					message:
						'the CSV holds every matching record, not only the page',
				},
			)
			.toBe(total)
		await api.delete(dav)
	})
})
