/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE EXPRESSION OPERATORS, TRIED IN THE PROPERTY FORM.
 *
 * An administrator opens the property form of a schema, switches the
 * calculation on, types an expression and a sample object and presses
 * "Try it". The answer on screen is what the engine computes for that
 * sample (openspec/specs/computed-fields, requirements "Calculation
 * operators" and the length / hash operators). Nothing is saved: the spec
 * reads the screen, so a catalogue the form cannot reach, or an operator
 * the engine answers wrongly, is red here.
 *
 * @e2e computed-fields::max-returns-the-largest-numeric-operand
 * @e2e computed-fields::max-skips-null-operands-and-returns-null-when-all-operands-are-null
 * @e2e computed-fields::min-returns-the-smallest-numeric-operand
 * @e2e computed-fields::non-numeric-operand-to-max-raises-an-evaluation-error
 * @e2e computed-fields::coalesce-returns-the-first-non-null-operand
 * @e2e computed-fields::coalesce-returns-null-when-every-operand-is-null
 * @e2e computed-fields::abs-returns-the-absolute-value
 * @e2e computed-fields::round-honours-an-optional-precision-operand
 * @e2e computed-fields::year-extracts-the-four-digit-year-from-a-date
 * @e2e computed-fields::monthselapsed-returns-whole-calendar-months-between-two-dates
 * @e2e computed-fields::length-counts-the-characters-of-a-text
 * @e2e computed-fields::length-of-a-missing-text-is-0
 * @e2e computed-fields::length-counts-the-items-of-a-list
 * @e2e computed-fields::add-sub-div-aliases-dispatch-identically-to-their-symbol-forms
 * @e2e computed-fields::hash-a-string-operand-deterministically
 * @e2e computed-fields::arithmetic-guards-reject-non-numeric-and-zero-divisor-operands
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

test.describe.configure({ mode: 'serial' })

test.describe('the operators, tried in the property form', () => {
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
				title: `Operators ${RUN}`,
				slug: `operators-${RUN}`,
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

	test('every operator answers on screen as the specification says', async ({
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

		// max
		expect(
			await resultOf(
				page,
				{ max: [{ prop: 'a' }, { prop: 'b' }, 5] },
				{ a: 3, b: 9 },
			),
			'max of 3, 9 and 5',
		).toBe('9')
		expect(
			await resultOf(
				page,
				{ max: [{ prop: 'missing1' }, { prop: 'missing2' }] },
				{ missing1: null, missing2: null },
			),
			'max of two absent values',
		).toBe('')
		expect(
			await resultOf(
				page,
				{ max: [{ prop: 'missing1' }, 7] },
				{ missing1: null },
			),
			'max skips the absent operand',
		).toBe('7')
		// min
		expect(
			await resultOf(page, { min: [10, { prop: 'a' }, 4] }, { a: 7 }),
			'min of 10, 7 and 4',
		).toBe('4')
		// a non-numeric operand is refused, not guessed
		expect(
			(await errorOf(page, { max: [1, 'abc'] })).length,
			'max of 1 and "abc" is refused with a message',
		).toBeGreaterThan(0)

		// coalesce
		expect(
			await resultOf(
				page,
				{ coalesce: [{ prop: 'missing' }, { prop: 'fallback' }] },
				{ missing: null, fallback: 'x' },
			),
			'coalesce takes the first present operand',
		).toBe('x')
		expect(
			await resultOf(
				page,
				{ coalesce: [{ prop: 'a' }, { prop: 'b' }] },
				{ a: null, b: null },
			),
			'coalesce of two absent values',
		).toBe('')

		// abs, round
		expect(
			await resultOf(
				page,
				{ abs: [{ prop: 'variance' }] },
				{ variance: -12.5 },
			),
			'abs of -12.5',
		).toBe('12.5')
		expect(
			await resultOf(
				page,
				{ round: [{ prop: 'amount' }, 2] },
				{ amount: 3.14159 },
			),
			'round to two decimals',
		).toBe('3.14')
		expect(
			await resultOf(page, { round: [3.6] }),
			'round without a precision',
		).toBe('4')

		// year, monthsElapsed
		expect(
			await resultOf(
				page,
				{ year: [{ prop: 'created' }] },
				{ created: '2026-06-20T10:00:00+00:00' },
			),
			'the year of an ISO date',
		).toBe('2026')
		expect(
			await resultOf(page, { monthsElapsed: ['2026-06-20', '2026-01-20'] }),
			'five whole months',
		).toBe('5')
		expect(
			await resultOf(page, { monthsElapsed: ['2026-06-19', '2026-01-20'] }),
			'a partial month is floored',
		).toBe('4')
		expect(
			await resultOf(page, { monthsElapsed: ['2026-01-20', '2026-06-20'] }),
			'a later second date gives a negative count',
		).toBe('-5')

		// length
		expect(
			await resultOf(
				page,
				{ length: [{ prop: 'description' }] },
				{ description: 'Café' },
			),
			'characters of a text',
		).toBe('4')
		expect(
			await resultOf(
				page,
				{ length: [{ prop: 'tags' }] },
				{ tags: ['a', 'b', 'c'] },
			),
			'items of a list',
		).toBe('3')
		expect(
			await resultOf(
				page,
				{ gt: [{ length: [{ prop: 'description' }] }, 100] },
				{ description: null },
			),
			'a missing text is shorter than 100',
		).toBe('false')

		// aliases
		expect(await resultOf(page, { add: [2, 3] }), 'add').toBe('5')
		expect(await resultOf(page, { sub: [5, 2] }), 'sub').toBe('3')
		expect(await resultOf(page, { div: [10, 2] }), 'div').toBe('5')

		// the arithmetic guards: a zero divisor and a non-numeric operand are refused, never guessed
		expect(
			await errorOf(
				page,
				{ '/': [{ prop: 'a' }, { prop: 'b' }] },
				{ a: 10, b: 0 },
			),
			'dividing by zero is refused, naming the rule',
		).toContain('non-zero numeric operands')
		expect(
			(
				await errorOf(
					page,
					{ '+': [{ prop: 'a' }, { prop: 'b' }] },
					{ a: 1, b: 'abc' },
				)
			).length,
			'adding text is refused with a message',
		).toBeGreaterThan(0)
		expect(
			await resultOf(
				page,
				{ '/': [{ prop: 'a' }, { prop: 'b' }] },
				{ a: 10, b: 4 },
			),
			'a valid division still answers',
		).toBe('2.5')

		// sha256
		expect(await resultOf(page, { sha256: ['abc'] }), 'sha256 of "abc"').toBe(
			'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad',
		)
	})
})
