/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SAVED VIEWS — the Tables page switches the open view's presentation
 * (openspec/specs/saved-search-views, requirement "The Tables page switches
 * the open view's presentation (REQ-VIEW-PRES-07)").
 *
 * An owner's switch is saved on the view; a reader's switch changes the page
 * only and offers "Save as new view".
 *
 * @e2e saved-search-views::the-owner-switches-a-table-to-a-calendar
 * @e2e saved-search-views::a-shared-view-is-not-changed-by-a-reader
 *
 * Hermetic: its own schema, register, record, views and reader account,
 * removed in afterAll.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const VIEWS = `${API}/v1/views`
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const SCHEMA_TITLE = `Verzoeken ${RUN}`
const REGISTER_TITLE = `Verzoekenregister ${RUN}`
const READER = `reader${RUN}`
const READER_PASS = `Rd-${RUN}-4711-xQ`
const RECORD = `Verzoek ${RUN}`

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let recordUuid = ''
const views: string[] = []

/** Create a view over the API and remember it for cleanup. */
async function seedView(name: string, isPublic: boolean): Promise<string> {
	const res = await api.post(VIEWS, {
		data: {
			name,
			isPublic,
			isDefault: false,
			query: {
				registers: [Number(registerId)],
				schemas: [Number(schemaId)],
				searchTerms: [],
				facetFilters: {},
				enabledFacets: {},
			},
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const id = String((body.view ?? body).id)
	views.push(id)
	return id
}

/** The stored view, as the API reads it. */
async function storedView(id: string): Promise<Record<string, any>> {
	const res = await api.get(`${VIEWS}/${id}`)
	expect(res.ok(), await res.text()).toBeTruthy()
	const body = await res.json()
	return body.view ?? body
}

/** Open the Tables page and load a view from the sidebar's Views tab. */
async function openView(page: Page, name: string): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	for (const [testId, button] of [
		['cn-wizard-dialog', 'Cancel'],
		['cn-support-dialog', 'Close'],
	]) {
		const dialog = page.locator(`[data-testid-modal="${testId}"]`)
		if (
			await dialog.waitFor({ state: 'visible', timeout: 3_000 }).then(
				() => true,
				() => false,
			)
		) {
			await dialog.getByRole('button', { name: button }).click()
			await dialog.waitFor({ state: 'hidden' })
		}
	}
	await page.getByRole('tab', { name: 'Views' }).click()
	await page
		.locator('.viewRow', { hasText: name })
		.getByRole('button', { name: 'Load view' })
		.click()
}

/** The dialog the Presentation button opens. */
function dialogOf(page: Page): Locator {
	return page.getByRole('dialog', { name: 'Presentation' })
}

/** Open the Presentation dialog and pick a view type, then confirm with Show. */
async function switchTo(
	page: Page,
	viewType: string,
	dateField?: string,
): Promise<void> {
	await page.getByTestId('view-presentation-switch-open').click()
	const dialog = dialogOf(page)
	await expect(dialog).toBeVisible()
	await dialog.getByText(viewType, { exact: true }).click()
	if (dateField) {
		const fieldSelect = dialog.getByRole('combobox').first()
		await fieldSelect.click()
		await page.keyboard.type(dateField)
		await page.keyboard.press('Enter')
		await expect(dialog).toContainText(new RegExp(dateField, 'i'))
	}
	await page.getByTestId('view-presentation-apply').click()
	await expect(dialog).toBeHidden()
}

test.describe.configure({ mode: 'serial' })

test.describe('the Tables page switches the open view presentation', () => {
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
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: SCHEMA_TITLE,
				slug: `verzoeken-${RUN}`,
				properties: {
					title: { type: 'string', title: 'Title' },
					ontvangstdatum: {
						type: 'string',
						title: 'Ontvangstdatum',
						format: 'date',
					},
					status: {
						type: 'string',
						title: 'Status',
						enum: ['nieuw', 'open'],
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `verzoekenregister-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
		const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: {
				title: RECORD,
				ontvangstdatum: new Date().toISOString().slice(0, 10),
				status: 'nieuw',
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		recordUuid = String(body['@self']?.id ?? body.id)

		const user = await api.post('/ocs/v2.php/cloud/users?format=json', {
			form: { userid: READER, password: READER_PASS },
		})
		expect(user.ok(), await user.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		for (const id of views) await api.delete(`${VIEWS}/${id}`)
		if (recordUuid !== '')
			await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${recordUuid}`,
			)
		if (registerId !== '') await api.delete(`${API}/registers/${registerId}`)
		if (schemaId !== '') await api.delete(`${API}/schemas/${schemaId}`)
		await api.delete(`/ocs/v2.php/cloud/users/${READER}`)
		await api.dispose()
	})

	test('the owner switches a table view to a calendar and the view stores it', async ({
		page,
	}) => {
		// @e2e saved-search-views::the-owner-switches-a-table-to-a-calendar
		const name = `Eigen tabel ${RUN}`
		const id = await seedView(name, false)
		await openView(page, name)
		await expect(page.locator('table tbody')).toContainText(RECORD)

		await switchTo(page, 'Calendar', 'ontvangstdatum')

		await expect(page.locator('.cn-object-calendar')).toBeVisible()
		await expect(page.locator('.cn-object-calendar')).toContainText(RECORD)
		await expect
			.poll(async () => (await storedView(id)).presentation?.viewType)
			.toBe('calendar')
		expect((await storedView(id)).presentation?.calendar?.dateField).toBe(
			'ontvangstdatum',
		)
		await expect(page.getByTestId('view-presentation-save-as-new')).toHaveCount(
			0,
		)
	})

	test('a reader switching a public view to a board changes the page only and may save it as new', async ({
		browser,
	}) => {
		// @e2e saved-search-views::a-shared-view-is-not-changed-by-a-reader
		const name = `Openbare tabel ${RUN}`
		const id = await seedView(name, true)
		// A fresh browser session: the project's default Basic-auth header and admin storage state would log the page in as admin.
		const context = await browser.newContext({
			baseURL: BASE,
			viewport: { width: 1600, height: 1000 },
			extraHTTPHeaders: {},
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		try {
			await page.goto('/index.php/login')
			await page.locator('input[name="user"]').fill(READER)
			await page.locator('input[name="password"]').fill(READER_PASS)
			await page.locator('button[type="submit"]').click()
			await page.waitForURL((url) => !url.pathname.includes('/login'))

			await openView(page, name)
			await expect(page.locator('table tbody')).toContainText(RECORD)
			await expect(
				page.getByTestId('view-presentation-save-as-new'),
			).toHaveCount(0)

			await switchTo(page, 'Board')

			await expect(page.locator('.cn-object-kanban')).toBeVisible()
			await expect(
				page.getByTestId('view-presentation-save-as-new'),
			).toBeVisible()
			const stored = await storedView(id)
			expect(
				stored.presentation?.viewType ?? 'table',
				'the stored view is unchanged',
			).toBe('table')
		} finally {
			await context.close()
		}
	})
})
