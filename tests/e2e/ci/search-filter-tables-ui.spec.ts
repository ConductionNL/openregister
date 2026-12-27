import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ZOEKEN EN FILTEREN — what a reader sees on the Tables page and in the
 * Nextcloud header search.
 *
 * @e2e zoeken-filteren::full-text-search-across-all-string-properties
 * @e2e zoeken-filteren::case-insensitive-search
 * @e2e zoeken-filteren::a-user-sorts-on-a-column
 * @e2e zoeken-filteren::a-user-picks-the-columns
 * @e2e zoeken-filteren::single-field-sort-on-schema-property
 * @e2e zoeken-filteren::mixed-case-sorts-as-a-reader-expects
 * @e2e zoeken-filteren::objects-appear-in-nc-global-search
 *
 * The register, two schemas and every object are created through the API
 * under a per-run slug and removed in afterAll. Every assertion reads the
 * rows the browser shows, never the API response.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
// Letters only: a digit in the run id could match the integer probe below.
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const REGISTER_TITLE = `Zoeken register ${RUN}`
const MELDING_TITLE = `Meldingen ${RUN}`
const PUBLICATIE_TITLE = `Publicaties ${RUN}`
// An integer value no string column holds: a hit on it would mean integers are searched.
const PRIORITY_PROBE = 9137
const FILLERS = 24

let api: APIRequestContext
let registerId = ''
let meldingSchemaId = ''
let publicatieSchemaId = ''
const created: Array<{ schema: string; uuid: string }> = []
let lawaaiUuid = ''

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

/** Open the Tables page on one schema of the run's register. */
async function openTable(page: Page, schemaTitle: string): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	// The manifest mounts SearchIndex on /tables; a re-pointed route fails here
	// rather than in a column assertion further down.
	await expect(
		page.locator('[data-page-component="SearchIndex"]'),
	).toBeVisible({ timeout: 30_000 })
	await clearDialogs(page)
	await pick(page, 0, REGISTER_TITLE)
	await pick(page, 1, schemaTitle)
	await expect(page.locator('table tbody tr').first()).toBeVisible({
		timeout: 30_000,
	})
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

/** Type a term in the sidebar search box and wait for the list request it sends. */
async function search(page: Page, schemaId: string, term: string): Promise<void> {
	const listUrl = new RegExp(`/api/(v1/)?objects/${registerId}/${schemaId}\\b`)
	const sent = page.waitForRequest(
		(req) =>
			listUrl.test(req.url())
			&& decodeURIComponent(req.url().replace(/\+/g, ' ')).includes(term),
	)
	const box = page.locator('#tab-search-tab').getByPlaceholder('Type to search...')
	await box.fill(term)
	await sent
}

test.describe.configure({ mode: 'serial' })

