import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * FACETING CONFIGURATION — choosing a filter in the Tables page sidebar recounts
 * the other facets over the objects that are left.
 *
 * @e2e faceting-configuration::facet-counts-change-when-filters-change
 *
 * 18 meldingen (6 per status; per status 2 in wijk centrum and 4 in noord).
 * Choosing status nieuw must leave the wijk filter offering centrum (2) and
 * noord (4), not the collection-wide centrum (6) and noord (12). Red when
 * MagicFacetHandler::getSimpleFacets ignores the applied status filter
 * (checked by mutation). Every assertion reads what the browser shows: the
 * options of the wijk select and the table footer. The objects are created
 * one after the other, because SQLite answers a parallel burst of writes
 * with 503; the facets themselves need PostgreSQL (SQLite has no
 * information_schema, so the facet buckets come back empty).
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const REGISTER_TITLE = `Facetten herteld ${RUN}`
const SCHEMA_TITLE = `Meldingen herteld ${RUN}`
const STATUSES = ['nieuw', 'in_behandeling', 'afgehandeld']
const PER_STATUS = 6

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const created: string[] = []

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

/** The sidebar select at one position: 0 register, 1 schema, 2 the status facet. */
function select(page: Page, index: number) {
	return page.locator('#tab-search-tab').getByRole('combobox').nth(index)
}

const STATUS = 2
const WIJK = 3

/** Pick one option in a sidebar select by typing its label. */
async function pick(page: Page, index: number, label: string): Promise<void> {
	await select(page, index).click()
	await page.keyboard.type(label)
	await page.getByRole('option', { name: label }).first().click()
	await page.keyboard.press('Escape')
}

/** The labels a select offers, whitespace-normalised, read with the dropdown open. */
async function optionsOf(page: Page, index: number): Promise<string[]> {
	await select(page, index).click()
	const options = page.getByRole('option')
	await expect(options.first()).toBeVisible()
	const labels = (await options.allTextContents()).map((text) =>
		text.replace(/\s+/g, ' ').trim(),
	)
	await page.keyboard.press('Escape')
	return labels
}

/** Open the Tables page on the run's schema and wait for the first page and its facet. */
async function openTable(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, REGISTER_TITLE)
	await pick(page, 1, SCHEMA_TITLE)
	await expect(page.locator('table tbody tr').first()).toBeVisible({
		timeout: 30_000,
	})
	await expect(select(page, STATUS)).toBeVisible()
}

/** Wait for the list request that carries a filter, then for the table to settle. */
async function choose(
	page: Page,
	index: number,
	optionText: RegExp,
	param: string,
): Promise<void> {
	const listUrl = new RegExp(`/api/(v1/)?objects/${registerId}/${schemaId}\\b`)
	const sent = page.waitForResponse(
		(res) =>
			listUrl.test(res.url()) && decodeURIComponent(res.url()).includes(param),
	)
	await select(page, index).click()
	await page.getByRole('option').filter({ hasText: optionText }).click()
	await sent
	await page.keyboard.press('Escape')
}

test.describe.configure({ mode: 'serial' })

test.describe('facet recount on the Tables page', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })
	test.setTimeout(150_000)

	test.beforeAll(async () => {
		test.setTimeout(240_000)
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
				slug: `meldingen-herteld-${RUN}`,
				properties: {
					title: { type: 'string' },
					status: { type: 'string', facetable: true },
					wijk: { type: 'string', facetable: true },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `facetten-herteld-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		for (const status of STATUSES) {
			for (let i = 0; i < PER_STATUS; i++) {
				const res = await api.post(
					`${API}/objects/${registerId}/${schemaId}`,
					{
						data: {
							title: `Melding ${status} ${i}`,
							status,
							wijk: i < 2 ? 'centrum' : 'noord',
						},
					},
				)
				expect(res.status(), await res.text()).toBe(201)
				const body = await res.json()
				created.push(String(body['@self']?.id ?? body.id))
			}
		}
	})

	test.afterAll(async () => {
		for (const uuid of created) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) await api.delete(`${API}/registers/${registerId}`)
		if (schemaId) await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	test('choosing status nieuw recounts the wijk filter to the 6 meldingen left', async ({
		page,
	}) => {
		// @e2e faceting-configuration::facet-counts-change-when-filters-change
		await openTable(page)
		expect(await optionsOf(page, WIJK)).toEqual(
			expect.arrayContaining(['centrum (6)', 'noord (12)']),
		)

		await choose(page, STATUS, /^\s*nieuw/, 'status')
		await expect(
			page.getByText(`Showing ${PER_STATUS} of ${PER_STATUS}`),
		).toBeVisible()
		await expect
			.poll(
				() => optionsOf(page, WIJK),
				'the wijk counts cover only the 6 nieuw',
			)
			.toEqual(expect.arrayContaining(['centrum (2)', 'noord (4)']))
	})
})
