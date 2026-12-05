/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * RECORDS AS A TREE — records-tree-view 2.1 and 2.2.
 *
 * A department schema declares its hierarchy (`x-openregister-hierarchy`,
 * parent property `bovenliggendeAfdeling`), and a saved view shows it as a
 * tree. The tree opens on the roots and loads one level per opened branch
 * (2.1: two levels opened with the mouse). By keyboard (2.2): Right opens a
 * branch, Down moves to its child, Left closes it again, Enter opens the
 * record; and the tree passes an axe check.
 *
 * HERMETIC. It creates its own register, schema, records and view and removes them.
 */
import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'

/** A short unique suffix so a re-run against the same instance never collides. */
const RUN = Math.random().toString(36).slice(2, 10)
const VIEW = `e2e afdelingen ${RUN}`
const ROOT = `Gemeente ${RUN}`
const OTHER_ROOT = `Griffie ${RUN}`
const CHILD = `Sociaal domein ${RUN}`
const GRANDCHILD = `Team jeugd ${RUN}`

let admin: APIRequestContext
let registerId = ''
let schemaId = ''
let viewId = ''
const records: string[] = []

test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })
test.describe.configure({ mode: 'serial' })

/**
 * Create one department and return its uuid.
 *
 * @param naam   The department's name.
 * @param code   Its code.
 * @param parent The parent department's uuid, if any.
 */
async function department(naam: string, code: string, parent?: string): Promise<string> {
	const data: Record<string, string> = { naam, code }
	if (parent !== undefined) {
		data.bovenliggendeAfdeling = parent
	}
	const created = await admin.post(`${API}/objects/${registerId}/${schemaId}`, { data })
	expect(created.status(), `creating ${naam} failed: ${await created.text()}`).toBe(201)
	const body = await created.json()
	const uuid = String(body['@self']?.id ?? body.id)
	records.unshift(uuid)
	return uuid
}

/**
 * Open the Tables page and load the tree view from the sidebar's Views tab.
 *
 * @param page The page.
 */
async function openView(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables', { waitUntil: 'domcontentloaded' })
	// A user's first visit opens the support dialog over the page.
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.waitFor({ state: 'visible', timeout: 3_000 }).then(() => true, () => false)) {
		await support.getByRole('button', { name: 'Close' }).click()
		await support.waitFor({ state: 'hidden' })
	}
	await page.getByRole('tab', { name: 'Views' }).click()
	await page.locator('.viewRow', { hasText: VIEW }).getByRole('button', { name: 'Load view' }).click()
	await expect(page.getByRole('tree'), 'the view does not show a tree').toBeVisible({ timeout: 30_000 })
}

/**
 * The tree item of one department.
 *
 * @param page The page.
 * @param naam The department's name.
 */
function item(page: Page, naam: string) {
	return page.getByRole('treeitem').filter({ has: page.locator(':scope > .cn-tree-node__row', { hasText: naam }) })
}

/**
 * The focusable row of one department.
 *
 * @param page The page.
 * @param naam The department's name.
 */
function row(page: Page, naam: string) {
	return item(page, naam).locator(':scope > .cn-tree-node__row')
}

