/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a client library sees, and what an administrator reads about it
 * (api-client-libraries 4.2).
 *
 * A call carrying the TypeScript library's `User-Agent` shows its client name
 * and version in the caller record an administrator reads at `/api/callers`.
 * A call pinned to a deprecated contract answers normally, with the
 * `Deprecation` and `Sunset` headers the library turns into its one-time
 * warning. A browser's User-Agent never becomes a client value.
 *
 * The User-Agent is the one the library sends (design D-4); the library
 * itself is not installed here, its first release is still to come.
 *
 * SELF-CLEANING: the version declaration is restored in a `finally`; the
 * caller record is a counter and keeps the one call.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const CLIENT = `openregister-client-ts/1.${Date.now() % 100000}.0`
const DECLARATION = `${API}/settings/api-versions`

let admin: APIRequestContext
let library: APIRequestContext

test.describe.serial('api client libraries: identification and deprecation', () => {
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
		library = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: {
				username: ADMIN,
				password: ADMIN_PASS,
				send: 'always',
			},
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				'User-Agent': `${CLIENT} node/22.0.0`,
				'API-Version': '1',
			},
		})
	})

	test.afterAll(async () => {
		await library.dispose()
		await admin.dispose()
	})

	test('the caller record names the client and its version', async () => {
		// The record lists at most 500 rows, busiest first; on a busy instance a
		// row with one call falls off the end, so read the window of this call.
		const since = new Date(Date.now() - 60_000).toISOString()
		const call = await library.get(`${API}/capabilities`)
		expect(call.status()).toBe(200)

		const record = await admin.get(`${API}/callers`, { params: { from: since } })
		expect(record.status(), 'an administrator reads the caller record').toBe(200)
		const rows = (await record.json()).callers as Array<Record<string, unknown>>
		const row = rows.find((candidate) => candidate.client === CLIENT)
		expect(row, `a caller row for ${CLIENT}`).toBeTruthy()
		expect(row).toMatchObject({
			principal: ADMIN,
			route: '/apps/openregister/api/capabilities',
			method: 'GET',
			version: '1',
		})
		expect(
			rows.filter(
				(candidate) =>
					candidate.client === CLIENT && candidate.route === row?.route,
			),
		).toHaveLength(1)
	})

	test('a browser User-Agent never becomes a client value', async () => {
		const browser = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: {
				username: ADMIN,
				password: ADMIN_PASS,
				send: 'always',
			},
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				'User-Agent':
					'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
			},
		})
		try {
			expect((await browser.get(`${API}/capabilities`)).status()).toBe(200)
		} finally {
			await browser.dispose()
		}

		const rows = (await (await admin.get(`${API}/callers`)).json())
			.callers as Array<Record<string, unknown>>
		for (const row of rows) {
			expect(
				String(row.client),
				'empty, or an official library with its version',
			).toMatch(/^(|openregister-client-(ts|python)\/\d+\.\d+\.\d+)$/)
		}
	})

	test('a deprecated contract answers with Deprecation and Sunset', async () => {
		const before = await admin.get(DECLARATION)
		expect(
			before.status(),
			'the declaration is readable before the test edits it',
		).toBe(200)
		const previous = (await before.json()).versions as Array<
			Record<string, unknown>
		>

		const applied = await admin.put(DECLARATION, {
			data: {
				versions: [
					{
						id: '1',
						status: 'deprecated',
						deprecatedOn: '2026-09-01',
						sunset: '2027-03-01',
						successor: '2',
					},
					{ id: '2', status: 'supported' },
				],
			},
		})
		expect(applied.status(), 'the declaration was accepted').toBe(200)

		try {
			const response = await library.get(`${API}/capabilities`)
			expect(response.status(), 'a deprecated contract still answers').toBe(
				200,
			)
			expect(response.headers()['api-version']).toBe('1')
			expect(response.headers().deprecation).toBe(
				'Tue, 01 Sep 2026 00:00:00 GMT',
			)
			expect(response.headers().sunset).toBe('Mon, 01 Mar 2027 00:00:00 GMT')
			expect(response.headers().link).toContain('rel="successor-version"')
		} finally {
			await admin.put(DECLARATION, {
				data: {
					versions: previous.map((v) => ({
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
