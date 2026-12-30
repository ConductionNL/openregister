/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The instance-wide audit list filters by actor and period, pages by cursor
 * and exports with its hash chain (audit-log-page 4.2).
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * `AuditTrailPageQueryTest` pins the keyset query over a query-builder fake
 * and `AuditTrailExportJobTest` the written file. What they cannot see is the
 * real list on a real database: that an actor and a period reach the query
 * through the address a logs page sends (`cursor`, `actor`, `from`, `to`,
 * the shape nextcloud-vue's CnLogsPage sends with `sourceFilters` and
 * `cursorPagination`), that a second actor's entries stay out, that the
 * cursor walk returns every entry once, newest first, and that the export of
 * that filtered list carries a filled `hash` and `previousHash` on each row.
 *
 * The fixture is one register and schema. The admin creates and updates one
 * object; a second user, created for the run, creates and updates two. So
 * the second user has four entries in the trail and the admin two, and a
 * dropped actor filter shows up as extra rows.
 *
 * Entries are sealed (hashed into the chain) by AuditSealJob, never on the
 * write path, so the export test runs that job through occ first (OR_OCC, or
 * NC_CONTAINER for docker exec, as calendar-recompute.spec.ts) and skips when
 * occ is not reachable.
 *
 * SELF-CLEANING. The register, schema, objects and the second user are
 * created under a per-run slug and removed in `afterAll`.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import * as path from 'path'
import { occPrefix } from '../occ-prefix.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN_ID = `e2e${Date.now()}`
const ACTOR = `auditor${Date.now()}`
const ACTOR_PASSWORD = `Audit-${RUN_ID}-pw!`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
}
const OCS_HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

/** Create one entity over the API and return its id. */
async function create(
	request: APIRequestContext,
	url: string,
	data: Record<string, unknown>,
): Promise<string> {
	const resp = await request.post(url, { headers: JSON_HEADERS, data })
	expect(resp.status(), `POST ${url} is accepted`).toBeLessThan(300)
	const body = await resp.json()
	return String(body.id ?? body.uuid ?? body['@self']?.id)
}

/**
 * Run an occ command on the instance under test, or null when none is reachable.
 *
 * @param args The occ arguments
 * @return The output, or null
 */
function occ(args: string): string | null {
	const prefix = occPrefix()
	if (prefix === null) {
		return null
	}
	return execSync(`${prefix} ${args}`, {
		encoding: 'utf8',
		maxBuffer: 32 * 1024 * 1024,
	})
}

/**
 * Seal the trail: run AuditSealJob once. False when occ is not reachable.
 *
 * @return Whether the job ran
 */
function sealTrail(): boolean {
	const listing = occ(
		"background-job:list --class='OCA\\OpenRegister\\BackgroundJob\\AuditSealJob' --output=json",
	)
	if (listing === null) {
		return false
	}
	for (const job of JSON.parse(listing.slice(listing.indexOf('[')))) {
		occ(`background-job:execute ${job.id} --force-execute`)
	}
	return true
}

/** Parse a CSV the export writes (quoted fields, commas inside quotes). */
function parseCsv(text: string): string[][] {
	const rows: string[][] = []
	let row: string[] = []
	let field = ''
	let quoted = false
	for (let i = 0; i < text.length; i++) {
		const c = text[i]
		if (quoted) {
			if (c === '"' && text[i + 1] === '"') {
				field += '"'
				i++
			} else if (c === '"') {
				quoted = false
			} else {
				field += c
			}
		} else if (c === '"') {
			quoted = true
		} else if (c === ',') {
			row.push(field)
			field = ''
		} else if (c === '\n' || c === '\r') {
			if (c === '\r' && text[i + 1] === '\n') {
				i++
			}
			row.push(field)
			if (row.some((f) => f !== '')) {
				rows.push(row)
			}
			row = []
			field = ''
		} else {
			field += c
		}
	}
	row.push(field)
	if (row.some((f) => f !== '')) {
		rows.push(row)
	}
	return rows
}

