/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The MDM merge wizard, the Merge operations page and the route-scoped
 * register/schema selector, driven in a real browser
 * (openspec/specs/mdm-merge-ui/spec.md, openspec/specs/mdm-views-route-scoping/spec.md).
 *
 * Hermetic: every read and write these pages make is answered by
 * `page.route()`, so the THEN steps assert exact values and the exact
 * request bodies the wizard and the page send. Nothing reaches the database.
 */
import type { Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

const APP = '/index.php/apps/openregister'
const API = `${APP}/api/v1`

const REGISTER = { id: 9301, title: 'E2E merge register' }
const OTHER_REGISTER = { id: 9401, title: 'E2E second register' }
const SCHEMA = { id: 9302, title: 'E2E client' }
const OTHER_SCHEMA = { id: 9402, title: 'E2E supplier' }

const PAIR = {
	objectA: 'client-survivor',
	objectB: 'client-duplicate',
	score: 0.95,
	matchedOn: ['email'],
}

const PREVIEW = {
	postMergeGoldenRecord: { email: 'anna@example.test', lastName: 'Jansen' },
	attributeProvenance: {
		email: { sourceSystem: 'crm' },
		lastName: { source: 'hr-system' },
	},
	reversalDeadline: '2026-12-14',
}

/** One request the stubs saw. */
type Seen = { method: string; path: string; body: unknown }

/** What a test wants the stubbed endpoints to answer. */
type Answers = {
	duplicates?: () => object
	preview?: { status: number; body: object }
	execute?: { status: number; body: object }
	operations?: () => object
	reverse?: { status: number; body: object }
}

function json(route: Route, body: unknown, status = 200) {
	return route.fulfill({
		status,
		contentType: 'application/json',
		body: JSON.stringify(body),
	})
}

/** Answer the MDM requests with `answers`; returns every request seen. */
async function stubMdm(page: Page, answers: Answers): Promise<Seen[]> {
	const seen: Seen[] = []
	const base = new RegExp(`^${API.replace(/\//g, '\\/')}/(registers|objects)(/|$)`)
	await page.route(
		(url) => base.test(url.pathname),
		async (route) => {
			const request = route.request()
			const url = new URL(request.url())
			const p = url.pathname.slice(API.length)
			const method = request.method()
			seen.push({
				method,
				path: `${p}${url.search}`,
				body: request.postDataJSON?.() ?? null,
			})
			let m: RegExpMatchArray | null
			if (method === 'GET' && p === '/registers')
				return json(route, { results: [REGISTER, OTHER_REGISTER] })
			if (method === 'GET' && (m = p.match(/^\/registers\/(\d+)\/schemas$/))) {
				return json(route, {
					results:
						m[1] === String(REGISTER.id) ? [SCHEMA] : [OTHER_SCHEMA],
				})
			}
			if (
				method === 'GET'
				&& /^\/objects\/quality\/\d+\/\d+\/stats$/.test(p)
			) {
				return json(route, {
					total: 2,
					average: 0.5,
					buckets: { good: 1, fair: 0, poor: 1 },
					histogram: [0, 0, 0, 0, 1, 0, 0, 0, 0, 1],
				})
			}
			if (method === 'GET' && /^\/objects\/quality\/\d+\/\d+$/.test(p))
				return json(route, { items: [], total: 0, limit: 20, offset: 0 })
			if (method === 'GET' && /^\/objects\/duplicates\/\d+\/\d+$/.test(p))
				return json(route, answers.duplicates?.() ?? { items: [], total: 0 })
			if (method === 'POST' && p === '/objects/merge/preview') {
				return json(
					route,
					answers.preview?.body ?? PREVIEW,
					answers.preview?.status ?? 200,
				)
			}
			if (method === 'POST' && p === '/objects/merge/execute') {
				return json(
					route,
					answers.execute?.body ?? { id: 'op-1' },
					answers.execute?.status ?? 200,
				)
			}
			if (
				method === 'GET'
				&& p === '/objects/merge-operation/mergeOperation'
			) {
				return json(
					route,
					answers.operations?.() ?? { results: [], total: 0 },
				)
			}
			if (method === 'POST' && /^\/objects\/merge\/[^/]+\/reverse$/.test(p)) {
				return json(
					route,
					answers.reverse?.body ?? { reversed: true },
					answers.reverse?.status ?? 200,
				)
			}
			return route.continue()
		},
	)
	return seen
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

const writes = (seen: Seen[]) => seen.filter((s) => s.method !== 'GET')

test.describe('mdm-merge-ui — merge wizard and merge operations', () => {
	test.use({ storageState: STORAGE_STATE, actionTimeout: 15_000 })
	test.setTimeout(120_000)

	/**
	 * @e2e mdm-merge-ui::merge-action-is-offered-per-candidate-pair
	 * @e2e mdm-merge-ui::preview-renders-the-projected-survivor
	 * @e2e mdm-merge-ui::reason-is-mandatory
	 * @e2e mdm-merge-ui::reason-selector-is-accessibly-labelled
	 * @e2e mdm-merge-ui::confirming-a-merge-executes-it-and-refreshes-candidates
	 */
	test('a candidate pair opens the wizard, the preview shows the survivor, and a merge needs a reason', async ({
		page,
	}) => {
		let merged = false
		const seen = await stubMdm(page, {
			duplicates: () =>
				merged
					? { items: [], total: 0, limit: 20, offset: 0 }
					: {
							items: [
								PAIR,
								{ ...PAIR, objectA: 'other-a', objectB: 'other-b' },
							],
							total: 2,
							limit: 20,
							offset: 0,
						},
		})
		page.on('request', (request) => {
			if (
				request.method() === 'POST'
				&& request.url().endsWith('/objects/merge/execute')
			)
				merged = true
		})
		await open(page, `/duplicates${scoped}`)

		const rows = page.getByTestId('mdm-duplicate-row')
		await expect(rows).toHaveCount(2, { timeout: 15_000 })
		await expect(rows.nth(0).getByTestId('mdm-merge-launch')).toHaveText('Merge')
		await expect(rows.nth(1).getByTestId('mdm-merge-launch')).toHaveText('Merge')
		await rows.nth(0).getByTestId('mdm-merge-launch').click()

		const dialog = page.getByRole('dialog', { name: 'Merge objects' })
		await expect(dialog).toBeVisible()
		// The preview asks for the pair: the duplicate merges into the survivor.
		await expect(dialog.getByTestId('mdm-merge-preview-row')).toHaveCount(2)
		expect(writes(seen)).toEqual([
			{
				method: 'POST',
				path: '/objects/merge/preview',
				body: { from: 'client-duplicate', into: 'client-survivor' },
			},
		])
		const email = dialog
			.getByTestId('mdm-merge-preview-row')
			.filter({ hasText: 'email' })
			.locator('td')
		await expect(email).toHaveText(['email', 'anna@example.test', 'crm'])
		const lastName = dialog
			.getByTestId('mdm-merge-preview-row')
			.filter({ hasText: 'lastName' })
			.locator('td')
		await expect(lastName).toHaveText(['lastName', 'Jansen', 'hr-system'])
		await expect(
			dialog.getByText('This merge can be reversed until 2026-12-14.'),
		).toBeVisible()

		// No reason, no merge.
		const confirm = dialog.getByTestId('mdm-merge-confirm')
		await expect(confirm).toBeDisabled()
		await expect(
			dialog.getByRole('combobox', { name: 'Merge reason' }),
		).toBeVisible()
		await choose(page, 'Merge reason', 'Confirmed duplicate')
		await expect(confirm).toBeEnabled()

		await confirm.click()
		await expect(dialog).toBeHidden()
		expect(writes(seen)[1]).toEqual({
			method: 'POST',
			path: '/objects/merge/execute',
			body: {
				from: 'client-duplicate',
				into: 'client-survivor',
				reason: 'duplicate-confirmed',
			},
		})
		// The list is read again and no longer holds the merged pair.
		await expect(page.getByText('No duplicate candidates found')).toBeVisible()
	})

	/**
	 * @e2e mdm-merge-ui::preview-failure-surfaces-an-error-and-blocks-confirmation
	 */
	test('a refused preview shows the server message and keeps confirm disabled', async ({
		page,
	}) => {
		const seen = await stubMdm(page, {
			duplicates: () => ({ items: [PAIR], total: 1, limit: 20, offset: 0 }),
			preview: {
				status: 403,
				body: { error: 'You may not merge objects of this schema' },
			},
		})
		await open(page, `/duplicates${scoped}`)
		await page.getByTestId('mdm-merge-launch').click()

		const dialog = page.getByRole('dialog', { name: 'Merge objects' })
		await expect(
			dialog.getByText('You may not merge objects of this schema'),
		).toBeVisible()
		await expect(dialog.getByTestId('mdm-merge-preview-row')).toHaveCount(0)
		await expect(dialog.getByTestId('mdm-merge-confirm')).toBeDisabled()
		expect(writes(seen).map((s) => s.path)).toEqual(['/objects/merge/preview'])
	})

	/**
	 * @e2e mdm-merge-ui::view-is-registered-and-navigable
	 * @e2e mdm-merge-ui::merge-operations-list-renders-audit-rows
	 * @e2e mdm-merge-ui::reverse-offered-only-within-the-window
	 * @e2e mdm-merge-ui::reversing-restores-the-objects-and-updates-the-row
	 */
	test('merge operations list the audit rows and reverse only what is still in its window', async ({
		page,
	}) => {
		let reversed = false
		const operations = () => ({
			results: [
				{
					id: 'op-open',
					mergedIntoUuid: 'client-survivor',
					mergedFromUuids: ['client-duplicate', 'client-third'],
					reason: 'duplicate-confirmed',
					mergedAt: '2026-12-06 10:00',
					reversalDeadline: '2099-01-01T00:00:00Z',
					reversible: !reversed,
				},
				{
					id: 'op-closed',
					mergedIntoUuid: 'old-survivor',
					mergedFromUuids: ['old-duplicate'],
					reason: 'migration',
					mergedAt: '2026-10-01 09:00',
					reversalDeadline: '2026-10-08T00:00:00Z',
				},
				{
					id: 'op-done',
					mergedIntoUuid: 'done-survivor',
					mergedFromUuids: ['done-duplicate'],
					reason: 'manual-bulk',
					mergedAt: '2026-12-01 08:00',
					reversible: false,
				},
			],
			total: 3,
		})
		const seen = await stubMdm(page, { operations })
		page.on('request', (request) => {
			if (
				request.method() === 'POST'
				&& /\/objects\/merge\/op-open\/reverse$/.test(request.url())
			)
				reversed = true
		})
		await open(page, '/')

		const nav = page.locator('.app-navigation').first()
		const header = nav
			.getByRole('link', { name: 'Data quality', exact: true })
			.first()
		await expect(header).toBeVisible({ timeout: 15_000 })
		const entry = nav.locator('a[href$="/apps/openregister/mergeOperations"]')
		// The navigation remembers whether a group was open; open it when closed.
		if (!(await entry.isVisible())) await header.click()
		await expect(entry).toContainText('Merge operations')
		await entry.click()
		// The page is the shared index over the merge-operation register (story
		// #21664): one table row per operation, Reverse in the row's Actions menu,
		// offered only while the operation is still marked reversible.
		const rows = page.locator('tbody tr')
		await expect(rows).toHaveCount(3, { timeout: 15_000 })
		await expect(rows.nth(0).locator('td').nth(0)).toHaveText('client-survivor')
		await expect(rows.nth(0).locator('td').nth(1)).toHaveText(
			'client-duplicate, client-third',
		)
		await expect(rows.nth(0).locator('td').nth(2)).toHaveText(
			'duplicate-confirmed',
		)
		await expect(rows.nth(2).locator('td').nth(0)).toHaveText('done-survivor')

		const reverseIn = async (index: number): Promise<number> => {
			const actions = rows.nth(index).getByRole('button', { name: 'Actions' })
			if ((await actions.count()) === 0) return 0
			await actions.click()
			const count = await page.getByRole('menuitem', { name: 'Reverse' }).count()
			await page.keyboard.press('Escape')
			return count
		}
		// Window closed, or already final: no reverse.
		expect(await reverseIn(1)).toBe(0)
		expect(await reverseIn(2)).toBe(0)

		await rows.nth(0).getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Reverse' }).click()
		await expect.poll(() => reversed).toBe(true)
		// The list reads itself again after the call: the operation is final now.
		await expect.poll(() => reverseIn(0)).toBe(0)
		expect(
			writes(seen).map((w) => `${w.method} ${w.path}`),
		).toEqual(['POST /objects/merge/op-open/reverse'])
		const reads = seen.filter((s) =>
			s.path.startsWith('/objects/merge-operation/mergeOperation'),
		)
		expect(reads.length).toBeGreaterThanOrEqual(2)
	})
})

test.describe('mdm-views-route-scoping — the selection lives in the address', () => {
	test.use({ storageState: STORAGE_STATE, actionTimeout: 15_000 })
	test.setTimeout(120_000)

	/**
	 * @e2e mdm-views-route-scoping::deep-link-preselects-register-and-schema
	 * @e2e mdm-views-route-scoping::selects-expose-stable-test-handles
	 */
	test('a deep link preselects the register and schema and loads their statistics', async ({
		page,
	}) => {
		const seen = await stubMdm(page, {})
		await open(page, `/quality${scoped}`)

		await expect(page.getByTestId('mdm-register-select')).toContainText(
			REGISTER.title,
		)
		await expect(page.getByTestId('mdm-schema-select')).toContainText(
			SCHEMA.title,
		)
		await expect(
			page
				.getByTestId('mdm-register-select')
				.getByRole('combobox', { name: 'Register' }),
		).toBeVisible()
		await expect(
			page
				.getByTestId('mdm-schema-select')
				.getByRole('combobox', { name: 'Schema' }),
		).toBeVisible()
		await expect(page.locator('.kpiGood .kpiValue')).toHaveText('1')
		expect(seen.map((s) => s.path)).toContain(
			`/objects/quality/${REGISTER.id}/${SCHEMA.id}/stats`,
		)
	})

	/**
	 * @e2e mdm-views-route-scoping::selecting-a-register-and-schema-updates-the-url
	 */
	test('picking a register and a schema writes them into the address, and a reload restores them', async ({
		page,
	}) => {
		await stubMdm(page, {})
		await open(page, '/quality')
		await expect(page).not.toHaveURL(/register=/)

		await choose(page, 'Register', OTHER_REGISTER.title)
		await expect(page).toHaveURL(new RegExp(`\\?register=${OTHER_REGISTER.id}$`))
		await choose(page, 'Schema', OTHER_SCHEMA.title)
		await expect(page).toHaveURL(
			new RegExp(
				`\\?register=${OTHER_REGISTER.id}&schema=${OTHER_SCHEMA.id}$`,
			),
		)

		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(page.getByTestId('mdm-register-select')).toContainText(
			OTHER_REGISTER.title,
			{ timeout: 30_000 },
		)
		await expect(page.getByTestId('mdm-schema-select')).toContainText(
			OTHER_SCHEMA.title,
		)
		await expect(page.locator('.kpiRow')).toBeVisible()
	})
})
