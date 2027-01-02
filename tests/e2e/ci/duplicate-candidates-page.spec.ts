import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The duplicate candidates page (OrDuplicaten): what a data steward sees for a
 * schema that declares `x-openregister-dedup`.
 *
 * The page asks the server without match rules of its own, so every pair it
 * shows was scored with the rules the schema annotation declares. Each test
 * builds its own schema and objects, opens the page for that register and
 * schema, and reads the rows the steward reads.
 *
 * @e2e duplicate-detection::near-duplicate-pair-is-flagged
 * @e2e duplicate-detection::below-threshold-pairs-are-excluded
 * @e2e duplicate-detection::match-rules-fall-back-to-the-schema-annotation
 * @e2e duplicate-detection::fewer-than-two-candidates-returns-empty
 * @e2e duplicate-detection::blocking-keys-restrict-comparison
 * @e2e duplicate-detection::no-usable-rules-returns-empty
 * @e2e duplicate-detection::the-same-false-pair-is-not-offered-twice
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
const REGISTER_SLUG = `dup-candidates-${RUN}`

/** The rules the people schemas declare: same e-mail, same name ignoring case and spacing. */
const PEOPLE_RULES = [
	{ field: 'email', method: 'exact' },
	{ field: 'name', method: 'normalized' },
]

/** The uuid of an object as the object API answers it. */
function uuidOf(body: Record<string, any>): string {
	return String(body['@self']?.id ?? body.id ?? body.uuid)
}

