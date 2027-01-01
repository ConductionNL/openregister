import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The edit and delete modals of a source, driven from the Sources page
 * (openspec/specs/entity-management-modals/spec.md): the edit modal opens
 * filled from the selected source, a save that succeeds reports it and
 * closes, a save the server refuses keeps the modal open with the error on
 * screen, and the delete confirmation removes the source and closes.
 *
 * The failing save is a real server answer for the real request, made to
 * fail with `page.route()` on that one PUT; everything else hits the stack.
 * Each test seeds its own source over the API and removes it afterwards.
 */
import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const APP = '/index.php/apps/openregister'
const API = `${APP}/api/sources`
const RUN_ID = `e2e-src-${Date.now().toString(36)}`

/**
 * Create one internal source and hand back its id.
 *
 * @param request The API context (Basic auth from the config).
 * @param title The source title.
 */
async function seedSource(
	request: APIRequestContext,
	title: string,
): Promise<number> {
	const response = await request.post(API, {
		headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
		data: { title, description: 'e2e fixture source', type: 'internal' },
	})
	expect(response.status(), await response.text()).toBeLessThanOrEqual(201)
	return (await response.json()).id
}

/**
 * Open the Sources page and hand back this source's card, stepping through
 * the pages when the list is longer than one (navigation only).
 *
 * @param page The page.
 * @param title The source title.
 */
async function sourceCard(page: Page, title: string): Promise<Locator> {
	await page.goto(`${APP}/sources`, { waitUntil: 'domcontentloaded' })
	const card = page.locator('.card', {
		has: page.locator('.cardHeader h2', { hasText: title }),
	})
	const next = page.getByRole('button', { name: /^Next$/ }).first()
	await expect(page.locator('.card').first()).toBeVisible({ timeout: 30_000 })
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
 * Open one entry of a card's Actions menu.
 *
 * @param page The page.
 * @param card The card.
 * @param entry The menu entry label.
 */
async function cardAction(page: Page, card: Locator, entry: RegExp): Promise<void> {
	await card.getByRole('button', { name: /Actions/ }).click()
	await page.getByRole('menuitem', { name: entry }).click()
}

test.describe('entity management modals — a source', () => {
	test.use({ storageState: STORAGE_STATE })

	const created: number[] = []

	test.afterAll(async ({ request }) => {
		for (const id of created) {
			await request.delete(`${API}/${id}`).catch(() => {})
		}
	})

	/**
	 * @e2e entity-management-modals::open-edit-modal-hydrates-from-store
	 * @e2e entity-management-modals::save-success-closes-the-dialog
	 */
	test('the edit modal opens filled from the source, and a successful save reports it and closes', async ({
		page,
		request,
	}) => {
		const title = `E2E edit ${RUN_ID}`
		created.push(await seedSource(request, title))
		const card = await sourceCard(page, title)

		await cardAction(page, card, /^Edit/)
		const dialog = page.getByRole('dialog', { name: 'Edit source' })
		await expect(dialog).toBeVisible()
		// Hydrated from the selected source, not an empty "Add" form.
		const titleField = dialog.getByLabel('Title *')
		await expect(titleField).toHaveValue(title)
		await expect(dialog.getByLabel('Description')).toHaveValue(
			'e2e fixture source',
		)

		const renamed = `${title} renamed`
		await titleField.fill(renamed)
		await dialog.getByRole('button', { name: /^Save$/ }).click()

		await expect(dialog.getByText('Source successfully updated')).toBeVisible()
		await expect(dialog).toBeHidden({ timeout: 10_000 })
		// The save really happened on the server.
		const id = created[created.length - 1]
		const stored = await (await request.get(`${API}/${id}`)).json()
		expect(stored.title).toBe(renamed)
	})

	/**
	 * @e2e entity-management-modals::save-failure-keeps-the-dialog-open
	 */
	test('a save the server refuses keeps the modal open and shows the error', async ({
		page,
		request,
	}) => {
		const title = `E2E refused ${RUN_ID}`
		const id = await seedSource(request, title)
		created.push(id)
		const card = await sourceCard(page, title)

		// The store saves through /api/v1/sources/{id}; the unversioned path
		// is matched too.
		await page.route(
			new RegExp(`/api/(v1/)?sources/${id}(\\?|$)`),
			async (route) => {
				if (
					route.request().method() === 'PUT'
					|| route.request().method() === 'PATCH'
				) {
					await route.fulfill({
						status: 500,
						contentType: 'application/json',
						body: JSON.stringify({ error: 'E2E refused save' }),
					})
					return
				}
				await route.continue()
			},
		)

		await cardAction(page, card, /^Edit/)
		const dialog = page.getByRole('dialog', { name: 'Edit source' })
		await dialog.getByLabel('Title *').fill(`${title} never stored`)
		await dialog.getByRole('button', { name: /^Save$/ }).click()

		// The failure is rendered in the modal's error note, naming the status.
		await expect(dialog.getByText(/status: 500/)).toBeVisible()
		await expect(dialog.getByText('Source successfully updated')).toHaveCount(0)
		// Still open, still holding what the user typed, after the close delay
		// a success would have used.
		await page.waitForTimeout(2_500)
		await expect(dialog).toBeVisible()
		await expect(dialog.getByLabel('Title *')).toHaveValue(
			`${title} never stored`,
		)
		const stored = await (await request.get(`${API}/${id}`)).json()
		expect(stored.title).toBe(title)
	})

	/**
	 * @e2e entity-management-modals::confirm-delete-on-a-single-source
	 */
	test('confirming delete removes the source and closes the dialog', async ({
		page,
		request,
	}) => {
		const title = `E2E delete ${RUN_ID}`
		const id = await seedSource(request, title)
		created.push(id)
		const card = await sourceCard(page, title)

		await cardAction(page, card, /^Delete/)
		const dialog = page.getByRole('dialog', { name: 'Delete source' })
		await expect(dialog).toContainText(title)
		await dialog.getByRole('button', { name: /^Delete$/ }).click()

		await expect(dialog.getByText('Source successfully deleted')).toBeVisible()
		await expect(dialog).toBeHidden({ timeout: 10_000 })
		await expect(page.locator('.cardHeader h2', { hasText: title })).toHaveCount(
			0,
		)
		expect((await request.get(`${API}/${id}`)).status()).toBe(404)
	})
})
