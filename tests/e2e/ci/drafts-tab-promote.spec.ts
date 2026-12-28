/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A caseworker promotes a named draft from the Drafts tab of an object
 * (content-versioning, scenario "A caseworker promotes a named draft").
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * `VersionsControllerTest` and the DraftPromoter tests pin the promotion over
 * doubles. What they cannot see is the tab on the real object page: that the
 * draft is listed with its key, that the Promote button reaches the route,
 * that the published status the API answers is the draft's afterwards, and
 * that the draft is gone from the tab.
 *
 * The fixture is one register, one schema with a `status` property, one
 * permit with status `nieuw` and a draft `status-update` that sets
 * `in_behandeling`, all created over the API under a per-run slug and removed
 * in `afterAll`.
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP = '/index.php/apps/openregister'
const API = `${APP}/api`
const RUN_ID = `e2edraft${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}

/**
 * Create one entity over the API and return its id.
 *
 * @param request The API context
 * @param url The collection URL
 * @param data The entity
 * @return The id
 */
async function create(request: APIRequestContext, url: string, data: Record<string, unknown>): Promise<string> {
	const resp = await request.post(url, { headers: JSON_HEADERS, data })
	expect(resp.status(), `POST ${url} is accepted`).toBeLessThan(300)
	const body = await resp.json()
	return String(body.id ?? body.uuid ?? body['@self']?.id)
}

test.describe('Drafts tab', () => {
	let registerId = ''
	let schemaId = ''
	let uuid = ''

	test.beforeAll(async ({ request }) => {
		schemaId = await create(request, `${API}/schemas`, {
			title: `Permit ${RUN_ID}`,
			slug: `permit-${RUN_ID}`,
			properties: { title: { type: 'string' }, status: { type: 'string' } },
		})
		registerId = await create(request, `${API}/registers`, {
			title: `Permits ${RUN_ID}`,
			slug: `permits-${RUN_ID}`,
			schemas: [Number(schemaId)],
		})
		uuid = await create(request, `${API}/objects/${registerId}/${schemaId}`, { title: 'Dakkapel', status: 'nieuw' })
		await create(request, `${API}/objects/${registerId}/${schemaId}/${uuid}/versions`, {
			key: 'status-update',
			object: { status: 'in_behandeling' },
		})
	})

	test.afterAll(async ({ request }) => {
		await request.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`, { headers: JSON_HEADERS })
		await request.delete(`${API}/registers/${registerId}`, { headers: JSON_HEADERS })
		await request.delete(`${API}/schemas/${schemaId}`, { headers: JSON_HEADERS })
	})

	test('a caseworker promotes a named draft', async ({ page, request }) => {
		const objectUrl = `${API}/objects/${registerId}/${schemaId}/${uuid}`
		const before = await (await request.get(objectUrl, { headers: JSON_HEADERS })).json()
		expect(before.status, 'a colleague who opened the permit before promotion sees nieuw').toBe('nieuw')

		await page.goto(`${APP}/objects/${registerId}/${schemaId}/${uuid}`)
		// A fresh instance may still show the first-time setup wizard over the page.
		const wizard = page.getByRole('dialog', { name: 'Set up Open Register' })
		if (await wizard.waitFor({ state: 'visible', timeout: 5_000 }).then(() => true, () => false)) {
			await wizard.getByRole('button', { name: 'Cancel' }).click()
		}
		await page.getByRole('tab', { name: 'Drafts' }).click()
		const tab = page.getByTestId('record-drafts-tab')
		await expect(tab.getByTestId('draft-status-update')).toBeVisible()

		await tab.getByTestId('draft-status-update').getByTestId('draft-promote').click()

		await expect(tab.getByTestId('draft-status-update')).toHaveCount(0)
		const after = await (await request.get(objectUrl, { headers: JSON_HEADERS })).json()
		expect(after.status, 'the published status is the draft\'s').toBe('in_behandeling')
	})
})
