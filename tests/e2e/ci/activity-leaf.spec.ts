import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ACTIVITY LEAF: the object's Activity tab reads the merged feed.
 *
 * openspec/changes/activity-leaf task 3.2. A reader opens an object that was
 * created, changed and then read three times, and opens its Activity tab (the
 * activity leaf inside the detail page's Integrations tab):
 *
 *  - the tab reads `/activity-feed` (the merged feed), not the single-source
 *    Activity endpoint it falls back to when the feed is absent;
 *  - the two writes are on the rail and the reads are not (reads are hidden
 *    by default, D-2);
 *  - every kind has a chip, and a kind with no rows shows 0 rather than vanish;
 *  - the reads toggle brings the reads back;
 *  - the Notes chip narrows the feed to notes, which this object has none of.
 *
 * Hermetic: it creates its own schema, register and object through the API
 * and removes them. Runs as the administrator from the shared storage state.
 *
 * @e2e integration-activity::tab-shows-blended-feed
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

/** One feed row: a list row in the tab, a rail event on the board layout. */
const ROW = '.cn-activity-tab__row, [data-testid="cn-activity-event"]'

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let registerSlug = ''
let schemaSlug = ''
let uuid = ''

/** Close any modal (support dialog, setup wizard) that opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	for (let attempt = 0; attempt < 3; attempt++) {
		if ((await page.locator('.modal-mask:visible').count()) === 0) {
			return
		}
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
}

/** Open the object's detail page and its Activity tab; resolves with the first feed response. */
async function openActivityTab(page: Page) {
	const feed = page.waitForResponse(
		(response) => response.url().includes('/activity-feed?'),
		{ timeout: 30_000 },
	)
	await page.goto(
		`/index.php/apps/openregister/objects/${registerSlug}/${schemaSlug}/${uuid}`,
		{ waitUntil: 'domcontentloaded' },
	)
	// The leaf surfaces sit in the Integrations tab's widget, one inner tab per registered leaf.
	const integrations = page.getByRole('tab', { name: 'Integrations', exact: true })
	await expect(
		integrations,
		'no Integrations tab on the object detail page',
	).toBeVisible({ timeout: 30_000 })
	await clearDialogs(page)
	await integrations.click()
	const tab = page.getByRole('tab', { name: 'Activity', exact: true })
	await expect(tab, 'no Activity leaf in the Integrations tab').toBeVisible({
		timeout: 20_000,
	})
	await tab.click()
	await expect(
		page.locator('.cn-activity-tab'),
		'the Activity tab did not render CnActivityTab',
	).toBeVisible({ timeout: 20_000 })

	return feed
}

test.describe.configure({ mode: 'serial' })

test.describe('the Activity tab reads the merged feed', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Melding ${RUN}`,
				slug: `melding-${RUN}`,
				properties: {
					titel: { type: 'string' },
					status: { type: 'string' },
				},
			},
		})
		expect(schema.ok(), `schema create: ${schema.status()}`).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaSlug = schemaBody.slug

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Feed ${RUN}`,
				slug: `feed-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		const created = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}`,
			{
				data: { titel: 'Lantaarnpaal kapot', status: 'nieuw' },
			},
		)
		expect(created.ok(), `object create: ${created.status()}`).toBeTruthy()
		const body = await created.json()
		uuid = body.id ?? body['@self']?.id

		const updated = await api.put(
			`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}`,
			{
				data: { titel: 'Lantaarnpaal kapot', status: 'in behandeling' },
			},
		)
		expect(updated.ok(), `object update: ${updated.status()}`).toBeTruthy()

		for (let i = 0; i < 3; i++) {
			expect(
				(
					await api.get(
						`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}`,
					)
				).ok(),
			).toBeTruthy()
		}
	})

	test.afterAll(async () => {
		if (uuid) {
			await api
				.delete(`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}`)
				.catch(() => {})
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		await api?.dispose()
	})

	test('shows the two writes with a chip per kind and hides the reads', async ({
		page,
	}) => {
		const feed = await openActivityTab(page)
		const response = await feed
		expect(response.status(), 'the merged feed answered').toBe(200)

		const rail = page.locator(ROW)
		await expect(rail).toHaveCount(2)
		await expect(page.locator('.cn-activity-tab')).toContainText('update')
		await expect(page.locator('.cn-activity-tab')).toContainText('create')

		for (const kind of ['audit', 'activity', 'file', 'note', 'mail']) {
			await expect(
				page.locator(`[data-testid="cn-activity-kind-${kind}"]`),
				`a chip for ${kind}`,
			).toBeVisible()
		}
		await expect(
			page.locator('[data-testid="cn-activity-kind-count-audit"]'),
		).toHaveText('2')
		await expect(
			page.locator('[data-testid="cn-activity-kind-count-note"]'),
			'an empty kind keeps its chip, at 0',
		).toHaveText('0')
	})

	test('the reads toggle brings the reads back', async ({ page }) => {
		await await openActivityTab(page)
		const reads = page.locator('[data-testid="cn-activity-reads"]')
		const refetch = page.waitForResponse(
			(response) =>
				response.url().includes('/activity-feed?')
				&& response.url().includes('reads=1'),
		)
		await reads.check()
		expect((await refetch).status()).toBe(200)

		// Three API reads plus the reads of the page itself: at least five rows.
		await expect
			.poll(async () => page.locator(ROW).count())
			.toBeGreaterThanOrEqual(5)
		await expect(page.locator('.cn-activity-tab')).toContainText('read')

		// Remembered for this reader: switch it off again so the next test starts clean.
		await reads.uncheck()
	})

	test('the Notes chip narrows the feed to notes', async ({ page }) => {
		await await openActivityTab(page)
		const refetch = page.waitForResponse(
			(response) =>
				response.url().includes('/activity-feed?')
				&& response.url().includes('kinds=note'),
		)
		await page.locator('[data-testid="cn-activity-kind-note"]').click()
		expect((await refetch).status()).toBe(200)

		await expect(page.locator(ROW)).toHaveCount(0)
		await expect(
			page.locator('[data-testid="cn-activity-kind-note"]'),
		).toHaveAttribute('aria-pressed', 'true')
	})
})
