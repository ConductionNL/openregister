/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A COMPUTED VALUE FOLLOWS ITS SOURCE ACROSS A SAVE, in the object editor
 * (openspec/specs/computed-fields, requirement "Computed Fields in the UI").
 *
 * A fixture schema materialises `total = price * 2`. On the tables page the
 * record's edit dialog changes `price` from 10 to 15 and saves; the stored
 * total must become 30 and the table row must show it without a reload.
 *
 * @e2e computed-fields::computed-field-updates-after-save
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
const TITLE = `Verdubbelaar ${RUN}`

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let uuid = ''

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

/**
 * The stored total of the fixture record.
 *
 * @return The total.
 */
async function storedTotal(): Promise<number> {
	const response = await api.get(
		`${API}/objects/${registerId}/${schemaId}/${uuid}`,
	)
	return Number((await response.json()).total)
}

test.describe.configure({ mode: 'serial' })

test.describe('a computed value follows its source across a save', () => {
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
				slug: `verdubbelaar-${RUN}`,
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
				slug: `verdubbelaar-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: 'Offerte', price: 10 },
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		uuid = String(body['@self']?.id ?? body.id)
	})

	test.afterAll(async () => {
		if (uuid) {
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

	test('saving a new price recomputes the total and the table shows it', async ({
		page,
	}) => {
		expect(await storedTotal(), 'the total is derived on create').toBe(20)

		await page.goto('/index.php/apps/openregister/tables')
		await clearDialogs(page)
		await pick(page, 0, TITLE)
		await clearDialogs(page)
		await pick(page, 1, TITLE)
		await clearDialogs(page)

		const row = page.locator('table tbody tr').first()
		await expect(row).toContainText('20')

		await row.locator('button').last().click()
		await page.getByRole('menuitem', { name: 'Edit' }).click()

		const dialog = page.getByRole('dialog').last()
		const input = dialog.locator('input[type=number]')
		// The dialog's own message says "Please try again" when the database is busy
		// (a single-file SQLite instance under load): a person would press Save again.
		await expect(async () => {
			// A failed save puts the form back to the stored values, so key the price in again.
			if (!(await input.isVisible())) {
				await dialog.getByText('10', { exact: true }).click()
			}
			await input.fill('15')
			await dialog.getByRole('button', { name: 'Save' }).click()
			expect(
				await storedTotal(),
				'the stored total follows the new price',
			).toBe(30)
		}).toPass({ timeout: 30_000, intervals: [1500] })
		await clearDialogs(page)
		await expect(page.locator('table tbody tr').first()).toContainText('30')
		await expect(page.locator('table tbody tr').first()).not.toContainText('20')
	})
})
