/*!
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
import type { SeededRegister, SeededSchema } from '../_fixtures.ts'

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
	twoPropertySchema,
} from '../_fixtures.ts'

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
	schemaA = await createSchema(request, RUN, 'sa', twoPropertySchema(), {
		title: `Schema A ${RUN}`,
	})
	schemaB = await createSchema(request, RUN, 'sb', twoPropertySchema(), {
		title: `Schema B ${RUN}`,
	})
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

type PickerId = 'registerSelect' | 'schemaSelect'

/** The sidebar's register or schema picker. */
function picker(page: Page, id: PickerId): Locator {
	return page.locator(`#${id}`)
}

/** What a picker shows as chosen; empty when nothing is chosen. */
function chosen(page: Page, id: PickerId): Locator {
	return picker(page, id).locator('.vs__selected')
}

/** The open picker's option with this title. */
function option(page: Page, title: string): Locator {
	return page.locator('.vs__dropdown-option', { hasText: title })
}

/** Pick an option by its visible title in one of the sidebar's pickers. */
async function pick(page: Page, id: PickerId, title: string) {
	const select = picker(page, id)
	await select.locator('input').click()
	// The register list holds every register on the instance: narrow it first.
	await select.locator('input').fill(title)
	await option(page, title).click()
	await expect(chosen(page, id)).toHaveText(title)
}

/** The page address's query, as a plain object. */
function query(page: Page): Record<string, string> {
	return Object.fromEntries(new URL(page.url()).searchParams)
}

test.describe('the deleted items filters follow the register and land in the address', () => {
	test('picking a register and schema writes both to the address', async ({
		page,
	}) => {
		await page.goto(`${APP}/deleted`)
		await expect(picker(page, 'registerSelect').locator('input')).toBeEnabled({
			timeout: 30_000,
		})

		await pick(page, 'registerSelect', regA.title)
		await expect.poll(() => query(page).register).toBe(String(regA.id))

		await pick(page, 'schemaSelect', schemaA.title)
		await expect
			.poll(() => query(page))
			.toEqual({
				register: String(regA.id),
				schema: String(schemaA.id),
			})

		// A reload starts from the address: the same filters come back.
		await page.reload()
		await expect(chosen(page, 'registerSelect')).toHaveText(regA.title, {
			timeout: 30_000,
		})
		await expect(chosen(page, 'schemaSelect')).toHaveText(schemaA.title)
	})

	test('switching the register drops the old schema, in the pickers and in the address', async ({
		page,
	}) => {
		await page.goto(`${APP}/deleted?register=${regA.id}&schema=${schemaA.id}`)
		await expect(chosen(page, 'schemaSelect')).toHaveText(schemaA.title, {
			timeout: 30_000,
		})

		await pick(page, 'registerSelect', regB.title)

		// The schema of register A is gone at once, and the address follows.
		await expect(chosen(page, 'schemaSelect')).toHaveCount(0)
		await expect.poll(() => query(page)).toEqual({ register: String(regB.id) })

		// Only register B's schema is offered now.
		await picker(page, 'schemaSelect').locator('input').click()
		await expect(option(page, schemaB.title)).toBeVisible()
		await expect(option(page, schemaA.title)).toHaveCount(0)
	})

	test('clearing the register clears the schema too', async ({ page }) => {
		await page.goto(`${APP}/deleted?register=${regA.id}&schema=${schemaA.id}`)
		const register = picker(page, 'registerSelect')
		await expect(chosen(page, 'schemaSelect')).toHaveText(schemaA.title, {
			timeout: 30_000,
		})

		await register.hover()
		await register.getByRole('button', { name: /clear/i }).click()

		await expect(chosen(page, 'registerSelect')).toHaveCount(0)
		await expect(chosen(page, 'schemaSelect')).toHaveCount(0)
		// Without a register there is nothing to choose a schema from.
		await expect(picker(page, 'schemaSelect').locator('input')).toBeDisabled()
		await expect.poll(() => query(page)).toEqual({})
	})
})
