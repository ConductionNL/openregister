import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHO MAY TAKE DATA OFF THE INSTANCE, AND WHAT THE FILE SAYS ABOUT THEM, over
 * the HTTP export endpoint (`GET /api/objects/{register}/{schema}/export`).
 *
 * @e2e data-import-export::export-blocked-for-unauthorized-user
 * @e2e data-import-export::admin-metadata-columns-in-export
 *
 * WHAT THIS FILE PROVES. A user without the export right on a schema gets a
 * 403 and not one row of its data. On a schema both may export, an
 * administrator's CSV carries the `@self.*` metadata columns (created,
 * updated, owner, organisation) and a plain user's CSV of the same rows does
 * not.
 *
 * HERMETIC BY CONSTRUCTION. Register, schemas and user carry a run suffix,
 * and everything the spec made is removed afterwards.
 */
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

/** A short unique suffix so parallel runs never collide. */
const RUN = Math.random().toString(36).slice(2, 10)

const API = '/index.php/apps/openregister/api'
const MEDEWERKER = `medewerker-${RUN}`
const MEDEWERKER_PASS = `Medewerker-${RUN}-pass!`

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
 * The header cells of a CSV export, without quotes and without the leading
 * apostrophe the writer puts before a cell that starts with `@`.
 *
 * @param csv The CSV text.
 * @return The header names.
 */
function headerOf(csv: string): string[] {
	const first = csv.replace(/^\uFEFF/, '').split(/\r?\n/)[0] ?? ''
	return first
		.split(',')
		.map((cell) => cell.replace(/^"|"$/g, '').replace(/^'/, ''))
}

/**
 * The data rows of a CSV export.
 *
 * @param csv The CSV text.
 * @return The non-empty lines after the header.
 */
function rowsOf(csv: string): string[] {
	return csv
		.split(/\r?\n/)
		.slice(1)
		.filter((line) => line.trim() !== '')
}

test.describe.configure({ mode: 'serial' })

test.describe('export rights and metadata columns', () => {
	let admin: APIRequestContext
	let medewerker: APIRequestContext
	let registerId: number | null = null
	let openSchemaId: number | null = null
	let closedSchemaId: number | null = null

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			data: { userid: MEDEWERKER, password: MEDEWERKER_PASS },
		})
		expect(made.ok(), await made.text()).toBeTruthy()
		medewerker = await contextFor(MEDEWERKER, MEDEWERKER_PASS)

		const open = await admin.post(`${API}/schemas`, {
			data: {
				title: 'Meldingen',
				slug: `meldingen-${RUN}`,
				properties: {
					titel: { type: 'string' },
					status: { type: 'string', enum: ['nieuw', 'afgehandeld'] },
				},
			},
		})
		expect(open.ok(), await open.text()).toBeTruthy()
		openSchemaId = (await open.json()).id

		const closed = await admin.post(`${API}/schemas`, {
			data: {
				title: 'Vertrouwelijke documenten',
				slug: `documenten-${RUN}`,
				authorization: {
					read: [`privacy-officers-${RUN}`],
					create: [`privacy-officers-${RUN}`],
					update: [`privacy-officers-${RUN}`],
					delete: [`privacy-officers-${RUN}`],
				},
				properties: { titel: { type: 'string' } },
			},
		})
		expect(closed.ok(), await closed.text()).toBeTruthy()
		closedSchemaId = (await closed.json()).id

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Export ${RUN}`,
				slug: `export-${RUN}`,
				schemas: [openSchemaId, closedSchemaId],
			},
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = (await register.json()).id

		for (const [titel, status] of [
			['Losse stoeptegel', 'nieuw'],
			['Kapotte lantaarn', 'afgehandeld'],
		]) {
			const object = await admin.post(
				`${API}/objects/${registerId}/${openSchemaId}`,
				{ data: { titel, status } },
			)
			expect(object.ok(), await object.text()).toBeTruthy()
		}
		const secret = await admin.post(
			`${API}/objects/${registerId}/${closedSchemaId}`,
			{
				data: { titel: `Geheim stuk ${RUN}` },
			},
		)
		expect(secret.ok(), await secret.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		if (registerId !== null) {
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		}
		for (const id of [openSchemaId, closedSchemaId]) {
			if (id !== null) {
				await admin.delete(`${API}/schemas/${id}`).catch(() => undefined)
			}
		}
		await admin
			.delete(`/ocs/v2.php/cloud/users/${MEDEWERKER}?format=json`)
			.catch(() => undefined)
		await medewerker?.dispose()
		await admin.dispose()
	})

	test('a user without the export right gets a 403 and none of the data', async () => {
		const answer = await medewerker.get(
			`${API}/objects/${registerId}/${closedSchemaId}/export?format=csv`,
		)
		expect(answer.status(), 'the export is refused').toBe(403)
		const body = await answer.text()
		expect(body, 'no row of the schema leaks into the refusal').not.toContain(
			`Geheim stuk ${RUN}`,
		)
		expect(
			answer.headers()['content-disposition'] ?? '',
			'no file is offered',
		).not.toContain('attachment')

		// The administrator may export the same schema: the refusal is about the user, not the schema.
		const allowed = await admin.get(
			`${API}/objects/${registerId}/${closedSchemaId}/export?format=csv`,
		)
		expect(allowed.status()).toBe(200)
		expect(await allowed.text()).toContain(`Geheim stuk ${RUN}`)
	})

	test('an administrator sees the @self metadata columns, a plain user does not', async () => {
		const path = `${API}/objects/${registerId}/${openSchemaId}/export?format=csv`

		const adminCsv = await (await admin.get(path)).text()
		const adminHeader = headerOf(adminCsv)
		expect(adminHeader[0], 'the first column is the id').toBe('id')
		for (const column of [
			'@self.created',
			'@self.updated',
			'@self.owner',
			'@self.organisation',
		]) {
			expect(
				adminHeader,
				`the administrator's export has ${column}`,
			).toContain(column)
		}
		expect(rowsOf(adminCsv)).toHaveLength(2)

		const plain = await medewerker.get(path)
		expect(plain.status(), await plain.text()).toBe(200)
		const plainCsv = await plain.text()
		const plainHeader = headerOf(plainCsv)
		expect(plainHeader, 'the plain user still gets the data columns').toEqual(
			expect.arrayContaining(['id', 'titel', 'status']),
		)
		expect(
			plainHeader.filter((column) => column.startsWith('@self.')),
			'a plain user sees no metadata column',
		).toEqual([])
		expect(
			rowsOf(plainCsv),
			'the same rows, without their metadata',
		).toHaveLength(2)
	})
})
