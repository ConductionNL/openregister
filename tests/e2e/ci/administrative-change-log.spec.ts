/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The audit log keeps administrative changes apart from record history
 * (history-schema-and-settings-edits-audited 6.4, REQ-HSA-011).
 *
 * An administrator renames an organisation and edits a schema. On the audit
 * trails page, "Administrative changes" lists both rows; the default view
 * ("Record history") lists neither. The unit tests prove the store sends
 * `category=administrative` and the controller filters on it; this spec proves
 * the switch on the real page drives a real list.
 *
 * Hermetic: it creates its own organisation and schema and removes the schema.
 *
 * @e2e audit-trail::administrative-changes-are-a-view-of-their-own
 */

import type { APIRequestContext, Page, Response } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { randomBytes } from 'crypto'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const PAGE = '/index.php/apps/openregister/audit-trails'

const RUN = randomBytes(4).toString('hex')

type Row = {
	action: string
	objectUuid: string | null
	organisationId: string | null
	schema: number | string | null
	schemaUuid: string | null
}

/** Whether a list row is the organisation rename this spec made. */
function isOrganisationRow(row: Row, uuid: string): boolean {
	return (
		row.action === 'organisation.updated'
		&& (row.objectUuid === uuid || row.organisationId === uuid)
	)
}

/** Whether a list row is the schema edit this spec made. */
function isSchemaRow(row: Row, id: string, uuid: string): boolean {
	return (
		row.action === 'schema.updated'
		&& (String(row.schema) === id
			|| row.schemaUuid === uuid
			|| row.objectUuid === uuid)
	)
}

/** Wait for the next audit trail list request and return its rows. */
async function listedRows(
	page: Page,
	act: () => Promise<unknown>,
): Promise<{ response: Response; rows: Row[] }> {
	const listed = page.waitForResponse(
		(resp) =>
			/\/api\/(v1\/)?audit-trails\?/.test(resp.url())
			&& resp.request().method() === 'GET',
	)
	await act()
	const response = await listed
	expect(response.status(), 'the list answers').toBe(200)
	const body = await response.json()
	return { response, rows: (body.results ?? []) as Row[] }
}

test.describe('administrative change log', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let organisationUuid = ''
	let schemaId = ''
	let schemaUuid = ''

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

		const organisation = await admin.post(`${API}/organisations`, {
			data: { name: `e2e admin log org ${RUN}` },
		})
		expect(
			organisation.ok(),
			`organisation create failed: ${await organisation.text()}`,
		).toBeTruthy()
		const made = await organisation.json()
		organisationUuid = String((made.organisation ?? made).uuid)
		const renamed = await admin.put(`${API}/organisations/${organisationUuid}`, {
			data: { name: `e2e admin log org ${RUN} renamed` },
		})
		expect(
			renamed.ok(),
			`organisation rename failed: ${await renamed.text()}`,
		).toBeTruthy()

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e admin log schema ${RUN}`,
				slug: `e2e-admin-log-${RUN}`,
				properties: { title: { type: 'string', maxLength: 100 } },
			},
		})
		expect(
			schema.ok(),
			`schema create failed: ${await schema.text()}`,
		).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaUuid = String(schemaBody.uuid)
		const edited = await admin.put(`${API}/schemas/${schemaId}`, {
			data: {
				title: `e2e admin log schema ${RUN}`,
				properties: { title: { type: 'string', maxLength: 200 } },
			},
		})
		expect(
			edited.ok(),
			`schema edit failed: ${await edited.text()}`,
		).toBeTruthy()
	})

	test.afterAll(async () => {
		if (schemaId !== '') await admin.delete(`${API}/schemas/${schemaId}`)
		await admin.dispose()
	})

	test('the administrative view lists both changes, the default view neither', async ({
		page,
	}) => {
		const first = await listedRows(page, () =>
			page.goto(PAGE, { waitUntil: 'domcontentloaded' }),
		)
		expect(
			new URL(first.response.url()).searchParams.get('category'),
			'the default view asks for no administrative rows',
		).not.toBe('administrative')
		expect(
			first.rows.some((row) => isOrganisationRow(row, organisationUuid)),
			'the rename is not record history',
		).toBe(false)
		expect(
			first.rows.some((row) => isSchemaRow(row, schemaId, schemaUuid)),
			'the schema edit is not record history',
		).toBe(false)

		const administrativeSwitch = page
			.locator('.audit-category-switch')
			.getByText('Administrative changes', { exact: true })
		await expect(administrativeSwitch).toBeVisible({ timeout: 30_000 })
		const administrative = await listedRows(page, () =>
			administrativeSwitch.click(),
		)
		expect(
			new URL(administrative.response.url()).searchParams.get('category'),
		).toBe('administrative')
		expect(
			administrative.rows.some((row) =>
				isOrganisationRow(row, organisationUuid),
			),
			'the organisation rename is listed',
		).toBe(true)
		expect(
			administrative.rows.some((row) =>
				isSchemaRow(row, schemaId, schemaUuid),
			),
			'the schema edit is listed',
		).toBe(true)
		await expect(
			page
				.locator('tbody tr')
				.filter({ hasText: 'ORGANISATION.UPDATED' })
				.first(),
		).toBeVisible()
		await expect(
			page.locator('tbody tr').filter({ hasText: 'SCHEMA.UPDATED' }).first(),
		).toBeVisible()

		const back = await listedRows(page, () =>
			page
				.locator('.audit-category-switch')
				.getByText('Record history', { exact: true })
				.click(),
		)
		expect(
			back.rows.some((row) => isOrganisationRow(row, organisationUuid)),
		).toBe(false)
		expect(back.rows.some((row) => isSchemaRow(row, schemaId, schemaUuid))).toBe(
			false,
		)
		await expect(
			page.locator('tbody tr').filter({ hasText: 'ORGANISATION.UPDATED' }),
		).toHaveCount(0)
		await expect(
			page.locator('tbody tr').filter({ hasText: 'SCHEMA.UPDATED' }),
		).toHaveCount(0)
	})
})
