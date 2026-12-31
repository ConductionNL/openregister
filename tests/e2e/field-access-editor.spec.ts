/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHO MAY SEE AND CHANGE ONE FIELD, SET IN THE PROPERTY FORM.
 *
 * modelling-field-access-editor tasks 2.1 and 2.3. An administrator opens the
 * property form of a schema, ticks Read and Change for one group only in the
 * section "Field rights per role" (board OrProperty), and saves. The stored property
 * then carries the `authorization` block PropertyRbacHandler reads, and:
 *
 * - `salaris` (Read and Change for the run's own group) is gone from the object
 *   when e2e-other, who is not in that group, reads it;
 * - `toelichting` (Change for the run's own group, Read left to the schema) is
 *   read by e2e-other, listed in `@self.readOnlyProperties`, and a PATCH of it
 *   by e2e-other is answered 403 naming it.
 *
 * Uses the seeded accounts of tests/e2e/ci/seed.sh (e2e-other). SELF-CLEANING:
 * the schema, register, object and group are created per run and removed in
 * afterAll.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from './base-url.ts'

const BASE = resolveBaseUrl()
const STORAGE_STATE = path.resolve(__dirname, '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const SEEDED_PASS = 'E2e-Share-Pass-123'
const RUN = `fae${Date.now()}`
const GROUP = `${RUN}-hr`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
}

/** An API context signed in as one user, without a session cookie that would override it. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

test.describe.configure({ mode: 'serial' })

test.describe('field access editor', () => {
	test.use({ storageState: STORAGE_STATE })
	test.setTimeout(180_000)

	let registerId: string | null = null
	let schemaId: string | null = null
	let objectId: string | null = null

	test.beforeAll(async ({ request }) => {
		const group = await request.post('/ocs/v1.php/cloud/groups?format=json', {
			headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
			form: { groupid: GROUP },
		})
		expect(group.ok(), 'the run group is created').toBe(true)

		const schema = await request.post(`${API}/schemas`, {
			headers: JSON_HEADERS,
			data: {
				title: `Medewerker ${RUN}`,
				slug: `${RUN}-medewerker`,
				properties: { naam: { type: 'string' } },
				authorization: {
					create: ['authenticated'],
					read: ['authenticated'],
					update: ['authenticated'],
				},
			},
		})
		expect(schema.status(), 'the fixture schema is accepted').toBeLessThan(300)
		schemaId = String((await schema.json()).id)

		const register = await request.post(`${API}/registers`, {
			headers: JSON_HEADERS,
			data: {
				title: `Personeel ${RUN}`,
				slug: `${RUN}-personeel`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), 'the fixture register is accepted').toBeLessThan(
			300,
		)
		registerId = String((await register.json()).id)
	})

	test.afterAll(async ({ request }) => {
		if (objectId !== null) {
			await request.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			)
		}
		if (registerId !== null) {
			await request.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== null) {
			await request.delete(`${API}/schemas/${schemaId}`)
		}
		await request.delete(`/ocs/v1.php/cloud/groups/${GROUP}`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
	})

	/** Add one string property through the form, with the given access switches on. */
	async function addPropertyWithAccess(
		page: Page,
		name: string,
		switches: string[],
	): Promise<void> {
		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
			waitUntil: 'domcontentloaded',
		})
		const add = page.locator('[data-testid="add-schema-property"]').first()
		if (!(await add.isVisible().catch(() => false))) {
			await page
				.getByRole('button', { name: /actions/i })
				.first()
				.click()
		}
		await add.click()
		const dialog = page.getByRole('dialog', { name: /Add Property to/ })
		await expect(
			dialog.getByText('Field rights per role'),
			'the form shows the field access section',
		).toBeVisible({ timeout: 30_000 })

		await dialog.getByLabel('Title*').fill(name)
		await dialog
			.locator('.ASP-selectContainer')
			.first()
			.locator('.v-select')
			.first()
			.click()
		await page.getByRole('option', { name: 'string', exact: true }).click()

		for (const label of switches) {
			const toggle = dialog.getByRole('checkbox', { name: label })
			await toggle.check({ force: true })
			await expect(toggle, `${label} is on`).toBeChecked()
		}

		await dialog.getByRole('button', { name: 'Add', exact: true }).click()
		await expect(
			dialog.getByText('Property successfully added'),
			'the form reports the save',
		).toBeVisible({ timeout: 30_000 })
		await page.keyboard.press('Escape')
	}

	// @e2e row-field-level-security::an-hr-administrator-hides-the-salary-field
	test('the form writes the authorization block the server enforces', async ({
		page,
		request,
	}) => {
		await addPropertyWithAccess(page, 'salaris', [
			`${GROUP} Read`,
			`${GROUP} Change`,
		])
		await addPropertyWithAccess(page, 'toelichting', [`${GROUP} Change`])

		const stored = await (
			await request.get(`${API}/schemas/${schemaId}`, {
				headers: { Accept: 'application/json' },
			})
		).json()
		expect(
			stored.properties.salaris.authorization,
			'salaris carries read and update for the group',
		).toEqual({
			read: [{ group: GROUP }],
			update: [{ group: GROUP }],
		})
		expect(
			stored.properties.toelichting.authorization,
			'toelichting carries update for the group only',
		).toEqual({
			update: [{ group: GROUP }],
		})

		const created = await request.post(
			`${API}/objects/${registerId}/${schemaId}`,
			{
				headers: JSON_HEADERS,
				data: {
					naam: 'Fenna Bakker',
					salaris: '4200',
					toelichting: 'Parttime',
				},
			},
		)
		expect(
			created.status(),
			'the administrator creates the record',
		).toBeLessThan(300)
		objectId = String(
			(await created.json()).id ?? (await created.json())['@self']?.id,
		)
	})

	// @e2e row-field-level-security::a-caseworker-sees-a-locked-field-and-cannot-change-it-through-the-api
	test('a user outside the group does not see salaris and may not change toelichting', async () => {
		const other = await contextFor('e2e-other', SEEDED_PASS)
		const read = await other.get(
			`${API}/objects/${registerId}/${schemaId}/${objectId}`,
		)
		expect(read.status(), 'e2e-other reads the record').toBe(200)
		const body = await read.json()
		expect(body.naam).toBe('Fenna Bakker')
		expect('salaris' in body, 'salaris is hidden from e2e-other').toBe(false)
		expect(body.toelichting, 'toelichting is readable').toBe('Parttime')
		expect(
			body['@self']?.readOnlyProperties ?? [],
			'toelichting is read only for e2e-other',
		).toContain('toelichting')

		const patch = await other.patch(
			`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			{
				headers: JSON_HEADERS,
				data: { toelichting: 'Fulltime' },
			},
		)
		expect(patch.status(), 'a change of toelichting is refused').toBe(403)
		expect(await patch.text(), 'the refusal names the field').toContain(
			'toelichting',
		)
		await other.dispose()
	})
})