test.describe('the duplicate candidates page', () => {
	test.describe.configure({ mode: 'serial' })

	let admin: APIRequestContext
	let registerId = ''
	const schemas: Record<string, { id: string; slug: string }> = {}
	const created: Array<{ schema: string; uuid: string }> = []

	/** Create a schema with the given dedup annotation; remember id and slug. */
	async function schema(
		key: string,
		dedup: Record<string, unknown>,
	): Promise<void> {
		const slug = `dup-${key}-${RUN}`
		const res = await admin.post(`${API}/schemas`, {
			data: {
				title: `Dup ${key} ${RUN}`,
				slug,
				properties: {
					email: { type: 'string' },
					name: { type: 'string' },
					city: { type: 'string' },
				},
				configuration: { 'x-openregister-dedup': dedup },
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		schemas[key] = { id: String((await res.json()).id), slug }
	}

	/** Create an object in one of the schemas and return its uuid. */
	async function object(
		key: string,
		data: Record<string, string>,
	): Promise<string> {
		const res = await admin.post(
			`${API}/objects/${registerId}/${schemas[key].id}`,
			{ data },
		)
		expect(res.status(), await res.text()).toBeLessThan(300)
		const uuid = uuidOf(await res.json())
		created.push({ schema: schemas[key].id, uuid })

		return uuid
	}

	/** Open the duplicates page for one schema of the test register. */
	async function openPage(page: Page, key: string): Promise<void> {
		await page.goto(
			`${APP}/duplicates?register=${REGISTER_SLUG}&schema=${schemas[key].slug}`,
			{
				waitUntil: 'domcontentloaded',
			},
		)
		const modal = page.locator('[data-testid="cn-modal"]')
		if ((await modal.count()) > 0) {
			await modal.first().getByRole('button', { name: 'Close' }).click()
		}
	}

	/** The page has finished loading and says there is nothing to review. */
	async function expectNoCandidates(page: Page): Promise<void> {
		await expect(page.getByText('No candidate pairs were detected for this register and schema')).toBeVisible({
			timeout: 20_000,
		})
		await expect(page.locator('[data-testid="cn-object-row"]')).toHaveCount(
			0,
		)
	}

	let jan = ''
	let janAgain = ''
	let piet = ''
	let strongA = ''
	let strongB = ''
	let weakA = ''
	let weakB = ''

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		await schema('people', {
			matchRules: PEOPLE_RULES,
			threshold: 0.85,
			dismissGroups: ['admin'],
		})
		await schema('single', { matchRules: PEOPLE_RULES })
		await schema('blocked', { matchRules: PEOPLE_RULES, blockingKeys: ['city'] })
		await schema('ordered', { matchRules: PEOPLE_RULES, threshold: 0.4 })
		await schema('many', { matchRules: [{ field: 'email', method: 'exact' }] })
		await schema('norules', {
			matchRules: [{ method: 'nonsense' }, { weight: 2 }],
		})

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Duplicate candidates ${RUN}`,
				slug: REGISTER_SLUG,
				schemas: Object.values(schemas).map((s) => Number(s.id)),
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = String((await register.json()).id)

		// The near duplicate: one e-mail, the name typed twice with other case and spacing.
		jan = await object('people', {
			email: `jan-${RUN}@example.org`,
			name: 'Jan Jansen',
			city: 'Utrecht',
		})
		janAgain = await object('people', {
			email: `jan-${RUN}@example.org`,
			name: '  jan   JANSEN ',
			city: 'Utrecht',
		})
		// Differs from both on every rule field: must stay out of every pair.
		piet = await object('people', {
			email: `piet-${RUN}@example.org`,
			name: 'Piet Pietersen',
			city: 'Utrecht',
		})

		await object('single', {
			email: `solo-${RUN}@example.org`,
			name: 'Solo Persoon',
			city: 'Gouda',
		})

		// Identical on every rule field, only the blocking key differs.
		await object('blocked', {
			email: `twin-${RUN}@example.org`,
			name: 'Tweeling',
			city: 'Delft',
		})
		await object('blocked', {
			email: `twin-${RUN}@example.org`,
			name: 'Tweeling',
			city: 'Leiden',
		})

		// Two pairs of differing strength: X agrees on e-mail and name, Y on the e-mail only.
		strongA = await object('ordered', {
			email: `x-${RUN}@example.org`,
			name: 'Klaas Kramer',
			city: 'Ede',
		})
		strongB = await object('ordered', {
			email: `x-${RUN}@example.org`,
			name: 'klaas  KRAMER',
			city: 'Ede',
		})
		weakA = await object('ordered', {
			email: `y-${RUN}@example.org`,
			name: 'Mies Bouwman',
			city: 'Ede',
		})
		weakB = await object('ordered', {
			email: `y-${RUN}@example.org`,
			name: 'Truus Visser',
			city: 'Ede',
		})

		// Seven objects sharing one e-mail: 7 x 6 / 2 = 21 pairs, one more than a page.
		for (let i = 0; i < 7; i++) {
			await object('many', {
				email: `veel-${RUN}@example.org`,
				name: `Persoon ${i}`,
				city: 'Ede',
			})
		}

		// Identical objects, but the schema declares no rule the scorer can use.
		await object('norules', {
			email: `same-${RUN}@example.org`,
			name: 'Zelfde',
			city: 'Zeist',
		})
		await object('norules', {
			email: `same-${RUN}@example.org`,
			name: 'Zelfde',
			city: 'Zeist',
		})
	})

	test.afterAll(async () => {
		if (!admin) {
			return
		}
		for (const { schema: schemaId, uuid } of created) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		for (const { id } of Object.values(schemas)) {
			await admin.delete(`${API}/schemas/${id}`)
		}
		await admin.dispose()
	})

	test('flags the near duplicate once, scored by the annotation rules, and leaves the different person out', async ({
		page,
	}) => {
		await openPage(page, 'people')

		const rows = page.locator('[data-testid="cn-object-row"]')
		await expect(rows.first()).toBeVisible({ timeout: 20_000 })
		await expect(rows).toHaveCount(1)

		const cells = rows.first().locator('td')
		const pairIds = [
			await cells.nth(0).innerText(),
			await cells.nth(1).innerText(),
		].map((s) => s.trim())
		expect(pairIds.sort()).toEqual([jan, janAgain].sort())
		expect(pairIds).not.toContain(piet)

		const score = Number((await cells.nth(2).innerText()).trim())
		expect(score).toBeGreaterThanOrEqual(0.85)
		expect(score).toBeLessThanOrEqual(1)

		const matchedOn = (await cells.nth(3).innerText())
			.split(',')
			.map((s) => s.trim())
		expect(matchedOn).toEqual(expect.arrayContaining(['email', 'name']))

		await expect(page.getByText(piet)).toHaveCount(0)
	})

	test('a schema with one object shows no candidates', async ({ page }) => {
		await openPage(page, 'single')
		await expectNoCandidates(page)
	})

	test('two otherwise identical objects in different blocks are not paired', async ({
		page,
	}) => {
		await openPage(page, 'blocked')
		await expectNoCandidates(page)
	})

	// @e2e mdm-quality-api::candidate-pairs-highest-score-first
	test('the pair that agrees on more rules is listed first', async ({ page }) => {
		await openPage(page, 'ordered')
		const rows = page.locator('[data-testid="cn-object-row"]')
		await expect(rows).toHaveCount(2, { timeout: 20_000 })

		const cellsOf = async (index: number): Promise<string[]> =>
			(await rows.nth(index).getByRole('cell').allInnerTexts()).map((text) =>
				text.trim(),
			)
		const first = await cellsOf(0)
		const second = await cellsOf(1)
		expect(
			[first[0], first[1]].sort(),
			'the strong pair heads the list',
		).toEqual([strongA, strongB].sort())
		expect(
			[second[0], second[1]].sort(),
			'the e-mail-only pair follows',
		).toEqual([weakA, weakB].sort())
		expect(Number(first[2]), 'scores descend').toBeGreaterThan(Number(second[2]))
		expect(first[3]).toContain('name')
		expect(second[3]).not.toContain('name')
	})

	// @e2e mdm-quality-api::pagination-over-candidate-pairs
	test('21 candidate pairs page twenty at a time', async ({ page }) => {
		await openPage(page, 'many')
		const rows = page.locator('[data-testid="cn-object-row"]')

		await expect(
			page.getByText('Showing 1-20 of 21', { exact: true }),
		).toBeVisible({ timeout: 20_000 })
		await expect(rows).toHaveCount(20)
		await expect(page.getByRole('button', { name: 'Previous' })).toBeDisabled()

		await page.getByRole('button', { name: 'Next' }).click()
		await expect(
			page.getByText('Showing 21-21 of 21', { exact: true }),
		).toBeVisible({ timeout: 20_000 })
		await expect(rows).toHaveCount(1)
		await expect(page.getByRole('button', { name: 'Next' })).toBeDisabled()
	})

	test('a schema whose rules are all malformed shows no candidates', async ({
		page,
	}) => {
		await openPage(page, 'norules')
		await expectNoCandidates(page)
	})

	test('a pair dismissed as not a duplicate is not offered again', async ({
		page,
	}) => {
		const dismissed = await admin.post(
			`${API}/objects/duplicates/${REGISTER_SLUG}/${schemas.people.slug}/dismiss`,
			{
				data: {
					objectA: jan,
					objectB: janAgain,
					reason: 'Two people with the same name, checked by phone',
				},
			},
		)
		expect(dismissed.status(), await dismissed.text()).toBe(200)

		await openPage(page, 'people')
		await expectNoCandidates(page)
		await expect(page.getByText(jan)).toHaveCount(0)
	})
})
