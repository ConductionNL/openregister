import type { Page } from '@playwright/test'
import type { SeededRegister, SeededSchema } from './_fixtures.ts'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A saved view of a schema with a hierarchy, shown as a tree
 * (records-tree-view 2.1 and 2.2).
 *
 * Seeds a department tree (Directie > Afdeling Noord > Team Haven, plus
 * Afdeling Zuid), saves a `tree` view on it, activates the view on /tables
 * and then:
 *   - opens two levels with the mouse and chooses a record, which opens it;
 *   - does the same by keyboard (Right opens, Down moves, Left closes,
 *     Enter opens the record) and runs axe over the tree.
 *
 * The view is chosen the way a user does: the Views tab of the sidebar.
 *
 * @e2e saved-search-views::a-user-browses-to-a-team-and-opens-it
 * @e2e saved-search-views::a-keyboard-user-browses-the-same-tree
 */
import { expect, test } from '@playwright/test'
import * as path from 'path'
import {
	createObject,
	createRegister,
	createSchema,
	deleteRegister,
	deleteSchema,
	linkSchemaToRegister,
	makeRunId,
} from './_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '.auth/admin.json')
const API = '/index.php/apps/openregister/api'
const JSON_HEADERS = {
	'Content-Type': 'application/json',
	Accept: 'application/json',
}
const RUN_ID = makeRunId()
const VIEW_NAME = `${RUN_ID}-tree-view`

/**
 * Open /tables and choose a saved view in the sidebar's Views tab.
 *
 * @param page     The page.
 * @param viewName The saved view's name.
 */
async function openView(page: Page, viewName: string): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables', {
		waitUntil: 'domcontentloaded',
	})
	await page.getByRole('tab', { name: 'Views' }).click({ timeout: 25_000 })
	await page.getByPlaceholder('Search views').fill(viewName)
	await page
		.getByRole('button', { name: 'Load view' })
		.first()
		.click({ timeout: 15_000 })
	await expect(page.locator('[data-testid="records-tree"]')).toBeVisible({
		timeout: 20_000,
	})
}

/**
 * The tree row that carries a label.
 *
 * @param page  The page.
 * @param label The record's label.
 */
function row(page: Page, label: string) {
	return page.locator('[data-testid="records-tree"] .cn-tree-node__row', {
		has: page.locator('.records-tree__label', {
			hasText: new RegExp(`^${label}$`),
		}),
	})
}

/**
 * The tree item (li) of a row.
 *
 * @param page  The page.
 * @param label The record's label.
 */
function item(page: Page, label: string) {
	return page.locator('[data-testid="records-tree"] li[role="treeitem"]').filter({
		has: page.locator(':scope > .cn-tree-node__row .records-tree__label', {
			hasText: new RegExp(`^${label}$`),
		}),
	})
}

