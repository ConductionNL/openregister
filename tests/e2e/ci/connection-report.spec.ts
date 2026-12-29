import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CONNECTION REPORT — the daily connection report by e-mail, from the
 * Connections page.
 *
 * @spec openspec/changes/archive/2026-12-05-connections-daily-report-mail/tasks.md#task-5.2
 *
 * An administrator opens the Connections page, opens "Daily report by e-mail"
 * from the page actions, switches the report on for all administrators, saves,
 * reopens it and presses "Send a test now". The test run is queued as a background job;
 * the spec runs it through occ and reopens the dialog, which must show the
 * report enabled with a successful last run and no failure message.
 *
 * Needs integriq installed (the report reads integriq's register) and occ
 * (`OR_OCC`, or `NC_CONTAINER` for docker) to run the queued job; without
 * either it skips and says why. With `MAIL_API_URL` pointing at a
 * Mailpit-compatible API it also reads the delivered mail and its attention
 * count from the subject.
 *
 * Hermetic: it switches the report off again at the end.
 *
 * @e2e scheduled-report-jobs::an-administrator-switches-the-daily-report-on
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()
const API = '/index.php/apps/openregister/api'
const PAGE = '/index.php/apps/openregister/settings/connections'
const ADMIN = process.env.NEXTCLOUD_ADMIN_USER ?? 'admin'
const ADMIN_PASSWORD = process.env.NEXTCLOUD_ADMIN_PASSWORD ?? 'admin'
const MAIL_API = (process.env.MAIL_API_URL ?? '').replace(/\/+$/, '')

/**
 * Run an occ command on the instance under test, or null when none is reachable.
 *
 * @param args The occ arguments
 * @return The output, or null
 */
function occ(args: string): string | null {
	const prefix = occPrefix()
	if (prefix === null) {
		return null
	}
	return execSync(`${prefix} ${args}`, {
		encoding: 'utf8',
		maxBuffer: 32 * 1024 * 1024,
	})
}

/**
 * Close the support dialog and the first-run setup when they show.
 *
 * @param page The page
 */
async function clearDialogs(page: Page): Promise<void> {
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible().catch(() => false)) {
		await support
			.getByRole('button', { name: 'Close' })
			.click()
			.catch(() => {})
	}
	const setup = page.getByRole('dialog', { name: /Set up/ })
	if (await setup.isVisible().catch(() => false)) {
		await setup
			.getByRole('button', { name: 'Cancel' })
			.click()
			.catch(() => {})
	}
}

/**
 * Open the Connections page and its daily report dialog.
 *
 * @param page The page
 */
async function openReportDialog(page: Page): Promise<void> {
	await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
	await page.waitForLoadState('domcontentloaded')
	await clearDialogs(page)
	await clearDialogs(page)
	await page.getByRole('button', { name: 'Actions', exact: true }).first().click()
	await page.getByRole('menuitem', { name: 'Daily report by e-mail' }).click()
	await expect(page.getByTestId('connection-report-status')).toBeVisible()
}

test.describe.configure({ mode: 'serial' })

test.describe('connection report by e-mail', () => {
	let api: APIRequestContext
	let integriqInstalled = false

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASSWORD}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const registers = await api.get(`${API}/registers?_limit=500`)
		const slugs = ((await registers.json()).results ?? []).map(
			(r: { slug?: string }) => r.slug,
		)
		integriqInstalled = slugs.includes('integriq')
	})

	test.afterAll(async () => {
		const reports = await api
			.get(`${API}/scheduled-reports?all=true`)
			.catch(() => null)
		const rows =
			reports && reports.ok() ? ((await reports.json()).results ?? []) : []
		for (const row of rows as Array<{ id: number; kind?: string }>) {
			if (row.kind === 'connection-health') {
				await api
					.delete(`${API}/scheduled-reports/${row.id}`)
					.catch(() => undefined)
			}
		}
		await api.dispose()
	})

	test('an administrator switches the daily report on and sends a test', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		test.skip(
			!integriqInstalled,
			'integriq is not installed in this instance; the report reads its register',
		)
		test.skip(
			occ('status') === null,
			'no occ: set OR_OCC or NC_CONTAINER to run the queued test report',
		)

		await openReportDialog(page)
		await expect(page.getByTestId('connection-report-status')).toContainText(
			'Disabled',
		)

		// On by default for a new report; check() leaves it on either way.
		await page.getByLabel('All administrators').check({ force: true })
		await expect(page.getByLabel('All administrators')).toBeChecked()
		await page.getByTestId('connection-report-save').click()
		// Saving closes the dialog; reopened, it shows the stored report.
		await expect(page.getByTestId('connection-report-status')).toHaveCount(0)
		await openReportDialog(page)
		await expect(page.getByTestId('connection-report-status')).toContainText(
			'Enabled',
		)

		await page.getByTestId('connection-report-test').click()
		await expect(page.getByText('A test report is on its way.')).toBeVisible()

		// The test run is a queued job: run it, as cron would.
		const listed = occ(
			'background-job:list --output=json --class="OCA\\\\OpenRegister\\\\Notifications\\\\BackgroundJob\\\\ScheduledReportRunNowJob"',
		)
		const jobs = JSON.parse(String(listed)) as Array<{ id: number | string }>
		expect(jobs.length, 'the test run is queued').toBeGreaterThan(0)
		for (const job of jobs) {
			occ(`background-job:execute ${job.id} --force-execute`)
		}

		await openReportDialog(page)
		await expect(page.getByTestId('connection-report-status')).toContainText(
			'Enabled',
		)
		await expect(
			page.getByTestId('connection-report-last-run'),
		).not.toContainText('Never')
		await expect(
			page.getByTestId('connection-report-last-message'),
			'a delivered report records no failure',
		).toHaveCount(0)

		const reports = (
			await (await api.get(`${API}/scheduled-reports?all=true`)).json()
		).results as Array<{
			kind?: string
			lastStatus?: string
			recipients?: unknown
			scheduleType?: string
			scheduleHour?: number
		}>
		const report = reports.find((r) => r.kind === 'connection-health')
		// The saved report is daily, at the default 07:00, to every administrator.
		expect(report?.scheduleType, 'the report runs daily').toBe('daily')
		expect(report?.scheduleHour, 'the report runs at 07:00').toBe(7)
		expect(report?.recipients, 'the report goes to all administrators').toContain(
			'@admins',
		)
		expect(report?.lastStatus, 'the run record says the mail went out').toBe(
			'success',
		)

		if (MAIL_API !== '') {
			const admin = (
				await (
					await api.get(
						'/ocs/v2.php/cloud/users/' + ADMIN + '?format=json',
					)
				).json()
			).ocs.data.email
			const found = await (
				await api.get(
					`${MAIL_API}/api/v1/search?query=${encodeURIComponent(`to:"${admin}"`)}`,
				)
			).json()
			const ids = (found.messages ?? []).map((m: { ID: string }) => m.ID)
			expect(ids.length, `a mail reached ${admin}`).toBeGreaterThan(0)
			const message = await (
				await api.get(`${MAIL_API}/api/v1/message/${ids[0]}`)
			).json()
			expect(
				message.Subject,
				'the subject carries the attention count',
			).toMatch(/Connection report .*: \d+ need attention/)
		}
	})
})
