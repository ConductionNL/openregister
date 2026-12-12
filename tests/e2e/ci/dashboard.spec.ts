/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The app opens on a dashboard of registers, counts and activity (REQ-ADS-002), in a browser.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The component tests render the KPI cards from stubbed stores. They cannot
 * see that the cards show what the server counts, or that changing the date
 * range asks the server for that range and shows its events. So this spec
 * seeds two registers with five objects, opens the app's root route and
 * compares each card with the API it is drawn from, then picks "Last 30
 * days" and compares the Events card with the chart the page fetched.
 *
 * The instance is shared with the other specs, so the cards are compared with
 * the server's figures read at the same moment, not with fixed numbers; the
 * seed itself is asserted as a difference of exactly five objects.
 *
 * SELF-CLEANING. The registers, the schema and the objects are created under
 * a per-run slug and removed in `afterAll`.
 */
import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN_ID = `e2e${Date.now()}`
const JSON_HEADERS = { Accept: 'application/json', 'Content-Type': 'application/json' }

/** Create one entity over the API and return its id. */
async function create(request: APIRequestContext, url: string, data: Record<string, unknown>): Promise<string> {
	const resp = await request.post(url, { headers: JSON_HEADERS, data })
	expect(resp.status(), `POST ${url} is accepted`).toBeLessThan(300)
	return String((await resp.json()).id)
}

/** The instance's object total, as the dashboard's System Totals row states it. */
async function objectTotal(request: APIRequestContext): Promise<number> {
	const resp = await request.get(`${API}/dashboard`, { headers: { Accept: 'application/json' } })
	expect(resp.status()).toBe(200)
	const totals = (await resp.json()).registers.find((row: { title: string }) => row.title === 'System Totals')
	return Number(totals?.stats?.objects?.total ?? 0)
}

/** The number of rows a list endpoint answers. */
async function listCount(request: APIRequestContext, url: string): Promise<number> {
	const resp = await request.get(url, { headers: { Accept: 'application/json' } })
	expect(resp.status()).toBe(200)
	return (await resp.json()).results.length
}

/** The value of one KPI card, as a number. */
async function kpi(page: Page, label: string): Promise<number> {
	const value = page.locator('.kpi-card').filter({ has: page.locator('.kpi-label', { hasText: new RegExp(`^${label}$`) }) }).locator('.kpi-value')
	await expect(value).toBeVisible({ timeout: 30_000 })
	return Number((await value.innerText()).replace(/[^\d]/g, ''))
}

test.describe.configure({ mode: 'serial' })

