/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The GDPR / AVG processing register page (avg-verwerkingsregister): a privacy
 * officer creates a processing activity with its Art 30 fields, is stopped by
 * the form when the purpose is missing, changes the retention period of an
 * existing activity and archives an activity that is no longer performed.
 *
 * Everything runs through the dialogs of the /avg page; the API is only used
 * to read back what was stored and to remove the activities in afterAll.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'
import { makeRunId } from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const APP = '/index.php/apps/openregister'
const API = `${APP}/api/avg/processing-activities`
const RUN = makeRunId()
const DIGITS = RUN.replace(/\D/g, '')
const NAME = `Behandeling bezwaarschrift ${DIGITS}`
const OLD_NAME = `Papieren correspondentie ${DIGITS}`

/**
 * All processing activities the register holds.
 *
 * @param request The API context.
 * @return The activities.
 */
async function listActivities(
	request: APIRequestContext,
): Promise<Array<Record<string, any>>> {
	const res = await request.get(API)
	expect(res.ok(), 'the processing activities list answers').toBeTruthy()
	const body = await res.json()
	return Array.isArray(body) ? body : (body.results ?? body.activities ?? [])
}

/**
 * Open the register page and wait for its table.
 *
 * @param page The page.
 */
async function openRegister(page: Page): Promise<void> {
	await page.goto(`${APP}/avg`, { waitUntil: 'domcontentloaded' })
	await expect(
		page
			.getByRole('heading', { name: 'GDPR / AVG processing register' })
			.first(),
		'the AVG page has loaded',
	).toBeVisible({ timeout: 30_000 })
}

/**
 * The table row of an activity.
 *
 * @param page The page.
 * @param name The activity's name.
 * @return The row locator.
 */
function rowOf(page: Page, name: string) {
	return page.locator('tr').filter({ hasText: name }).first()
}

test.describe('AVG processing register page', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.afterAll(async ({ request }) => {
		for (const a of await listActivities(request)) {
			if (String(a.name ?? '').includes(DIGITS)) {
				await request.delete(`${API}/${a.uuid ?? a.id}`)
			}
		}
	})

	// @e2e avg-verwerkingsregister::create-a-processing-activity-with-all-art-30-mandatory-fields
	test('a privacy officer creates a processing activity with its Art 30 fields', async ({
		page,
		request,
	}) => {
		await openRegister(page)
		await page.getByRole('button', { name: 'New activity' }).first().click()
		const dialog = page.getByRole('dialog').first()
		await dialog.getByLabel('Name *').fill(NAME)
		await dialog
			.getByLabel('Purpose limitation *')
			.fill(
				'Uitvoering wettelijke taak bezwaarschriftprocedure conform Algemene wet bestuursrecht',
			)
		await dialog.getByLabel('Legal basis *').click()
		await page.getByText('legal obligation', { exact: true }).first().click()
		await dialog
			.getByLabel('Retention period (ISO-8601 duration, e.g. P10Y, P30D)')
			.fill('P10Y')
		await dialog
			.getByLabel('Categories of data subjects (one per line)')
			.fill('bezwaarmaker\nbelanghebbenden\ngemachtigden')
		await dialog
			.getByLabel('Categories of personal data (one per line)')
			.fill('NAW-gegevens\nBSN\ncontactgegevens')
		await dialog
			.getByLabel('Technical measures')
			.fill('versleuteling in rust en transit')
		await dialog
			.getByLabel('Organisational measures')
			.fill('toegangscontrole op basis van rollen')
		await dialog.getByRole('button', { name: 'Create' }).click()

		const row = rowOf(page, NAME)
		await expect(row, 'the new activity is listed').toBeVisible({
			timeout: 20_000,
		})
		await expect(row, 'it carries the chosen legal basis').toContainText(
			'legal_obligation',
		)
		await expect(row, 'it carries the retention period').toContainText('P10Y')

		const stored = (await listActivities(request)).find((a) => a.name === NAME)
		expect(stored, 'the activity is stored').toBeTruthy()
		expect(stored!.uuid, 'it got a uuid').toBeTruthy()
		expect(
			stored!.dataSubjectCategories,
			'its data subject categories were split per line',
		).toEqual(['bezwaarmaker', 'belanghebbenden', 'gemachtigden'])
	})

	// @e2e avg-verwerkingsregister::reject-processing-activity-without-mandatory-fields
	test('the form refuses an activity without a purpose', async ({
		page,
		request,
	}) => {
		const before = (await listActivities(request)).length
		await openRegister(page)
		await page.getByRole('button', { name: 'New activity' }).first().click()
		const dialog = page.getByRole('dialog').first()
		await dialog.getByLabel('Name *').fill(`Zonder doel ${DIGITS}`)
		await dialog.getByRole('button', { name: 'Create' }).click()

		await expect(
			dialog,
			'the dialog stays open on the missing purpose',
		).toBeVisible()
		const valid = await dialog
			.getByLabel('Purpose limitation *')
			.evaluate((el: HTMLTextAreaElement) => el.validity.valueMissing)
		expect(valid, 'the purpose field is flagged as missing').toBe(true)
		expect((await listActivities(request)).length, 'nothing was created').toBe(
			before,
		)
	})

	// @e2e avg-verwerkingsregister::version-processing-activity-changes
	test('changing the retention period shows on the activity', async ({
		page,
		request,
	}) => {
		await openRegister(page)
		await rowOf(page, NAME).getByRole('button').last().click()
		await page.getByRole('menuitem', { name: 'Edit' }).click()
		const dialog = page.getByRole('dialog').first()
		await dialog
			.getByLabel('Retention period (ISO-8601 duration, e.g. P10Y, P30D)')
			.fill('P7Y')
		await dialog.getByRole('button', { name: 'Save changes' }).click()

		const row = rowOf(page, NAME)
		await expect(row, 'the row shows the new retention period').toContainText(
			'P7Y',
			{ timeout: 20_000 },
		)
		const stored = (await listActivities(request)).find((a) => a.name === NAME)
		expect(stored!.retentionPeriod, 'the new period is stored').toBe('P7Y')
		expect(stored!.updated, 'the updated timestamp is set').toBeTruthy()
	})

	// @e2e avg-verwerkingsregister::deactivate-a-processing-activity
	test('archiving an activity sets its status to archived', async ({
		page,
		request,
	}) => {
		await openRegister(page)
		await page.getByRole('button', { name: 'New activity' }).first().click()
		const dialog = page.getByRole('dialog').first()
		await dialog.getByLabel('Name *').fill(OLD_NAME)
		await dialog
			.getByLabel('Purpose limitation *')
			.fill('Archivering van papieren correspondentie')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(rowOf(page, OLD_NAME), 'the activity is listed').toBeVisible({
			timeout: 20_000,
		})

		await rowOf(page, OLD_NAME).getByRole('button').last().click()
		page.once('dialog', (confirmation) => confirmation.accept())
		await page.getByRole('menuitem', { name: 'Archive' }).click()
		await expect(
			rowOf(page, OLD_NAME),
			'the row now shows archived',
		).toContainText('archived', { timeout: 20_000 })
		const stored = (await listActivities(request)).find(
			(a) => a.name === OLD_NAME,
		)
		expect(stored!.status, 'the status is stored as archived').toBe('archived')
	})
})
