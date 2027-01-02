/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A contact linked to two objects shows both under their schema (contacts-leaf-cases-panel 3.2).
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The PHP tests cover the grouping, the bound and the absence of any unreadable count; the
 * library's jest spec covers the widget against a stub. This spec drives the
 * two leaf surfaces in a browser, on the reference app petstore (coordinator
 * decision 6 Dec 2026: petstore places the `contact-search` leaf on its
 * Contacts page):
 * - a new contact is created on one pet and the same card linked to a second
 *   pet, through the object contacts API;
 * - the index surface finds the contact by part of its name, in lower case, in
 *   the reader's own address book;
 * - opening it shows the detail surface: both objects, each under its schema's
 *   title with the count, each row with its role and status, and a way back
 *   to the results.
 *
 * Without petstore's Contacts page on the instance the spec skips. It deletes
 * the objects it created; the contact card stays in the admin's address book
 * (each run uses its own name and picks its result by UID).
 */

import type { APIRequestContext } from '@playwright/test'

import { seedFirstVisitOverlaysSeen } from '@conduction/nextcloud-vue/testing/playwright'
import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const PAGE = '/index.php/apps/petstore/contacts'
const MANIFEST = `${API}/manifest/petstore`
const RUN = `${Date.now()}`.slice(-6)
const CONTACT = `Leaf Contact ${RUN}`

/**
 * Create an object and answer its id.
 *
 * @param request The API context (admin, basic auth).
 * @param schema The petstore schema slug.
 * @param data The object.
 * @return The object's id.
 */
async function createObject(
	request: APIRequestContext,
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const response = await request.post(`${API}/objects/petstore/${schema}`, {
		data,
	})
	expect(
		response.status(),
		`POST ${schema}: ${await response.text()}`,
	).toBeLessThan(300)
	return (await response.json()).id
}

test.describe('contacts-leaf-cases-panel', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	const created: Array<[string, string]> = []

	test.beforeEach(async ({ request }) => {
		const response = await request.get(MANIFEST)
		const manifest = response.ok() ? await response.json() : null
		const placed = (manifest?.pages ?? []).some(
			(page: { config?: { widgets?: Array<{ type?: string }> } }) =>
				(page?.config?.widgets ?? []).some(
					(widget) => widget?.type === 'contact-search',
				),
		)
		test.skip(
			!placed,
			'petstore is not on this instance or places no contact-search leaf',
		)
	})

	test.afterEach(async ({ request }) => {
		for (const [schema, id] of created.reverse()) {
			await request.delete(`${API}/objects/petstore/${schema}/${id}`)
		}
	})

	// @e2e integration-contacts::a-contact-linked-to-two-cases-shows-both
	// @e2e integration-contacts::a-partial-name-finds-the-contact
	test('a partial name finds the contact, and its panel lists both linked objects under their schema', async ({
		page,
		request,
	}) => {
		const category = await createObject(request, 'category', {
			name: `Leaf category ${RUN}`,
		})
		created.push(['category', category])
		const rex = await createObject(request, 'pet', {
			name: `Leaf Rex ${RUN}`,
			status: 'available',
			category,
		})
		created.push(['pet', rex])
		const bella = await createObject(request, 'pet', {
			name: `Leaf Bella ${RUN}`,
			status: 'pending',
			category,
		})
		created.push(['pet', bella])

		const made = await request.post(
			`${API}/objects/petstore/pet/${rex}/contacts/new`,
			{
				data: {
					displayName: CONTACT,
					email: `leaf-${RUN}@example.org`,
					role: 'owner',
				},
			},
		)
		expect(made.status(), `contacts/new: ${await made.text()}`).toBe(201)
		const card = await made.json()
		const linked = await request.post(
			`${API}/objects/petstore/pet/${bella}/contacts`,
			{
				data: {
					addressbookId: card.addressbookId,
					contactUri: card.contactUri,
					role: 'owner',
				},
			},
		)
		expect(linked.status(), `link: ${await linked.text()}`).toBe(201)

		await seedFirstVisitOverlaysSeen(page, 'petstore')
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		const search = page
			.locator(
				'input[data-testid="cn-contact-cases-search"], [data-testid="cn-contact-cases-search"] input',
			)
			.first()
		await expect(search).toBeVisible({ timeout: 30_000 })
		await search.fill('leaf contact')
		const result = page.getByTestId(`cn-contact-cases-open-${card.contactUid}`)
		await expect(
			result,
			'a partial, lower-case name finds the contact',
		).toBeVisible({ timeout: 30_000 })
		await result.click()

		const group = page.locator('.cn-contact-cases-widget__group')
		await expect(group, 'one schema, one group').toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(
			group.getByRole('heading'),
			'headed by the schema title, with the count',
		).toHaveText(/^\s*Pet\s*\(2\)\s*$/)
		const rows = group.locator('.cn-contact-cases-widget__row')
		await expect(rows).toHaveCount(2)
		await expect(rows.filter({ hasText: `Leaf Rex ${RUN}` })).toContainText(
			'owner',
		)
		await expect(rows.filter({ hasText: `Leaf Rex ${RUN}` })).toContainText(
			'available',
		)
		await expect(rows.filter({ hasText: `Leaf Bella ${RUN}` })).toContainText(
			'owner',
		)
		await expect(rows.filter({ hasText: `Leaf Bella ${RUN}` })).toContainText(
			'pending',
		)
		await expect(
			page.getByTestId('cn-contact-cases-back'),
			'opened from the search, so there is a way back',
		).toBeVisible()
	})
})