test.describe('zoeken en filteren on the Tables page', () => {
	// Wide enough for the Tables page to render a table beside its open filter sidebar.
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

		const melding = await api.post(`${API}/schemas`, {
			data: {
				title: MELDING_TITLE,
				slug: `meldingen-${RUN}`,
				properties: {
					title: { type: 'string' },
					description: { type: 'string' },
					location: { type: 'string' },
					aangemaakt: { type: 'string' },
					priority: { type: 'integer' },
				},
			},
		})
		expect(melding.status(), await melding.text()).toBe(201)
		meldingSchemaId = String((await melding.json()).id)

		const publicatie = await api.post(`${API}/schemas`, {
			data: {
				title: PUBLICATIE_TITLE,
				slug: `publicaties-${RUN}`,
				properties: { title: { type: 'string' } },
			},
		})
		expect(publicatie.status(), await publicatie.text()).toBe(201)
		publicatieSchemaId = String((await publicatie.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `zoeken-${RUN}`,
				schemas: [Number(meldingSchemaId), Number(publicatieSchemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const make = async (
			schemaId: string,
			data: Record<string, unknown>,
		): Promise<string> => {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data,
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			const uuid = String(body['@self']?.id ?? body.id)
			created.push({ schema: schemaId, uuid })
			return uuid
		}

		lawaaiUuid = await make(meldingSchemaId, {
			title: `Geluidsoverlast ${RUN}`,
			description: 'Buren maken veel lawaai na middernacht',
			location: 'Zuid',
			aangemaakt: 'a-00',
			priority: PRIORITY_PROBE,
		})
		await make(meldingSchemaId, {
			title: 'Geluidsoverlast in Het Centrum',
			description: 'Muziek op het plein',
			location: 'Centrum',
			aangemaakt: 'a-01',
			priority: 2,
		})
		for (let i = 2; i < FILLERS + 2; i++) {
			await make(meldingSchemaId, {
				title: `Melding ${String(i).padStart(2, '0')}`,
				description: 'Losse stoeptegel',
				location: 'Noord',
				aangemaakt: `a-${String(i).padStart(2, '0')}`,
				priority: 1,
			})
		}
		for (const title of ['Zienswijze', 'aanvraag', 'Besluit']) {
			await make(publicatieSchemaId, { title })
		}
	})

	test.afterAll(async () => {
		for (const { schema, uuid } of created) {
			await api.delete(`${API}/objects/${registerId}/${schema}/${uuid}`)
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		for (const id of [meldingSchemaId, publicatieSchemaId]) {
			if (id) {
				await api.delete(`${API}/schemas/${id}`)
			}
		}
		await api.dispose()
	})

	test('a word in the description finds the melding, an integer value finds nothing', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::full-text-search-across-all-string-properties
		await openTable(page, MELDING_TITLE)

		await search(page, meldingSchemaId, 'lawaai')
		await expect
			.poll(() => shownColumn(page, 'title'))
			.toEqual([`Geluidsoverlast ${RUN}`])

		// The priority column holds 9137 on that very melding; integers are not searched.
		await search(page, meldingSchemaId, String(PRIORITY_PROBE))
		await expect(page.locator('table tbody tr')).toHaveCount(0)
	})

	test('a lower-case search finds a title written with capitals', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::case-insensitive-search
		await openTable(page, MELDING_TITLE)

		await search(page, meldingSchemaId, 'het centrum')
		await expect
			.poll(() => shownColumn(page, 'title'))
			.toEqual(['Geluidsoverlast in Het Centrum'])
	})

	test('two clicks on the aangemaakt header sort descending, and page two continues the order', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::a-user-sorts-on-a-column
		// @e2e zoeken-filteren::single-field-sort-on-schema-property
		await openTable(page, MELDING_TITLE)

		const header = page.locator('table thead th', { hasText: 'aangemaakt' })
		const listUrl = new RegExp(
			`/api/(v1/)?objects/${registerId}/${meldingSchemaId}\\b`,
		)
		await header.click()
		const descending = page.waitForRequest(
			(req) =>
				listUrl.test(req.url())
				&& decodeURIComponent(req.url()).includes('"aangemaakt":"desc"'),
		)
		await header.click()
		await descending

		const all = Array.from(
			{ length: FILLERS + 2 },
			(_, i) => `a-${String(i).padStart(2, '0')}`,
		).reverse()
		const firstPage = await (async () => {
			await expect
				.poll(async () => (await shownColumn(page, 'aangemaakt'))[0])
				.toBe(all[0])
			return shownColumn(page, 'aangemaakt')
		})()
		expect(firstPage.length, 'more than one page of meldingen').toBeLessThan(
			all.length,
		)
		expect(firstPage).toEqual(all.slice(0, firstPage.length))

		await expect(page.getByText('Page 1 of 2')).toBeVisible()
		await page.getByRole('button', { name: 'Next', exact: true }).click()
		await expect(page.getByText('Page 2 of 2')).toBeVisible()
		await expect
			.poll(async () => (await shownColumn(page, 'aangemaakt'))[0])
			.toBe(all[firstPage.length])
		const secondPage = await shownColumn(page, 'aangemaakt')
		expect(secondPage).toEqual(
			all.slice(firstPage.length, firstPage.length + secondPage.length),
		)
	})

	test('a user turns a column on and another off in the sidebar, and the choice survives a reload', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::a-user-picks-the-columns
		await openTable(page, MELDING_TITLE)
		const headers = async (): Promise<string[]> =>
			(await page.locator('table thead th').allInnerTexts()).map((name) =>
				name.trim(),
			)

		await page.getByRole('tab', { name: 'Columns' }).click()
		const panel = page.locator('#tab-columns-tab')
		const priority = panel.getByRole('checkbox', {
			name: 'priority',
			exact: true,
		})
		const description = panel.getByRole('checkbox', {
			name: 'description',
			exact: true,
		})

		await priority.check({ force: true })
		await expect
			.poll(headers, 'turning priority on adds its column')
			.toContain('priority')
		await description.uncheck({ force: true })
		await expect
			.poll(headers, 'turning description off removes its column')
			.not.toContain('description')
		expect(await headers()).toContain('priority')

		await page.reload()
		await clearDialogs(page)
		await pick(page, 0, REGISTER_TITLE)
		await pick(page, 1, MELDING_TITLE)
		await expect(page.locator('table tbody tr').first()).toBeVisible({
			timeout: 30_000,
		})
		await expect
			.poll(headers, 'the choice is kept for the schema')
			.toContain('priority')
		expect(await headers()).not.toContain('description')
	})

	test('titles in mixed case sort the way a reader expects', async ({ page }) => {
		// @e2e zoeken-filteren::mixed-case-sorts-as-a-reader-expects
		await openTable(page, PUBLICATIE_TITLE)

		await page.locator('table thead th', { hasText: 'title' }).click()
		await expect
			.poll(() => shownColumn(page, 'title'))
			.toEqual(['aanvraag', 'Besluit', 'Zienswijze'])
	})

	test('the header search lists the melding under Open Register and opens it', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::objects-appear-in-nc-global-search
		await page.goto('/index.php/apps/openregister/')
		await clearDialogs(page)

		await page.locator('.unified-search-input__button').click()
		const box = page.locator('[data-cy-unified-search-input]')
		await expect(box).toBeVisible()
		await box.fill(`Geluidsoverlast ${RUN}`)

		const hit = page.locator(`a[href*="${lawaaiUuid}"]`).first()
		await expect(hit).toBeVisible({ timeout: 30_000 })
		await expect(hit).toContainText(`Geluidsoverlast ${RUN}`)

		await hit.click()
		await expect(page).toHaveURL(new RegExp(lawaaiUuid))
	})
})
