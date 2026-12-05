/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who may see and change one field, set in the property editor
 * (modelling-field-access-editor 2.1 and 2.3), in a browser and over the API.
 *
 * @e2e row-field-level-security::an-hr-administrator-hides-the-salary-field
 * @e2e row-field-level-security::a-caseworker-sees-a-locked-field-and-cannot-change-it-through-the-api
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The component test pins the block the table writes, and the render and save
 * tests pin `@self.readOnlyProperties` and the 403. This spec runs the path a
 * functional administrator takes: add `salaris` in the property editor, tick
 * Read and Change for the HR group only, save, read the stored block back, and
 * then read a medewerker as a user outside HR, who does not get `salaris` at
 * all. A second field readable by everyone but changeable by HR only is listed
 * in that user's `@self.readOnlyProperties`, and a PATCH of it is refused with
 * 403 naming it.
 *
 * SELF-CLEANING. The register, schema, group and user are created under a
 * per-run name and removed in `afterAll`.
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const BASE = resolveBaseUrl()
const API = '/index.php/apps/openregister/api'
const RUN_ID = `e2e${Date.now()}`
const HR = `hr-${RUN_ID}`
const OUTSIDER = `buiten-${RUN_ID}`
const OUTSIDER_PASS = 'Fa-Outsider-Pass-123'
const JSON_HEADERS = { Accept: 'application/json', 'Content-Type': 'application/json' }
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

/** Create one entity over the API and return its id. */
async function create(request: APIRequestContext, url: string, data: Record<string, unknown>): Promise<string> {
	const resp = await request.post(url, { headers: JSON_HEADERS, data })
	expect(resp.status(), `POST ${url} is accepted: ${await resp.text()}`).toBeLessThan(300)
	return String((await resp.json()).id)
}

test.describe.configure({ mode: 'serial' })

test.describe('field-access-editor', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })
	test.setTimeout(120_000)

	let schemaId: string
	let registerId: string
	let outsider: APIRequestContext

	test.beforeAll(async ({ request }) => {
		await request.post('/ocs/v1.php/cloud/groups', { headers: OCS, form: { groupid: HR } })
		const user = await request.post('/ocs/v1.php/cloud/users', { headers: OCS, form: { userid: OUTSIDER, password: OUTSIDER_PASS } })
		expect(user.ok(), `the outsider is created: ${await user.text()}`).toBeTruthy()

		schemaId = await create(request, `${API}/schemas`, {
			title: `Medewerkers ${RUN_ID}`,
			slug: `${RUN_ID}-medewerker`,
			properties: {
				naam: { type: 'string' },
				functie: {
					type: 'string',
					authorization: { read: [{ group: 'authenticated' }], update: [{ group: HR }] },
				},
			},
			authorization: { create: ['authenticated'], read: ['authenticated'], update: ['authenticated'], delete: ['authenticated'] },
		})
		registerId = await create(request, `${API}/registers`, {
			title: `Medewerkers ${RUN_ID}`,
			slug: `${RUN_ID}-register`,
			schemas: [Number(schemaId)],
		})
		outsider = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: { Authorization: `Basic ${Buffer.from(`${OUTSIDER}:${OUTSIDER_PASS}`).toString('base64')}`, ...JSON_HEADERS },
		})
	})

	test.afterAll(async ({ request }) => {
		if (registerId) {
			await request.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await request.delete(`${API}/schemas/${schemaId}`)
		}
		await request.delete(`/ocs/v1.php/cloud/users/${OUTSIDER}`, { headers: OCS })
		await request.delete(`/ocs/v1.php/cloud/groups/${HR}`, { headers: OCS })
	})

	// @e2e row-field-level-security::an-hr-administrator-hides-the-salary-field
	test('the property editor stores Read and Change for HR only', async ({ page, request }) => {
		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, { waitUntil: 'domcontentloaded' })
		await page.getByRole('button', { name: 'Actions', exact: true }).first().click()
		await page.locator('[data-testid="add-schema-property"]').first().click()

		const dialog = page.getByRole('dialog', { name: /Add Property to/ })
		const section = dialog.locator('[data-testid="property-field-access"]')
		await expect(section, 'the form has a field access section').toBeVisible({ timeout: 30_000 })
		await expect(section.locator(`[data-testid="cn-property-access-row-${HR}"]`), 'the HR group is offered').toBeVisible({ timeout: 30_000 })

		await dialog.getByLabel('Title*').fill('salaris')
		await section.locator(`[data-testid="cn-property-access-read-${HR}"] input`).check({ force: true })
		await section.locator(`[data-testid="cn-property-access-update-${HR}"] input`).check({ force: true })

		await dialog.getByRole('button', { name: 'Add', exact: true }).click()
		await expect(dialog.getByText('Property successfully added')).toBeVisible({ timeout: 30_000 })

		const stored = await (await request.get(`${API}/schemas/${schemaId}`, { headers: { Accept: 'application/json' } })).json()
		expect(stored.properties.salaris.authorization, 'the block the handler reads').toEqual({ read: [{ group: HR }], update: [{ group: HR }] })
		expect(stored.properties.naam, 'a property without rules carries no block').not.toHaveProperty('authorization')
	})

	// @e2e row-field-level-security::an-hr-administrator-hides-the-salary-field
	test('a user outside HR does not see the salary', async ({ request }) => {
		const objectId = await create(request, `${API}/objects/${registerId}/${schemaId}`, { naam: 'Sanne de Vries', functie: 'Adviseur', salaris: 4200 })

		const asAdmin = await (await request.get(`${API}/objects/${registerId}/${schemaId}/${objectId}`, { headers: { Accept: 'application/json' } })).json()
		expect(asAdmin.salaris, 'the administrator reads it').toBe(4200)

		const read = await outsider.get(`${API}/objects/${registerId}/${schemaId}/${objectId}`)
		expect(read.ok(), `the outsider reads the medewerker: ${await read.text()}`).toBeTruthy()
		const body = await read.json()
		expect(body.naam).toBe('Sanne de Vries')
		expect(body, 'the salary is not in the outsider\'s read').not.toHaveProperty('salaris')
	})

	// @e2e row-field-level-security::a-caseworker-sees-a-locked-field-and-cannot-change-it-through-the-api
	test('a field the outsider may read but not change is listed and refused', async ({ request }) => {
		const objectId = await create(request, `${API}/objects/${registerId}/${schemaId}`, { naam: 'Daan Jansen', functie: 'Teamleider' })

		const body = await (await outsider.get(`${API}/objects/${registerId}/${schemaId}/${objectId}`)).json()
		expect(body.functie).toBe('Teamleider')
		expect(body['@self']?.readOnlyProperties ?? [], 'the client is told before it tries').toContain('functie')

		const patch = await outsider.patch(`${API}/objects/${registerId}/${schemaId}/${objectId}`, { data: { functie: 'Directeur' } })
		expect(patch.status(), 'the write is refused').toBe(403)
		expect(await patch.text(), 'the refusal names the field').toContain('functie')
	})
})
