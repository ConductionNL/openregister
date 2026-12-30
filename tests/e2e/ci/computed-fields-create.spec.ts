/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A SAVE-TIME COMPUTED VALUE IS DERIVED AND STORED ON CREATE, from the Add Item dialog
 * (openspec/specs/computed-fields, requirement "Computed Fields in the UI").
 *
 * A fixture schema materialises `total = price * 2`. On the tables page the
 * Add Item dialog creates a record with `price` 12 and no total; the stored
 * total must be 24 and the table row must show it.
 *
 * @e2e computed-fields::compute-and-persist-value-on-object-creation
 *
 * HERMETIC BY CONSTRUCTION. The spec makes its own register, schema and
 * record, and afterAll removes them.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const TITLE = `Offertetotaal ${RUN}`

let api: APIRequestContext
let registerId = ''
let schemaId = ''

/**
 * Close the dialogs a fresh instance can open on load or after the first search.
 *
 * @param page The page.
 */
async function clearDialogs(page: Page): Promise<void> {
	for (const selector of [
		'[data-testid-modal="cn-support-dialog"]',
		'[data-testid-modal="cn-wizard-dialog"]',
	]) {
		const dialog = page.locator(selector)
		if (await dialog.isVisible().catch(() => false)) {
			await dialog
				.getByRole('button', { name: /Close|Cancel|Skip/ })
				.first()
				.click()
				.catch(() => page.keyboard.press('Escape'))
		}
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
	const option = page.getByRole('option', { name: label }).first()
	// The option list fills asynchronously on a cold instance: retype until it shows.
	await expect(async () => {
		await clearDialogs(page)
		await select.click()
		await page.keyboard.press('Control+A')
		await page.keyboard.type(label)
		await expect(option).toBeVisible({ timeout: 3000 })
	}).toPass({ timeout: 20_000 })
	await option.click()
}

test.describe.configure({ mode: 'serial' })

test.describe('a save-time computed value is derived and stored on create', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })
	test.setTimeout(90_000)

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
				title: TITLE,
				slug: `offertetotaal-${RUN}`,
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
							expression: { mul: [{ prop: 'price' }, 2] },
						},
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: TITLE,
				slug: `offertetotaal-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
	})

	test.afterAll(async () => {
		const list = await api.get(`${API}/objects/${registerId}/${schemaId}`)
		for (const o of (await list.json()).results ?? []) {
			await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${o['@self']?.id ?? o.id}`,
			)
		}
		if (registerId) await api.delete(`${API}/registers/${registerId}`)
		if (schemaId) await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	test('creating a record with only a price stores and shows the doubled total', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/openregister/tables')
		await clearDialogs(page)
		await pick(page, 0, TITLE)
		await clearDialogs(page)
		await pick(page, 1, TITLE)
		await clearDialogs(page)

		await page.getByRole('button', { name: /^Add / }).first().click()
		const dialog = page.getByRole('dialog').last()
		// The price value is a cell that turns into an input on click.
		await dialog.getByText('0', { exact: true }).first().click()
		await dialog.locator('input[type=number]').first().fill('12')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await clearDialogs(page)

		const row = page.locator('table tbody tr').first()
		await expect(row).toContainText('24')

		const list = await api.get(`${API}/objects/${registerId}/${schemaId}`)
		const results = (await list.json()).results
		expect(results).toHaveLength(1)
		expect(Number(results[0].total), 'the stored total is price * 2').toBe(24)
	})
})
