/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The DSAR case list on the GDPR / AVG page, driven in a real browser
 * (openspec/specs/dsar-case-list/spec.md): the Cases tab, its empty state,
 * the pack-supplied labels and the status, handler and overdue filters.
 *
 * Hermetic: the case list and the policy pack are answered by
 * `page.route()`; read-only, nothing reaches the database.
 */

import type { Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

const APP = '/index.php/apps/openregister'
const API = `${APP}/api/v1`
const CASES = `${API}/objects/data-subject-requests/dataSubjectRequest`
const PACKS = `${API}/objects/dsar-policy-packs/dsarPolicyPack`

const DUTCH_PACK = {
	jurisdiction: 'default',
	statusLabels: {
		received: 'Ontvangen',
		verifying: 'In verificatie',
		'in-progress': 'In behandeling',
	},
	escalationTiers: [
		{ tier: 'Herinnering' },
		{ tier: 'Escalatie' },
		{ tier: 'Termijn verstreken' },
	],
}

const OTHER_PACK = {
	jurisdiction: 'default',
	statusLabels: {
		received: 'Logged',
		verifying: 'Checking identity',
		'in-progress': 'Being handled',
	},
	escalationTiers: [
		{ tier: 'Nudge' },
		{ tier: 'Raised' },
		{ tier: 'Deadline missed' },
	],
}

const CASE_ROWS = [
	{
		uuid: 'c1',
		subjectId: 'Verzoek Jansen',
		type: 'access',
		status: 'received',
		handler: 'anna',
		daysRemaining: 25,
		isOverdue: false,
		escalationTier: 'on-track',
	},
	{
		uuid: 'c2',
		subjectId: 'Verzoek de Wit',
		type: 'erasure',
		status: 'verifying',
		handler: 'bram',
		daysRemaining: 2,
		isOverdue: false,
		escalationTier: 'reminder',
	},
	{
		uuid: 'c3',
		subjectId: 'Verzoek Peters',
		type: 'access',
		status: 'in-progress',
		handler: 'anna',
		daysRemaining: -4,
		isOverdue: true,
		escalationTier: 'breached',
	},
	{
		uuid: 'c4',
		subjectId: 'Verzoek Kok',
		type: 'rectification',
		status: 'verifying',
		daysRemaining: -1,
		isOverdue: true,
		escalationTier: 'breached',
	},
]

function json(route: Route, body: unknown) {
	return route.fulfill({
		status: 200,
		contentType: 'application/json',
		body: JSON.stringify(body),
	})
}

/** Serve `rows` as the case list and `pack()` as the only policy pack. */
async function stubList(
	page: Page,
	rows: object[],
	pack: () => object,
): Promise<void> {
	await page.route(
		(url) => url.pathname === CASES,
		(route) => json(route, { results: rows, total: rows.length }),
	)
	await page.route(
		(url) => url.pathname === PACKS,
		(route) => json(route, { results: [pack()] }),
	)
}

async function openCases(page: Page) {
	await page.goto(`${APP}/avg`, { waitUntil: 'domcontentloaded' })
	await page
		.locator('.avgTabBar')
		.getByRole('button', { name: 'Cases' })
		.click({ timeout: 30_000 })
}

/** The subject cells of the listed cases, in order. */
function subjects(page: Page) {
	return page.locator('.avgTable tbody tr td:first-child')
}

/** Pick `label` in the case-filter NcSelect named `name`. */
async function filter(page: Page, name: string, label: string) {
	await page.getByRole('combobox', { name }).click()
	await page.getByRole('option').filter({ hasText: label }).first().click()
}

test.describe('dsar-case-list — the Cases tab', () => {
	test.use({ storageState: STORAGE_STATE, actionTimeout: 15_000 })
	test.setTimeout(120_000)

	/**
	 * @e2e dsar-case-list::handler-opens-the-case-list-from-the-avg-surface
	 * @e2e dsar-case-list::status-and-tier-labels-come-from-the-pack
	 */
	test("the Cases tab lists every case with status, handler, deadline and the pack's labels", async ({
		page,
	}) => {
		await stubList(page, CASE_ROWS, () => DUTCH_PACK)
		await openCases(page)

		await expect(subjects(page)).toHaveText([
			'Verzoek Jansen',
			'Verzoek de Wit',
			'Verzoek Peters',
			'Verzoek Kok',
		])
		await expect(page.getByText('Showing 4 of 4 case(s)')).toBeVisible()
		const rows = page.locator('.avgTable tbody tr')
		// Subject, type, status, handler, deadline, escalation.
		await expect(rows.nth(0).locator('td').nth(2)).toHaveText('Ontvangen')
		await expect(rows.nth(0).locator('td').nth(3)).toHaveText('anna')
		await expect(rows.nth(0).locator('td').nth(4)).toHaveText('25 day(s) left')
		await expect(rows.nth(1).locator('td').nth(2)).toHaveText('In verificatie')
		await expect(rows.nth(1).locator('td').nth(5)).toHaveText('Herinnering')
		await expect(rows.nth(2).locator('td').nth(4)).toHaveText('Overdue')
		await expect(rows.nth(2).locator('td').nth(5)).toHaveText(
			'Termijn verstreken',
		)
		await expect(rows.nth(2).locator('td').nth(5).locator('svg')).toHaveCount(1)
		await expect(rows.nth(3).locator('td').nth(3)).toHaveText('Unassigned')
	})

	/**
	 * @e2e dsar-case-list::no-jurisdiction-wording-is-hard-coded-in-the-view
	 */
	test("another pack's wording replaces every status and tier label, none of it built in", async ({
		page,
	}) => {
		await stubList(page, CASE_ROWS, () => OTHER_PACK)
		await openCases(page)

		const rows = page.locator('.avgTable tbody tr')
		await expect(rows.nth(0).locator('td').nth(2)).toHaveText('Logged')
		await expect(rows.nth(1).locator('td').nth(2)).toHaveText(
			'Checking identity',
		)
		await expect(rows.nth(1).locator('td').nth(5)).toHaveText('Nudge')
		await expect(rows.nth(2).locator('td').nth(2)).toHaveText('Being handled')
		await expect(rows.nth(2).locator('td').nth(5)).toHaveText('Deadline missed')
		await expect(page.locator('.avgTable')).not.toContainText('Ontvangen')
		await expect(page.locator('.avgTable')).not.toContainText(
			'Termijn verstreken',
		)
	})

	/**
	 * @e2e dsar-case-list::overdue-filter-narrows-to-breachedoverdue-cases
	 * @e2e dsar-case-list::status-and-handler-filters-narrow-the-list
	 */
	test('the overdue switch and the status and handler filters narrow the list', async ({
		page,
	}) => {
		await stubList(page, CASE_ROWS, () => DUTCH_PACK)
		await openCases(page)
		await expect(subjects(page)).toHaveCount(4)

		await page.locator('.caseFilters').getByText('Overdue only').click()
		await expect(subjects(page)).toHaveText(['Verzoek Peters', 'Verzoek Kok'])
		await page.locator('.caseFilters').getByText('Overdue only').click()
		await expect(subjects(page)).toHaveCount(4)

		await filter(page, 'Filter by status', 'In verificatie')
		await expect(subjects(page)).toHaveText(['Verzoek de Wit', 'Verzoek Kok'])
		await expect(page.getByText('Showing 2 of 4 case(s)')).toBeVisible()

		await filter(page, 'Filter by handler', 'bram')
		await expect(subjects(page)).toHaveText(['Verzoek de Wit'])

		await filter(page, 'Filter by status', 'All statuses')
		await filter(page, 'Filter by handler', 'anna')
		await expect(subjects(page)).toHaveText(['Verzoek Jansen', 'Verzoek Peters'])
	})

	/**
	 * @e2e dsar-case-list::empty-case-list-shows-an-empty-state-not-an-error
	 */
	test('with no cases the tab shows its empty state, not a table or an error', async ({
		page,
	}) => {
		const errors: string[] = []
		page.on('pageerror', (error) => errors.push(error.message))
		await stubList(page, [], () => DUTCH_PACK)
		await openCases(page)

		await expect(
			page.getByText('No data-subject-request cases are tracked for you yet.'),
		).toBeVisible()
		await expect(page.locator('.avgTable')).toHaveCount(0)
		await expect(page.locator('.caseFilters')).toBeVisible()
		expect(errors).toEqual([])
	})
})
