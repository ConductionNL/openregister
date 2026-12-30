/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Renaming an organisation on the organisation page leaves an administrative
 * audit row with who, when and the old and new name (audit-trail-immutable).
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * EntityEditAuditListenerTest pins the row the listener writes for an
 * OrganisationUpdatedEvent. This spec renames through the real Edit
 * organisation dialog and reads the row back on the audit log page's
 * "Administrative changes" view.
 *
 * The organisation is created under a per-run name. It stays: the API offers
 * no delete for organisations (administrative-change-log.spec.ts does the same).
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN_ID = `e2e${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}
const OLD_NAME = `Gemeente Voorbeeld ${RUN_ID}`
const NEW_NAME = `Gemeente Voorbeeld-Noord ${RUN_ID}`

test.describe('organisation-rename-audit-ui', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 900 } })
	test.setTimeout(120_000)

	let organisationUuid = ''

	test.beforeAll(async ({ request }) => {
		const created = await request.post(`${API}/organisations`, {
			headers: JSON_HEADERS,
			data: { name: OLD_NAME },
		})
		expect(
			created.status(),
			`organisation create: ${await created.text()}`,
		).toBeLessThan(300)
		const body = await created.json()
		organisationUuid = String(body.organisation?.uuid ?? body.uuid ?? body.id)
	})

	// @e2e audit-trail-immutable::a-renamed-organisation-is-recorded-with-who-and-when
	test('the rename on the organisation page shows as an organisation.updated row with the old and new name', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/openregister/organisation', {
			waitUntil: 'domcontentloaded',
		})
		await page
			.getByRole('button', { name: 'Table' })
			.or(page.getByText('Table', { exact: true }))
			.first()
			.click()
		const row = page.locator('tr').filter({ hasText: OLD_NAME })
		await expect(row).toHaveCount(1, { timeout: 30_000 })

		const dialog = page.getByRole('dialog', { name: 'Edit organisation' })
		await expect(async () => {
			await row.getByRole('button', { name: 'Actions' }).click()
			await page
				.getByRole('menuitem', { name: 'Edit' })
				.click({ timeout: 3_000 })
			await expect(dialog).toBeVisible({ timeout: 3_000 })
		}).toPass({ timeout: 30_000 })

		const name = dialog.getByLabel('Name *')
		await name.fill(NEW_NAME)
		const saved = page.waitForResponse(
			(resp) =>
				resp.url().includes(`/organisations/${organisationUuid}`)
				&& ['PUT', 'PATCH'].includes(resp.request().method()),
		)
		await dialog.getByRole('button', { name: 'Save' }).click()
		expect((await saved).status(), 'the rename is saved').toBeLessThan(300)

		// The administrative view of the audit log page.
		const listed = page.waitForResponse(
			(resp) =>
				/\/api\/(v1\/)?audit-trails\?/.test(resp.url())
				&& resp.url().includes('category=administrative'),
		)
		await page.goto(
			'/index.php/apps/openregister/audit-trails?action=organisation.updated',
			{ waitUntil: 'domcontentloaded' },
		)
		await page
			.locator('.audit-category-switch')
			.getByText('Administrative changes', { exact: true })
			.click()
		const rows: Array<{
			action: string
			user: string
			created: string
			objectUuid?: string
			organisationId?: string
			changed?: {
				fields?: Array<{ path: string; old: unknown; new: unknown }>
			}
		}> = (await (await listed).json()).results
		const mine = rows.find(
			(r) =>
				r.action === 'organisation.updated'
				&& (r.objectUuid === organisationUuid
					|| r.organisationId === organisationUuid)
				&& Array.isArray(r.changed?.fields),
		)
		expect(
			mine,
			'an organisation.updated row for this organisation',
		).toBeTruthy()
		expect(mine?.user, 'the administrator as user').toBe('admin')
		expect(
			Date.now() - Date.parse(String(mine?.created)),
			'the moment',
		).toBeLessThan(10 * 60_000)
		expect(mine?.changed?.fields, 'a field entry for name').toContainEqual({
			path: 'name',
			old: OLD_NAME,
			new: NEW_NAME,
		})

		const shown = page
			.locator('tbody tr')
			.filter({ hasText: 'ORGANISATION.UPDATED' })
			.first()
		await expect(shown, 'the administrative view lists the row').toBeVisible({
			timeout: 30_000,
		})
		await shown.getByRole('button').last().click()
		await page.getByRole('menuitem', { name: 'View changes' }).click()
		const changes = page
			.getByRole('dialog')
			.filter({ hasText: 'Changes for audit trail' })
		await expect(changes).toContainText(OLD_NAME, { timeout: 30_000 })
		await expect(changes).toContainText(NEW_NAME)
	})
})
