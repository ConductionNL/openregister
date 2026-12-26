/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A changed authorisation rule and a deleted record type are traceable on the
 * audit trail page (enhanced-audit-trail, "Changes to authorisation rules, API
 * tokens and record types are on the audit trail").
 *
 * An administrator widens the read rule of a `meldingen` schema from
 * `behandelaars` to `behandelaars` + `stagiairs`, and deletes an empty
 * `oude-meldingen` schema. On the audit trail page, under "Administrative
 * changes", the details of each entry name the administrator, the schema, and
 * for the rule its value before and after.
 *
 * WHAT THIS CAUGHT. The deleted schema's entry read `*****oude` for its slug
 * and `*****robe` for its title: the explicit-reveal masker treated an
 * administrative row as a record row of a schema it could no longer read and
 * masked every value, so a deleted record type was untraceable by name.
 *
 * Hermetic: own groups, schemas under a per-run slug; the remaining schema is
 * removed afterwards.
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
const BEHANDELAARS = `behandelaars-${RUN}`
const STAGIAIRS = `stagiairs-${RUN}`
const MELDINGEN = `meldingen-${RUN}`
const OUDE = `oude-meldingen-${RUN}`

type Row = { id: number | string; action: string; schema: number | string | null }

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

test.describe('audit trail: authorisation rules and record types', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let meldingenId = ''
	let oudeId = ''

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
		for (const group of [BEHANDELAARS, STAGIAIRS]) {
			const made = await admin.post('/ocs/v2.php/cloud/groups', {
				form: { groupid: group },
			})
			expect(
				made.ok(),
				`group ${group} create failed: ${await made.text()}`,
			).toBeTruthy()
		}

		const meldingen = await admin.post(`${API}/schemas`, {
			data: {
				title: `Meldingen ${RUN}`,
				slug: MELDINGEN,
				properties: { status: { type: 'string' } },
				authorization: { read: [BEHANDELAARS] },
			},
		})
		expect(
			meldingen.ok(),
			`schema create failed: ${await meldingen.text()}`,
		).toBeTruthy()
		meldingenId = String((await meldingen.json()).id)

		const widened = await admin.put(`${API}/schemas/${meldingenId}`, {
			data: {
				title: `Meldingen ${RUN}`,
				slug: MELDINGEN,
				properties: { status: { type: 'string' } },
				authorization: { read: [BEHANDELAARS, STAGIAIRS] },
			},
		})
		expect(
			widened.ok(),
			`rule change failed: ${await widened.text()}`,
		).toBeTruthy()

		const oude = await admin.post(`${API}/schemas`, {
			data: { title: `Oude meldingen ${RUN}`, slug: OUDE, properties: {} },
		})
		expect(oude.ok(), `schema create failed: ${await oude.text()}`).toBeTruthy()
		oudeId = String((await oude.json()).id)
		const deleted = await admin.delete(`${API}/schemas/${oudeId}`)
		expect(
			deleted.ok(),
			`schema delete failed: ${await deleted.text()}`,
		).toBeTruthy()
	})

	test.afterAll(async () => {
		if (meldingenId !== '') await admin.delete(`${API}/schemas/${meldingenId}`)
		for (const group of [BEHANDELAARS, STAGIAIRS]) {
			await admin.delete(`/ocs/v2.php/cloud/groups/${group}`)
		}
		await admin.dispose()
	})

	/** Open the administrative view and the details of the entry with this action and schema. */
	async function openDetails(
		page: Page,
		action: string,
		schemaId: string,
	): Promise<ReturnType<Page['getByRole']>> {
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		const administrativeSwitch = page
			.locator('.audit-category-switch')
			.getByText('Administrative changes', { exact: true })
		await expect(administrativeSwitch).toBeVisible({ timeout: 30_000 })
		const administrative = await listedRows(page, () =>
			administrativeSwitch.click(),
		)
		const entry = administrative.rows.find(
			(row) => row.action === action && String(row.schema) === schemaId,
		)
		expect(
			entry,
			`the ${action} entry of schema ${schemaId} is listed`,
		).toBeTruthy()

		const row = page
			.locator('tbody tr')
			.filter({ hasText: action.toUpperCase() })
			.filter({ hasText: schemaId })
			.first()
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.getByRole('button').last().click()
		await page.getByRole('menuitem', { name: 'View details' }).click()

		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Audit trail details' })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		return dialog
	}

	// @e2e enhanced-audit-trail::a-changed-authorisation-rule-is-traceable
	test('the rule change names the administrator, the schema and the rule before and after', async ({
		page,
	}) => {
		const dialog = await openDetails(
			page,
			'schema.authorization.updated',
			meldingenId,
		)
		const changes = dialog.locator('.changes-container')
		await expect(changes, 'the entry names the schema').toContainText(MELDINGEN)
		const text = await changes.innerText()
		const changed = JSON.parse(text)
		expect(changed.authorization.old.read, 'the rule before').toEqual([
			BEHANDELAARS,
		])
		expect(changed.authorization.new.read, 'the rule after').toEqual([
			BEHANDELAARS,
			STAGIAIRS,
		])
		await expect(
			dialog.locator('.detail-item').filter({ hasText: 'User' }).first(),
			'the entry names the administrator',
		).toContainText(ADMIN)
	})

	// @e2e enhanced-audit-trail::a-deleted-record-type-is-traceable
	test('the deleted schema is named by slug and title, not masked', async ({
		page,
	}) => {
		const dialog = await openDetails(page, 'schema.deleted', oudeId)
		const changes = dialog.locator('.changes-container')
		await expect(changes, 'the entry names the deleted schema').toContainText(
			OUDE,
		)
		await expect(changes).toContainText(`Oude meldingen ${RUN}`)
		await expect(changes, 'nothing is masked').not.toContainText('*****')
		await expect(
			dialog.locator('.detail-item').filter({ hasText: 'User' }).first(),
			'the entry names the administrator',
		).toContainText(ADMIN)
	})
})
