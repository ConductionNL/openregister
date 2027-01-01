/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A FILE PROPERTY REFUSES THE TYPE AND THE SIZE IT WAS NOT DECLARED TO TAKE,
 * NAMES THE PROPERTY AND THE LIMIT, AND LEAVES NO OBJECT BEHIND.
 *
 * @e2e file-actions::a-file-of-the-wrong-type-is-refused
 * @e2e file-actions::a-file-above-the-size-limit-is-refused
 *
 * The register and the schema are made through the API under a per-run slug
 * and removed in afterAll.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
// Letters only, so the run id never reads as a number or a date.
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const LIMIT = 5 * 1024 * 1024
// A one-pixel PNG.
const PNG =
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='

let api: APIRequestContext
let registerId = ''
let schemaId = ''

test.describe('file property type and size limits', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `bijlagen ${RUN}`,
				slug: `bijlagen-${RUN}`,
				properties: {
					titel: { type: 'string' },
					bijlage: {
						type: 'file',
						allowedTypes: ['application/pdf'],
						maxSize: LIMIT,
					},
				},
				configuration: { objectNameField: 'titel' },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Bijlagen ${RUN}`,
				slug: `bijlagen-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
	})

	test.afterAll(async () => {
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	/** The objects of the run's schema, to prove a refused save left none behind. */
	async function total(): Promise<number> {
		const res = await api.get(
			`${API}/objects/${registerId}/${schemaId}?_limit=1`,
		)
		expect(res.status(), await res.text()).toBe(200)
		return (await res.json()).total
	}

	test('an image in a PDF-only property is refused with the property, both types and nothing stored', async () => {
		// @e2e file-actions::a-file-of-the-wrong-type-is-refused
		const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: 'afbeelding', bijlage: `data:image/png;base64,${PNG}` },
		})
		expect(res.status()).toBe(403)
		const message = String((await res.json()).error)
		expect(message).toContain('bijlage')
		expect(message).toContain('image/png')
		expect(message).toContain('application/pdf')
		expect(await total()).toBe(0)
	})

	test('a PDF above the largest size is refused with the limit and the size', async () => {
		// @e2e file-actions::a-file-above-the-size-limit-is-refused
		const size = 6_000_000
		const content = Buffer.alloc(size).toString('base64')
		const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: {
				titel: 'groot',
				bijlage: `data:application/pdf;base64,${content}`,
			},
		})
		expect(res.status()).toBe(403)
		const message = String((await res.json()).error)
		expect(message).toContain('bijlage')
		expect(message).toContain(String(LIMIT))
		expect(message).toContain(String(size))
		expect(await total()).toBe(0)
	})
})
