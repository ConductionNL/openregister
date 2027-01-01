/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PDF in the export dialog (openspec/specs/export-pdf-format), in a browser.
 *
 * openregister converts its PDF through an office server (Collabora through
 * richdocuments, or Euro-Office). A clean instance has none, so a PDF export
 * is refused with HTTP 501 and the spec says the UI SHALL show that message:
 * a PDF request never fails silently. This spec picks PDF in the register
 * page's export dialog and proves the dialog names the missing office server,
 * instead of "Request failed with status code 501" (the dialog read the error
 * from a blob body it never parsed) or no PDF choice at all (the dialog did
 * not offer PDF).
 *
 * Seeds its own register, schema and one object over the API and removes
 * them in afterAll. No request is answered by `page.route()`.
 */

import type { SeededTarget } from '../_fixtures.ts'

import { expect, test } from '@playwright/test'
import * as path from 'path'
import {
	createObject,
	createRegister,
	createSchema,
	linkSchemaToRegister,
	makeRunId,
	teardownTarget,
} from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const APP = '/index.php/apps/openregister'
const EXPORT_API = /\/apps\/openregister\/api\/v1\/objects\/[^/]+\/[^/]+\/export/
const RUN = makeRunId()
const SCHEMA_TITLE = `Meldingen ${RUN.replace(/\D/g, '')}`

let target: SeededTarget

test.describe('export dialog PDF', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	test.beforeAll(async ({ request }) => {
		const register = await createRegister(request, RUN, 'reg', {
			title: `Register ${RUN.replace(/\D/g, '')}`,
		})
		const schema = await createSchema(request, RUN, 'sch', undefined, {
			title: SCHEMA_TITLE,
		})
		await linkSchemaToRegister(request, register, [schema.id])
		target = { register, schema }
		await createObject(request, register.id, schema.id, {
			title: 'Losliggende stoeptegel',
			count: 1,
		})
	})

	test.afterAll(async ({ request }) => {
		if (target) {
			await teardownTarget(request, target)
		}
	})

	// @e2e export-pdf-format::pdf-export-without-an-office-server
	test('without an office server, PDF names the office server it needs', async ({
		page,
	}) => {
		await page.goto(`${APP}/registers`, { waitUntil: 'domcontentloaded' })
		await expect(
			page.getByText(/Showing \d+ of \d+/).first(),
			'the register cards have loaded',
		).toBeVisible({ timeout: 30_000 })
		const row = page.locator('tr').filter({ hasText: SCHEMA_TITLE }).first()
		for (
			let pageTurn = 0;
			pageTurn < 10 && (await row.count()) === 0;
			pageTurn++
		) {
			const next = page.getByRole('button', { name: 'Next' }).last()
			if ((await next.count()) === 0 || (await next.isDisabled())) {
				break
			}
			await next.scrollIntoViewIfNeeded()
			await next.click()
			await page.waitForTimeout(1000)
		}
		await expect(row, 'the schema row is on the registers page').toBeVisible({
			timeout: 15_000,
		})

		await row.getByRole('button').last().click()
		await page.getByRole('menuitem', { name: 'Export' }).click()
		const dialog = page.getByRole('dialog', { name: 'Export objects' })
		await expect(dialog).toBeVisible()
		await dialog.getByRole('combobox').click()
		await page.getByRole('option', { name: 'PDF' }).click()

		const answered = page.waitForResponse((r) => EXPORT_API.test(r.url()))
		await dialog.getByRole('button', { name: 'Export', exact: true }).click()
		const response = await answered
		expect(new URL(response.url()).searchParams.get('type')).toBe('pdf')
		expect(response.status()).toBe(501)
		expect((await response.json()).error).toBe('office_server_required')

		// The dialog stays open and says what is missing, by name.
		await expect(dialog).toBeVisible()
		await expect(
			dialog.getByText(
				/requires an office server \(Collabora or Euro-Office\)/,
			),
		).toBeVisible({ timeout: 15_000 })
		await expect(dialog.getByText(/status code 501/)).toHaveCount(0)
	})
})
