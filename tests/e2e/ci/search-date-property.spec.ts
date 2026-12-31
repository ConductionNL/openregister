/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ZOEKEN EN FILTEREN — a search rule a reader meets on the Tables page
 * (openspec/specs/zoeken-filteren, requirement "Full-text search across
 * object properties").
 *
 * @e2e zoeken-filteren::date-formatted-string-properties-excluded-from-text-search
 *
 * The register, both schemas and every object are made through the API under
 * a per-run slug and removed in afterAll. Every assertion reads the rows the
 * browser shows, never the API response.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
// Letters only, so the run id can never match the year probe below.
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const REGISTER_TITLE = `Zoeken union ${RUN}`
const MELDING_TITLE = `Meldingen ${RUN}`
// A year that appears only inside a date-formatted property.
const YEAR_PROBE = '2026'

let api: APIRequestContext
let registerId = ''
let meldingSchemaId = ''
const created: Array<{ schema: string; uuid: string }> = []

/** Close the first-time setup wizard and the support dialog when either opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	if (await wizard.isVisible({ timeout: 3_000 }).catch(() => false)) {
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

/** Open the Tables page on the run's register with one schema picked. */
async function openTable(page: Page, schemaTitle: string): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, REGISTER_TITLE)
	await pick(page, 1, schemaTitle)
	await expect(page.locator('table tbody tr').first()).toBeVisible({
		timeout: 30_000,
	})
}

/** Every row the table shows, as one text line each. */
async function shownRows(page: Page): Promise<string[]> {
	return (await page.locator('table tbody tr').allInnerTexts()).map((row) =>
		row.replace(/\s+/g, ' ').trim(),
	)
}

/** Type a term in the sidebar search box and wait for the list request that carries it. */
async function search(page: Page, term: string): Promise<void> {
	const listUrl = new RegExp(`/api/(v1/)?objects/${registerId}/`)
	const sent = page.waitForRequest(
		(req) =>
			listUrl.test(req.url())
			&& decodeURIComponent(req.url().replace(/\+/g, ' ')).includes(term),
	)
	await page
		.locator('#tab-search-tab')
		.getByPlaceholder('Type to search...')
		.fill(term)
	await sent
}

test.describe.configure({ mode: 'serial' })

test.describe('zoeken en filteren: a date property', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const melding = await api.post(`${API}/schemas`, {
			data: {
				title: MELDING_TITLE,
				slug: `meldingen-${RUN}`,
				properties: {
					title: { type: 'string' },
					aanmaakdatum: { type: 'string', format: 'date' },
				},
			},
		})
		expect(melding.status(), await melding.text()).toBe(201)
		meldingSchemaId = String((await melding.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `datum-${RUN}`,
				schemas: [Number(meldingSchemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const make = async (
			schemaId: string,
			data: Record<string, unknown>,
		): Promise<void> => {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data,
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			created.push({
				schema: schemaId,
				uuid: String(body['@self']?.id ?? body.id),
			})
		}
		await make(meldingSchemaId, {
			title: `Centrumoverlast ${RUN}`,
			aanmaakdatum: `${YEAR_PROBE}-03-01`,
		})
	})

	test.afterAll(async () => {
		for (const { schema, uuid } of created) {
			await api.delete(`${API}/objects/${registerId}/${schema}/${uuid}`)
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (meldingSchemaId) {
			await api.delete(`${API}/schemas/${meldingSchemaId}`)
		}
		await api.dispose()
	})

	test('a year that sits only in a date property finds nothing, a word in the title still does', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::date-formatted-string-properties-excluded-from-text-search
		await openTable(page, MELDING_TITLE)
		// The date cell shows the day, so the object with the date property is on the page.
		await expect(page.locator('table tbody')).toContainText('March 1')

		await search(page, YEAR_PROBE)
		await expect(page.locator('table tbody tr')).toHaveCount(0)

		await search(page, 'centrumoverlast')
		await expect.poll(async () => (await shownRows(page)).length).toBe(1)
		expect((await shownRows(page))[0]).toContain(`Centrumoverlast ${RUN}`)
	})
})
