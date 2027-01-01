import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The data quality page (OrDatakwaliteit): what a data steward reads for a
 * schema that declares `x-openregister-quality`.
 *
 * Every object is scored on save; the page shows the average, the good / fair
 * / poor counts and the lowest-quality objects with their score and status.
 * Each test builds its own register, schemas and objects, opens the page for
 * that register and schema, and reads what the steward reads.
 *
 * The schemas declare no `qualityScore` property, so the score lives only in
 * the record's `@self.quality`: the way a schema is scored since the
 * assessment moved out of the body. Until this test, the page counted such
 * objects as unscored and stayed empty.
 *
 * @e2e data-quality-scoring::complete-object-scores-high
 * @e2e data-quality-scoring::incomplete-object-scores-lower
 * @e2e data-quality-scoring::weighting-biases-the-score
 * @e2e data-quality-scoring::invalid-format-scores-zero-for-that-rule
 * @e2e data-quality-scoring::freshness-decays-with-age
 * @e2e data-quality-scoring::status-label-derives-from-thresholds
 *
 * HERMETIC BY CONSTRUCTION. It creates its own register, schemas and objects
 * and removes them. It needs no `occ` and no docker.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const REGISTER_SLUG = `data-quality-${RUN}`
const DAY = 24 * 60 * 60 * 1000

/** The uuid of an object as the object API answers it. */
function uuidOf(body: Record<string, any>): string {
	return String(body['@self']?.id ?? body.id ?? body.uuid)
}

