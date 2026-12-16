import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ZOEKEN EN FILTEREN — the scope a reader chooses in the Tables page sidebar:
 * which register and which schema the list reads, and a property filter that
 * matches its value exactly. (A search over two schemas at once is not offered
 * here: the page reads the first chosen schema, so that scenario stays with Newman.)
 *
 * @e2e zoeken-filteren::filter-by-register-and-schema
 * @e2e zoeken-filteren::exact-match-filter-on-a-string-property
 *
 * Two registers, three schemas and every object are created through the API
 * under a per-run slug and removed in afterAll. Every assertion reads the
 * rows the browser shows, never the API response.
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
const ZAKEN_TITLE = `Zaken register ${RUN}`
const ANDER_TITLE = `Ander register ${RUN}`
const MELDING_TITLE = `Meldingen scope ${RUN}`
const VERGUNNING_TITLE = `Vergunningen scope ${RUN}`
const ARCHIEF_TITLE = `Archief scope ${RUN}`

// Meldingen: the status filter must pick 'open' alone, not the two statuses that contain it.
const MELDINGEN = [
	{ title: `Overlast centrum ${RUN}`, status: 'open' },
	{ title: `Losse tegel noord ${RUN}`, status: 'open' },
	{ title: `Kapotte lamp noord ${RUN}`, status: 'open' },
	{ title: `Zwerfvuil noord ${RUN}`, status: 'heropend' },
	{ title: `Graffiti noord ${RUN}`, status: 'heropend' },
	{ title: `Stank noord ${RUN}`, status: 'open extern' },
	{ title: `Fietswrak noord ${RUN}`, status: 'open extern' },
]
const VERGUNNINGEN = [
	{ title: `Terras centrum ${RUN}`, status: 'verleend' },
	{ title: `Dakkapel noord ${RUN}`, status: 'verleend' },
]
// Another register holds a 'centrum' object too: it must never show in the zaken register.
const ARCHIEF = [{ title: `Archiefstuk centrum ${RUN}`, status: 'open' }]

let api: APIRequestContext
let zakenId = ''
let anderId = ''
let meldingSchemaId = ''
let vergunningSchemaId = ''
let archiefSchemaId = ''
const created: Array<{ register: string; schema: string; uuid: string }> = []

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

/** The sidebar select at one position: 0 register, 1 schema, then one per facetable property. */
function select(page: Page, index: number) {
	return page.locator('#tab-search-tab').getByRole('combobox').nth(index)
}

/** Pick one option in a sidebar select by typing its label; the schema options load after the register is picked. */
async function pick(page: Page, index: number, label: string): Promise<void> {
	const option = page.getByRole('option', { name: label }).first()
	await expect
		.poll(
			async () => {
				await select(page, index).click()
				await page.keyboard.type(label)
				if (await option.isVisible({ timeout: 3_000 }).catch(() => false))
					return true
				await page.keyboard.press('Escape')
				await select(page, index)
					.locator('input')
					.fill('')
					.catch(() => {})
				return false
			},
			{ timeout: 30_000 },
		)
		.toBe(true)
	await option.click()
	await page.keyboard.press('Escape')
}

/** The cells of one column, in the order they are shown. */
async function shownColumn(page: Page, column: string): Promise<string[]> {
	const names = (await page.locator('table thead th').allInnerTexts()).map(
		(name) => name.trim(),
	)
	const index = names.indexOf(column) + 1
	expect(
		index,
		`the table has a ${column} column (${names.join(', ')})`,
	).toBeGreaterThan(0)
	// The first cell of a row also carries the read-state marker ("Unread"): the value is its last line.
	return (
		await page.locator(`table tbody tr td:nth-child(${index})`).allInnerTexts()
	).map(
		(cell) =>
			cell
				.split('\n')
				.map((line) => line.trim())
				.filter((line) => line !== '')
				.pop() ?? '',
	)
}

/** The shown titles as a sorted list, so the default order does not matter. */
async function shownTitles(page: Page): Promise<string[]> {
	return (await shownColumn(page, 'title')).sort()
}

/** Open the Tables page and choose a register and one of its schemas. */
async function openTable(
	page: Page,
	registerTitle: string,
	schemaTitles: string[],
): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, registerTitle)
	for (const title of schemaTitles) {
		await pick(page, 1, title)
	}
	await expect(page.locator('table tbody tr').first()).toBeVisible({
		timeout: 30_000,
	})
}

test.describe.configure({ mode: 'serial' })