test.describe('dashboard', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })
	test.setTimeout(120_000)

	let schemaId: string
	const registers: string[] = []
	const objects: Array<[string, string]> = []
	let before = 0

	test.beforeAll(async ({ request }) => {
		before = await objectTotal(request)
		schemaId = await create(request, `${API}/schemas`, {
			title: `Melding ${RUN_ID}`,
			slug: `${RUN_ID}-melding`,
			properties: { omschrijving: { type: 'string' } },
		})
		for (const [suffix, count] of [['noord', 3], ['zuid', 2]] as Array<[string, number]>) {
			const registerId = await create(request, `${API}/registers`, {
				title: `Meldingen ${suffix} ${RUN_ID}`,
				slug: `${RUN_ID}-${suffix}`,
				schemas: [Number(schemaId)],
			})
			registers.push(registerId)
			for (let i = 0; i < count; i++) {
				objects.push([registerId, await create(request, `${API}/objects/${registerId}/${schemaId}`, { omschrijving: `${suffix} ${i}` })])
			}
		}
	})

	test.afterAll(async ({ request }) => {
		for (const [registerId, id] of objects) {
			await request.delete(`${API}/objects/${registerId}/${schemaId}/${id}`)
		}
		for (const registerId of registers) {
			await request.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await request.delete(`${API}/schemas/${schemaId}`)
		}
	})

	// @e2e built-in-dashboards::a-user-opens-the-app
	test('the cards show the objects, registers and schemas the server counts', async ({ page, request }) => {
		const objectsNow = await objectTotal(request)
		expect(objectsNow - before, 'the five seeded objects are counted').toBe(5)
		const registerCount = await listCount(request, `${API}/registers?_limit=1000`)
		const schemaCount = await listCount(request, `${API}/schemas?_limit=1000`)

		await page.goto('/index.php/apps/openregister/', { waitUntil: 'domcontentloaded' })

		// The cards render before the totals arrive and fill in when they do,
		// so each is read until it settles rather than once.
		await expect.poll(() => kpi(page, 'Objects'), { message: 'the Objects card', timeout: 30_000 }).toBe(objectsNow)
		await expect.poll(() => kpi(page, 'Registers'), { message: 'the Registers card', timeout: 30_000 }).toBe(registerCount)
		await expect.poll(() => kpi(page, 'Schemas'), { message: 'the Schemas card', timeout: 30_000 }).toBe(schemaCount)
		await expect(page.locator('.kpi-card', { hasText: 'Objects' }).locator('.kpi-sub')).toHaveText(`across ${registerCount.toLocaleString()} registers`)
	})

	// @e2e built-in-dashboards::the-user-changes-the-date-range
	test('picking the last 30 days shows the events of the last 30 days, today included', async ({ page }) => {
		await page.goto('/index.php/apps/openregister/', { waitUntil: 'domcontentloaded' })
		const events = page.locator('.kpi-card').filter({ has: page.locator('.kpi-label', { hasText: /^Events$/ }) })
		await expect(events).toBeVisible({ timeout: 30_000 })

		// The range reloads every panel in one `/dashboard/panels` call, which
		// carries the chart under `auditTrailActions`; the single chart route is
		// accepted too, versioned (`/api/v1/...`) or not.
		const charted = page.waitForResponse((resp) => /\/api\/(v1\/)?dashboard\/(panels|charts\/audit-trail-actions)\b/.test(resp.url()) && resp.url().includes('from='))
		await events.getByRole('button').first().click()
		await page.getByRole('menuitem', { name: 'Last 30 days' }).click()

		const resp = await charted
		const url = new URL(resp.url())
		const from = String(url.searchParams.get('from'))
		const till = String(url.searchParams.get('till'))
		const days = (Date.parse(till) - Date.parse(from)) / 86_400_000
		expect(days, 'the range asked for is thirty days').toBe(30)
		expect(till, 'the range ends today').toBe(new Date().toISOString().slice(0, 10))

		const body = await resp.json()
		const chart = body.auditTrailActions?.data ?? body
		const sum = chart.series.reduce((total: number, s: { data: number[] }) => total + s.data.reduce((a, b) => a + (b || 0), 0), 0)
		expect(sum, 'the five creates of today are in the range').toBeGreaterThanOrEqual(5)
		await expect(events.locator('.kpi-value')).toHaveText(sum.toLocaleString())
	})

	// @e2e built-in-dashboards::a-count-not-read-yet-is-not-shown-as-zero
	test('while the totals are still being read the Objects and Events cards show a loading icon, not 0', async ({ page, request }) => {
		const objectsNow = await objectTotal(request)
		// Hold the System Totals read (GET /api/dashboard, with or without _totals)
		// until the charts have answered; the charts and panels pass straight through.
		let release: () => void = () => undefined
		const held = new Promise<void>((resolve) => { release = resolve })
		let heldOne = false
		await page.route(/\/api\/(v1\/)?dashboard(\?|$)/, async (route) => {
			heldOne = true
			await held
			await route.continue()
		})
		const panels = page.waitForResponse((resp) => /\/api\/(v1\/)?dashboard\/(panels|charts)\b/.test(resp.url()))

		await page.goto('/index.php/apps/openregister/', { waitUntil: 'domcontentloaded' })
		await panels
		await expect.poll(() => heldOne, { message: 'the totals read was sent and is held' }).toBe(true)

		for (const label of ['Objects', 'Events']) {
			const card = page.locator('.kpi-card').filter({ has: page.locator('.kpi-label', { hasText: new RegExp(`^${label}$`) }) })
			await expect(card, `the ${label} card is drawn`).toBeVisible({ timeout: 30_000 })
			await expect(card.locator('.loading-icon'), `GIVEN the charts answered, the ${label} card shows a loading icon`).toBeVisible()
			await expect(card.locator('span.kpi-value:not(.loading-icon)'), `and no number, so no 0 that reads as an answer`).toHaveCount(0)
		}

		release()
		const objects = page.locator('.kpi-card').filter({ has: page.locator('.kpi-label', { hasText: /^Objects$/ }) })
		await expect(objects.locator('.loading-icon'), 'the icon goes once the totals arrive').toHaveCount(0, { timeout: 30_000 })
		await expect.poll(() => kpi(page, 'Objects'), { message: 'then the Objects card shows the total' }).toBe(objectsNow)
	})

	// @e2e built-in-dashboards::without-the-parameter-the-answer-is-unchanged
	test('the dashboard page reads the full answer: System Totals, every register and the Orphaned Items', async ({ page }) => {
		const full = page.waitForResponse((resp) => /\/api\/(v1\/)?dashboard(\?|$)/.test(resp.url())
			&& !new URL(resp.url()).searchParams.has('_totals') && resp.request().method() === 'GET')
		await page.goto('/index.php/apps/openregister/', { waitUntil: 'domcontentloaded' })
		const resp = await full
		expect(resp.status()).toBe(200)
		const titles: string[] = (await resp.json()).registers.map((row: { title: string }) => row.title)
		expect(titles, 'the System Totals entry').toContain('System Totals')
		expect(titles, 'the Orphaned Items entry').toContain('Orphaned Items')
		for (const suffix of ['noord', 'zuid']) {
			expect(titles, `the seeded register ${suffix} has its own entry`).toContain(`Meldingen ${suffix} ${RUN_ID}`)
		}
	})

	// @e2e built-in-dashboards::the-registers-sidebar-reads-the-totals-only
	test('the Registers page reads the totals only and its sidebar shows them', async ({ page, request }) => {
		const objectsNow = await objectTotal(request)
		const totalsRead = page.waitForResponse((resp) => /\/api\/(v1\/)?dashboard(\?|$)/.test(resp.url())
			&& new URL(resp.url()).searchParams.get('_totals') === '1')
		await page.goto('/index.php/apps/openregister/registers', { waitUntil: 'domcontentloaded' })
		const resp = await totalsRead
		expect(resp.status()).toBe(200)
		const rows: Array<{ title: string, stats?: { objects?: { total?: number } } }> = (await resp.json()).registers
		expect(rows.map((row) => row.title).sort(), 'exactly the System Totals and Orphaned Items entries').toEqual(['Orphaned Items', 'System Totals'])
		const total = Number(rows.find((row) => row.title === 'System Totals')?.stats?.objects?.total ?? -1)
		expect(total).toBe(objectsNow)

		// The sidebar's Register totals section shows the same object total.
		const objectsBlock = page.locator('.cn-stats-block').filter({ has: page.locator('.cn-inner-heading', { hasText: /^Objects$/ }) }).first()
		await expect(objectsBlock.locator('.cn-stats-block__count-value'), 'the sidebar shows the object total').toHaveText(total.toLocaleString('en-US'), { timeout: 30_000 })
		const registers = page.locator('.cn-stats-block').filter({ has: page.locator('.cn-inner-heading', { hasText: /^Registers$/ }) }).first()
		const registerCount = await listCount(request, `${API}/registers?_limit=1000`)
		await expect(registers.locator('.cn-stats-block__count-value'), 'the sidebar shows the register count').toHaveText(registerCount.toLocaleString('en-US'))
	})
})
