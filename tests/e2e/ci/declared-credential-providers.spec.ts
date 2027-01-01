import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE ADMINISTRATOR'S REVIEW OF CREDENTIAL PROVIDERS OTHER APPS DECLARE.
 *
 * app-declared-credential-providers (openspec/specs/app-declared-credential-
 * providers/spec.md), driven in the "Declared credential providers" section of
 * the admin settings: an app's declaration shows up for review once the app is
 * enabled, with its host and every rule; Approve admits it and records who
 * decided; Reject keeps it unusable across a fresh discovery.
 *
 * The declaring app is the stand-in tests/e2e/ci/fixtures/e2ecredentials
 * (seed.sh copies it in, disabled). It declares two novel providers, so both
 * start pending: e2ecredentials:codeberg (approved here) and
 * e2ecredentials:forgejo (rejected here).
 *
 * HERMETIC: the decisions this file makes are approval objects in the
 * credential-broker register. They are deleted before and after the suite, so
 * every run starts from two pending declarations, and the stand-in is disabled
 * again afterwards.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const APP = 'e2ecredentials'
const CODEBERG = `${APP}:codeberg`
const FORGEJO = `${APP}:forgejo`
const PROVIDERS_API = '/index.php/apps/openregister/api/credentials/providers'
const APPROVALS_API =
	'/index.php/apps/openregister/api/objects/credential-broker/credentialproviderapproval'
const APPS_API = '/ocs/v2.php/cloud/apps'

let api: APIRequestContext

/** The approval objects recorded for one declared provider. */
async function approvals(identifier: string): Promise<Array<Record<string, any>>> {
	const res = await api.get(APPROVALS_API, {
		params: { providerIdentifier: identifier, _limit: '100' },
	})
	expect(res.ok(), await res.text()).toBe(true)
	const rows: Array<Record<string, any>> = (await res.json()).results ?? []
	// Filtered on the client too: the list must not hand back another provider's rows.
	return rows.filter((row) => row.providerIdentifier === identifier)
}

/** Delete every decision this file can have made, so the declarations read pending again. */
async function forgetDecisions(): Promise<void> {
	for (const identifier of [CODEBERG, FORGEJO]) {
		for (const row of await approvals(identifier)) {
			const res = await api.delete(`${APPROVALS_API}/${row.id}`)
			expect(res.ok(), `delete approval ${row.id}: ${await res.text()}`).toBe(
				true,
			)
		}
	}
}

/** Enable or disable the declaring stand-in through the provisioning API. */
async function setAppEnabled(on: boolean): Promise<void> {
	const res = on
		? await api.post(`${APPS_API}/${APP}`)
		: await api.delete(`${APPS_API}/${APP}`)
	expect(
		res.ok(),
		`${on ? 'enable' : 'disable'} ${APP}: ${await res.text()}`,
	).toBe(true)
}

/** Open the admin settings on the Declared credential providers section. */
async function openReview(page: Page): Promise<Locator> {
	await page.goto(
		'/index.php/settings/admin/openregister#declared-credential-providers',
		{ waitUntil: 'domcontentloaded' },
	)
	const section = page.locator('#declared-credential-providers')
	await section.scrollIntoViewIfNeeded({ timeout: 30_000 })
	await expect(
		section.getByText('Declared credential providers').first(),
	).toBeVisible({ timeout: 30_000 })
	// Loaded: either the list or the empty line is drawn.
	await expect(
		section.locator('.declared-list, .declared-empty').first(),
	).toBeVisible({ timeout: 30_000 })
	return section
}

