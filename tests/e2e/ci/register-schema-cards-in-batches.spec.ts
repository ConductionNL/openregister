import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A register page mounts its schema cards in batches: 24 with the page, the
 * rest when the browser is idle, until all of them show.
 *
 * @e2e built-in-dashboards::a-register-with-198-schemas
 *
 * HERMETIC BY CONSTRUCTION. The test creates its own 198 schemas and one
 * register that lists them, and removes all of it afterwards. The page holds
 * its idle callbacks until the test releases them, so the first state (24
 * cards) is observable.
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
const API = '/index.php/apps/openregister/api'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const TOTAL = 198
const FIRST_BATCH = 24

let admin: APIRequestContext
let registerId = ''
const schemaIds: number[] = []

test.describe('the schema cards of a register page', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		for (let i = 1; i <= TOTAL; i++) {
			const n = String(i).padStart(3, '0')
			const res = await admin.post(`${API}/schemas`, {
				data: {
					title: `Cardbatch ${RUN} ${n}`,
					slug: `cardbatch-${RUN}-${n}`,
					properties: { titel: { type: 'string' } },
				},
			})
			expect(res.status(), await res.text()).toBeLessThan(300)
			schemaIds.push(Number((await res.json()).id))
		}
		const reg = await admin.post(`${API}/registers`, {
			data: {
				title: `Cardbatch register ${RUN}`,
				slug: `cardbatch-${RUN}`,
				schemas: schemaIds,
			},
		})
		expect(reg.status(), await reg.text()).toBeLessThan(300)
		registerId = String((await reg.json()).id)
	})

	test.afterAll(async () => {
		if (registerId) {
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		}
		for (const id of schemaIds) {
			await admin.delete(`${API}/schemas/${id}`).catch(() => undefined)
		}
		await admin.dispose()
	})

	test('a register with 198 schemas mounts 24 cards with the page and all 198 after the idle batches', async ({
		page,
	}) => {
		await page.addInitScript(() => {
			const held: Array<() => void> = []
			let next = 1
			const w = window as unknown as Record<string, unknown>
			w.requestIdleCallback = (cb: (d: unknown) => void) => {
				held.push(() => cb({ didTimeout: true, timeRemaining: () => 50 }))
				return next++
			}
			w.cancelIdleCallback = () => undefined
			w.__releaseIdle = () => {
				let ran = 0
				while (held.length > 0) {
					held.shift()?.()
					ran++
				}
				return ran
			}
		})

		await page.goto(`/index.php/apps/openregister/registers/${registerId}`, {
			waitUntil: 'domcontentloaded',
		})

		const cards = page.locator('.cardGrid .card', {
			hasText: `Cardbatch ${RUN}`,
		})
		await expect(cards.first()).toBeVisible({ timeout: 40_000 })
		await expect(cards).toHaveCount(FIRST_BATCH)

		await expect(async () => {
			await page.evaluate(() =>
				(
					window as unknown as { __releaseIdle: () => number }
				).__releaseIdle(),
			)
			await expect(cards).toHaveCount(TOTAL, { timeout: 1_000 })
		}).toPass({ timeout: 30_000 })
	})
})
