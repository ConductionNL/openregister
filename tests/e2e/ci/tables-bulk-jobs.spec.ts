import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * BULK JOBS ON THE TABLES PAGE.
 *
 * openspec/changes/tables-bulk-jobs-and-file-search task 2.3. Change a field on
 * a page of records: the preview says how many change and how many are skipped
 * before anything is written, the commit writes the rest, the outcome names the
 * skipped ones. Then "Select all N matching": the job selects by the list's
 * query, not by the ids on the page, and reaches records on other pages.
 *
 * Hermetic: its own register, schema and thirty records, removed at the end.
 * The job runs on cron; the spec calls cron.php between polls.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const SCHEMA_TITLE = `Bulk jobs ${RUN}`
const REGISTER_TITLE = `Bulk jobs register ${RUN}`
const COUNT = 30

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const objectIds: string[] = []

/** Pick one option in a sidebar select by typing its label. */
async function pick(page: Page, index: number, label: string): Promise<void> {
	const select = page.locator('#tab-search-tab').getByRole('combobox').nth(index)
	await select.click()
	await page.keyboard.type(label)
	await expect(page.getByRole('option', { name: label })).toBeVisible()
	await page.keyboard.press('Enter')
}

/** Open the Tables page on this run's register and schema, closing the first-time setup wizard if it shows. */
async function openTable(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	try {
		await wizard.waitFor({ state: 'visible', timeout: 5_000 })
		await wizard.getByRole('button', { name: 'Cancel' }).click()
		await wizard.waitFor({ state: 'hidden' })
	} catch {
		// No wizard on this instance.
	}
	await pick(page, 0, REGISTER_TITLE)
	await pick(page, 1, SCHEMA_TITLE)
}

/** Every record's prioriteit, read through the API. */
async function priorities(): Promise<string[]> {
	const res = await api.get(`${API}/objects/${registerId}/${schemaId}?_limit=100`)
	expect(res.status()).toBe(200)
	const body = await res.json()
	return (body.results || []).map((r: Record<string, unknown>) => String(r.prioriteit ?? ''))
}

/** Advance cron until the panel says the job finished. */
async function runUntilFinished(page: Page): Promise<void> {
	const state = page.getByTestId('cn-bulk-edit-job').getByTestId('bulk-job-state')
	for (let i = 0; i < 30; i++) {
		if (/Finished/.test(await state.innerText())) {
			return
		}
		await api.get('/cron.php')
		await page.waitForTimeout(2_000)
	}
	await expect(state).toContainText('Finished')
}

/** Open Change a field and set prioriteit to one value. */
async function changePriority(page: Page, value: string): Promise<void> {
	await page.getByTestId('cn-bulk-action-edit-field').click()
	const dialog = page.getByTestId('cn-bulk-edit-dialog')
	await expect(dialog).toBeVisible()
	await dialog.getByTestId('cn-bulk-edit-field').selectOption('prioriteit')
	await dialog.getByTestId('cn-bulk-edit-value').getByRole('combobox').click()
	await page.getByRole('option', { name: value, exact: true }).click()
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('bulk jobs on the Tables page', () => {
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
				slug: `bulk-jobs-${RUN}`,
				properties: {
					title: { type: 'string', order: 1 },
					prioriteit: { type: 'string', enum: ['laag', 'hoog'], order: 2 },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, { data: { title: REGISTER_TITLE, slug: `bulk-jobs-${RUN}`, schemas: [Number(schemaId)] } })
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		for (let i = 1; i <= COUNT; i++) {
			const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data: { title: `Melding ${String(i).padStart(2, '0')} ${RUN}`, prioriteit: i <= 3 ? 'hoog' : 'laag' },
			})
			expect(created.status(), await created.text()).toBe(201)
			const body = await created.json()
			objectIds.push(String(body['@self']?.id ?? body.id))
		}
	})

	test.afterAll(async () => {
		for (const id of objectIds) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${id}`)
		}
		if (registerId !== '') {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('Change a field on a page: the preview counts skips, the commit writes the rest', async ({ page }) => {
		await openTable(page)
		const rows = page.locator('table tbody tr')
		await expect(rows.first()).toBeVisible()
		const onPage = await rows.count()
		expect(onPage).toBeLessThan(COUNT)

		await page.locator('table thead input[type="checkbox"]').first().check({ force: true })
		await changePriority(page, 'hoog')

		const created = page.waitForResponse((res) => res.url().endsWith('/api/bulk-jobs') && res.request().method() === 'POST')
		await page.getByTestId('cn-bulk-edit-preview').click()
		const job = await (await created).json()
		expect(job.state).toBe('previewed')
		expect(job.total).toBe(onPage)

		const panel = page.getByTestId('cn-bulk-edit-job')
		await expect(panel.getByTestId('bulk-job-state')).toContainText('Nothing has been written yet')
		const skipped = job.counts.skipped
		expect(skipped, 'the rows already carrying hoog are skipped').toBeGreaterThan(0)
		await expect(panel.getByTestId('bulk-job-count-skipped')).toContainText(`${skipped} skipped`)
		expect((await priorities()).filter((p) => p === 'hoog')).toHaveLength(3)

		await panel.getByTestId('bulk-job-commit').click()
		await runUntilFinished(page)
		await panel.getByTestId('bulk-job-count-skipped').click()
		await expect(panel.getByTestId('bulk-job-rows')).not.toContainText('No items with this outcome.')

		const after = await priorities()
		expect(after.filter((p) => p === 'hoog').length).toBe(onPage + (3 - skipped))
		await page.getByTestId('cn-bulk-edit-cancel').click()
	})

	test('Select all matching: the job selects by the query and reaches every record', async ({ page }) => {
		await openTable(page)
		await expect(page.locator('table tbody tr').first()).toBeVisible()

		await page.locator('table thead input[type="checkbox"]').first().check({ force: true })
		await page.getByTestId('cn-select-all-matching').click()
		await expect(page.getByTestId('cn-selection-strip')).toContainText(`All ${COUNT} matching selected`)
		await changePriority(page, 'laag')

		const created = page.waitForResponse((res) => res.url().endsWith('/api/bulk-jobs') && res.request().method() === 'POST')
		await page.getByTestId('cn-bulk-edit-preview').click()
		const response = await created
		const sent = response.request().postDataJSON()
		expect(sent.selection.query, 'a query selection').toBeDefined()
		expect(sent.selection.ids).toBeUndefined()
		expect(sent.selection.query._limit).toBeUndefined()
		const job = await response.json()
		expect(job.total).toBe(COUNT)

		await page.getByTestId('cn-bulk-edit-job').getByTestId('bulk-job-commit').click()
		await runUntilFinished(page)
		expect((await priorities()).every((p) => p === 'laag')).toBe(true)
	})
})
