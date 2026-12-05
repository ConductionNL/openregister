/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The official client libraries, as the instance sees them.
 *
 * The server's half of a client library is two things: it names the library
 * and its version in the caller record when the `User-Agent` says it is one,
 * and it tells that library its contract is deprecated on the calls it
 * already makes. Both are read here from a running instance. The library
 * itself is not installed: the server only ever reads the `User-Agent`
 * string, so a request carrying the string the TypeScript client sends is the
 * same request as far as the instance can tell.
 *
 * ⚠️ EACH RUN USES ITS OWN PATCH VERSION. The recorder buffers repeat calls of
 * one key and writes the first of a window at once. A version unique to this
 * run is a key nobody has used, so its first call is in the record when the
 * administrator reads it, and an earlier run's row cannot make this one pass.
 *
 * ⚠️ THE DEPRECATION CASE ADMINISTERS THE VERSION DECLARATION AND PUTS IT BACK,
 * in a `finally`, exactly as api-surface.spec.ts does. Serial for the same
 * reason: the declaration is instance-wide.
 *
 * @e2e openspec/changes/api-client-libraries/specs
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'

const CAPABILITIES = '/index.php/apps/openregister/api/capabilities'
const CALLERS = '/index.php/apps/openregister/api/callers'
const DECLARATION = '/index.php/apps/openregister/api/settings/api-versions'

const BROWSER =
	'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'

type CallerRow = {
	principal: string
	route: string
	method: string
	version: string
	client: string
	calls: number
}

/** A client name no earlier run has recorded. */
function uniqueClient(): string {
	const patch = (Date.now() % 900000) + 100000
	return `openregister-client-ts/1.2.${patch}`
}

/** The caller record as an administrator reads it, or a skip when this run is not one. */
async function callerRows(request: APIRequestContext): Promise<CallerRow[]> {
	const response = await request.get(CALLERS)
	test.skip(
		response.status() === 403,
		'The caller record is administrator-only and this run is not signed in as one.',
	)
	expect(response.status(), 'the caller record is readable').toBe(200)

	const body = await response.json()
	expect(Array.isArray(body.callers), 'the record lists callers').toBe(true)

	return body.callers as CallerRow[]
}

test.describe.serial('The client libraries, seen from the instance', () => {
	test('an administrator finds integrations on an old library', async ({
		request,
	}) => {
		const client = uniqueClient()

		const call = await request.get(CAPABILITIES, {
			headers: { 'User-Agent': `${client} (node 22)` },
		})
		expect(call.status(), 'the library call is served').toBe(200)

		const rows = (await callerRows(request)).filter(
			(row) => row.client === client,
		)

		expect(
			rows.length,
			'the library and its version are a row of their own',
		).toBeGreaterThan(0)
		expect(rows[0].principal, 'the row names who called').toBe(
			process.env.OR_USER || 'admin',
		)
		expect(rows[0].route, 'the row names the route').toContain('capabilities')
		expect(rows[0].calls, 'the row counts the calls').toBeGreaterThan(0)
	})

	test('a browser does not become a client row', async ({ request }) => {
		const call = await request.get(CAPABILITIES, {
			headers: { 'User-Agent': BROWSER },
		})
		expect(call.status()).toBe(200)

		const rows = await callerRows(request)

		expect(
			rows.filter((row) => row.client.includes('Mozilla')),
			'a browser User-Agent is never stored',
		).toEqual([])
		for (const row of rows) {
			expect(
				row.client,
				'a client is empty or an official library with its version',
			).toMatch(/^(|openregister-client-(ts|python)\/\d+\.\d+\.\d+)$/)
		}
	})

	test('a library call on a deprecated contract learns its sunset and successor', async ({ request }) => {
		const before = await request.get(DECLARATION)
		test.skip(
			before.status() === 403,
			'The declaration surface is administrator-only and this run is not signed in as one.',
		)
		expect(before.status()).toBe(200)
		const previous = (await before.json()).versions

		const applied = await request.put(DECLARATION, {
			data: {
				versions: [
					{
						id: '1',
						status: 'deprecated',
						deprecatedOn: '2026-09-01',
						sunset: '2027-06-30',
						successor: '2',
					},
					{ id: '2', status: 'supported' },
				],
			},
		})
		expect(applied.status(), 'the declaration was accepted').toBe(200)

		const client = uniqueClient()
		try {
			const response = await request.get(CAPABILITIES, {
				headers: { 'API-Version': '1', 'User-Agent': client },
			})

			expect(response.status(), 'a deprecated contract still answers').toBe(200)
			expect(response.headers()['api-version']).toBe('1')
			expect(
				response.headers().deprecation,
				'the library reads the deprecation from the call it made',
			).toBe('Tue, 01 Sep 2026 00:00:00 GMT')
			expect(response.headers().sunset).toBe('Wed, 30 Jun 2027 00:00:00 GMT')
			expect(response.headers().link, 'and where to go next').toContain(
				'rel="successor-version"',
			)

			const rows = (await callerRows(request)).filter(
				(row) => row.client === client,
			)
			expect(
				rows.map((row) => row.version),
				'the administrator sees which library still speaks the deprecated contract',
			).toContain('1')
		} finally {
			await request.put(DECLARATION, {
				data: {
					versions: previous.map((v: Record<string, unknown>) => ({
						id: v.version,
						status: v.status,
						deprecatedOn: v.deprecatedOn,
						sunset: v.sunset,
						successor: v.successor,
						description: v.description,
					})),
				},
			})
		}
	})
})
