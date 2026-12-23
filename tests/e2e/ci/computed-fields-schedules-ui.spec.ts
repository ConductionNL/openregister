/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * RATE SCHEDULES, LIST LOOKUPS AND DATE DIFFERENCES, TRIED IN THE PROPERTY FORM.
 *
 * Same surface as computed-fields-operators-ui: the administrator types an
 * expression and a sample object into the property form's calculation panel,
 * presses "Try it" and reads the answer, or the refusal, on screen. This spec
 * covers the stepped-fee operators (graduated, bandRate), the pick lookup in a
 * case's answered properties, dateDiff and the null operand of sha256.
 *
 * @e2e computed-fields::a-stepped-daily-fee
 * @e2e computed-fields::the-cap-holds
 * @e2e computed-fields::the-boundary-unit-belongs-to-the-lower-band
 * @e2e computed-fields::falling-bounds
 * @e2e computed-fields::a-case-s-answered-property-is-read-by-name
 * @e2e computed-fields::a-live-value-compares-with-the-published-one
 * @e2e computed-fields::nothing-matches
 * @e2e computed-fields::a-list-operand-is-refused
 * @e2e computed-fields::a-null-operand-yields-null-not-a-hash
 * @e2e computed-fields::datediff-computes-a-signed-integer-difference-in-the-requested-unit
 *
 * HERMETIC. The spec makes its own schema and removes it in afterAll.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

let api: APIRequestContext
let schemaId = ''

/**
 * Type an expression and a sample into the open property form and press "Try it".
 *
 * @param page       The page, with the calculation panel open.
 * @param expression The expression, as a JSON value.
 * @param sample     The sample object.
 */
async function tryIt(
	page: Page,
	expression: unknown,
	sample: Record<string, unknown>,
): Promise<void> {
	const textarea = (id: string) =>
		page
			.locator(`[data-testid="${id}"]`)
			.locator('xpath=descendant-or-self::textarea')
			.first()
	await textarea('property-calculation-expression').fill(
		JSON.stringify(expression),
	)
	await textarea('property-calculation-sample').fill(JSON.stringify(sample))
	await page.locator('[data-testid="property-calculation-try"]').click()
}

/**
 * Try an expression and read what the form answers with.
 *
 * @param page       The page.
 * @param expression The expression.
 * @param sample     The sample object.
 * @return The text of the result box.
 */
async function resultOf(
	page: Page,
	expression: unknown,
	sample: Record<string, unknown> = {},
): Promise<string> {
	await tryIt(page, expression, sample)
	const result = page.locator('[data-testid="property-calculation-result"]')
	// An absent value renders an empty box, which has no size and so is never "visible".
	await expect(result).toBeAttached({ timeout: 20_000 })
	await expect(
		page.locator('[data-testid="property-calculation-try"]'),
	).toBeEnabled()
	await expect(
		page.locator('[data-testid="property-calculation-error"]'),
	).toHaveCount(0)
	return ((await result.textContent()) ?? '').trim()
}

/**
 * Try an expression the engine must refuse and read the error on screen.
 *
 * @param page       The page.
 * @param expression The expression.
 * @param sample     The sample object.
 * @return The text of the error note.
 */
async function errorOf(
	page: Page,
	expression: unknown,
	sample: Record<string, unknown> = {},
): Promise<string> {
	await tryIt(page, expression, sample)
	const error = page.locator('[data-testid="property-calculation-error"]')
	await expect(error).toBeVisible({ timeout: 20_000 })
	await expect(
		page.locator('[data-testid="property-calculation-result"]'),
	).toHaveCount(0)
	return (await error.innerText()).trim()
}

const BANDS = [{ upTo: 3, rate: 2 }, { upTo: 8, rate: 3 }, { rate: 5 }]
const PROPERTIES = [
	{ name: 'procedureSoort', value: 'Europees openbaar, diensten' },
	{ name: 'geraamdeWaarde', value: '€ 1.840.000 over 4 jaar' },
]
const PUBLISHED = [{ name: 'geraamdeWaarde', value: '€ 1.500.000 over 4 jaar' }]

test.describe.configure({ mode: 'serial' })

