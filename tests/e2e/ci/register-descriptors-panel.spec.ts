import type { APIRequestContext, Locator, Page, Route } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REGISTER DESCRIPTORS PANEL: the administrator's view of every register an app
 * ships, and the re-import button (openspec/specs/register-descriptor-admin).
 *
 * @e2e register-descriptor-admin::an-app-whose-register-is-present-and-current
 * @e2e register-descriptor-admin::an-app-whose-register-is-behind-the-shipped-descriptor
 * @e2e register-descriptor-admin::the-import-succeeds
 * @e2e register-descriptor-admin::re-importing-a-register-whose-versions-already-match
 * @e2e register-descriptor-admin::an-app-whose-register-was-never-imported
 * @e2e register-descriptor-admin::the-three-states-are-separately-addressable
 * @e2e register-descriptor-admin::re-importing-an-absent-register
 * @e2e register-descriptor-admin::the-import-fails
 * @e2e register-descriptor-admin::replaced-authorization-is-listed
 *
 * The first three tests run against OpenRegister's own shipped descriptors: the
 * `decision-tables` register is set back a version over the API so the panel
 * reports it out of date, and the re-import button brings it back (that is also
 * the cleanup). The states and outcomes this instance cannot produce on its own
 * (a register that was never imported, a failed import, authorization taken over
 * a local change) answer the panel's two requests with page.route().
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN_USER = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const INVENTORY = `${API}/v1/register-descriptors`
const SLUG = 'decision-tables'
const TITLE = 'Decision Tables'

let api: APIRequestContext
let registerId = ''
let shipped = ''

/** The inventory row for a slug, as the API reports it. */
async function inventoryRow(slug: string): Promise<Record<string, any>> {
	const res = await api.get(INVENTORY)
	expect(res.ok(), await res.text()).toBeTruthy()
	const row = (await res.json()).results.find(
		(r: Record<string, any>) => r.slug === slug,
	)
	expect(row, `${slug} is declared`).toBeTruthy()
	return row
}

/** Open the OpenRegister admin page on the register descriptors panel. */
async function openPanel(page: Page): Promise<Locator> {
	await page.goto('/index.php/settings/admin/openregister#register-descriptors', {
		waitUntil: 'domcontentloaded',
	})
	const panel = page.locator('#register-descriptors')
	await expect(panel.locator('table.descriptors__table')).toBeVisible({
		timeout: 30_000,
	})
	return panel
}

/** A panel row by its register slug. */
function row(panel: Locator, slug: string): Locator {
	return panel.locator('tbody tr').filter({
		has: panel
			.page()
			.locator('.descriptors__slug', { hasText: new RegExp(`^${slug}$`) }),
	})
}

/** Click a row's import button and confirm the question. */
async function reimport(
	page: Page,
	panel: Locator,
	slug: string,
	title: string,
): Promise<Locator> {
	await row(panel, slug)
		.getByRole('button', { name: /Import|Re-import/ })
		.click()
	const dialog = page.getByRole('dialog', { name: `Re-import ${title}?` })
	await expect(dialog).toBeVisible()
	return dialog
}

/** A stubbed inventory row. */
function stubRow(
	slug: string,
	state: string,
	installedVersion: string | null,
	shippedVersion: string,
) {
	return {
		appId: 'zaakapp',
		slug,
		title: `Register ${slug}`,
		state,
		installedVersion,
		shippedVersion,
		descriptor: `${slug}.json`,
	}
}

/** Answer the inventory with the given rows. */
async function stubInventory(
	page: Page,
	rows: () => Array<Record<string, any>>,
): Promise<void> {
	await page.route('**/api/v1/register-descriptors', (route: Route) => {
		const results = rows()
		return route.fulfill({
			json: {
				results,
				total: results.length,
				absent: results.filter((r) => r.state === 'absent').length,
				behind: results.filter((r) => r.state === 'behind').length,
			},
		})
	})
}

test.describe.configure({ mode: 'serial' })

