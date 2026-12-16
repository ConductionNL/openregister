import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A HISTORY TABLE BECOMES THE AUDIT TRAIL of the records it describes, through
 * the "Import a whole base" screen (REQ-WBB-001).
 *
 * @e2e data-import-export::a-history-table-becomes-the-audit-trail-of-the-records-it-describes
 *
 * WHAT THIS FILE PROVES. The Baserow fixture
 * (tests/Fixtures/import/baserow-meldingen-statushistorie.json) has a table
 * "Meldingen" and a table "Statushistorie" whose only link field points at
 * "Meldingen"; "Meldingen" links back. Step 2 lists "Statushistorie" with its
 * three rows, the type "skipped" and the remark that it becomes the audit trail
 * on "Meldingen"; it proposes no type for it, and the back link on "Meldingen"
 * is not offered as a relation. After the import, the two history rows of the
 * melding "Losse stoeptegel" are two audit trail entries on that record,
 * carrying their values and the source table, and the row whose melding was
 * not exported is counted as not imported on the task.
 *
 * HERMETIC BY CONSTRUCTION. Register and schema slugs carry a run suffix, and
 * everything the import wrote is removed afterwards.
 */
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const API = '/index.php/apps/openregister/api'

const FIXTURE = readFileSync(
	join(__dirname, '../../Fixtures/import/baserow-meldingen-statushistorie.json'),
)

