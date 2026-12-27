import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A BSN field in the record form refuses the two values the elfproef alone
 * would let through: the all-zero BSN, and a number longer than nine digits
 * (which a lenient validator could left-trim or pad into a valid one).
 *
 * @e2e format-validators::all-zero-bsn-is-rejected
 * @e2e format-validators::over-length-numeric-input-is-rejected
 *
 * HERMETIC BY CONSTRUCTION. It creates its own register, schema and record and
 * removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const TITLE = `Inwoner ${RUN}`
// A fictitious BSN that passes the elfproef.
const VALID_BSN = '123456782'

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let uuid = ''

/** The stored record, as the API reads it. */
async function stored(): Promise<Record<string, any>> {
	const res = await api.get(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
	expect(res.ok(), await res.text()).toBeTruthy()
	return res.json()
}

/** Open the record's page and its edit dialog. */
async function openEditDialog(page: Page): Promise<Locator> {
	await page.goto(
		`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${uuid}`,
	)
	await page.getByRole('button', { name: 'Actions' }).last().click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const dialog = page.getByRole('dialog', { name: new RegExp(TITLE) })
	await expect(dialog.getByRole('tab', { name: 'Properties' })).toBeVisible({
		timeout: 30_000,
	})
	await expect(
		dialog
			.locator('tr')
			.filter({ has: page.locator('span[title="Property: naam"]') }),
	).toContainText(TITLE)
	await page.waitForLoadState('domcontentloaded')
	return dialog
}

/** Type a value into the BSN row, save, and expect the refusal on screen. */
async function saveRefused(
	page: Page,
	dialog: Locator,
	value: string,
): Promise<void> {
	const row = dialog
		.locator('tr')
		.filter({ has: page.locator('span[title="Property: bsn"]') })
	await row.click()
	const input = row.locator('.value-cell input')
	await expect(input).toHaveValue(VALID_BSN)
	await input.fill(value)

	const refused = page.waitForResponse(
		(res) => res.request().method() === 'PUT' && res.url().includes(uuid),
	)
	await dialog.getByRole('button', { name: 'Save' }).click()
	expect((await refused).status()).toBe(400)
	const message = dialog.getByTestId('view-object-save-error')
	await expect(message).toBeVisible()
	await expect(message).toContainText('bsn')
	await expect(dialog).toBeVisible()
	expect((await stored()).bsn, 'nothing was stored').toBe(VALID_BSN)
}

test.describe.configure({ mode: 'serial' })

test.describe('a BSN field refuses what the elfproef alone would pass', () => {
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
				title: `Inwoners ${RUN}`,
				slug: `inwoners-${RUN}`,
				properties: {
					naam: { type: 'string' },
					bsn: { type: 'string', format: 'bsn' },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Inwonerregister ${RUN}`,
				slug: `inwonerregister-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
		const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { naam: TITLE, bsn: VALID_BSN },
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		uuid = String(body['@self']?.id ?? body.id)
	})

	test.afterAll(async () => {
		if (uuid !== '')
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		if (registerId !== '') await api.delete(`${API}/registers/${registerId}`)
		if (schemaId !== '') await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	test('the all-zero BSN is refused with a message naming the field', async ({
		page,
	}) => {
		await saveRefused(page, await openEditDialog(page), '000000000')
	})

	test('a ten-digit number is refused, not trimmed into a valid BSN', async ({
		page,
	}) => {
		// 1234567820 starts with the valid 123456782: trimming or a prefix match would accept it.
		await saveRefused(page, await openEditDialog(page), '1234567820')
	})
})