test.describe('the data quality page', () => {
	test.describe.configure({ mode: 'serial' })

	let admin: APIRequestContext
	let registerId = ''
	const schemas: Record<string, { id: string; slug: string }> = {}
	const created: Array<{ schema: string; uuid: string }> = []
	const ids: Record<string, string> = {}

	/** Create a schema with the given quality annotation and no score property of its own. */
	async function schema(
		key: string,
		quality: Record<string, unknown>,
	): Promise<void> {
		const slug = `dq-${key}-${RUN}`
		const res = await admin.post(`${API}/schemas`, {
			data: {
				title: `Data quality ${key} ${RUN}`,
				slug,
				properties: {
					name: { type: 'string' },
					email: { type: 'string' },
					updatedAt: { type: 'string', format: 'date-time' },
				},
				configuration: { 'x-openregister-quality': quality },
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		schemas[key] = { id: String((await res.json()).id), slug }
	}

	/** Create an object in one of the schemas and remember its uuid under a name. */
	async function object(
		key: string,
		name: string,
		data: Record<string, string>,
	): Promise<void> {
		const res = await admin.post(
			`${API}/objects/${registerId}/${schemas[key].id}`,
			{ data },
		)
		expect(res.status(), await res.text()).toBeLessThan(300)
		const uuid = uuidOf(await res.json())
		created.push({ schema: schemas[key].id, uuid })
		ids[name] = uuid
	}

	/** Open the data quality page for one schema of the test register. */
	async function openPage(page: Page, key: string): Promise<void> {
		await page.goto(
			`${APP}/quality?register=${REGISTER_SLUG}&schema=${schemas[key].slug}`,
			{
				waitUntil: 'domcontentloaded',
			},
		)
		const modal = page.locator('[data-testid="cn-modal"]')
		if ((await modal.count()) > 0) {
			await modal.first().getByRole('button', { name: 'Close' }).click()
		}
		await expect(
			page.getByRole('heading', { name: 'Lowest-quality objects' }),
		).toBeVisible({ timeout: 30_000 })
	}

	/** The score and status the lowest-quality table shows for one object. */
	async function rowOf(
		page: Page,
		name: string,
	): Promise<{ score: number; status: string }> {
		const row = page.getByRole('row').filter({ hasText: ids[name] })
		await expect(row, `${name} is listed`).toHaveCount(1, { timeout: 20_000 })
		const cells = row.getByRole('cell')
		const texts = (await cells.allInnerTexts()).map((text) => text.trim())
		const index = texts.indexOf(ids[name])
		return { score: Number(texts[index + 1]), status: texts[index + 2] }
	}

	/** The number a KPI card shows. */
	async function kpi(page: Page, label: string): Promise<string> {
		const card = page.locator('.kpiCard').filter({
			has: page.locator('.kpiLabel', {
				hasText: new RegExp(`^${label}$`),
			}),
		})
		return (await card.locator('.kpiValue').innerText()).trim()
	}

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		await schema('steward', {
			rules: [
				{ type: 'required', field: 'name' },
				{ type: 'required', field: 'email' },
				{ type: 'format', field: 'email', format: 'email' },
				{ type: 'freshness', field: 'updatedAt', halfLifeDays: 180 },
			],
			thresholds: { good: 0.8, fair: 0.5 },
		})
		await schema('weighted', {
			rules: [
				{ type: 'required', field: 'name', weight: 3 },
				{ type: 'required', field: 'email', weight: 1 },
			],
			thresholds: { good: 0.8, fair: 0.5 },
		})
		await schema('paged', {
			rules: [{ type: 'required', field: 'name' }],
			thresholds: { good: 0.8, fair: 0.5 },
		})
		await schema('unused', {
			rules: [{ type: 'required', field: 'name' }],
			thresholds: { good: 0.8, fair: 0.5 },
		})

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Data quality ${RUN}`,
				slug: REGISTER_SLUG,
				schemas: Object.values(schemas).map((s) => Number(s.id)),
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = String((await register.json()).id)

		const now = new Date().toISOString()
		const halfLifeAgo = new Date(Date.now() - 180 * DAY).toISOString()
		await object('steward', 'complete', {
			name: 'Gemeentehuis',
			email: `balie-${RUN}@zuiddrecht.example`,
			updatedAt: now,
		})
		await object('steward', 'incomplete', {
			name: 'Bibliotheek',
			updatedAt: now,
		})
		await object('steward', 'badFormat', {
			name: 'Zwembad',
			email: 'geen adres',
			updatedAt: now,
		})
		await object('steward', 'stale', {
			name: 'Sporthal',
			email: `sport-${RUN}@zuiddrecht.example`,
			updatedAt: halfLifeAgo,
		})
		await object('steward', 'empty', { email: 'onbekend' })
		await object('weighted', 'nameOnly', { name: 'Stadhuis' })
		// Twenty nameless objects (score 0) and one named (score 1): 21 rows, one more than a page.
		for (let i = 0; i < 20; i++) {
			await object('paged', `nameless${i}`, {
				email: `leeg-${i}-${RUN}@zuiddrecht.example`,
			})
		}
		await object('paged', 'named', { name: 'Raadhuis' })
	})

	test.afterAll(async () => {
		for (const { schema: schemaId, uuid } of created) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		for (const { id } of Object.values(schemas)) {
			await admin.delete(`${API}/schemas/${id}`)
		}
		await admin.dispose()
	})

	test('a complete object scores 1 and an incomplete one lower', async ({
		page,
	}) => {
		await openPage(page, 'steward')

		const complete = await rowOf(page, 'complete')
		expect(complete.score).toBeCloseTo(1, 2)
		expect(complete.status).toBe('good')

		// Name and a fresh date hold; the missing e-mail fails both its required and its format rule.
		const incomplete = await rowOf(page, 'incomplete')
		expect(incomplete.score).toBeLessThan(1)
		expect(incomplete.score).toBeCloseTo(0.5, 2)
	})

	test('an e-mail that is no e-mail scores zero on the format rule only', async ({
		page,
	}) => {
		await openPage(page, 'steward')

		// Required name, required e-mail and freshness hold; the format rule scores 0: 3 of 4.
		const badFormat = await rowOf(page, 'badFormat')
		expect(badFormat.score).toBeCloseTo(0.75, 2)
	})

	test('a date one half-life old counts for half', async ({ page }) => {
		await openPage(page, 'steward')

		// Three rules hold fully and freshness at 180 days of a 180-day half-life is 0.5: 3.5 of 4.
		const stale = await rowOf(page, 'stale')
		expect(stale.score).toBeCloseTo(0.875, 2)
	})

	// @e2e mdm-quality-api::status-buckets-honour-the-schema-thresholds
	// @e2e mdm-quality-api::worst-objects-first
	test('the status comes from the schema thresholds, and the counts add up', async ({
		page,
	}) => {
		await openPage(page, 'steward')

		expect((await rowOf(page, 'complete')).status).toBe('good')
		expect((await rowOf(page, 'stale')).status).toBe('good')
		expect((await rowOf(page, 'badFormat')).status).toBe('fair')
		expect((await rowOf(page, 'incomplete')).status).toBe('fair')
		// Only the required e-mail holds: no name, an e-mail that is no e-mail, no date. 1 of 4.
		const empty = await rowOf(page, 'empty')
		expect(empty.score).toBe(0.25)
		expect(empty.status).toBe('poor')

		expect(await kpi(page, 'Good')).toBe('2')
		expect(await kpi(page, 'Fair')).toBe('2')
		expect(await kpi(page, 'Poor')).toBe('1')

		// Lowest first: the poorest object heads the list.
		await expect(page.getByRole('row').nth(1)).toContainText(ids.empty)
	})

	// @e2e mdm-quality-api::average-and-buckets-over-a-scored-schema
	test('the average is the mean score and the buckets add up to every object', async ({
		page,
	}) => {
		await openPage(page, 'steward')

		// 1 + 0.5 + 0.75 + 0.875 + 0.25 over five objects.
		expect(Number(await kpi(page, 'Average score'))).toBeCloseTo(0.675, 1)
		const buckets =
			Number(await kpi(page, 'Good'))
			+ Number(await kpi(page, 'Fair'))
			+ Number(await kpi(page, 'Poor'))
		expect(buckets, 'good + fair + poor is not the number of objects').toBe(5)
		for (const name of [
			'complete',
			'incomplete',
			'badFormat',
			'stale',
			'empty',
		]) {
			await rowOf(page, name)
		}
	})

	// @e2e mdm-quality-api::score-distribution-histogram
	test('the score histogram counts every object in its tenth', async ({
		page,
	}) => {
		const stats = await admin.get(
			`${API}/objects/quality/${registerId}/${schemas.steward.id}/stats`,
		)
		expect(stats.status(), await stats.text()).toBe(200)
		await openPage(page, 'steward')

		// Scores 0.25, 0.5, 0.75, 0.875 and 1: one object in each of the tenths 20-30,
		// 50-60, 70-80, 80-90 and 90-100, none elsewhere; ten buckets that add up to five.
		const expected = [0, 0, 1, 0, 0, 1, 0, 1, 1, 1]
		const section = page.locator('.histogramSection')
		const fallback = section.getByTestId('histogram-fallback-table')
		const bars = section.locator('.apexcharts-bar-area')
		// Attached, not visible: an empty tenth draws a bar of height zero.
		await expect(fallback.or(bars.first())).toBeAttached({ timeout: 15_000 })
		let counts: string[]
		if (await fallback.count()) {
			await expect(fallback.locator('tbody tr')).toHaveCount(10)
			counts = await fallback
				.locator('tbody tr')
				.evaluateAll((rows) =>
					rows.map((row) =>
						(row.lastElementChild?.textContent ?? '').trim(),
					),
				)
			await expect(fallback.locator('tbody tr').nth(9)).toContainText('90-100')
		} else {
			await expect(bars).toHaveCount(10)
			counts = await bars.evaluateAll((nodes) =>
				nodes.map((n) => String(n.getAttribute('val'))),
			)
		}
		expect(counts, 'one count per tenth, never an object').toEqual(
			expected.map(String),
		)
	})

	// @e2e mdm-quality-api::pagination
	test('the lowest-quality list pages through 21 objects twenty at a time', async ({
		page,
	}) => {
		await openPage(page, 'paged')
		const section = page.locator('.lowestQualitySection')
		const rows = section.locator('tbody tr')

		await expect(
			section.getByText('Showing 1-20 of 21', { exact: true }),
		).toBeVisible({ timeout: 20_000 })
		await expect(rows).toHaveCount(20)
		await expect(
			section.getByRole('row').filter({ hasText: ids.named }),
			'the best object is not on the first page',
		).toHaveCount(0)
		await expect(
			section.getByRole('button', { name: 'Previous' }),
		).toBeDisabled()

		await section.getByRole('button', { name: 'Next' }).click()
		await expect(
			section.getByText('Showing 21-21 of 21', { exact: true }),
		).toBeVisible({ timeout: 20_000 })
		await expect(rows).toHaveCount(1)
		await expect(rows.first(), 'the highest score comes last').toContainText(
			ids.named,
		)
		await expect(section.getByRole('button', { name: 'Next' })).toBeDisabled()

		await section.getByRole('button', { name: 'Previous' }).click()
		await expect(
			section.getByText('Showing 1-20 of 21', { exact: true }),
		).toBeVisible({ timeout: 20_000 })
		await expect(rows).toHaveCount(20)
	})

	// @e2e mdm-quality-api::empty-schema-returns-zeroed-statistics
	test('a scored schema without objects shows the empty state, not an error', async ({
		page,
	}) => {
		const stats = await admin.get(
			`${API}/objects/quality/${registerId}/${schemas.unused.id}/stats`,
		)
		expect(stats.status(), await stats.text()).toBe(200)

		await page.goto(
			`${APP}/quality?register=${REGISTER_SLUG}&schema=${schemas.unused.slug}`,
			{
				waitUntil: 'domcontentloaded',
			},
		)
		const modal = page.locator('[data-testid="cn-modal"]')
		if ((await modal.count()) > 0) {
			await modal.first().getByRole('button', { name: 'Close' }).click()
		}
		await expect(
			page.getByText('No scored objects for this schema', { exact: true }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByText(/error|failed/i),
			'the empty schema produced an error',
		).toHaveCount(0)
	})

	test('a weight of 3 against 1 makes the one field worth three quarters', async ({
		page,
	}) => {
		await openPage(page, 'weighted')

		const nameOnly = await rowOf(page, 'nameOnly')
		expect(nameOnly.score).toBe(0.75)
		expect(nameOnly.status).toBe('fair')
		expect(await kpi(page, 'Fair')).toBe('1')
	})
})
