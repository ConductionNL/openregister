/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AN ADMINISTRATOR'S UNLOCK ON THE RECORD PAGE BREAKS ANOTHER HOLDER'S LOCK
 * (run-scoped-object-locking, "The break has its own administrator-only route,
 * and the record page uses it").
 *
 * The seeded non-administrator `e2e-other` locks a record over the API. The
 * administrator opens the record and chooses Unlock in its actions menu. The
 * page must call `POST .../lock/break` (not `/unlock`); the lock is released,
 * the notice goes, and the record's audit trail gains one `lock.broken` entry
 * naming the displaced holder. The same route refuses `e2e-other` with 403 and
 * breaks nothing. Releasing the administrator's OWN lock from the same menu
 * keeps using plain `/unlock` and writes no break.
 *
 * HERMETIC: it creates its register, schema and record and removes them.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import path from 'node:path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')

/** The seeded non-admin account, provisioned by the workflow's seed command. */
const HOLDER = 'e2e-other'
const HOLDER_PASS = 'E2e-Share-Pass-123'

const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

/** An API context signed in as one user, with no session cookie. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

test.describe('Unlock on the record page', () => {
	test.use({ storageState: STORAGE_STATE })
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(90_000)

	let admin: APIRequestContext
	let holder: APIRequestContext
	let registerId: string
	let schemaId: string
	let uuid: string

	/** The record's lock as the server stores it (null when unlocked). */
	async function storedLock(): Promise<{ user?: string } | null> {
		const stored = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect(stored.ok(), await stored.text()).toBe(true)
		return (await stored.json())['@self'].locked ?? null
	}

	/** The record's `lock.broken` audit entries. */
	async function breaks(): Promise<Array<Record<string, unknown>>> {
		const trail = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}/audit-trails?_limit=100`,
		)
		expect(trail.ok(), await trail.text()).toBe(true)
		const body = await trail.json()
		return (body.results ?? body ?? []).filter(
			(entry: { action?: string }) => entry.action === 'lock.broken',
		)
	}

	/** Open the record and choose Unlock in its actions menu; return the lock request the page sent. */
	async function unlockFromThePage(page: Page): Promise<string> {
		await page.goto(
			`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${uuid}`,
		)
		const notice = page.getByText(/locked by/i).first()
		await expect(notice).toBeVisible({ timeout: 30_000 })

		// The record header's own Actions menu (the list rows have icon-only "Actions" buttons too).
		const unlock = page
			.getByRole('menu', { name: 'Actions' })
			.getByRole('menuitem', { name: 'Unlock' })
		await page.locator('button', { hasText: 'Actions' }).click()
		await expect(unlock).toBeVisible({ timeout: 10_000 })

		const sent = page.waitForRequest(
			(request) =>
				request.method() === 'POST'
				&& /\/(lock\/break|unlock)$/.test(request.url()),
		)
		await unlock.click()
		const request = await sent
		await expect(page.getByText(/locked by/i)).toHaveCount(0, {
			timeout: 15_000,
		})
		return new URL(request.url()).pathname
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		holder = await contextFor(HOLDER, HOLDER_PASS)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Lock break ${RUN}`,
				slug: `lockbreak${RUN}`,
				properties: { titel: { type: 'string' } },
				authorization: {
					read: ['authenticated'],
					update: ['authenticated'],
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBe(true)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Lock break ${RUN}`,
				slug: `lockbreakregister${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)

		const record = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: 'Omgevingsvergunning Dijkweg' },
		})
		expect(record.status(), await record.text()).toBe(201)
		uuid = (await record.json())['@self'].id
	})

	test.afterAll(async () => {
		if (uuid !== undefined) {
			await holder.post(
				`${API}/objects/${registerId}/${schemaId}/${uuid}/unlock`,
			)
			await admin.post(
				`${API}/objects/${registerId}/${schemaId}/${uuid}/unlock`,
			)
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
			await admin.delete(`${API}/deleted/${uuid}?force=true`)
		}
		if (registerId !== undefined) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== undefined) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.dispose()
		await holder.dispose()
	})

	// @e2e run-scoped-object-locking::the-break-has-its-own-administrator-only-route-and-the-record-page-uses-it
	test("an administrator unlocking another user's lock breaks it through lock/break, and only an administrator may", async ({
		page,
	}) => {
		const lock = await holder.post(
			`${API}/objects/${registerId}/${schemaId}/${uuid}/lock`,
			{ data: { process: 'e2e-review' } },
		)
		expect(lock.ok(), await lock.text()).toBe(true)
		expect((await storedLock())?.user).toBe(HOLDER)

		// The holder cannot break it through the administrator's route: refused, and the lock stays.
		const refused = await holder.post(
			`${API}/objects/${registerId}/${schemaId}/${uuid}/lock/break`,
		)
		expect(refused.status()).toBe(403)
		expect((await storedLock())?.user).toBe(HOLDER)
		expect(await breaks()).toHaveLength(0)

		// The administrator's Unlock on the record page goes through lock/break.
		const path = await unlockFromThePage(page)
		expect(path).toMatch(
			new RegExp(`/objects/${registerId}/${schemaId}/${uuid}/lock/break$`),
		)
		expect(await storedLock()).toBeNull()

		// One lock.broken entry, naming the displaced holder.
		const entries = await breaks()
		expect(entries).toHaveLength(1)
		expect(JSON.stringify(entries[0])).toContain(HOLDER)

		// The page shows the record unlocked after a reload too.
		await page.reload()
		await expect(
			page.getByText('Omgevingsvergunning Dijkweg').first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText(/locked by/i)).toHaveCount(0)
	})

	// @e2e run-scoped-object-locking::the-break-has-its-own-administrator-only-route-and-the-record-page-uses-it
	test('an administrator releasing their own lock keeps using plain unlock, which writes no break', async ({
		page,
	}) => {
		const before = (await breaks()).length
		const lock = await admin.post(
			`${API}/objects/${registerId}/${schemaId}/${uuid}/lock`,
			{ data: {} },
		)
		expect(lock.ok(), await lock.text()).toBe(true)
		expect((await storedLock())?.user).toBe(ADMIN)

		const path = await unlockFromThePage(page)
		expect(path).toMatch(
			new RegExp(`/objects/${registerId}/${schemaId}/${uuid}/unlock$`),
		)
		expect(await storedLock()).toBeNull()
		expect(await breaks()).toHaveLength(before)
	})
})
