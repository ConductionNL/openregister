/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A macro invoked from a list lands on the next item (macro-flows-with-next-item 4.1).
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * `ObjectActionsControllerTest` covers the binding, the right, the run result
 * and `next`; the library's jest covers the dispatcher stepping on. This spec
 * drives the whole chain in a browser, on the reference app petstore
 * (coordinator decision 6 Dec 2026: leaf surfaces are verified on petstore):
 * petstore's pet schema declares the flow 'Mark sold' (manual trigger with
 * `next: "next"`, one object write) and the action `mark-sold` bound to it,
 * and its pet page is list-navigated (`listNavigation: true`) and offers the
 * action from the header.
 * - the shipped flow is adopted first, as an administrator does: a flow nobody
 *   owns never runs;
 * - a pet is opened from the pet list, the macro is run from the
 *   header's Actions menu, and the run answers `next: "next"`;
 * - the pet reads `sold`, the audit trail names the action and the run, and
 *   the page has stepped on to the next pet of the same list.
 *
 * Skips without petstore's `mark-sold` action. Removes the pets and category it made.
 */

import type { APIRequestContext } from '@playwright/test'

import { seedFirstVisitOverlaysSeen } from '@conduction/nextcloud-vue/testing/playwright'
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 8)
const MACRO_ITEM =
	'[data-testid="cn-action-or-action-mark-sold"], [data-testid="cn-action-mark-sold"]'

test.describe('macro-action', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let categoryId = ''
	const pets: string[] = []
	let skipReason = ''

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const category = await admin.post(`${API}/objects/petstore/category`, {
			data: { name: `MA category ${RUN}` },
		})
		if (category.status() >= 300) {
			skipReason =
				'petstore is not installed: no list-navigated page offers a macro'
			return
		}
		categoryId = (await category.json()).id
		for (const name of ['Alpha', 'Bravo', 'Charlie']) {
			const pet = await admin.post(`${API}/objects/petstore/pet`, {
				data: {
					name: `MA ${name} ${RUN}`,
					status: 'available',
					category: categoryId,
				},
			})
			expect(pet.status(), await pet.text()).toBeLessThan(300)
			pets.push((await pet.json()).id)
		}
		const listed = await admin.get(
			`${API}/objects/petstore/pet/${pets[0]}/actions`,
		)
		const macro = (
			(listed.ok() ? (await listed.json()).actions : []) as Array<
				Record<string, unknown>
			>
		).find((a) => a.key === 'mark-sold')
		if (macro === undefined) {
			skipReason = 'petstore declares no mark-sold macro'
			return
		}

		// A shipped flow has no owner until an administrator adopts it, and an unowned flow never runs.
		const flows = await admin.get(`${API}/flows`, { params: { _limit: 500 } })
		const body = await flows.json()
		const flow = ((body.results ?? body) as Array<Record<string, unknown>>).find(
			(f) => f.name === 'Mark sold' && f.app === 'petstore',
		)
		expect(flow, 'the declared flow is stored').toBeDefined()
		if (!flow?.owner) {
			const adopted = await admin.post(`${API}/flows/${flow?.id}/adopt`)
			expect(adopted.status(), await adopted.text()).toBe(200)
		}
	})

	test.afterAll(async () => {
		for (const id of pets) {
			await admin.delete(`${API}/objects/petstore/pet/${id}`)
		}
		if (categoryId !== '') {
			await admin.delete(`${API}/objects/petstore/category/${categoryId}`)
		}
		await admin.dispose()
	})

	// @e2e declared-actions::a-macro-closes-and-notifies-in-one-click
	test('a macro run from a list-navigated page changes the record and steps to the next item', async ({
		browser,
	}) => {
		test.skip(skipReason !== '', skipReason)
		const context = await browser.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {},
			viewport: { width: 1440, height: 900 },
		})
		await seedFirstVisitOverlaysSeen(context, ['petstore', 'openregister'])
		const page = await context.newPage()
		await page.goto('/index.php/login')
		await page.fill('#user', ADMIN)
		await page.fill('#password', ADMIN_PASS)
		await page.click('button[type=submit]')
		await page.waitForURL((url) => !url.pathname.includes('/login'))

		// The pet list, and the first of this run's pets opened from it.
		await page.goto('/index.php/apps/petstore/examples')
		const firstRow = page.getByRole('link', {
			name: `MA Alpha ${RUN}`,
			exact: true,
		})
		await expect(firstRow).toBeVisible({ timeout: 30_000 })
		await firstRow.click()
		await page.waitForURL(/\/examples\/[0-9a-f-]{36}/, { timeout: 30_000 })
		const openedId = (page.url().match(/\/examples\/([0-9a-f-]{36})/) ?? [])[1]
		expect(pets).toContain(openedId)
		const openedName = (
			await (await admin.get(`${API}/objects/petstore/pet/${openedId}`)).json()
		).name
		await expect(page.getByRole('heading', { name: openedName })).toBeVisible({
			timeout: 30_000,
		})

		// The macro, from the header's Actions menu.
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await expect(page.locator(MACRO_ITEM)).toHaveCount(1)
		const run = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r
					.url()
					.includes(`/objects/petstore/pet/${openedId}/actions/mark-sold`),
		)
		await page.locator(MACRO_ITEM).getByRole('menuitem').click()
		const answer = await run
		expect(answer.status()).toBe(200)
		const result = await answer.json()
		expect(result).toMatchObject({
			action: 'mark-sold',
			kind: 'flow',
			outcome: 'completed',
			next: 'next',
		})

		// The change is made, and the page has stepped on to another pet of the same list.
		const sold = await (
			await admin.get(`${API}/objects/petstore/pet/${openedId}`)
		).json()
		expect(sold.status).toBe('sold')
		await page.waitForURL(
			(url) =>
				/\/examples\/[0-9a-f-]{36}/.test(url.pathname)
				&& !url.pathname.includes(openedId),
			{ timeout: 30_000 },
		)
		const nextId = (page.url().match(/\/examples\/([0-9a-f-]{36})/) ?? [])[1]
		expect(pets, 'the next item is one of the same list').toContain(nextId)
		const nextName = (
			await (await admin.get(`${API}/objects/petstore/pet/${nextId}`)).json()
		).name
		await expect(page.getByRole('heading', { name: nextName })).toBeVisible({
			timeout: 30_000,
		})

		// One history line names the action and the run.
		const history = await (
			await admin.get(
				`${API}/objects/petstore/pet/${openedId}/actions/history`,
			)
		).json()
		expect(history.results).toHaveLength(1)
		expect(history.results[0]).toMatchObject({
			action: 'mark-sold',
			run: result.run,
			outcome: 'completed',
			user: ADMIN,
		})
		await context.close()
	})
})
