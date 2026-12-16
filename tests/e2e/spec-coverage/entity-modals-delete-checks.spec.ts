import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two delete dialogs that must decide something before they delete
 * (openspec/specs/entity-management-modals/spec.md):
 *
 * 1. The delete-schema dialog checks, when it opens, which objects still use
 *    the schema: a schema whose register holds an object cannot be deleted
 *    (the confirm button is disabled and the count is named), while an unused
 *    schema offers the delete. The unused schema is the control: the same
 *    dialog, opened on a schema without objects, must decide the other way.
 * 2. A delete of an application the server refuses keeps the dialog open
 *    with the application still selected, so a second press retries the same
 *    application and succeeds. The refusal is a stubbed 500 on the first
 *    DELETE only; the retry reaches the stack.
 *
 * Everything is seeded over the API and removed afterwards.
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
} from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const APP = '/index.php/apps/openregister'
const RUN_ID = makeRunId()

/**
 * Open a card list page and hand back the card whose heading is this title,
 * stepping through the pages with Next when needed (navigation only).
 *
 * @param page The page.
 * @param route The list route.
 * @param cardSelector The card's own selector.
 * @param headingSelector The heading inside the card.
 * @param title The exact title.
 */
async function cardOn(
	page: Page,
	route: string,
	cardSelector: string,
	headingSelector: string,
	title: string,
): Promise<Locator> {
	await page.goto(`${APP}${route}`, { waitUntil: 'domcontentloaded' })
	await expect(page.locator(cardSelector).first()).toBeVisible({ timeout: 30_000 })
	const card = page.locator(cardSelector, {
		has: page.locator(headingSelector, {
			hasText: new RegExp(`^\\s*${title}\\s*$`),
		}),
	})
	const next = page.getByRole('button', { name: /^Next$/ }).first()
	for (let step = 0; step < 20 && (await card.count()) === 0; step++) {
		if ((await next.count()) === 0 || !(await next.isEnabled())) {
			break
		}
		await next.click()
		await page.waitForTimeout(300)
	}
	await expect(card).toBeVisible({ timeout: 30_000 })
	return card
}

/**
 * Open the schema card's header menu and choose Delete.
 *
 * @param page The page.
 * @param title The schema title.
 */
async function openDeleteSchema(page: Page, title: string): Promise<Locator> {
	const card = await cardOn(
		page,
		'/schemas',
		'.registerSchemaCard',
		'.cardTitleText',
		title,
	)
	await card
		.getByRole('button', { name: /^\s*Actions\s*$/ })
		.first()
		.click()
	await page.getByRole('menuitem', { name: /^Delete/ }).click()
	const dialog = page.getByRole('dialog', { name: 'Delete schema' })
	await expect(dialog).toBeVisible()
	return dialog
}

/**
 * Create one application and hand back its id.
 *
 * @param request The API context.
 * @param name The application name.
 */
async function seedApplication(
	request: APIRequestContext,
	name: string,
): Promise<number> {
	const response = await request.post(`${APP}/api/applications`, {
		headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
		data: { name, description: 'e2e fixture application' },
	})
	expect(response.status(), await response.text()).toBeLessThanOrEqual(201)
	return (await response.json()).id
}

test.describe('entity management modals — delete dialogs that decide first', () => {
	test.use({ storageState: STORAGE_STATE })

	/**
	 * @e2e entity-management-modals::a-delete-dialog-checks-what-still-uses-the-item-when-it-opens
	 */
	test('the delete-schema dialog refuses a schema whose objects still exist, and offers it once there are none', async ({
		page,
		request,
	}) => {
		const register = await createRegister(request, RUN_ID, 'delchk', {
			title: `E2E delchk ${RUN_ID}`,
		})
		const used = await createSchema(request, RUN_ID, 'used', undefined, {
			title: `E2E used ${RUN_ID}`,
		})
		const unused = await createSchema(request, RUN_ID, 'unused', undefined, {
			title: `E2E unused ${RUN_ID}`,
		})
		try {
			await linkSchemaToRegister(request, register, [used.id, unused.id])
			await createObject(request, register.id, used.id, {
				title: 'Still here',
				count: 1,
			})

			// A schema that still holds an object: the dialog counted it.
			const blocked = await openDeleteSchema(page, used.title)
			await expect(blocked).toContainText(register.title)
			await expect(blocked).toContainText('Objects: 1')
			await expect(
				blocked.getByRole('button', { name: /^Delete$/ }),
			).toBeDisabled()
			await blocked.getByRole('button', { name: /^Cancel$/ }).click()
			await expect(blocked).toBeHidden()

			// THE CONTROL: the same dialog on a schema without objects offers
			// the delete, so "disabled" above was a decision, not a dead button.
			const free = await openDeleteSchema(page, unused.title)
			await expect(free).toContainText(
				'Are you sure you want to permanently delete',
			)
			await expect(
				free.getByRole('button', { name: /^Delete$/ }),
			).toBeEnabled()
			await expect(free).not.toContainText('Objects:')
		} finally {
			await deleteSchema(request, used.id)
			await deleteSchema(request, unused.id)
			await deleteRegister(request, register.id)
		}
	})

	/**
	 * @e2e entity-management-modals::delete-failure-preserves-dialog-and-selection
	 */
	test('a refused application delete keeps the dialog open and the same application selected for the retry', async ({
		page,
		request,
	}) => {
		const name = `E2E app ${RUN_ID}`
		const id = await seedApplication(request, name)
		try {
			const card = await cardOn(
				page,
				'/applications',
				'.card',
				'.cardHeader h2',
				name,
			)

			// Refuse the first DELETE of this application only.
			let refused = 0
			const deletes: string[] = []
			await page.route(
				new RegExp(`/api/(v1/)?applications/${id}(\\?|$)`),
				async (route) => {
					if (route.request().method() !== 'DELETE') {
						await route.continue()
						return
					}
					deletes.push(route.request().url())
					if (refused === 0) {
						refused++
						await route.fulfill({
							status: 500,
							contentType: 'application/json',
							body: '{"error":"E2E refused delete"}',
						})
						return
					}
					await route.continue()
				},
			)

			await card.getByRole('button', { name: /Actions/ }).click()
			await page.getByRole('menuitem', { name: /^Delete/ }).click()
			const dialog = page.getByRole('dialog', { name: 'Delete application' })
			await expect(dialog).toContainText(name)
			const confirm = dialog.getByRole('button', { name: /^Delete$/ })

			await confirm.click()
			await expect.poll(() => deletes.length).toBe(1)
			// Refused: the dialog stays, still about the same application,
			// and its button is usable again (the loading state cleared).
			await expect(dialog).toBeVisible()
			await expect(dialog).toContainText(name)
			await expect(confirm).toBeEnabled()
			expect(
				(await request.get(`${APP}/api/applications/${id}`)).status(),
			).toBe(200)

			// The retry goes to the SAME application and succeeds.
			await confirm.click()
			await expect.poll(() => deletes.length).toBe(2)
			await expect(dialog).toBeHidden({ timeout: 10_000 })
			expect(deletes[1]).toBe(deletes[0])
			expect(
				(await request.get(`${APP}/api/applications/${id}`)).status(),
			).toBe(404)
		} finally {
			await request.delete(`${APP}/api/applications/${id}`).catch(() => {})
		}
	})
})
