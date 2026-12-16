import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SAVED VIEW PRESENTATION PICKER — a view shown as a board or a calendar.
 *
 * @e2e saved-view-presentation-picker::a-board-saved-through-the-form
 * @e2e saved-view-presentation-picker::an-editor-switches-to-a-calendar
 * @e2e saved-view-presentation-picker::a-refused-field-stays-in-the-modal
 * @e2e saved-view-presentation-picker::a-readers-switch-leaves-the-view-unchanged
 *
 * openspec/changes/archive/2026-12-05-saved-view-presentation-picker task 3.1. The administrator
 * saves a search as a board through the sidebar's save form and sees one
 * column per status; switches the open view to a calendar and sees the records
 * on their due dates (an editor's switch is saved); a field the server refuses
 * keeps the presentation dialog open with the message in it. A colleague who
 * may only read the (public) view switches it for their session, and the
 * stored view keeps its own presentation.
 *
 * Hermetic: its own schema, register, records and view, removed at the end.
 * Uses the account tests/e2e/ci/seed.sh provisions (e2e-other) as the reader.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const READER = 'e2e-other'
const READER_PASS = 'E2e-Share-Pass-123'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const SCHEMA_TITLE = `Presentation ${RUN}`
const REGISTER_TITLE = `Presentation register ${RUN}`
const VIEW_NAME = `Board ${RUN}`
const PROPERTIES = {
	title: { type: 'string' },
	status: { type: 'string', enum: ['open', 'done'] },
	due: { type: 'string', format: 'date' },
}

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let viewId = ''
const uuids: string[] = []

/** The tenth and the twelfth of this month, the month the calendar opens on. */
function dueDates(): [string, string] {
	const now = new Date()
	const month = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), 1))
	const iso = (day: number) =>
		new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth(), day))
			.toISOString()
			.slice(0, 10)
	return [iso(10), iso(12)]
}

/** Pick one option in a sidebar select by typing its label. */
async function pick(page: Page, index: number, label: string): Promise<void> {
	const select = page.locator('#tab-search-tab').getByRole('combobox').nth(index)
	await select.click()
	await page.keyboard.type(label)
	await expect(page.getByRole('option', { name: label })).toBeVisible()
	await page.keyboard.press('Enter')
}

/** Open the Tables page and load the view from the sidebar's Views tab. */
async function openView(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	// A user's first visit opens the support dialog over the page.
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (
		await support.waitFor({ state: 'visible', timeout: 3_000 }).then(
			() => true,
			() => false,
		)
	) {
		await support.getByRole('button', { name: 'Close' }).click()
		await support.waitFor({ state: 'hidden' })
	}
	await page.getByRole('tab', { name: 'Views' }).click()
	await page
		.locator('.viewRow', { hasText: VIEW_NAME })
		.getByRole('button', { name: 'Load view' })
		.click()
}

/** The stored view, as the API reads it. */
async function storedView(): Promise<Record<string, any>> {
	const res = await api.get(`${API}/views/${viewId}`)
	expect(res.ok(), await res.text()).toBeTruthy()
	const body = await res.json()
	return body.view ?? body
}

/** Open the presentation dialog of the open view and choose a type. */
async function openSwitch(page: Page, type: string) {
	await page.getByTestId('view-presentation-switch-open').click()
	const dialog = page.getByRole('dialog', { name: 'Presentation' })
	await expect(dialog).toBeVisible()
	await dialog.getByText(type, { exact: true }).click()
	return dialog
}

test.describe.configure({ mode: 'serial' })

