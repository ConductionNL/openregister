import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A READER CANNOT IMPORT, over the HTTP register import
 * (`POST /api/registers/{id}/import`).
 *
 * @e2e data-import-export::import-blocked-for-read-only-user
 *
 * WHAT THIS FILE PROVES. A user who can read a schema's objects but does not
 * manage the register uploads a CSV for that schema: the import answers 403,
 * and the schema holds exactly the objects it held before.
 *
 * HERMETIC BY CONSTRUCTION. Register, schema and user carry a run suffix,
 * and everything the spec made is removed afterwards.
 */
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

/** A short unique suffix so parallel runs never collide. */
const RUN = Math.random().toString(36).slice(2, 10)

const API = '/index.php/apps/openregister/api'
const LEZER = `lezer-${RUN}`
const LEZER_PASS = `Lezer-${RUN}-pass!`

/**
 * Build an API context authenticated as one user.
 *
 * @param user The user id.
 * @param password The password.
 * @return The context.
 */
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

/**
 * The titles of the objects in a schema, as the administrator lists them.
 *
 * @param admin The administrator's context.
 * @param path The objects path.
 * @return The titles, sorted.
 */
async function titlesIn(admin: APIRequestContext, path: string): Promise<string[]> {
	const answer = await admin.get(`${path}?_limit=100`)
	expect(answer.ok(), await answer.text()).toBeTruthy()
	const body = await answer.json()
	return (body.results ?? [])
		.map((row: { titel?: string }) => String(row.titel ?? ''))
		.sort()
}

test.describe.configure({ mode: 'serial' })

test.describe('a reader cannot import into a register', () => {
	let admin: APIRequestContext
	let lezer: APIRequestContext
	let registerId: number | null = null
	let schemaId: number | null = null

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			data: { userid: LEZER, password: LEZER_PASS },
		})
		expect(made.ok(), await made.text()).toBeTruthy()
		lezer = await contextFor(LEZER, LEZER_PASS)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: 'Meldingen',
				slug: `meldingen-${RUN}`,
				properties: {
					titel: { type: 'string' },
					status: { type: 'string' },
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = (await schema.json()).id
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Meldingen ${RUN}`,
				slug: `meldingen-register-${RUN}`,
				schemas: [schemaId],
			},
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = (await register.json()).id
		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: 'Bestaande melding', status: 'nieuw' },
		})
		expect(object.ok(), await object.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		if (registerId !== null) {
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		}
		if (schemaId !== null) {
			await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		}
		await admin
			.delete(`/ocs/v2.php/cloud/users/${LEZER}?format=json`)
			.catch(() => undefined)
		await lezer?.dispose()
		await admin.dispose()
	})

	test('the reader reads the schema, and the import is refused with nothing written', async () => {
		const objects = `${API}/objects/${registerId}/${schemaId}`
		const read = await lezer.get(objects)
		expect(read.status(), 'the reader may read the schema').toBe(200)

		const before = await titlesIn(admin, objects)
		const answer = await lezer.post(
			`${API}/registers/${registerId}/import?schema=${schemaId}&type=csv`,
			{
				multipart: {
					file: {
						name: 'meldingen.csv',
						mimeType: 'text/csv',
						buffer: Buffer.from(
							`titel,status\nIngevoerd door ${RUN},nieuw\n`,
						),
					},
				},
			},
		)
		expect(answer.status(), await answer.text()).toBe(403)
		expect(
			await titlesIn(admin, objects),
			'the schema holds what it held',
		).toEqual(before)
	})
})