test.describe('records-tree-view: a hierarchy as a tree', () => {
	test.use({ storageState: STORAGE_STATE })

	let register: SeededRegister
	let schema: SeededSchema
	let viewId: number | null = null

	test.beforeAll(async ({ request }) => {
		const slug = `${RUN_ID}-afdeling`
		register = await createRegister(request, RUN_ID, 'tree-reg')
		schema = await createSchema(
			request,
			RUN_ID,
			'afdeling',
			{
				name: { type: 'string', title: 'Naam' },
				code: { type: 'string', title: 'Code' },
				parentObject: { type: 'string', title: 'Valt onder', $ref: slug },
			},
			{
				configuration: {
					'x-openregister-hierarchy': {
						parent: 'parentObject',
						maxDepth: 5,
					},
				},
			},
		)
		await linkSchemaToRegister(request, register, [schema.id])

		const seed = async (
			name: string,
			code: string,
			parent?: string,
		): Promise<string> => {
			const data: Record<string, unknown> = { name, code }
			if (parent !== undefined) data.parentObject = parent
			const obj = await createObject(request, register.id, schema.id, data)
			return String(obj.id)
		}
		const directie = await seed('Directie', 'D')
		const noord = await seed('Afdeling Noord', 'N', directie)
		await seed('Team Haven', 'NH', noord)
		await seed('Afdeling Zuid', 'Z', directie)

		const resp = await request.post(`${API}/views`, {
			headers: JSON_HEADERS,
			data: {
				name: VIEW_NAME,
				description: 'records-tree-view e2e',
				query: {
					registers: [String(register.id)],
					schemas: [String(schema.id)],
				},
				presentation: {
					viewType: 'tree',
					tree: { labelField: 'name', fields: ['code'] },
				},
				isPublic: false,
				isDefault: false,
			},
		})
		expect(
			resp.status(),
			`the tree view was refused: ${await resp.text()}`,
		).toBeLessThanOrEqual(201)
		const body = await resp.json()
		viewId = (body.view ?? body).id ?? null
	})

	test.afterAll(async ({ request }) => {
		if (viewId) await request.delete(`${API}/views/${viewId}`).catch(() => {})
		await deleteSchema(request, schema.id)
		await deleteRegister(request, register.id)
	})

	// @e2e saved-search-views::a-user-browses-to-a-team-and-opens-it
	test('opens two levels and opens a chosen record', async ({ page }) => {
		expect(viewId, 'the tree view was saved in beforeAll').not.toBeNull()
		await openView(page, VIEW_NAME)

		await expect(row(page, 'Directie')).toBeVisible({ timeout: 20_000 })
		await expect(row(page, 'Afdeling Noord')).toHaveCount(0)

		await row(page, 'Directie').locator('.cn-tree-node__toggle').click()
		await expect(row(page, 'Afdeling Noord')).toBeVisible({ timeout: 15_000 })
		await expect(row(page, 'Afdeling Zuid')).toBeVisible()
		await expect(row(page, 'Team Haven')).toHaveCount(0)

		await row(page, 'Afdeling Noord').locator('.cn-tree-node__toggle').click()
		await expect(row(page, 'Team Haven')).toBeVisible({ timeout: 15_000 })

		await row(page, 'Team Haven').locator('.records-tree__label').click()
		const record = page
			.getByRole('dialog')
			.filter({ hasText: 'Team Haven' })
			.first()
		await expect(record).toBeVisible({ timeout: 15_000 })

		// Going back from the record shows the tree as the user left it: both
		// opened branches are still open.
		await page.keyboard.press('Escape')
		await expect(record).toBeHidden({ timeout: 15_000 })
		await expect(item(page, 'Directie')).toHaveAttribute('aria-expanded', 'true')
		await expect(item(page, 'Afdeling Noord')).toHaveAttribute(
			'aria-expanded',
			'true',
		)
		await expect(row(page, 'Team Haven')).toBeVisible()
	})

	// @e2e saved-search-views::a-keyboard-user-browses-the-same-tree
	test('works by keyboard and passes axe', async ({ page }) => {
		expect(viewId, 'the tree view was saved in beforeAll').not.toBeNull()
		await openView(page, VIEW_NAME)

		const directie = row(page, 'Directie')
		await expect(directie).toBeVisible({ timeout: 20_000 })
		await directie.focus()

		await page.keyboard.press('ArrowRight')
		await expect(item(page, 'Directie')).toHaveAttribute('aria-expanded', 'true')
		await expect(row(page, 'Afdeling Noord')).toBeVisible({ timeout: 15_000 })

		await page.keyboard.press('ArrowDown')
		await expect(row(page, 'Afdeling Noord')).toBeFocused()

		await page.keyboard.press('ArrowRight')
		await expect(row(page, 'Team Haven')).toBeVisible({ timeout: 15_000 })

		await page.keyboard.press('ArrowLeft')
		await expect(item(page, 'Afdeling Noord')).toHaveAttribute(
			'aria-expanded',
			'false',
		)
		await expect(row(page, 'Team Haven')).toHaveCount(0)

		await page.addScriptTag({ path: require.resolve('axe-core') })
		const violations = await page.evaluate(async () => {
			const result = await (
				window as unknown as {
					axe: {
						run: (context: string) => Promise<{
							violations: Array<{ id: string; nodes: unknown[] }>
						}>
					}
				}
			).axe.run('[data-testid="records-tree"]')
			return result.violations.map((v) => `${v.id} (${v.nodes.length})`)
		})
		expect(violations, 'axe violations in the tree').toEqual([])

		await page.keyboard.press('Enter')
		await expect(
			page.getByRole('dialog').filter({ hasText: 'Afdeling Noord' }).first(),
		).toBeVisible({ timeout: 15_000 })
	})
})