/** Build an API context authenticated as one user. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

test.describe('a history table becomes the audit trail', () => {
	test.use({
		storageState: join(__dirname, '..', '.auth', 'admin.json'),
		viewport: { width: 1440, height: 1100 },
	})

	let admin: APIRequestContext
	let written: { register: number | null; schemas: Record<string, number> } = {
		register: null,
		schemas: {},
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
	})

	test.afterAll(async () => {
		for (const schemaId of Object.values(written.schemas)) {
			if (written.register === null) {
				continue
			}
			const listing = await admin.get(
				`${API}/objects/${written.register}/${schemaId}?_limit=200`,
			)
			if (listing.ok()) {
				for (const object of ((await listing.json()).results ?? []) as Array<
					Record<string, any>
				>) {
					const uuid = String(object['@self']?.id ?? object.id)
					await admin.delete(
						`${API}/objects/${written.register}/${schemaId}/${uuid}`,
					)
					await admin.delete(`${API}/deleted/${uuid}?force=true`)
				}
			}
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (written.register !== null) {
			await admin.delete(`${API}/registers/${written.register}`)
		}
		await admin.dispose()
	})

	test('step 2 names the history table, the task counts its entries, the record carries them', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await page.goto('/index.php/apps/openregister/registers', {
			waitUntil: 'domcontentloaded',
		})
		await page
			.getByRole('button', { name: /^Actions$/ })
			.first()
			.click()
		await page.getByRole('menuitem', { name: 'Import' }).click()
		await page.getByText('Import a whole base', { exact: true }).click()
		await page.locator('[data-test="base-product-baserow"]').click()
		await page.locator('[data-test="base-file"]').setInputFiles({
			name: 'meldingbeheer.json',
			mimeType: 'application/json',
			buffer: FIXTURE,
		})

		const read = page.waitForResponse(
			(response) =>
				response.url().includes('/import-previews/base')
				&& response.request().method() === 'POST',
		)
		await page.locator('[data-test="base-read"]').click()
		const plan = await (await read).json()

		// Step 2: the history table is listed with its rows, the type "skipped" and its remark.
		const history = page.locator('[data-test="base-table-Statushistorie"] td')
		await expect(history.nth(0)).toHaveText('Statushistorie')
		await expect(history.nth(1)).toHaveText('skipped')
		await expect(history.nth(2)).toHaveText('3')
		await expect(
			page.locator('[data-test="base-history-Statushistorie"]'),
		).toHaveText('becomes audit trail on Meldingen')
		// No type is proposed for it, and the back link "Meldingen" has to it is not a relation.
		await expect(
			page.locator('[data-test="base-table-Meldingen"] td').nth(1),
		).toHaveText('Meldingen (new)')
		await expect(
			page.locator('[data-test="base-table-Meldingen"]'),
		).not.toContainText('becomes a relation')
		await expect(page.locator('[data-test="base-proposal"]')).not.toContainText(
			'Statushistorie (new)',
		)
		expect(Object.keys(plan.proposal?.schemas ?? {})).toEqual(['Meldingen'])
		await page.screenshot({
			path: test.info().outputPath('whole-base-history-step-2.png'),
		})

		const confirmed = page.waitForResponse((response) =>
			response.url().includes('/import-previews/base/confirm'),
		)
		await page.locator('[data-test="base-confirm"]').click()
		const job = await (await confirmed).json()
		const deadline = Date.now() + 120_000
		while (
			Date.now() < deadline
			&& !(
				await page.locator('[data-test="base-progress"]').innerText()
			).includes('Completed')
		) {
			await admin.get('/cron.php')
			await page.waitForTimeout(2_000)
		}
		await expect(page.locator('[data-test="base-progress"]')).toContainText(
			'Completed',
		)

		// The task names per history table how many entries were written and how many rows were skipped.
		const outcome = page.locator('[data-test="base-outcome-Statushistorie"]')
		await expect(outcome).toContainText('2 records')
		await expect(outcome).toContainText('becomes audit trail on Meldingen')
		await expect(outcome).toContainText('Not imported: 1')
		await expect(
			page.locator('[data-test="base-outcome-Meldingen"]'),
		).toContainText('2 records')
		await page.screenshot({
			path: test.info().outputPath('whole-base-history-task.png'),
		})

		const done = await (await admin.get(`${API}/bulk-jobs/${job.id}`)).json()
		written = { register: done.report.register, schemas: done.report.schemas }
		expect(Object.keys(written.schemas)).toEqual(['Meldingen'])
		expect(done.report.history).toEqual([
			expect.objectContaining({
				table: 'Statushistorie',
				parent: 'Meldingen',
				entries: 2,
				skipped: 1,
			}),
		])

		// Every history row of "Losse stoeptegel" is one audit trail entry on that record, with its values and source table.
		const listing = await (
			await admin.get(
				`${API}/objects/${written.register}/${written.schemas.Meldingen}?_limit=50`,
			)
		).json()
		const meldingen = listing.results as Array<Record<string, any>>
		expect(meldingen.map((object) => object.omschrijving).sort()).toEqual([
			'Kapotte lantaarnpaal',
			'Losse stoeptegel',
		])
		const tegel = meldingen.find(
			(object) => object.omschrijving === 'Losse stoeptegel',
		)
		const uuid = String(tegel?.['@self']?.id ?? tegel?.id)
		const trail = await (
			await admin.get(
				`${API}/objects/${written.register}/${written.schemas.Meldingen}/${uuid}/audit-trails?_limit=100`,
			)
		).json()
		const entries = (
			(trail.results ?? trail) as Array<Record<string, any>>
		).filter((entry) => entry.action === 'import.history')
		expect(entries).toHaveLength(2)
		const statuses = entries
			.map((entry) => JSON.stringify(entry.changed ?? entry.context ?? entry))
			.join(' ')
		expect(statuses).toContain('Ontvangen')
		expect(statuses).toContain('In behandeling')
		expect(statuses).toContain('Statushistorie')
		expect(statuses).not.toContain('Afgehandeld')

		// The other melding has no history rows, so no entries.
		const lamp = meldingen.find(
			(object) => object.omschrijving === 'Kapotte lantaarnpaal',
		)
		const lampTrail = await (
			await admin.get(
				`${API}/objects/${written.register}/${written.schemas.Meldingen}/${String(lamp?.['@self']?.id ?? lamp?.id)}/audit-trails?_limit=100`,
			)
		).json()
		expect(
			((lampTrail.results ?? lampTrail) as Array<Record<string, any>>).filter(
				(entry) => entry.action === 'import.history',
			),
		).toHaveLength(0)
	})
})
