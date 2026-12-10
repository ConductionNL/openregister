import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE ACTIVITY TAB'S KIND CHIPS ARE REMEMBERED, THROUGH THE BROWSER.
 *
 * integration-activity (openspec/specs/integration-activity/spec.md), "Filter
 * chip selection persists": the Activity tab of an object shows one chip per
 * kind of entry (changes, activity, files, notes, mail); none picked shows them
 * all. The suite opens the tab on the object page's Integrations surface, picks
 * the Changes chip, and reads
 * the selection back after a reload, and on another object of the same user.
 *
 * The object gets an update first, so the "Changes" kind has entries and its
 * chip visibly narrows the feed.
 *
 * HERMETIC: it creates its own register, schema and objects, and removes them,
 * and unpicks the chip again.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 8)

let api: APIRequestContext
let registerId: string
let schemaId: string
const objects: string[] = []

/** Open one object's Integrations tab and its Activity tab; answers the panel. */
async function openActivity(page: Page, objectId: string): Promise<Locator> {
	await page.goto(`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${objectId}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByRole('heading', { name: objectId })).toBeVisible({ timeout: 30_000 })
	await page.getByRole('tab', { name: 'Integrations', exact: true }).click()
	const surface = page.locator('.cn-integration-widget[data-surface="detail-page"]')
	const tab = surface.getByRole('tab', { name: 'Activity', exact: true })
	await tab.click()
	await expect(tab).toHaveAttribute('aria-selected', 'true')
	const panel = surface.getByRole('tabpanel')
	await expect(panel.getByTestId('cn-activity-kinds')).toBeVisible({ timeout: 30_000 })
	return panel
}

test.describe.configure({ mode: 'serial', timeout: 120_000 })

test.describe('the Activity tab remembers its kind chips', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: { title: `Activity tab ${RUN}`, slug: `acttab${RUN}`, properties: { naam: { type: 'string' } } },
		})
		expect(schema.ok(), await schema.text()).toBe(true)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: { title: `Activity tab ${RUN}`, slug: `acttab${RUN}`, schemas: [Number(schemaId)] },
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)
		for (const naam of ['eerste', 'tweede']) {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, { data: { naam } })
			expect(res.status(), await res.text()).toBe(201)
			const id = (await res.json())['@self'].id
			objects.push(id)
			const update = await api.put(`${API}/objects/${registerId}/${schemaId}/${id}`, { data: { naam: `${naam} bijgewerkt` } })
			expect(update.ok(), await update.text()).toBe(true)
		}
	})

	test.afterAll(async () => {
		if (registerId !== undefined) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== undefined) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	/**
	 * @e2e integration-activity::filter-chip-selection-persists
	 */
	test('a chip picked stays picked after a reload and on the next object', async ({ page }) => {
		let panel = await openActivity(page, objects[0])
		const changes = panel.getByTestId('cn-activity-kind-audit')
		// Nothing picked: every kind is shown.
		await expect(panel.locator('[data-testid^="cn-activity-kind-"][aria-pressed="true"]')).toHaveCount(0)
		await expect(panel.getByTestId('cn-activity-kind-count-audit')).not.toHaveText('0')

		await changes.click()
		await expect(changes).toHaveAttribute('aria-pressed', 'true')

		// After a reload the chip is still picked.
		await page.reload({ waitUntil: 'domcontentloaded' })
		panel = await openActivity(page, objects[0])
		await expect(panel.getByTestId('cn-activity-kind-audit')).toHaveAttribute('aria-pressed', 'true')
		await expect(panel.locator('[data-testid^="cn-activity-kind-"][aria-pressed="true"]')).toHaveCount(1)

		// It is the reader's choice, not this object's: the next object opens with it too.
		panel = await openActivity(page, objects[1])
		const next = panel.getByTestId('cn-activity-kind-audit')
		await expect(next).toHaveAttribute('aria-pressed', 'true')

		// Unpicking it is remembered as well.
		await next.click()
		await expect(next).toHaveAttribute('aria-pressed', 'false')
		await page.reload({ waitUntil: 'domcontentloaded' })
		panel = await openActivity(page, objects[1])
		await expect(panel.getByTestId('cn-activity-kind-audit')).toHaveAttribute('aria-pressed', 'false')
		await expect(panel.locator('[data-testid^="cn-activity-kind-"][aria-pressed="true"]')).toHaveCount(0)
	})
})