test.describe('a saved view shown as a board or a calendar', () => {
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

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: SCHEMA_TITLE,
				slug: `presentation-${RUN}`,
				properties: PROPERTIES,
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `presentation-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const [first, second] = dueDates()
		for (const record of [
			{ title: 'Alpha', status: 'open', due: first },
			{ title: 'Beta', status: 'done', due: second },
		]) {
			const created = await api.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: record },
			)
			expect(created.status(), await created.text()).toBe(201)
			const body = await created.json()
			uuids.push(String(body['@self']?.id ?? body.id))
		}
	})

	test.afterAll(async () => {
		if (viewId !== '') {
			await api.delete(`${API}/views/${viewId}`)
		}
		for (const uuid of uuids) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId !== '') {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('a board saved through the form shows one column per status', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/openregister/tables')
		await pick(page, 0, REGISTER_TITLE)
		await pick(page, 1, SCHEMA_TITLE)
		await expect(page.locator('table tbody tr')).toHaveCount(2)

		await page
			.getByRole('button', { name: 'Save current search as view' })
			.click()
		const form = page.locator('.saveViewForm')
		await form.getByText('Board', { exact: true }).click()
		await form.getByLabel('View name').fill(VIEW_NAME)
		await form.getByRole('button', { name: 'Save' }).click()
		await expect(page.locator('.cn-object-kanban__column')).toHaveCount(2)
		const listed = await api.get(`${API}/views`)
		const views = (await listed.json()).results as Array<{
			id: number
			name: string
		}>
		viewId = String(views.find((view) => view.name === VIEW_NAME)?.id ?? '')
		expect(viewId, 'the view is stored').not.toBe('')

		const columns = page.locator('.cn-object-kanban__column')
		await expect(columns).toHaveCount(2)
		await expect(
			columns.nth(0).locator('.cn-object-kanban__column-title'),
		).toHaveText('open')
		await expect(columns.nth(0)).toContainText('Alpha')
		await expect(
			columns.nth(1).locator('.cn-object-kanban__column-title'),
		).toHaveText('done')
		await expect(columns.nth(1)).toContainText('Beta')
		expect((await storedView()).presentation).toMatchObject({
			viewType: 'kanban',
			kanban: { groupByField: 'status' },
		})
	})

	test("a refused field stays in the dialog with the server's message", async ({
		page,
	}) => {
		await openView(page)
		await expect(page.locator('.cn-object-kanban__column')).toHaveCount(2)
		const dialog = await openSwitch(page, 'Calendar')

		// The schema loses its date field after the picker offered it: the save is refused.
		const { due, ...withoutDue } = PROPERTIES
		expect(due.format).toBe('date')
		const stripped = await api.put(`${API}/schemas/${schemaId}`, {
			data: {
				title: SCHEMA_TITLE,
				properties: withoutDue,
				acknowledgeBreaking: true,
			},
		})
		expect(stripped.ok(), await stripped.text()).toBeTruthy()

		await page.getByTestId('view-presentation-apply').click()
		await expect(dialog).toContainText('calendar.dateField')
		await expect(dialog).toBeVisible()
		expect(
			(await storedView()).presentation.viewType,
			'nothing was stored',
		).toBe('kanban')

		const restored = await api.put(`${API}/schemas/${schemaId}`, {
			data: { title: SCHEMA_TITLE, properties: PROPERTIES },
		})
		expect(restored.ok(), await restored.text()).toBeTruthy()
	})

	test("an editor's switch to a calendar shows the records on their dates and is saved", async ({
		page,
	}) => {
		await openView(page)
		await expect(page.locator('.cn-object-kanban__column')).toHaveCount(2)
		await openSwitch(page, 'Calendar')
		await page.getByTestId('view-presentation-apply').click()

		const calendar = page.locator('.cn-object-calendar')
		await expect(calendar).toBeVisible()
		const [first, second] = dueDates()
		for (const [day, title] of [
			[first, 'Alpha'],
			[second, 'Beta'],
		]) {
			const cell = calendar
				.locator('.cn-object-calendar__month-cell:not(.is-other-month)')
				.nth(Number(day.slice(8)) - 1)
			await expect(cell, `${title} on ${day}`).toContainText(title)
		}
		expect((await storedView()).presentation).toMatchObject({
			viewType: 'calendar',
			calendar: { dateField: 'due' },
		})
	})

	test("a reader's switch redraws for the session and leaves the view unchanged", async ({
		browser,
	}) => {
		const shared = await api.patch(`${API}/views/${viewId}`, {
			data: { isPublic: true },
		})
		expect(shared.ok(), await shared.text()).toBeTruthy()

		// The project's Authorization header is the administrator's; this context replaces it.
		const context = await browser.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${READER}:${READER_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
			},
		})
		const page = await context.newPage()
		try {
			await openView(page)
			await expect(page.locator('.cn-object-calendar')).toBeVisible()
			await openSwitch(page, 'Board')
			await page.getByTestId('view-presentation-apply').click()

			await expect(page.locator('.cn-object-kanban__column')).toHaveCount(2)
			await expect(
				page.getByTestId('view-presentation-save-as-new'),
			).toBeVisible()
			expect(
				(await storedView()).presentation.viewType,
				'the stored view keeps its calendar',
			).toBe('calendar')
		} finally {
			await context.close()
		}
	})
})