test.describe('schedules, lookups and date differences, tried in the property form', () => {
	test.use({ viewport: { width: 1600, height: 1100 } })
	test.setTimeout(180_000)

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const created = await api.post(`${API}/schemas`, {
			data: {
				title: `Schedules ${RUN}`,
				slug: `schedules-${RUN}`,
				properties: { a: { type: 'number' } },
			},
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		schemaId = String((await created.json()).id)
	})

	test.afterAll(async () => {
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('every schedule, lookup and date difference answers on screen as the specification says', async ({
		page,
	}) => {
		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
			waitUntil: 'domcontentloaded',
		})
		await page
			.getByRole('button', { name: 'Actions', exact: true })
			.first()
			.click()
		await page.locator('[data-testid="add-schema-property"]').first().click()
		const toggle = page.locator('[data-testid="property-calculation-toggle"]')
		await expect(toggle).toBeVisible({ timeout: 30_000 })
		await toggle.check({ force: true })

		// graduated: 3 x 2 + 5 x 3 + 1 x 5, then the cap
		expect(
			await resultOf(
				page,
				{ graduated: [{ prop: 'quantity' }, { lit: BANDS }] },
				{ quantity: 9 },
			),
			'nine units over the bands',
		).toBe('26')
		expect(
			await resultOf(
				page,
				{ graduated: [{ prop: 'quantity' }, { lit: BANDS }, 40] },
				{ quantity: 13 },
			),
			'the cap holds at 40',
		).toBe('40')
		await errorOf(
			page,
			{
				graduated: [
					{ prop: 'quantity' },
					{
						lit: [
							{ upTo: 5, rate: 1 },
							{ upTo: 3, rate: 2 },
						],
					},
				],
			},
			{ quantity: 4 },
		)

		// bandRate: the boundary unit belongs to the lower band
		expect(
			await resultOf(page, { bandRate: [3, { lit: BANDS }] }),
			'unit 3 sits in the first band',
		).toBe('2')
		expect(
			await resultOf(page, { bandRate: [4, { lit: BANDS }] }),
			'unit 4 sits in the second band',
		).toBe('3')
		expect(
			await resultOf(page, { bandRate: [9, { lit: BANDS }] }),
			'unit 9 sits in the open band',
		).toBe('5')

		// pick
		const pick = (list: string, name: string) => ({
			pick: {
				from: { prop: list },
				where: 'name',
				equals: name,
				take: 'value',
			},
		})
		expect(
			await resultOf(page, pick('properties', 'geraamdeWaarde'), {
				properties: PROPERTIES,
				published: PUBLISHED,
			}),
			'the answered property is read by name',
		).toBe('€ 1.840.000 over 4 jaar')
		expect(
			await resultOf(
				page,
				{
					ne: [
						pick('properties', 'geraamdeWaarde'),
						pick('published', 'geraamdeWaarde'),
					],
				},
				{ properties: PROPERTIES, published: PUBLISHED },
			),
			'the live value differs from the published one',
		).toBe('true')
		expect(
			await resultOf(page, pick('properties', 'drempel'), {
				properties: PROPERTIES,
				published: PUBLISHED,
			}),
			'nothing matches',
		).toBe('')
		await errorOf(
			page,
			{ pick: [{ prop: 'properties' }, 'name', 'cpv'] },
			{ properties: PROPERTIES },
		)

		// sha256 of an absent value is null, not the digest of an empty string
		expect(
			await resultOf(
				page,
				{ sha256: [{ prop: 'missingField' }] },
				{ missingField: null },
			),
			'a null operand yields null',
		).toBe('')

		// dateDiff: signed, whole days; an unknown unit is refused
		expect(
			await resultOf(
				page,
				{
					dateDiff: {
						from: { prop: 'start' },
						to: { prop: 'end' },
						unit: 'days',
					},
				},
				{ start: '2026-01-01', end: '2026-01-11' },
			),
			'ten days forward',
		).toBe('10')
		expect(
			await resultOf(
				page,
				{
					dateDiff: {
						from: { prop: 'start' },
						to: { prop: 'end' },
						unit: 'days',
					},
				},
				{ start: '2026-01-11', end: '2026-01-01' },
			),
			'ten days back is negative',
		).toBe('-10')
		await errorOf(
			page,
			{
				dateDiff: {
					from: { prop: 'start' },
					to: { prop: 'end' },
					unit: 'fortnights',
				},
			},
			{ start: '2026-01-01', end: '2026-01-11' },
		)
	})
})
