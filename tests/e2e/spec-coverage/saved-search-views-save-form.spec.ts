/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Show as" choices of the save form in the /tables search sidebar
 * (openspec/specs/saved-search-views/spec.md): a schema without a date field
 * cannot be shown as a calendar, and Board and Calendar each offer the fields
 * the save validates.
 *
 * Hermetic: seeds two schemas (one with only a text field, one with a status
 * choice and a date) in one register over the API and removes them afterwards.
 * Nothing is saved; the form is opened, driven and cancelled.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = `svf${Date.now().toString(36)}`

let api: APIRequestContext
let flatSchemaId = 0
let datedSchemaId = 0
let registerId = 0
const savedViewIds: string[] = []

/**
 * Open /tables on one schema of the seeded register and open the save form.
 *
 * @param page The page.
 * @param schemaId The schema to search.
 */
async function openSaveForm(page: Page, schemaId: number): Promise<void> {
	await page.goto(
		`/index.php/apps/openregister/tables?register=${registerId}&schema=${schemaId}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await expect(
		page.locator('tbody tr').filter({ hasText: RUN }).first(),
	).toBeVisible({ timeout: 30_000 })
	await page.getByRole('button', { name: 'Save current search as view' }).click()
	await expect(
		page.locator('.saveViewForm').getByTestId('cn-view-presentation-picker'),
	).toBeVisible()
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('the save form offers what the save validates', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const flat = await api.post(`${API}/schemas`, {
			data: {
				title: `Notities ${RUN}`,
				slug: `notities-${RUN}`,
				properties: { title: { type: 'string', order: 1 } },
			},
		})
		expect(flat.status(), await flat.text()).toBe(201)
		flatSchemaId = Number((await flat.json()).id)
		const dated = await api.post(`${API}/schemas`, {
			data: {
				title: `Afspraken ${RUN}`,
				slug: `afspraken-${RUN}`,
				properties: {
					title: { type: 'string', order: 1 },
					status: {
						type: 'string',
						enum: ['open', 'gepland', 'klaar'],
						order: 2,
					},
					start: { type: 'string', format: 'date-time', order: 3 },
					einde: { type: 'string', format: 'date-time', order: 4 },
				},
			},
		})
		expect(dated.status(), await dated.text()).toBe(201)
		datedSchemaId = Number((await dated.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Agenda ${RUN}`,
				slug: `agenda-${RUN}`,
				schemas: [flatSchemaId, datedSchemaId],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = Number((await register.json()).id)
		const n = await api.post(`${API}/objects/${registerId}/${flatSchemaId}`, {
			data: { title: `Notitie ${RUN}` },
		})
		expect(n.status(), await n.text()).toBe(201)
		const a = await api.post(`${API}/objects/${registerId}/${datedSchemaId}`, {
			data: {
				title: `Afspraak ${RUN}`,
				status: 'open',
				start: '2026-12-14T09:00:00+00:00',
				einde: '2026-12-14T10:00:00+00:00',
			},
		})
		expect(a.status(), await a.text()).toBe(201)
	})

	test.afterAll(async () => {
		for (const id of savedViewIds) {
			await api.delete(`${API}/v1/views/${id}`)
		}
		for (const schemaId of [flatSchemaId, datedSchemaId]) {
			const res = await api.get(
				`${API}/objects/${registerId}/${schemaId}?_limit=50`,
			)
			for (const o of (await res.json().catch(() => ({}))).results ?? []) {
				await api.delete(
					`${API}/objects/${registerId}/${schemaId}/${o['@self']?.id ?? o.id}`,
				)
			}
		}
		await api.delete(`${API}/registers/${registerId}`)
		await api.delete(`${API}/schemas/${flatSchemaId}`)
		await api.delete(`${API}/schemas/${datedSchemaId}`)
		await api.dispose()
	})

	/**
	 * @e2e saved-search-views::a-schema-without-a-date-cannot-be-a-calendar
	 */
	test('a schema without a date field cannot be saved as a calendar, and the form says why', async ({
		page,
	}) => {
		await openSaveForm(page, flatSchemaId)
		const form = page.locator('.saveViewForm')

		await expect(form.getByRole('radio', { name: 'Calendar' })).toBeDisabled()
		await expect(
			form.getByTestId('cn-view-presentation-reason-calendar'),
		).toHaveText('This schema has no date field')
		// The table stays a choice: the refusal is about the calendar only.
		await expect(form.getByRole('radio', { name: 'Table' })).toBeEnabled()
	})

	/**
	 * @e2e saved-search-views::each-view-type-offers-the-fields-the-save-validates
	 */
	test('Board offers a group-by field with card fields, Calendar a date field with an optional end', async ({
		page,
	}) => {
		await openSaveForm(page, datedSchemaId)
		const form = page.locator('.saveViewForm')

		// A schema with a date: the calendar is not refused here.
		await expect(
			form.getByTestId('cn-view-presentation-reason-calendar'),
		).toHaveCount(0)

		await expect(form.getByRole('radio', { name: 'Board' })).toBeEnabled()
		// The radio input is visually hidden behind its styled label.
		await form.getByRole('radio', { name: 'Board' }).check({ force: true })
		const board = form.getByTestId('cn-view-presentation-kanban')
		await expect(board).toBeVisible()
		await expect(board.getByTestId('cn-view-presentation-group')).toBeVisible()
		await expect(board.getByTestId('cn-view-presentation-cards')).toBeVisible()
		await expect(form.getByTestId('cn-view-presentation-calendar')).toHaveCount(
			0,
		)

		await form.getByRole('radio', { name: 'Calendar' }).check({ force: true })
		const calendar = form.getByTestId('cn-view-presentation-calendar')
		await expect(calendar).toBeVisible()
		await expect(calendar.getByTestId('cn-view-presentation-date')).toBeVisible()
		await expect(
			calendar.getByTestId('cn-view-presentation-end-date'),
		).toBeVisible()
		await expect(calendar).toContainText('End date field (optional)')
		await expect(form.getByTestId('cn-view-presentation-kanban')).toHaveCount(0)
	})

	/**
	 * @e2e saved-search-views::a-caseworker-saves-a-board-grouped-by-status
	 */
	test('a caseworker saves a board grouped by status and the Tables page draws one column per status value', async ({
		page,
	}) => {
		await openSaveForm(page, datedSchemaId)
		const form = page.locator('.saveViewForm')
		await form.getByLabel('View name').fill(`Bord ${RUN}`)
		await form.getByRole('radio', { name: 'Board' }).check({ force: true })
		await form.getByTestId('cn-view-presentation-group').click()
		await page.getByRole('option', { name: 'Status' }).click()

		const saved = page.waitForResponse(
			(res) =>
				res.request().method() === 'POST'
				&& /\/api\/(v1\/)?views\b/.test(res.url()),
		)
		await form.getByRole('button', { name: 'Save', exact: true }).click()
		const response = await saved
		expect(
			response.status(),
			await response.text().catch(() => ''),
		).toBeLessThan(300)
		const body = await response.json()
		const viewId = String((body.view ?? body).id)
		savedViewIds.push(viewId)

		// Read back from the API: the presentation is a board grouped by status.
		const read = await api.get(`${API}/v1/views/${viewId}`)
		expect(read.ok(), await read.text()).toBeTruthy()
		const readBody = await read.json()
		const stored = readBody.view ?? readBody
		expect(stored.presentation).toMatchObject({
			viewType: 'kanban',
			kanban: { groupByField: 'status' },
		})

		// The Tables page draws the saved view as a board, one column per status value.
		await expect(page.locator('.cn-object-kanban__column')).toHaveCount(3, {
			timeout: 30_000,
		})
		await expect(page.locator('table tbody tr')).toHaveCount(0)
	})
})