test.describe('records as a tree', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e afdeling ${RUN}`,
				slug: `afdelingen-${RUN}`,
				properties: {
					naam: { type: 'string', title: 'Naam' },
					code: { type: 'string', title: 'Code' },
					bovenliggendeAfdeling: { type: 'string', format: 'uuid', $ref: `afdelingen-${RUN}`, title: 'Bovenliggende afdeling' },
				},
				configuration: { 'x-openregister-hierarchy': { parent: 'bovenliggendeAfdeling' } },
			},
		})
		expect(schema.status(), `schema create failed: ${await schema.text()}`).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: { title: `e2e organisatie ${RUN}`, slug: `organisatie-${RUN}`, schemas: [Number(schemaId)] },
		})
		expect(register.status(), `register create failed: ${await register.text()}`).toBe(201)
		registerId = String((await register.json()).id)

		const root = await department(ROOT, 'GEM')
		await department(OTHER_ROOT, 'GRI')
		const child = await department(CHILD, 'SD', root)
		await department(GRANDCHILD, 'JGD', child)

		const view = await admin.post(`${API}/views`, {
			data: {
				name: VIEW,
				query: { registers: [Number(registerId)], schemas: [Number(schemaId)] },
				presentation: { viewType: 'tree', tree: { labelField: 'naam', fields: ['code'] } },
			},
		})
		expect(view.status(), `view create failed: ${await view.text()}`).toBeLessThan(300)
		const body = await view.json()
		viewId = String(body.view?.uuid ?? body.uuid ?? body.view?.id ?? body.id ?? '')
		expect(viewId, 'the view save returned no id').not.toBe('')
	})

	test.afterAll(async () => {
		if (viewId !== '') {
			await admin.delete(`${API}/views/${viewId}`)
		}
		// Children first: records were unshifted, so the newest (deepest) come first.
		for (const uuid of records) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.dispose()
	})

	test('the tree opens on the roots and loads two levels on demand (2.1)', async ({ page }) => {
		await openView(page)

		await expect(row(page, ROOT)).toBeVisible()
		await expect(row(page, OTHER_ROOT)).toBeVisible()
		await expect(row(page, ROOT)).toContainText('GEM')
		await expect(page.getByText(CHILD), 'a closed branch shows its children').toHaveCount(0)

		await row(page, ROOT).locator('.cn-tree-node__toggle').click()
		await expect(row(page, CHILD), 'opening the root shows no child').toBeVisible({ timeout: 15_000 })
		await expect(page.getByText(GRANDCHILD), 'opening one level loaded two').toHaveCount(0)

		await row(page, CHILD).locator('.cn-tree-node__toggle').click()
		await expect(row(page, GRANDCHILD), 'opening the child shows no grandchild').toBeVisible({ timeout: 15_000 })
		await expect(item(page, ROOT)).toHaveAttribute('aria-expanded', 'true')
		await expect(item(page, CHILD)).toHaveAttribute('aria-expanded', 'true')
	})

	test('the tree works by keyboard and passes axe (2.2)', async ({ page }) => {
		await openView(page)

		// Start from a closed root: open branches are remembered per view.
		if (await item(page, ROOT).getAttribute('aria-expanded') === 'true') {
			await row(page, ROOT).locator('.cn-tree-node__toggle').click()
		}
		await expect(item(page, ROOT)).toHaveAttribute('aria-expanded', 'false')

		await row(page, ROOT).focus()
		await page.keyboard.press('ArrowRight')
		await expect(item(page, ROOT), 'Right does not open the branch').toHaveAttribute('aria-expanded', 'true')
		await expect(row(page, CHILD)).toBeVisible({ timeout: 15_000 })

		await page.keyboard.press('ArrowDown')
		await expect(row(page, CHILD), 'Down does not move to the child').toBeFocused()

		await page.keyboard.press('ArrowLeft')
		await expect(row(page, ROOT), 'Left on a closed child does not move to its parent').toBeFocused()
		await page.keyboard.press('ArrowLeft')
		await expect(item(page, ROOT), 'Left does not close the branch').toHaveAttribute('aria-expanded', 'false')
		await expect(page.getByText(CHILD)).toHaveCount(0)

		await page.addScriptTag({ path: require.resolve('axe-core') })
		const violations = await page.evaluate(async () => {
			const result = await (window as unknown as { axe: { run: (context: string) => Promise<{ violations: Array<{ id: string, nodes: unknown[] }> }> } })
				.axe.run('[data-testid="cn-tree-view"]')
			return result.violations.map((violation) => `${violation.id} (${violation.nodes.length})`)
		})
		expect(violations, 'the tree has accessibility violations').toEqual([])

		await row(page, OTHER_ROOT).focus()
		await page.keyboard.press('Enter')
		const dialog = page.getByRole('dialog').filter({ hasText: OTHER_ROOT })
		await expect(dialog, 'Enter does not open the record').toBeVisible({ timeout: 15_000 })
	})
})
