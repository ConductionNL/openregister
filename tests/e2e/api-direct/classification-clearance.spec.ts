/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CLASSIFICATION CLEARANCE ON AN OBJECT — through the API.
 *
 * openspec/changes/classification-clearance-on-an-object task 5.2. A schema
 * declares `x-openregister-classification` with four levels, a clearance for
 * one group and a ceiling on the public scope. The schema's authorization
 * lets the public and that group read, so every refusal below is the
 * classification's, not the authorization block's:
 *
 *   - the anonymous principal reads an `openbaar` object and is refused a
 *     `vertrouwelijk` one, and its list holds only what is below the ceiling;
 *   - a user cleared `intern`, one level short of `vertrouwelijk`, reads the
 *     `intern` object and is refused the `vertrouwelijk` one, and the list
 *     total counts only what the user may read.
 *
 * HERMETIC BY CONSTRUCTION. The spec makes its own group, user, register,
 * schema and objects, and afterAll removes them.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'

const RUN = Date.now().toString(36) + Math.random().toString(36).slice(2, 6)
const GROUP = `or-cleared-${RUN}`
const USER = `or-cleared-u-${RUN}`
const PASS = `Cl!${RUN}-Zq9-${Math.random().toString(36).slice(2)}`
const LEVELS = ['openbaar', 'intern', 'vertrouwelijk', 'geheim']

let admin: APIRequestContext
let user: APIRequestContext
let anonymous: APIRequestContext
let registerId = 0
let schemaId = 0
const ids: Record<string, string> = {}

/**
 * The ids a reader's list holds, and its total.
 *
 * @param reader The reader's context
 * @return The ids and the total
 */
async function listed(
	reader: APIRequestContext,
): Promise<{ ids: string[]; total: number }> {
	const response = await reader.get(
		`${API}/objects/${registerId}/${schemaId}?_limit=50`,
	)
	expect(response.status(), `the list failed: ${await response.text()}`).toBe(200)
	const body = await response.json()
	return {
		ids: (body.results ?? []).map((row: Record<string, unknown>) =>
			String((row['@self'] as Record<string, unknown>)?.id ?? row.id),
		),
		total: Number(body.total),
	}
}

/**
 * The status of reading one object.
 *
 * @param reader The reader's context
 * @param level The level of the object
 * @return The HTTP status
 */
async function readStatus(
	reader: APIRequestContext,
	level: string,
): Promise<number> {
	return (
		await reader.get(`${API}/objects/${registerId}/${schemaId}/${ids[level]}`)
	).status()
}

test.describe
	.serial('a classification caps who reads an object (classification-clearance-on-an-object 5.2)', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: {
				username: ADMIN,
				password: ADMIN_PASS,
				send: 'always',
			},
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
		anonymous = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})

		expect(
			(
				await admin.post('/ocs/v2.php/cloud/groups?format=json', {
					data: { groupid: GROUP },
				})
			).ok(),
		).toBeTruthy()
		const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			data: { userid: USER, password: PASS, groups: [GROUP] },
		})
		expect(
			made.ok(),
			`creating ${USER} failed: ${await made.text()}`,
		).toBeTruthy()
		user = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: { username: USER, password: PASS, send: 'always' },
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Classified ${RUN}`,
				slug: `classified-${RUN}`,
				properties: {
					titel: { type: 'string' },
					vertrouwelijkheid: { type: 'string', enum: LEVELS },
				},
				authorization: { read: ['public', GROUP], update: [GROUP] },
				configuration: {
					'x-openregister-classification': {
						property: 'vertrouwelijkheid',
						levels: LEVELS,
						clearances: [{ group: GROUP, level: 'intern' }],
						default: 'openbaar',
						ceilings: [{ scope: 'public', atOrAbove: 'intern' }],
					},
				},
			},
		})
		expect(
			schema.ok(),
			`schema create failed: ${await schema.text()}`,
		).toBeTruthy()
		schemaId = (await schema.json()).id

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Classified ${RUN}`,
				slug: `classified-reg-${RUN}`,
				schemas: [schemaId],
			},
		})
		expect(
			register.ok(),
			`register create failed: ${await register.text()}`,
		).toBeTruthy()
		registerId = (await register.json()).id

		for (const level of LEVELS) {
			const object = await admin.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: { titel: `Stuk ${level}`, vertrouwelijkheid: level } },
			)
			expect(
				object.ok(),
				`creating the ${level} object failed: ${await object.text()}`,
			).toBeTruthy()
			const created = await object.json()
			ids[level] = String(created['@self']?.id ?? created.id)
		}
	})

	test.afterAll(async () => {
		for (const id of Object.values(ids)) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${id}`)
		}
		if (registerId !== 0) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== 0) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.delete(`/ocs/v2.php/cloud/users/${USER}?format=json`)
		await admin.delete(`/ocs/v2.php/cloud/groups/${GROUP}?format=json`)
		await Promise.all(
			[admin, user, anonymous].filter(Boolean).map((c) => c.dispose()),
		)
	})

	test('the administrator reads every level', async () => {
		const all = await listed(admin)
		expect(all.total).toBe(4)
	})

	test('the public ceiling keeps the anonymous principal below it', async () => {
		expect(await readStatus(anonymous, 'openbaar')).toBe(200)
		expect([403, 404]).toContain(await readStatus(anonymous, 'intern'))
		expect([403, 404]).toContain(await readStatus(anonymous, 'geheim'))

		const seen = await listed(anonymous)
		expect(seen.ids).toEqual([ids.openbaar])
		expect(seen.total).toBe(1)
	})

	test('a user cleared one level short is refused the next level', async () => {
		expect(await readStatus(user, 'intern')).toBe(200)
		expect([403, 404]).toContain(await readStatus(user, 'vertrouwelijk'))
		expect([403, 404]).toContain(await readStatus(user, 'geheim'))

		const seen = await listed(user)
		expect(seen.ids.sort()).toEqual([ids.openbaar, ids.intern].sort())
		expect(seen.total).toBe(2)
	})
})
