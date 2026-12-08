/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Deleted items page's filter sidebar: picking another register drops
 * the schema that belonged to the old one, clearing the register drops the
 * schema too, and every filter change lands in the page address so the
 * filtered view can be bookmarked or sent on.
 *
 * Two registers, each with its own schema, are seeded through the API; the
 * test drives the register and schema pickers in the sidebar and reads the
 * outcome off the pickers and the address bar.
 *
 * @e2e files-sidebar-tabs::switching-register-clears-the-active-schema
 * @e2e files-sidebar-tabs::clearing-the-register-also-clears-the-schema
 * @e2e files-sidebar-tabs::deletedsidebar-additionally-re-applies-filters-after-the-cascade
 * @e2e files-sidebar-tabs::applyfilters-writes-filter-state-to-the-url
 */
import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import {
	createRegister,
	createSchema,
	deleteRegister,
	deleteSchema,
	linkSchemaToRegister,
	makeRunId,
	type SeededRegister,
	type SeededSchema,
	twoPropertySchema,
} from '../_fixtures'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const APP = '/index.php/apps/openregister'
const RUN = makeRunId()

let regA: SeededRegister
let regB: SeededRegister
let schemaA: SeededSchema
let schemaB: SeededSchema

test.beforeAll(async ({ request }) => {
	regA = await createRegister(request, RUN, 'ra', { title: `Cascade A ${RUN}` })
	regB = await createRegister(request, RUN, 'rb', { title: `Cascade B ${RUN}` })
	schemaA = await createSchema(request, RUN, 'sa', twoPropertySchema(), { title: `Schema A ${RUN}` })
	schemaB = await createSchema(request, RUN, 'sb', twoPropertySchema(), { title: `Schema B ${RUN}` })
	await linkSchemaToRegister(request, regA, [schemaA.id])
	await linkSchemaToRegister(request, regB, [schemaB.id])
})

test.afterAll(async ({ request }) => {
	for (const s of [schemaA, schemaB]) {
		if (s) await deleteSchema(request, s.id)
	}
	for (const r of [regA, regB]) {
		if (r) await deleteRegister(request, r.id)
	}
})

/** The sidebar's register or schema picker. */
function picker(page: Page, id: 'registerSelect' | 'schemaSelect'): Locator {
	return page.locator(`.v-select:has(#${id}), #${id}`).first()
}

/** Pick an option by its visible title in one of the sidebar's pickers. */
async function pick(page: Page, id: 'registerSelect' | 'schemaSelect', title: string) {
	const select = picker(page, id)
	await select.click()
	await page.getByRole('option', { name: title }).click()
	await expect(select).toContainText(title)
}

/** The page address's query, as a plain object. */
function query(page: Page): Record<string, string> {
	return Object.fromEntries(new URL(page.url()).searchParams)
}

test.describe('the deleted items filters follow the register and land in the address', () => {
	test('picking a register and schema writes both to the address', async ({ page }) => {
		await page.goto(`${APP}/deleted`)
		await expect(picker(page, 'registerSelect')).toBeVisible({ timeout: 30_000 })

		await pick(page, 'registerSelect', regA.title)
		await expect.poll(() => query(page).register).toBe(String(regA.id))

		await pick(page, 'schemaSelect', schemaA.title)
		await expect.poll(() => query(page)).toEqual({
			register: String(regA.id),
			schema: String(schemaA.id),
		})

		// A reload starts from the address: the same filters come back.
		await page.reload()
		await expect(picker(page, 'registerSelect')).toContainText(regA.title, { timeout: 30_000 })
		await expect(picker(page, 'schemaSelect')).toContainText(schemaA.title)
	})

	test('switching the register drops the old schema, in the pickers and in the address', async ({ page }) => {
		await page.goto(`${APP}/deleted?register=${regA.id}&schema=${schemaA.id}`)
		await expect(picker(page, 'schemaSelect')).toContainText(schemaA.title, { timeout: 30_000 })

		await pick(page, 'registerSelect', regB.title)

		// The schema of register A is gone at once, and the address follows.
		await expect(picker(page, 'schemaSelect')).not.toContainText(schemaA.title)
		await expect(picker(page, 'schemaSelect')).toContainText('All schemas')
		await expect.poll(() => query(page)).toEqual({ register: String(regB.id) })

		// Only register B's schema is offered now.
		await picker(page, 'schemaSelect').click()
		await expect(page.getByRole('option', { name: schemaB.title })).toBeVisible()
		await expect(page.getByRole('option', { name: schemaA.title })).toHaveCount(0)
	})

	test('clearing the register clears the schema too', async ({ page }) => {
		await page.goto(`${APP}/deleted?register=${regA.id}&schema=${schemaA.id}`)
		const register = picker(page, 'registerSelect')
		await expect(picker(page, 'schemaSelect')).toContainText(schemaA.title, { timeout: 30_000 })

		await register.hover()
		await register.getByRole('button', { name: /clear/i }).click()

		await expect(register).toContainText('All registers')
		await expect(picker(page, 'schemaSelect')).toContainText('All schemas')
		await expect(page.locator('#schemaSelect')).toBeDisabled()
		await expect.poll(() => query(page)).toEqual({})
	})
})
