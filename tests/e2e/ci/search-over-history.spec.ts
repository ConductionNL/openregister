import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SEARCH OVER HISTORY: a list filtered by a state a case has left.
 *
 * @e2e zoeken-filteren::every-case-that-ever-went-to-bezwaar
 * @e2e zoeken-filteren::the-history-filter-combines-with-a-current-filter
 *
 * Three cases on a schema whose lifecycle runs ontvangen, bezwaar, afgesloten:
 * one went through bezwaar and was closed, one sits in bezwaar now, one never
 * got there. `_was_ever[status]=bezwaar` lists the first two (a case in the
 * state now has been in it too), the current-state filter only the second,
 * `_changed_between` over today all that moved, and a history filter on a
 * property that is not the lifecycle field is refused by name.
 *
 * Hermetic: it creates its own register, schema and cases and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'

/** Build an API context authenticated as one user. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

test.describe.configure({ mode: 'serial' })

test.describe('a list filtered by a state a case has left', () => {
	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	const register = `e2e-hist-${RUN}`
	const schema = `e2e-hist-zaak-${RUN}`
	const ids: Record<string, string> = {}
	const list = (): string => `${API}/objects/${register}/${schema}`

	/** The titles a filtered list answers, sorted. */
	async function titles(query: string): Promise<string[]> {
		const response = await admin.get(`${list()}?${query}`)
		expect(response.status(), await response.text()).toBe(200)
		const body = await response.json()

		return ((body.results ?? []) as Array<{ title: string }>)
			.map((r) => r.title)
			.sort()
	}

	/** Move a case along its lifecycle. */
	async function move(title: string, action: string): Promise<void> {
		const response = await admin.post(
			`${API}/objects/${ids[title]}/transition`,
			{ data: { action } },
		)
		expect(
			response.ok(),
			`${action} on ${title}: ${await response.text()}`,
		).toBeTruthy()
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e zaak met historie ${RUN}`,
				slug: schema,
				properties: {
					title: { type: 'string' },
					status: { type: 'string' },
				},
				'x-openregister-lifecycle': {
					field: 'status',
					initial: 'ontvangen',
					states: ['ontvangen', 'bezwaar', 'afgesloten'],
					terminal: ['afgesloten'],
					transitions: {
						bezwaar: { from: ['ontvangen'], to: 'bezwaar' },
						sluiten: {
							from: ['ontvangen', 'bezwaar'],
							to: 'afgesloten',
						},
					},
				},
			},
		})
		expect(sch.ok(), `schema: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)
		const reg = await admin.post(`${API}/registers`, {
			data: {
				title: `e2e historie ${RUN}`,
				slug: register,
				schemas: [Number(schemaId)],
			},
		})
		expect(reg.ok(), `register: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		for (const title of [
			'door bezwaar gesloten',
			'nu in bezwaar',
			'nooit in bezwaar',
		]) {
			const created = await admin.post(list(), { data: { title } })
			expect(
				created.ok(),
				`case ${title}: ${await created.text()}`,
			).toBeTruthy()
			const body = await created.json()
			ids[title] = String(body.id ?? body['@self'].id)
		}

		await move('door bezwaar gesloten', 'bezwaar')
		await move('door bezwaar gesloten', 'sluiten')
		await move('nu in bezwaar', 'bezwaar')
	})

	test.afterAll(async () => {
		for (const id of Object.values(ids)) {
			await admin.delete(`${list()}/${id}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
	})

	test('was ever in bezwaar lists the case that left it and the one in it now', async () => {
		expect(await titles('_was_ever[status]=bezwaar')).toEqual([
			'door bezwaar gesloten',
			'nu in bezwaar',
		])
	})

	test('the current state lists only the case in it now', async () => {
		expect(await titles('status=bezwaar')).toEqual(['nu in bezwaar'])
	})

	test('was ever in bezwaar and closed now lists only the case that left it', async () => {
		expect(await titles('_was_ever[status]=bezwaar&status=afgesloten')).toEqual([
			'door bezwaar gesloten',
		])
	})

	test('changed between yesterday and tomorrow lists the cases that moved', async () => {
		const day = 24 * 3600 * 1000
		const from = new Date(Date.now() - day).toISOString()
		const until = new Date(Date.now() + day).toISOString()
		expect(
			await titles(
				`_changed_between[status]=${encodeURIComponent(`${from},${until}`)}`,
			),
		).toEqual(['door bezwaar gesloten', 'nu in bezwaar'])
	})

	test('a history filter on a property that is not a lifecycle field is refused by name', async () => {
		const response = await admin.get(`${list()}?_was_ever[title]=x`)
		expect(response.status()).toBe(400)
		expect(await response.text()).toContain('title')
	})
})
