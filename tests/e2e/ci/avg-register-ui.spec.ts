import type { Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AVG VERWERKINGSREGISTER — the Activities tab of /avg, driven as a privacy officer.
 *
 * @e2e avg-verwerkingsregister::create-a-processing-activity-with-all-art-30-mandatory-fields
 * @e2e avg-verwerkingsregister::version-processing-activity-changes
 * @e2e avg-verwerkingsregister::deactivate-a-processing-activity
 *
 * One activity per run (unique name). It is filled in through the New activity
 * dialog and must appear in the table with its legal basis, retention period
 * and status. Editing the
 * retention period shows the new period in the table. Archiving keeps the
 * row, with status archived, and the register API still returns it.
 *
 * The register API archives instead of deleting (Art 30 accountability), so the run's
 * activity stays as an archived row; its name carries a per-run id.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const NAME = `Behandeling bezwaarschrift ${RUN}`
const CODE = `v-${RUN}`

/** Close the first-time setup wizard and the support dialog when either opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	if (await wizard.isVisible({ timeout: 3_000 }).catch(() => false)) {
		await wizard
			.getByRole('button', { name: 'Cancel' })
			.click()
			.catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
}

/** Open /avg on the Activities tab and wait until the register list has loaded. */
async function openActivities(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/avg')
	await clearDialogs(page)
	await page
		.getByRole('button', { name: /^Activities$/ })
		.first()
		.click()
	// The first list fetch can be aborted by the app's bootstrap; Refresh asks again.
	const shown = page.locator('table.avgTable tbody tr').first()
	if (!(await shown.isVisible({ timeout: 5_000 }).catch(() => false))) {
		const listed = page.waitForResponse(
			(r) =>
				r.url().includes('/avg/processing-activities')
				&& r.request().method() === 'GET',
		)
		await page
			.getByRole('button', { name: /Refresh/i })
			.first()
			.click()
		await listed
	}
}

/** The table row of this run's activity. */
function row(page: Page, name = NAME) {
	return page.locator('table.avgTable tbody tr', { hasText: name })
}

/** Rows of the register API whose name carries this run's id. */
async function apiRows(
	api: Awaited<ReturnType<typeof pwRequest.newContext>>,
): Promise<Array<Record<string, any>>> {
	const res = await api.get(`${API}/avg/processing-activities`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	const list: Array<Record<string, any>> = Array.isArray(body)
		? body
		: (body.results ?? body.data ?? [])
	return list.filter((a) => String(a.name ?? '').includes(RUN))
}

let api: Awaited<ReturnType<typeof pwRequest.newContext>>

test.describe.configure({ mode: 'serial' })

test.describe('AVG processing register UI', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				'OCS-APIREQUEST': 'true',
				Accept: 'application/json',
				Authorization:
					'Basic '
					+ Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64'),
			},
		})
	})

	test.afterAll(async () => {
		for (const a of await apiRows(api).catch(() => [])) {
			await api
				.delete(`${API}/avg/processing-activities/${a.uuid ?? a.id}`)
				.catch(() => {})
		}
		await api.dispose()
	})

	test('creates an activity with its Art 30 fields and lists it', async ({
		page,
	}) => {
		await openActivities(page)
		await page.getByRole('button', { name: /New activity/i }).click()
		const dialog = page.getByRole('dialog')
		await dialog.getByLabel('Name *').fill(NAME)
		await dialog.getByLabel(/^Code/).fill(CODE)
		await dialog
			.getByLabel('Purpose limitation *')
			.fill('Uitvoering wettelijke taak bezwaarschriftprocedure')
		await dialog
			.getByLabel('Retention period (ISO-8601 duration, e.g. P10Y, P30D)')
			.fill('P10Y')
		await dialog
			.getByLabel('Categories of data subjects (one per line)')
			.fill('bezwaarmaker\nbelanghebbenden')
		await dialog
			.getByLabel('Categories of personal data (one per line)')
			.fill('NAW-gegevens\nBSN')
		await dialog.getByRole('button', { name: /^Create$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		const r = row(page)
		await expect(r).toHaveCount(1)
		await expect(r.locator('code')).toHaveText(CODE)
		await expect(r).toContainText('P10Y')
		await expect(r.locator('.badge-status-concept')).toBeVisible()

		const stored = (await apiRows(api)).filter((a) => a.name === NAME)
		expect(stored).toHaveLength(1)
		expect(stored[0].purpose).toContain('bezwaarschriftprocedure')
		expect(stored[0].retentionPeriod).toBe('P10Y')
		expect(stored[0].dataSubjectCategories).toEqual([
			'bezwaarmaker',
			'belanghebbenden',
		])
		expect(String(stored[0].uuid ?? stored[0].id)).not.toBe('')
	})

	test('edits the retention period and shows the new one', async ({ page }) => {
		await openActivities(page)
		await row(page)
			.getByRole('button', { name: /Actions/i })
			.click()
		await page.getByRole('menuitem', { name: 'Edit' }).click()
		const dialog = page.getByRole('dialog')
		const field = dialog.getByLabel(
			'Retention period (ISO-8601 duration, e.g. P10Y, P30D)',
		)
		await expect(field).toHaveValue('P10Y')
		await field.fill('P7Y')
		await dialog.getByRole('button', { name: /Save changes/ }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		await expect(row(page)).toContainText('P7Y')
		await expect(row(page)).not.toContainText('P10Y')
		const stored = (await apiRows(api)).filter((a) => a.name === NAME)
		expect(stored[0].retentionPeriod).toBe('P7Y')
	})

	test('archives the activity and keeps it in the register', async ({ page }) => {
		page.on('dialog', (d) => d.accept())
		await openActivities(page)
		await row(page)
			.getByRole('button', { name: /Actions/i })
			.click()
		await page.getByRole('menuitem', { name: 'Archive' }).click()

		await expect(row(page).locator('.badge-status-archived')).toBeVisible({
			timeout: 15_000,
		})
		const stored = (await apiRows(api)).filter((a) => a.name === NAME)
		expect(stored).toHaveLength(1)
		expect(stored[0].status).toBe('archived')
	})
})
