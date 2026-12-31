/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mass-delete dialog on the Tables page reports what happened
 * (openspec/specs/entity-management-modals/spec.md, "Bulk delete reports
 * partial success"):
 *
 * 1. When some deletes are refused, the dialog shows both counts (how many
 *    objects went, how many failed) and stays open until the user closes it.
 * 2. When every delete succeeds, the dialog closes on its own (control: the
 *    same seed and steps, nothing refused).
 *
 * The failures are made by answering the DELETE of chosen objects with a 500
 * through `page.route()`; every other delete reaches the instance for real.
 * Hermetic: it seeds its own schema, register and objects over the API and
 * removes whatever is left afterwards.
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
const RUN = Math.random().toString(36).slice(2, 10)
const TITLES = ['Bankje', 'Dakgoot', 'Fietsrek', 'Lantaarnpaal', 'Stoeptegel'].map(
	(t) => `${t} ${RUN}`,
)

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const uuids: Record<string, string> = {}

/** Close the first-time wizard and the support dialog when either opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	if (
		await wizard
			.waitFor({ state: 'visible', timeout: 5_000 })
			.then(() => true)
			.catch(() => false)
	) {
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

/** Create the five objects (again) and remember their ids. */
async function seedObjects(): Promise<void> {
	for (const title of TITLES) {
		const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title },
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		uuids[title] = String(body['@self']?.id ?? body.id)
	}
}

/** The titles of every object left in the seeded register and schema. */
async function remaining(): Promise<string[]> {
	const res = await api.get(`${API}/objects/${registerId}/${schemaId}?_limit=50`)
	expect(res.status(), await res.text()).toBe(200)
	return ((await res.json()).results ?? [])
		.map((o: Record<string, unknown>) => String(o.title))
		.sort()
}

/**
 * Open the Tables page, tick every seeded row and open OpenRegister's
 * bulk-delete dialog.
 *
 * @param page The page.
 */
async function openMassDelete(page: Page) {
	await page.goto(
		`/index.php/apps/openregister/tables?register=${registerId}&schema=${schemaId}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await clearDialogs(page)
	await expect(page.locator('table tbody tr')).toHaveCount(TITLES.length, {
		timeout: 30_000,
	})
	for (const title of TITLES) {
		await page
			.locator('table tbody tr', { hasText: title })
			.getByRole('checkbox')
			.check({ force: true })
	}
	await page.getByRole('button', { name: 'Delete selected' }).click()
	// The list's own selection dialog comes first; its Delete hands the
	// selection to OpenRegister's bulk-delete dialog.
	const pick = page.getByRole('dialog').filter({ hasText: 'Delete items' })
	await expect(pick).toBeVisible()
	await pick.getByRole('button', { name: 'Delete', exact: true }).click()
	const dialog = page.getByRole('dialog', {
		name: `Delete ${TITLES.length} objects`,
	})
	await expect(dialog).toBeVisible()
	await expect(dialog.getByText('Confirm object deletion')).toBeVisible()
	// The hand-off closes the first dialog; it used to stay with a spinning Delete.
	await expect(pick).toBeHidden()
	return dialog
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('mass delete reports what happened', () => {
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
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Mass delete ${RUN}`,
				slug: `mass-delete-${RUN}`,
				properties: { title: { type: 'string', order: 1 } },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Mass delete register ${RUN}`,
				slug: `mass-delete-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
	})

	test.afterAll(async () => {
		const res = await api.get(
			`${API}/objects/${registerId}/${schemaId}?_limit=50`,
		)
		for (const o of (await res.json().catch(() => ({}))).results ?? []) {
			await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${o['@self']?.id ?? o.id}`,
			)
		}
		if (registerId) await api.delete(`${API}/registers/${registerId}`)
		if (schemaId) await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	/**
	 * Two of the five deletes are refused by the server. The dialog reports
	 * three deleted and two failed, and is still open well after the point
	 * where a full success closes it; only the two refused objects are left.
	 *
	 * @e2e entity-management-modals::bulk-delete-reports-partial-success
	 */
	test('a partly refused delete shows both counts and keeps the dialog open', async ({
		page,
	}) => {
		await seedObjects()
		const refused = new Set([uuids[TITLES[1]], uuids[TITLES[3]]])
		await page.route(
			new RegExp(`/api/(v1/)?objects/${registerId}/${schemaId}/[^/?]+`),
			(route) => {
				const req = route.request()
				const id = new URL(req.url()).pathname.split('/').pop() as string
				if (req.method() === 'DELETE' && refused.has(id)) {
					return route.fulfill({
						status: 500,
						contentType: 'application/json',
						body: JSON.stringify({ error: 'Refused for the test' }),
					})
				}
				return route.fallback()
			},
		)

		const dialog = await openMassDelete(page)
		await dialog.getByRole('button', { name: 'Delete', exact: true }).click()

		await expect(
			dialog.getByText('Objects deleted: 3', { exact: true }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			dialog.getByText('Objects failed: 2', { exact: true }),
		).toBeVisible()
		// A full success closes at once; three seconds later this one is still there.
		await page.waitForTimeout(3_000)
		await expect(dialog).toBeVisible()
		// The footer's Close (the header's X carries the same name).
		const close = dialog.getByRole('button', { name: 'Close' }).last()
		await expect(close).toBeVisible()
		expect(await remaining()).toEqual([TITLES[1], TITLES[3]].sort())

		await close.click()
		await expect(dialog).toBeHidden()
	})

	/**
	 * Control for the test above: with nothing refused, every object goes
	 * and the dialog closes on its own.
	 *
	 * @e2e entity-management-modals::bulk-delete-reports-partial-success
	 */
	test('a delete with no refusals closes the dialog by itself', async ({
		page,
	}) => {
		// Clear what the previous test left, then seed a fresh five.
		for (const o of (
			await (
				await api.get(`${API}/objects/${registerId}/${schemaId}?_limit=50`)
			).json()
		).results ?? []) {
			await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${o['@self']?.id ?? o.id}`,
			)
		}
		await seedObjects()

		const dialog = await openMassDelete(page)
		await dialog.getByRole('button', { name: 'Delete', exact: true }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		expect(await remaining()).toEqual([])
	})
})