test.describe('the register descriptors panel', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN_USER}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const current = await inventoryRow(SLUG)
		shipped = current.shippedVersion
		const registers = await api.get(`${API}/registers?_limit=200`)
		registerId = String(
			(await registers.json()).results.find(
				(r: Record<string, any>) => r.slug === SLUG,
			)?.id ?? '',
		)
		expect(registerId, 'the decision-tables register exists').not.toBe('')
	})

	test.afterAll(async () => {
		// Whatever happened above, leave the register at the version it ships.
		if ((await inventoryRow(SLUG)).state !== 'current') {
			await api.post(`${INVENTORY}/openregister/${SLUG}/import`)
		}
		await api.dispose()
	})

	test('a register at the shipped version is listed as present with its version', async ({
		page,
	}) => {
		const res = await api.get(INVENTORY)
		const body = await res.json()
		const panel = await openPanel(page)

		const current = row(panel, SLUG)
		await expect(current).toHaveCount(1)
		await expect(current.locator('td').first()).toHaveText('openregister')
		await expect(current.locator('.descriptors__state')).toHaveText('Present')
		await expect(current.locator('.descriptors__versions')).toHaveText(
			`v${shipped}`,
		)
		await expect(
			current.getByRole('button', { name: 'Re-import' }),
		).toBeVisible()
		await expect(panel.locator('tbody tr')).toHaveCount(body.total)
		await expect(panel.locator('.descriptors__summary')).toContainText(
			`${body.total} declared in total`,
		)
	})

	test('a register behind its descriptor is out of date, and a re-import brings it to the shipped version', async ({
		page,
	}) => {
		const lowered = await api.patch(`${API}/registers/${registerId}`, {
			data: { version: '0.9.0' },
		})
		expect(lowered.ok(), await lowered.text()).toBeTruthy()

		const panel = await openPanel(page)
		const behind = row(panel, SLUG)
		await expect(behind.locator('.descriptors__state')).toHaveText('Out of date')
		await expect(behind.locator('.descriptors__versions')).toHaveText(
			`v0.9.0 → ships v${shipped}`,
		)
		await expect(behind).toHaveClass(/descriptors__row--attention/)
		await expect(panel.locator('.descriptors__summary')).toContainText(
			'1 is out of date',
		)

		const dialog = await reimport(page, panel, SLUG, TITLE)
		await expect(dialog).toContainText(
			'takes the authorization of its schemas from the file',
		)
		const posted = page.waitForResponse(
			(res) =>
				res.request().method() === 'POST'
				&& res
					.url()
					.includes(`/register-descriptors/openregister/${SLUG}/import`),
		)
		await dialog.getByRole('button', { name: 'Re-import' }).click()
		const res = await posted
		expect(res.ok()).toBeTruthy()
		expect((await res.json()).outcome).toBe('imported')

		const outcome = panel.locator('.descriptors__outcome')
		await expect(outcome).toHaveText(`${TITLE} was imported from openregister.`)
		await expect(outcome).toHaveClass(/descriptors__outcome--good/)
		// The panel re-read the inventory: the row is current at the shipped version.
		await expect(behind.locator('.descriptors__state')).toHaveText('Present')
		await expect(behind.locator('.descriptors__versions')).toHaveText(
			`v${shipped}`,
		)
		expect(await inventoryRow(SLUG)).toMatchObject({
			state: 'current',
			installedVersion: shipped,
		})
	})

	test('re-importing a register whose versions match still imports it', async ({
		page,
	}) => {
		expect((await inventoryRow(SLUG)).state).toBe('current')
		const panel = await openPanel(page)

		const dialog = await reimport(page, panel, SLUG, TITLE)
		const posted = page.waitForResponse(
			(res) =>
				res.request().method() === 'POST'
				&& res.url().includes(`/${SLUG}/import`),
		)
		await dialog.getByRole('button', { name: 'Re-import' }).click()
		const body = await (await posted).json()
		expect(body.outcome, 'imported, not skipped').toBe('imported')
		await expect(panel.locator('.descriptors__outcome')).toHaveText(
			`${TITLE} was imported from openregister.`,
		)
	})

	test('a never-imported register is missing, each state is its own, and importing it makes it present', async ({
		page,
	}) => {
		let imported = false
		await stubInventory(page, () => [
			stubRow(
				'zaken',
				imported ? 'current' : 'absent',
				imported ? '1.2.0' : null,
				'1.2.0',
			),
			stubRow('besluiten', 'behind', '1.0.0', '1.1.0'),
			stubRow('documenten', 'current', '2.0.0', '2.0.0'),
		])
		const posts: string[] = []
		await page.route(
			'**/api/v1/register-descriptors/*/*/import',
			(route: Route) => {
				posts.push(route.request().url())
				imported = true
				return route.fulfill({
					json: {
						outcome: 'imported',
						reason: null,
						counts: { authorizationReplaced: 0 },
						replaced: [],
					},
				})
			},
		)
		const panel = await openPanel(page)

		await expect(panel.locator('.descriptors__summary')).toContainText(
			'1 register is missing',
		)
		await expect(panel.locator('.descriptors__summary')).toContainText(
			'1 is out of date',
		)
		await expect(panel.locator('.descriptors__state')).toHaveText([
			'Missing',
			'Out of date',
			'Present',
		])
		await expect(panel.locator('.descriptors__state--absent')).toHaveCount(1)
		await expect(panel.locator('.descriptors__state--behind')).toHaveCount(1)
		await expect(panel.locator('.descriptors__state--current')).toHaveCount(1)
		const absent = row(panel, 'zaken')
		await expect(absent.locator('.descriptors__versions')).toHaveText(
			'ships v1.2.0',
		)
		await expect(
			absent.getByRole('button', { name: 'Import', exact: true }),
		).toBeVisible()

		const dialog = await reimport(page, panel, 'zaken', 'Register zaken')
		await dialog.getByRole('button', { name: 'Re-import' }).click()
		await expect(panel.locator('.descriptors__outcome')).toHaveText(
			'Register zaken was imported from zaakapp.',
		)
		expect(posts).toHaveLength(1)
		expect(posts[0]).toContain('/register-descriptors/zaakapp/zaken/import')
		await expect(absent.locator('.descriptors__state')).toHaveText('Present')
		await expect(panel.locator('.descriptors__summary')).not.toContainText(
			'missing',
		)
	})

	test('a failed import shows the reason and leaves the register missing', async ({
		page,
	}) => {
		await stubInventory(page, () => [stubRow('zaken', 'absent', null, '1.2.0')])
		await page.route(
			'**/api/v1/register-descriptors/*/*/import',
			(route: Route) =>
				route.fulfill({
					status: 500,
					json: {
						outcome: 'failed',
						reason: 'The descriptor zaken.json is not valid JSON',
					},
				}),
		)
		const panel = await openPanel(page)

		const dialog = await reimport(page, panel, 'zaken', 'Register zaken')
		await dialog.getByRole('button', { name: 'Re-import' }).click()
		const outcome = panel.locator('.descriptors__outcome')
		await expect(outcome).toHaveText(
			'Import failed: The descriptor zaken.json is not valid JSON',
		)
		await expect(outcome).toHaveClass(/descriptors__outcome--bad/)
		await expect(row(panel, 'zaken').locator('.descriptors__state')).toHaveText(
			'Missing',
		)
	})

	test('authorization taken from the file over a local change is counted and named as a warning', async ({
		page,
	}) => {
		await stubInventory(page, () => [
			stubRow('portaal', 'current', '1.0.0', '1.0.0'),
		])
		await page.route(
			'**/api/v1/register-descriptors/*/*/import',
			(route: Route) =>
				route.fulfill({
					json: {
						outcome: 'imported',
						reason: null,
						counts: {
							registers: { created: 0, updated: 1, unchanged: 0 },
							schemas: { created: 0, updated: 1, unchanged: 0 },
							authorizationReplaced: 1,
						},
						replaced: [
							{ schema: 'portalAccount', path: 'authorization' },
						],
					},
				}),
		)
		const panel = await openPanel(page)

		const dialog = await reimport(page, panel, 'portaal', 'Register portaal')
		await expect(dialog).toContainText(
			'replacing any change made on this instance',
		)
		await dialog.getByRole('button', { name: 'Re-import' }).click()
		const outcome = panel.locator('.descriptors__outcome')
		await expect(outcome).toContainText(
			'Register portaal was imported from zaakapp. Authorization taken from the file over a local change: 1.',
		)
		await expect(outcome.locator('.descriptors__replaced li')).toHaveText([
			'portalAccount: authorization',
		])
		await expect(outcome).toHaveClass(/descriptors__outcome--warning/)
	})
})