test.describe('the scope of the Tables page list', () => {
	// Wide enough for the Tables page to render a table beside its open filter sidebar.
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		test.setTimeout(120_000)
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const schema = async (title: string, slug: string): Promise<string> => {
			const res = await api.post(`${API}/schemas`, {
				data: {
					title,
					slug: `${slug}-${RUN}`,
					properties: {
						title: { type: 'string' },
						// An enum: the column header offers each value as its own choice.
						status: {
							type: 'string',
							enum: ['open', 'heropend', 'open extern', 'verleend'],
						},
					},
				},
			})
			expect(res.status(), await res.text()).toBe(201)
			return String((await res.json()).id)
		}
		meldingSchemaId = await schema(MELDING_TITLE, 'meldingen-scope')
		vergunningSchemaId = await schema(VERGUNNING_TITLE, 'vergunningen-scope')
		archiefSchemaId = await schema(ARCHIEF_TITLE, 'archief-scope')

		const register = async (
			title: string,
			slug: string,
			schemas: string[],
		): Promise<string> => {
			const res = await api.post(`${API}/registers`, {
				data: {
					title,
					slug: `${slug}-${RUN}`,
					schemas: schemas.map(Number),
				},
			})
			expect(res.status(), await res.text()).toBe(201)
			return String((await res.json()).id)
		}
		zakenId = await register(ZAKEN_TITLE, 'zaken-scope', [
			meldingSchemaId,
			vergunningSchemaId,
		])
		anderId = await register(ANDER_TITLE, 'ander-scope', [archiefSchemaId])

		const make = async (
			registerId: string,
			schemaId: string,
			data: Record<string, unknown>,
		): Promise<void> => {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data,
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			created.push({
				register: registerId,
				schema: schemaId,
				uuid: String(body['@self']?.id ?? body.id),
			})
		}
		for (const row of MELDINGEN) await make(zakenId, meldingSchemaId, row)
		for (const row of VERGUNNINGEN) await make(zakenId, vergunningSchemaId, row)
		for (const row of ARCHIEF) await make(anderId, archiefSchemaId, row)
	})

	test.afterAll(async () => {
		for (const { register, schema, uuid } of created) {
			await api.delete(`${API}/objects/${register}/${schema}/${uuid}`)
		}
		for (const id of [zakenId, anderId]) {
			if (id) await api.delete(`${API}/registers/${id}`)
		}
		for (const id of [meldingSchemaId, vergunningSchemaId, archiefSchemaId]) {
			if (id) await api.delete(`${API}/schemas/${id}`)
		}
		await api.dispose()
	})

	test("a register and one schema list only that schema's objects", async ({
		page,
	}) => {
		// @e2e zoeken-filteren::filter-by-register-and-schema
		await openTable(page, ZAKEN_TITLE, [VERGUNNING_TITLE])
		await expect
			.poll(() => shownTitles(page))
			.toEqual(VERGUNNINGEN.map((row) => row.title).sort())

		// The other register lists its own schema's object and nothing of the zaken register.
		await openTable(page, ANDER_TITLE, [ARCHIEF_TITLE])
		await expect
			.poll(() => shownTitles(page))
			.toEqual(ARCHIEF.map((row) => row.title).sort())
	})

	test('the status filter open lists the open meldingen, not heropend or open extern', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::exact-match-filter-on-a-string-property
		await openTable(page, ZAKEN_TITLE, [MELDING_TITLE])
		const listUrl = new RegExp(
			`/api/(v1/)?objects/${zakenId}/${meldingSchemaId}\\b`,
		)
		await page
			.locator('table thead th', { hasText: 'status' })
			.getByTestId('cn-table-header-filter')
			.click()
		const popover = page.getByTestId('cn-column-filter')
		await expect(popover).toBeVisible()
		await popover
			.getByTestId('cn-column-filter-option')
			.and(page.getByRole('checkbox', { name: 'open', exact: true }))
			.check()
		const sent = page.waitForResponse(
			(res) =>
				listUrl.test(res.url())
				&& decodeURIComponent(res.url()).includes('status'),
		)
		await popover.getByTestId('cn-column-filter-apply').click()
		await sent

		await expect
			.poll(() => shownColumn(page, 'status'))
			.toEqual(['open', 'open', 'open'])
		await expect
			.poll(() => shownTitles(page))
			.toEqual(
				MELDINGEN.filter((row) => row.status === 'open')
					.map((row) => row.title)
					.sort(),
			)
	})
})