/** The review entry of one declared provider. */
function entry(section: Locator, identifier: string): Locator {
	return section
		.locator('.declared-provider')
		.filter({ has: section.page().locator('code', { hasText: identifier }) })
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('declared credential providers, reviewed by the administrator', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1200 },
	})

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		await api.delete(`${APPS_API}/${APP}`)
		await forgetDecisions()
	})

	test.afterAll(async () => {
		await forgetDecisions().catch(() => undefined)
		await api.delete(`${APPS_API}/${APP}`).catch(() => undefined)
		await api.dispose()
	})

	/**
	 * @e2e app-declared-credential-providers::an-apps-declaration-file-is-discovered
	 * @e2e app-declared-credential-providers::the-admin-review-view-may-show-the-full-rule-set
	 */
	test("an enabled app's declarations are offered for review with their host and every rule", async ({
		page,
	}) => {
		// Before the app is enabled, nothing of it is offered.
		let section = await openReview(page)
		await expect(entry(section, CODEBERG)).toHaveCount(0)
		await expect(entry(section, FORGEJO)).toHaveCount(0)

		await setAppEnabled(true)
		await page.reload({ waitUntil: 'domcontentloaded' })
		section = await openReview(page)

		const codeberg = entry(section, CODEBERG)
		await expect(codeberg).toBeVisible({ timeout: 30_000 })
		await expect(codeberg.locator('strong')).toHaveText('Codeberg issues')
		await expect(codeberg.locator('.declared-origin')).toHaveText(
			`Declared by ${APP}`,
		)
		await expect(codeberg.locator('.declared-status')).toHaveText('Pending')
		await expect(codeberg.locator('.declared-details dd').first()).toHaveText(
			'codeberg.org',
		)
		const rules = codeberg.locator('.declared-rules tbody tr')
		await expect(rules).toHaveCount(2)
		await expect(rules.nth(0)).toHaveText(/GET\s*\/repos\/\*/)
		await expect(rules.nth(1)).toHaveText(/POST\s*\/repos\/\*\/issues/)
		// Offered for admission: approve or reject, nothing else.
		await expect(codeberg.getByRole('button')).toHaveText(['Approve', 'Reject'])

		const forgejo = entry(section, FORGEJO)
		await expect(forgejo.locator('.declared-status')).toHaveText('Pending')
		await expect(forgejo.locator('.declared-details dd').first()).toHaveText(
			'forgejo.example.org',
		)
		await expect(forgejo.locator('.declared-rules tbody tr')).toHaveText([
			/GET\s*\/repos\/\*\/releases/,
		])
	})

	/**
	 * @e2e app-declared-credential-providers::an-approval-names-its-approver
	 */
	test('Approve admits the provider and records the administrator and the time', async ({
		page,
	}) => {
		const section = await openReview(page)
		const codeberg = entry(section, CODEBERG)
		await expect(codeberg.locator('.declared-status')).toHaveText('Pending', {
			timeout: 30_000,
		})
		expect(await approvals(CODEBERG)).toHaveLength(0)

		const before = Date.now()
		await codeberg.getByRole('button', { name: 'Approve' }).click()

		await expect(codeberg.locator('.declared-status')).toHaveText('Admitted', {
			timeout: 30_000,
		})
		await expect(codeberg.getByRole('button')).toHaveText(['Revoke'])

		const rows = await approvals(CODEBERG)
		expect(rows).toHaveLength(1)
		expect(rows[0].status).toBe('approved')
		expect(rows[0].decidedBy).toBe(ADMIN)
		expect(rows[0].declaringApp).toBe(APP)
		const decidedAt = Date.parse(rows[0].decidedAt)
		expect(decidedAt).toBeGreaterThanOrEqual(before - 120_000)
		expect(decidedAt).toBeLessThanOrEqual(Date.now() + 120_000)

		// The other declaration is untouched by this decision.
		await expect(entry(section, FORGEJO).locator('.declared-status')).toHaveText(
			'Pending',
		)

		// And it holds on a fresh read.
		await page.reload({ waitUntil: 'domcontentloaded' })
		const again = await openReview(page)
		await expect(entry(again, CODEBERG).locator('.declared-status')).toHaveText(
			'Admitted',
			{ timeout: 30_000 },
		)
	})

	/**
	 * @e2e app-declared-credential-providers::a-rejected-declaration-stays-unusable
	 */
	test('Reject leaves the provider unusable, and a fresh discovery does not reopen it as pending', async ({
		page,
	}) => {
		let section = await openReview(page)
		const forgejo = entry(section, FORGEJO)
		await expect(forgejo.locator('.declared-status')).toHaveText('Pending', {
			timeout: 30_000,
		})

		await forgejo.getByRole('button', { name: 'Reject' }).click()
		await expect(forgejo.locator('.declared-status')).toHaveText('Rejected', {
			timeout: 30_000,
		})
		await expect(forgejo.getByRole('button')).toHaveText(['Approve'])

		// A fresh discovery: the app goes away and comes back with the same file.
		await setAppEnabled(false)
		await setAppEnabled(true)
		await page.reload({ waitUntil: 'domcontentloaded' })
		section = await openReview(page)
		await expect(entry(section, FORGEJO).locator('.declared-status')).toHaveText(
			'Rejected',
			{ timeout: 30_000 },
		)

		// Unusable: the broker's provider list, which pickers read, carries it as rejected.
		const listed = await api.get(PROVIDERS_API)
		expect(listed.ok(), await listed.text()).toBe(true)
		const row = ((await listed.json()).results ?? []).find(
			(one: { identifier: string }) => one.identifier === FORGEJO,
		)
		expect(row?.status).toBe('rejected')
	})

	/**
	 * @e2e app-declared-credential-providers::the-approved-rule-set-is-preserved
	 */
	test('the approval record keeps the approved host and rules once the declaring app is gone', async ({
		page,
	}) => {
		const [approved] = await approvals(CODEBERG)
		expect(approved?.status).toBe('approved')

		// The declaring app goes away: its declarations leave the review.
		await setAppEnabled(false)
		const section = await openReview(page)
		await expect(entry(section, CODEBERG)).toHaveCount(0)

		// The approval record is still there, on the credential-broker register's
		// Tables page, with the host and the rule set the administrator approved.
		const register = approved['@self'].register
		const schema = approved['@self'].schema
		await page.goto(
			`/index.php/apps/openregister/tables?register=${register}&schema=${schema}`,
			{ waitUntil: 'domcontentloaded' },
		)
		const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
		if (await wizard.isVisible({ timeout: 3_000 }).catch(() => false)) {
			await wizard.getByRole('button', { name: 'Cancel' }).click()
			await wizard.waitFor({ state: 'hidden', timeout: 5_000 })
		}
		await page.getByPlaceholder('Type to search...').fill('codeberg')
		const rows = page.locator('table tbody tr').filter({ hasText: CODEBERG })
		await expect(rows).toHaveCount(1, { timeout: 30_000 })
		await expect(rows.first()).toContainText('https://codeberg.org/api/v1')
		await expect(rows.first()).toContainText('/repos/*/issues')
		await expect(rows.first()).toContainText('approved')
	})
})
