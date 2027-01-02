/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The data quality (MDM) steward pages, driven in a real browser
 * (openspec/specs/mdm-frontend/spec.md).
 *
 * Hermetic: every read the five pages make (registers, schemas, quality
 * stats, the lowest-quality, duplicate and master-entity listings, a golden
 * record, the webhooks with their stats and failed deliveries) is answered by
 * `page.route()` with a fixed envelope, so each THEN can assert the exact
 * values the envelope carries. Nothing is written: a request to one of those
 * endpoints with any method but GET is answered 405 and recorded, and every
 * test fails on it (the store is read-only).
 *
 * The older spec-coverage/mdm-frontend.spec.ts needs a pipelinq seed and
 * skips without one; this file does not.
 */

import type { Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

const APP = '/index.php/apps/openregister'
const API = `${APP}/api/v1`

const REGISTER = { id: 9101, title: 'E2E quality register' }
const OTHER_REGISTER = { id: 9201, title: 'E2E other register' }
const SCHEMA = { id: 9102, title: 'E2E person' }

const STATS = {
	total: 9,
	average: 0.734,
	buckets: { good: 4, fair: 3, poor: 2 },
	histogram: [1, 2, 3, 4, 5, 6, 7, 8, 9, 11],
}

/** Every request the stubs answered, as `METHOD pathname?search`. */
type Recorded = { reads: string[]; writes: string[] }

/** What a test wants the stubbed endpoints to answer. */
type Answers = {
	stats?: object
	lowQuality?: (offset: number) => object
	duplicates?: (offset: number) => object
	masterEntities?: object
	goldenRecord?: (id: string) => object
	webhooks?: object[]
	webhookStats?: Record<string, object>
	failures?: object[]
}

function json(route: Route, body: unknown) {
	return route.fulfill({
		status: 200,
		contentType: 'application/json',
		body: JSON.stringify(body),
	})
}

/** A lowest-quality page of `total` objects, `limit` 20, from `offset`. */
function lowQualityPage(total: number, offset: number) {
	const items = []
	for (let i = offset; i < Math.min(offset + 20, total); i++) {
		items.push({
			id: `obj-${String(i + 1).padStart(2, '0')}`,
			qualityScore: (i + 1) / 100,
			qualityStatus: 'poor',
		})
	}
	return { items, total, limit: 20, offset }
}

/** A duplicate-candidate page of `total` pairs, `limit` 2, from `offset`. */
function duplicatePage(total: number, offset: number) {
	const items = []
	for (let i = offset; i < Math.min(offset + 2, total); i++) {
		items.push({
			id: `pair-${i + 1}-a:pair-${i + 1}-b`,
			objectA: `pair-${i + 1}-a`,
			objectB: `pair-${i + 1}-b`,
			score: 0.9 - i / 100,
			matchedOn: ['email', 'lastName'],
		})
	}
	return { items, total, limit: 2, offset }
}

/**
 * Answer the MDM reads with `answers` and record every request they see.
 * Anything but GET on those paths is refused with 405 and recorded as a write.
 */
async function stubMdm(page: Page, answers: Answers): Promise<Recorded> {
	const recorded: Recorded = { reads: [], writes: [] }
	const base = new RegExp(
		`^${API.replace(/\//g, '\\/')}/(registers|objects|webhooks)(/|$|\\?)`,
	)
	await page.route(
		(url) => base.test(url.pathname),
		async (route) => {
			const request = route.request()
			const url = new URL(request.url())
			const p = url.pathname.slice(API.length)
			const line = `${request.method()} ${p}${url.search}`
			if (request.method() !== 'GET') {
				recorded.writes.push(line)
				return route.fulfill({ status: 405, body: 'read-only in this test' })
			}
			recorded.reads.push(line)
			const offset = Number(url.searchParams.get('offset') ?? 0)
			let m: RegExpMatchArray | null
			if (p === '/registers')
				return json(route, { results: [REGISTER, OTHER_REGISTER] })
			if ((m = p.match(/^\/registers\/(\d+)\/schemas$/))) {
				return json(route, {
					results: m[1] === String(REGISTER.id) ? [SCHEMA] : [],
				})
			}
			if (p === `/objects/quality/${REGISTER.id}/${SCHEMA.id}/stats`)
				return json(route, answers.stats ?? { total: 0 })
			if (p === `/objects/quality/${REGISTER.id}/${SCHEMA.id}`) {
				return json(
					route,
					answers.lowQuality?.(offset) ?? { items: [], total: 0 },
				)
			}
			if (p === `/objects/duplicates/${REGISTER.id}/${SCHEMA.id}`) {
				return json(
					route,
					answers.duplicates?.(offset) ?? { items: [], total: 0 },
				)
			}
			if (p === `/objects/${REGISTER.id}/${SCHEMA.id}`)
				return json(
					route,
					answers.masterEntities ?? { results: [], total: 0 },
				)
			if (
				(m = p.match(
					new RegExp(`^/objects/${REGISTER.id}/${SCHEMA.id}/([^/]+)$`),
				))
			) {
				return json(
					route,
					answers.goldenRecord?.(decodeURIComponent(m[1])) ?? {},
				)
			}
			if (p === '/webhooks')
				return json(route, { results: answers.webhooks ?? [] })
			if ((m = p.match(/^\/webhooks\/([^/]+)\/logs\/stats$/)))
				return json(route, answers.webhookStats?.[m[1]] ?? {})
			if (p === '/webhooks/logs')
				return json(route, { results: answers.failures ?? [] })
			return route.continue()
		},
	)
	return recorded
}

/** Collect uncaught page errors and console errors. */
function watchErrors(page: Page): string[] {
	const errors: string[] = []
	page.on('pageerror', (error) => errors.push(`pageerror: ${error.message}`))
	page.on('console', (message) => {
		if (message.type() === 'error') errors.push(`console: ${message.text()}`)
	})
	return errors
}

async function open(page: Page, route: string): Promise<void> {
	await page.goto(`${APP}${route}`, { waitUntil: 'domcontentloaded' })
	await expect(page.locator('#app-content-vue, .app-content').first()).toBeVisible(
		{ timeout: 30_000 },
	)
}

/** Pick `label` in the NcSelect whose accessible name is `name`. */
async function choose(page: Page, name: string, label: string): Promise<void> {
	await page.getByRole('combobox', { name }).click()
	// NcSelect highlights the typed part in its own element, which splits the
	// accessible name; match on the option's text instead.
	await page.getByRole('option').filter({ hasText: label }).click()
}

const scoped = `?register=${REGISTER.id}&schema=${SCHEMA.id}`

test.describe('mdm-frontend — data quality pages', () => {
	test.use({ storageState: STORAGE_STATE })
	// Each test walks several pages of the app; a cold php -S first load is slow.
	test.setTimeout(120_000)
	test.use({ actionTimeout: 15_000 })

	let recorded: Recorded

	test.afterEach(() => {
		expect(recorded.writes, 'an MDM page sent a write').toEqual([])
	})

	/**
	 * @e2e mdm-frontend::mdm-group-appears-in-the-app-navigation
	 * @e2e mdm-frontend::each-mdm-route-renders-its-own-view-component
	 */
	test('the Data quality group lists the MDM pages and each entry mounts its own page', async ({
		page,
	}) => {
		recorded = await stubMdm(page, {})
		const errors = watchErrors(page)
		await open(page, '/')

		const nav = page.locator('.app-navigation').first()
		const header = nav
			.getByRole('link', { name: 'Data quality', exact: true })
			.first()
		await expect(header).toBeVisible({ timeout: 15_000 })
		// The navigation remembers whether a group was open; open it when closed.
		if (
			!(await nav.locator('a[href$="/apps/openregister/quality"]').isVisible())
		) {
			await header.click()
		}

		const entries = [
			{ label: 'Data quality', path: '/quality', heading: 'Data quality' },
			{
				label: 'Duplicate candidates',
				path: '/duplicates',
				heading: 'Duplicate candidates',
			},
			{
				label: 'Master entities',
				path: '/master-entities',
				heading: 'Master entities',
			},
			{
				label: 'Queue / sync health',
				path: '/queue-health',
				heading: 'Queue / sync health',
			},
		]
		for (const entry of entries) {
			// The group header carries the first entry's name too, so the entry
			// is found by its address and checked by its label.
			const link = nav.locator(`a[href$="/apps/openregister${entry.path}"]`)
			await expect(link).toBeVisible()
			await expect(link).toContainText(entry.label)
			// Its icon is a rendered material icon, not an empty slot.
			await expect(link.locator('svg path').first()).toBeAttached()
			await link.click()
			await expect(page).toHaveURL(new RegExp(`${entry.path}(\\?|$)`))
			await expect(
				page.getByRole('heading', { name: entry.heading }).first(),
			).toBeVisible()
		}
		expect(errors, errors.join('\n')).toEqual([])
	})

	/**
	 * @e2e mdm-frontend::schema-select-is-disabled-until-a-register-is-chosen
	 * @e2e mdm-frontend::ncselect-carries-an-accessible-label
	 */
	test('the schema select stays disabled and nothing is read until a register is chosen', async ({
		page,
	}) => {
		recorded = await stubMdm(page, {
			stats: STATS,
			lowQuality: (o) => lowQualityPage(3, o),
		})
		await open(page, '/quality')

		const register = page.getByRole('combobox', { name: 'Register' })
		const schema = page.getByRole('combobox', { name: 'Schema' })
		await expect(register).toBeVisible({ timeout: 15_000 })
		await expect(schema).toBeVisible()
		await expect(schema).toBeDisabled()
		await expect(page.getByText('Select a register and schema')).toBeVisible()
		expect(recorded.reads.filter((r) => /\/objects\//.test(r))).toEqual([])

		await choose(page, 'Register', REGISTER.title)
		await expect(schema).toBeEnabled()
		// A register alone still reads no quality data.
		expect(recorded.reads.filter((r) => /\/objects\//.test(r))).toEqual([])

		await choose(page, 'Schema', SCHEMA.title)
		await expect(page.locator('.kpiRow')).toBeVisible()
		expect(recorded.reads).toContain(
			`GET /objects/quality/${REGISTER.id}/${SCHEMA.id}/stats`,
		)
	})

	/**
	 * @e2e mdm-frontend::selection-persists-across-mdm-views
	 */
	test('a register and schema chosen on Data quality are still chosen on Duplicate candidates', async ({
		page,
	}) => {
		recorded = await stubMdm(page, {
			stats: STATS,
			lowQuality: (o) => lowQualityPage(3, o),
			duplicates: (o) => duplicatePage(1, o),
		})
		await open(page, '/quality')
		await choose(page, 'Register', REGISTER.title)
		await choose(page, 'Schema', SCHEMA.title)
		await expect(page).toHaveURL(
			new RegExp(`register=${REGISTER.id}&schema=${SCHEMA.id}`),
		)

		await page
			.locator('.app-navigation a[href$="/apps/openregister/duplicates"]')
			.click()
		await expect(
			page.getByRole('heading', { name: 'Duplicate candidates' }).first(),
		).toBeVisible()
		// The shared index page has no test ids on its pickers: the picked titles show in them.
		await expect(page.getByText(REGISTER.title).first()).toBeVisible()
		await expect(page.getByText(SCHEMA.title).first()).toBeVisible()
		await expect(page.getByTestId('cn-object-row')).toHaveCount(1)
		expect(recorded.reads).toContain(
			`GET /objects/duplicates/${REGISTER.id}/${SCHEMA.id}?limit=20&offset=0`,
		)
	})

	/**
	 * @e2e mdm-frontend::kpi-cards-and-histogram-reflect-the-stats-envelope
	 */
	test('the KPI cards and the histogram show the stats envelope', async ({
		page,
	}) => {
		recorded = await stubMdm(page, {
			stats: STATS,
			lowQuality: (o) => lowQualityPage(3, o),
		})
		await open(page, `/quality${scoped}`)

		const kpis = page.locator('.kpiRow')
		await expect(kpis.locator('.kpiCard').nth(0)).toContainText('Average score')
		await expect(
			kpis.locator('.kpiCard').nth(0).locator('.kpiValue'),
		).toHaveText('0.73')
		await expect(kpis.locator('.kpiGood .kpiValue')).toHaveText('4')
		await expect(kpis.locator('.kpiFair .kpiValue')).toHaveText('3')
		await expect(kpis.locator('.kpiPoor .kpiValue')).toHaveText('2')

		// All ten histogram values are presented: as ten bars of the chart, or
		// as ten rows of the fallback table.
		const section = page.locator('.histogramSection')
		const fallback = section.getByTestId('histogram-fallback-table')
		const bars = section.locator('.apexcharts-bar-area')
		await expect(fallback.or(bars.first())).toBeVisible({ timeout: 15_000 })
		if (await fallback.count()) {
			await expect(fallback.locator('tbody tr')).toHaveCount(10)
			await expect(fallback.locator('tbody tr').last()).toContainText('11')
		} else {
			await expect(bars).toHaveCount(10)
			const values = await bars.evaluateAll((nodes) =>
				nodes.map((n) => n.getAttribute('val')),
			)
			expect(values).toEqual(STATS.histogram.map(String))
		}
	})

	/**
	 * @e2e mdm-frontend::lowest-quality-table-lists-scored-objects
	 */
	test('the lowest-quality table lists one row per object and pages by limit and offset', async ({
		page,
	}) => {
		recorded = await stubMdm(page, {
			stats: STATS,
			lowQuality: (o) => lowQualityPage(25, o),
		})
		await open(page, `/quality${scoped}`)

		const section = page.locator('.lowestQualitySection')
		const rows = section.locator('tbody tr')
		await expect(rows).toHaveCount(20)
		await expect(rows.first()).toContainText('obj-01')
		await expect(rows.first()).toContainText('0.01')
		await expect(rows.first()).toContainText('poor')
		await expect(section.getByText('Showing 1-20 of 25')).toBeVisible()

		await section.getByRole('button', { name: 'Next' }).click()
		await expect(rows).toHaveCount(5)
		await expect(rows.first()).toContainText('obj-21')
		await expect(section.getByText('Showing 21-25 of 25')).toBeVisible()
		expect(recorded.reads).toContain(
			`GET /objects/quality/${REGISTER.id}/${SCHEMA.id}?limit=20&offset=20`,
		)
		await expect(section.getByRole('button', { name: 'Next' })).toBeDisabled()
	})

	/**
	 * @e2e mdm-frontend::empty-state-on-an-unscored-schema
	 */
	test('a schema without scored objects shows the empty state, no zero charts', async ({
		page,
	}) => {
		recorded = await stubMdm(page, {
			stats: { total: 0, average: null, buckets: {}, histogram: [] },
		})
		await open(page, `/quality${scoped}`)

		await expect(
			page.getByText('No scored objects for this schema'),
		).toBeVisible({ timeout: 15_000 })
		await expect(page.locator('.kpiRow')).toHaveCount(0)
		await expect(page.locator('.histogramSection')).toHaveCount(0)
	})

	/**
	 * @e2e mdm-frontend::candidate-pairs-render-with-score-and-matched-attributes
	 * @e2e mdm-frontend::pagination-follows-the-endpoint-envelope
	 */
	test('duplicate pairs show both objects, the score and the matched attributes, and page by offset', async ({
		page,
	}) => {
		recorded = await stubMdm(page, { duplicates: (o) => duplicatePage(3, o) })
		await open(page, `/duplicates${scoped}`)

		const rows = page.getByTestId('cn-object-row')
		await expect(rows).toHaveCount(2, { timeout: 15_000 })
		const first = rows.first().locator('td')
		await expect(first.nth(0)).toHaveText('pair-1-a')
		await expect(first.nth(1)).toHaveText('pair-1-b')
		await expect(first.nth(2)).toHaveText('0.9')
		await expect(first.nth(3)).toHaveText('email, lastName')
		await expect(page.getByText('Showing 1-2 of 3')).toBeVisible()

		await page.getByRole('button', { name: 'Next' }).click()
		await expect(rows).toHaveCount(1)
		await expect(rows.first().locator('td').nth(0)).toHaveText('pair-3-a')
		await expect(page.getByText('Showing 3-3 of 3')).toBeVisible()
		expect(recorded.reads).toContain(
			`GET /objects/duplicates/${REGISTER.id}/${SCHEMA.id}?limit=2&offset=2`,
		)

		await page.getByRole('button', { name: 'Previous' }).click()
		await expect(rows.first().locator('td').nth(0)).toHaveText('pair-1-a')
	})

	/**
	 * @e2e mdm-frontend::master-entities-show-quality-columns
	 * @e2e mdm-frontend::golden-record-detail-shows-attribute-provenance
	 * @e2e mdm-frontend::missing-provenance-degrades-gracefully
	 */
	test('master entities show their quality columns and open a golden record with its provenance', async ({
		page,
	}) => {
		const entities = [
			{
				id: 'person-with-provenance',
				qualityScore: 0.42,
				qualityStatus: 'fair',
			},
			{
				id: 'person-without-provenance',
				qualityScore: 0.91,
				qualityStatus: 'good',
			},
		]
		recorded = await stubMdm(page, {
			masterEntities: { results: entities, total: 2 },
			goldenRecord: (id) =>
				id === entities[0].id
					? {
							...entities[0],
							attributeProvenance: {
								email: {
									source: 'crm',
									confidence: 0.97,
									timestamp: '2026-12-01T10:00:00Z',
								},
								lastName: 'hr-system',
							},
						}
					: { ...entities[1] },
		})
		await open(page, `/master-entities${scoped}`)

		const table = page.locator('.masterEntitiesTable')
		await expect(table.locator('thead')).toContainText('Quality score')
		await expect(table.locator('thead')).toContainText('Quality status')
		const rows = page.getByTestId('mdm-master-entity-row')
		await expect(rows).toHaveCount(2)
		await expect(rows.nth(0)).toContainText('person-with-provenance')
		await expect(rows.nth(0).locator('td').nth(1)).toHaveText('0.42')
		await expect(rows.nth(0).locator('td').nth(2)).toHaveText('fair')
		await expect(rows.nth(1).locator('td').nth(2)).toHaveText('good')

		await rows.nth(0).getByTestId('mdm-view-golden-record').click()
		const panel = page.locator('.goldenRecordPanel')
		await expect(panel).toBeVisible()
		// A side panel, not a modal: no dialog opened and the list stays usable.
		await expect(page.getByRole('dialog')).toHaveCount(0)
		await expect(rows.nth(1)).toBeVisible()
		const provenance = panel.getByTestId('provenance-table')
		await expect(provenance).toBeVisible()
		const emailRow = provenance.locator('tbody tr', { hasText: 'email' })
		await expect(emailRow).toContainText('crm')
		await expect(emailRow).toContainText('0.97')
		await expect(
			provenance.locator('tbody tr', { hasText: 'lastName' }),
		).toContainText('hr-system')

		await rows.nth(1).getByTestId('mdm-view-golden-record').click()
		await expect(panel.locator('.goldenRecordMeta')).toContainText(
			'person-without-provenance',
		)
		await expect(panel.getByText('No golden-record provenance')).toBeVisible()
		await expect(panel.getByTestId('provenance-table')).toHaveCount(0)
	})

	/**
	 * @e2e mdm-frontend::per-webhook-health-counts-render
	 * @e2e mdm-frontend::recent-failures-are-listed
	 */
	test('queue health shows delivered, failed and pending counts per webhook and the recent failures', async ({
		page,
	}) => {
		recorded = await stubMdm(page, {
			webhooks: [
				{ id: 'w1', name: 'CRM sync', url: 'https://crm.example.test/hook' },
				{ id: 'w2', name: '', url: 'https://archive.example.test/hook' },
			],
			webhookStats: {
				w1: { successful: 12, failed: 3, pendingRetries: 1 },
				w2: { successful: 7, failed: 0, pendingRetries: 0 },
			},
			failures: [
				{
					id: 81,
					webhook: 'CRM sync',
					eventClass: 'ObjectCreatedEvent',
					statusCode: 503,
					errorMessage: 'Service unavailable',
					created: '2026-12-06 09:00',
				},
			],
		})
		await open(page, '/queue-health')

		const health = page.locator('.webhookHealthSection tbody tr')
		await expect(health).toHaveCount(2, { timeout: 15_000 })
		await expect(health.nth(0).locator('td')).toHaveText([
			'CRM sync',
			'12',
			'3',
			'1',
		])
		await expect(health.nth(1).locator('td')).toHaveText([
			'https://archive.example.test/hook',
			'7',
			'0',
			'0',
		])

		const failures = page.locator('.recentFailuresSection tbody tr')
		await expect(failures).toHaveCount(1)
		await expect(failures.first()).toContainText('ObjectCreatedEvent')
		await expect(failures.first()).toContainText('503')
		await expect(failures.first()).toContainText('Service unavailable')
		expect(recorded.reads).toContain('GET /webhooks/logs?success=false')
	})

	/**
	 * @e2e mdm-frontend::empty-state-when-no-webhooks-are-configured
	 */
	test('queue health without webhooks shows the empty state, no zeroed table', async ({
		page,
	}) => {
		recorded = await stubMdm(page, { webhooks: [] })
		await open(page, '/queue-health')

		await expect(page.getByText('No webhooks configured')).toBeVisible({
			timeout: 15_000,
		})
		await expect(page.locator('.webhookHealthSection')).toHaveCount(0)
		// With no webhooks nothing more is asked.
		expect(recorded.reads.filter((r) => r.startsWith('GET /webhooks/'))).toEqual(
			[],
		)
	})
})