test.describe.configure({ mode: 'serial' })

test.describe('audit-log-page', () => {
	test.use({ storageState: STORAGE_STATE })
	test.setTimeout(120_000)

	let registerId: string
	let schemaId: string
	const objects: string[] = []
	let actorRequest: APIRequestContext

	/** The address a logs page sends for the run's period, plus `extra`. */
	function listQuery(extra: Record<string, string>): string {
		const from = new Date(Date.now() - 3_600_000).toISOString()
		const to = new Date(Date.now() + 3_600_000).toISOString()
		return new URLSearchParams({ cursor: '', from, to, ...extra }).toString()
	}

	/** Walk the cursor list to its end and return every row. */
	async function walk(
		request: APIRequestContext,
		extra: Record<string, string>,
	): Promise<Array<Record<string, unknown>>> {
		const rows: Array<Record<string, unknown>> = []
		let query = listQuery(extra)
		for (let page = 0; page < 20; page++) {
			const resp = await request.get(`${API}/audit-trails?${query}`, {
				headers: { Accept: 'application/json' },
			})
			expect(resp.status(), 'the cursor list answers').toBe(200)
			const body = await resp.json()
			expect(body, 'a cursor page never counts the table').not.toHaveProperty(
				'total',
			)
			rows.push(...body.results)
			if (body.nextCursor === null || body.nextCursor === undefined) {
				return rows
			}
			const next = new URLSearchParams(query)
			next.set('cursor', String(body.nextCursor))
			query = next.toString()
		}
		throw new Error('the cursor walk did not end')
	}

	test.beforeAll(async ({ request, baseURL }) => {
		const added = await request.post('/ocs/v2.php/cloud/users', {
			headers: OCS_HEADERS,
			form: { userid: ACTOR, password: ACTOR_PASSWORD },
		})
		expect(added.status(), 'the second actor is created').toBe(200)
		const grouped = await request.post(
			`/ocs/v2.php/cloud/users/${ACTOR}/groups`,
			{ headers: OCS_HEADERS, form: { groupid: 'admin' } },
		)
		expect(grouped.status(), 'the second actor may write the fixture').toBe(200)

		schemaId = await create(request, `${API}/schemas`, {
			title: `Logboek ${RUN_ID}`,
			slug: `${RUN_ID}-logboek`,
			properties: { status: { type: 'string' } },
		})
		registerId = await create(request, `${API}/registers`, {
			title: `Logboeken ${RUN_ID}`,
			slug: `${RUN_ID}-logboeken`,
			schemas: [Number(schemaId)],
		})

		actorRequest = await playwrightRequest.newContext({
			baseURL,
			// No admin session: a Nextcloud session cookie outranks Basic auth.
			storageState: { cookies: [], origins: [] },
			// An explicit header: httpCredentials is only sent after a 401
			// challenge, which a request with a session cookie jar never gets.
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Authorization: `Basic ${Buffer.from(`${ACTOR}:${ACTOR_PASSWORD}`).toString('base64')}`,
			},
		})

		const writers: Array<[APIRequestContext, number]> = [
			[request, 1],
			[actorRequest, 2],
		]
		for (const [writer, count] of writers) {
			for (let i = 0; i < count; i++) {
				const id = await create(
					writer,
					`${API}/objects/${registerId}/${schemaId}`,
					{ status: 'nieuw' },
				)
				objects.push(id)
				const updated = await writer.put(
					`${API}/objects/${registerId}/${schemaId}/${id}`,
					{
						headers: JSON_HEADERS,
						data: { status: 'in behandeling' },
					},
				)
				expect(
					updated.status(),
					'the fixture update is accepted',
				).toBeLessThan(300)
			}
		}
	})

	test.afterAll(async ({ request }) => {
		for (const id of objects) {
			await request.delete(`${API}/objects/${registerId}/${schemaId}/${id}`)
		}
		if (registerId) {
			await request.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await request.delete(`${API}/schemas/${schemaId}`)
		}
		await request.delete(`/ocs/v2.php/cloud/users/${ACTOR}`, {
			headers: OCS_HEADERS,
		})
		await actorRequest?.dispose()
	})

	// @e2e audit-trail-immutable::an-admin-filters-by-actor-and-period
	test('an actor and a period narrow the list to that actor, newest first, across cursor pages', async ({
		request,
	}) => {
		const rows = await walk(request, {
			actor: ACTOR,
			schema: schemaId,
			limit: '3',
		})
		expect(rows, 'two creates and two updates by the second actor').toHaveLength(
			4,
		)
		for (const row of rows) {
			expect(row.user, 'only the asked actor').toBe(ACTOR)
		}
		const ids = rows.map((row) => Number(row.id))
		expect(ids, 'newest first').toEqual([...ids].sort((a, b) => b - a))
		expect(new Set(ids).size, 'the cursor walk returns every entry once').toBe(
			ids.length,
		)

		const admin = await walk(request, { actor: 'admin', schema: schemaId })
		expect(admin, "the admin's own create and update").toHaveLength(2)

		const future = new URLSearchParams({
			cursor: '',
			actor: ACTOR,
			from: new Date(Date.now() + 86_400_000).toISOString(),
		})
		const later = await request.get(`${API}/audit-trails?${future.toString()}`, {
			headers: { Accept: 'application/json' },
		})
		expect(
			(await later.json()).results,
			'a period after the entries holds none',
		).toHaveLength(0)

		const bad = await request.get(
			`${API}/audit-trails?cursor=&from=not-a-date`,
			{ headers: { Accept: 'application/json' } },
		)
		expect(bad.status(), 'a bad date is refused').toBe(400)
	})

	// @e2e audit-trail-immutable::an-export-carries-the-chain-fields
	test('the export of the filtered list carries hash and previousHash on every row', async ({
		request,
	}) => {
		test.skip(
			!sealTrail(),
			'occ not reachable to run AuditSealJob (set OR_OCC or NC_CONTAINER)',
		)
		const listed = await walk(request, { actor: ACTOR, schema: schemaId })

		const csv = await request.get(
			`${API}/audit-trails/export?${listQuery({ actor: ACTOR, schema: schemaId, format: 'csv' })}`,
			{ headers: { Accept: 'application/json' } },
		)
		expect(csv.status(), 'a small export is answered inline').toBe(200)
		const file = (await csv.json()).data
		expect(file.filename).toMatch(/\.csv$/)
		const [header, ...lines] = parseCsv(file.content)
		const hash = header.indexOf('hash')
		const previousHash = header.indexOf('previousHash')
		expect(hash, 'the file has a hash column').toBeGreaterThanOrEqual(0)
		expect(
			previousHash,
			'the file has a previousHash column',
		).toBeGreaterThanOrEqual(0)
		expect(lines, 'the file holds exactly the listed entries').toHaveLength(
			listed.length,
		)
		for (const line of lines) {
			expect(line[hash], 'hash is filled').toMatch(/^[0-9a-f]{64}$/)
			expect(line[previousHash], 'previousHash is filled').not.toBe('')
		}

		const json = await request.get(
			`${API}/audit-trails/export?${listQuery({ actor: ACTOR, schema: schemaId, format: 'json' })}`,
			{ headers: { Accept: 'application/json' } },
		)
		expect(json.status()).toBe(200)
		const entries = JSON.parse((await json.json()).data.content)
		const list = Array.isArray(entries)
			? entries
			: (entries.results ?? entries.data ?? entries.logs)
		expect(list, 'the JSON export holds the same entries').toHaveLength(
			listed.length,
		)
		for (const entry of list) {
			expect(entry.hash).toMatch(/^[0-9a-f]{64}$/)
			expect(entry.previousHash).toBeTruthy()
		}
	})
})
