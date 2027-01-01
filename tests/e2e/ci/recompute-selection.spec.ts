/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * RECOMPUTE A SELECTION, end to end (openspec/changes/archive/2026-12-05-recompute-and-reindex-on-demand
 * task 1.3, REQ-RRD-001).
 *
 * A fixture schema materialises `total = price * 2`; four records are saved,
 * then the expression changes to `price * 3`, so three totals are stale and
 * the record with price 0 is not. On the tables page the schema's records are
 * selected and the Calculate mass action runs: the dialog opens on a dry run
 * (Updated 3, Unchanged 1) that writes nothing, and Apply stores the new
 * totals.
 *
 * @e2e computed-fields::an-officer-recomputes-the-deadlines-of-a-filtered-set
 * @e2e computed-fields::a-dry-run-writes-nothing
 *
 * HERMETIC BY CONSTRUCTION. The spec makes its own register, schema and
 * records, and afterAll removes them.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const TITLE = `Offertes ${RUN}`
const RECORDS = [
	{ title: 'Offerte A', price: 10 },
	{ title: 'Offerte B', price: 20 },
	{ title: 'Offerte C', price: 30 },
	{ title: 'Offerte D', price: 0 },
]

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const uuids: string[] = []

/**
 * The fixture schema, its materialised total multiplying price by `factor`.
 *
 * @param factor The multiplier.
 * @return The schema body.
 */
function schemaBody(factor: number): Record<string, unknown> {
	return {
		title: TITLE,
		slug: `offertes-${RUN}`,
		properties: {
			title: { type: 'string' },
			price: { type: 'number' },
			total: { type: 'number' },
		},
		configuration: {
			'x-openregister-calculations': {
				total: {
					type: 'number',
					materialise: true,
					expression: { mul: [{ prop: 'price' }, factor] },
				},
			},
		},
	}
}

/**
 * Close the support and set-up dialogs a fresh instance can open on load.
 *
 * @param page The page.
 */
async function clearDialogs(page: Page): Promise<void> {
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible().catch(() => false)) {
		await support
			.getByRole('button', { name: 'Close' })
			.click()
			.catch(() => {})
	}
	const setup = page.getByRole('dialog', { name: /Set up/ })
	if (await setup.isVisible().catch(() => false)) {
		await setup
			.getByRole('button', { name: 'Cancel' })
			.click()
			.catch(() => {})
	}
}

/**
 * Pick a register or schema in the tables page's search tab.
 *
 * @param page  The page.
 * @param index 0 for the register, 1 for the schema.
 * @param label The option to pick.
 */
async function pick(page: Page, index: number, label: string): Promise<void> {
	const select = page.locator('#tab-search-tab').getByRole('combobox').nth(index)
	await select.click()
	await page.keyboard.type(label)
	await page.getByRole('option', { name: label }).first().click()
}

/**
 * The stored total of each record, by title.
 *
 * @return The totals.
 */
async function totals(): Promise<Record<string, number>> {
	const response = await api.get(
		`${API}/objects/${registerId}/${schemaId}?_limit=10`,
	)
	const body = await response.json()
	return Object.fromEntries(
		(body.results as Array<{ title: string; total: number }>).map((o) => [
			o.title,
			Number(o.total),
		]),
	)
}

test.describe.configure({ mode: 'serial' })

test.describe('the calculated values of a selection are recomputed on demand', () => {
	// Wide enough for the Tables page to render a table beside its open filter
	// sidebar; at 1280px it falls back to stacked cards without a header row.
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

		const schema = await api.post(`${API}/schemas`, { data: schemaBody(2) })
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: TITLE,
				slug: `offertes-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		for (const record of RECORDS) {
			const created = await api.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: record },
			)
			expect(created.status(), await created.text()).toBe(201)
			const body = await created.json()
			uuids.push(String(body['@self']?.id ?? body.id))
		}

		// The expression changes after the records were saved: three totals go stale.
		const changed = await api.put(`${API}/schemas/${schemaId}`, {
			data: schemaBody(3),
		})
		expect(changed.status(), await changed.text()).toBe(200)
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

	test('the Calculate action previews three stale totals and stores them on Apply', async ({
		page,
	}) => {
		expect(await totals(), 'the totals are stale before the action').toEqual({
			'Offerte A': 20,
			'Offerte B': 40,
			'Offerte C': 60,
			'Offerte D': 0,
		})

		await page.goto('/index.php/apps/openregister/tables')
		await clearDialogs(page)
		await pick(page, 0, TITLE)
		await pick(page, 1, TITLE)
		await expect(page.locator('table tbody tr')).toHaveCount(RECORDS.length)

		await page
			.locator('table thead input[type=checkbox]')
			.first()
			.click({ force: true })
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByRole('menuitem', { name: 'Calculate' }).click()

		const dialog = page.getByTestId('bulk-recompute-dialog')
		await expect(dialog).toBeVisible()
		await expect(dialog.getByTestId('bulk-recompute-touched')).toHaveText('3')
		await expect(dialog.getByTestId('bulk-recompute-unchanged')).toHaveText('1')
		await expect(dialog.getByTestId('bulk-recompute-failed')).toHaveText('0')
		expect((await totals())['Offerte A'], 'the preview writes nothing').toBe(20)

		await dialog.getByTestId('bulk-recompute-apply').click()
		await expect(dialog.getByTestId('bulk-recompute-apply')).toHaveCount(0)
		await expect(dialog.getByTestId('bulk-recompute-touched')).toHaveText('3')

		expect(await totals()).toEqual({
			'Offerte A': 30,
			'Offerte B': 60,
			'Offerte C': 90,
			'Offerte D': 0,
		})
	})
})
