/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SEMANTIC-SCHEMA-REFERENCES: A VALID SEMANTIC REFERENCE IS ACCEPTED.
 *
 * A `product` schema declares `vendor` as a uuid reference to "whatever
 * schema provides https://schema.org/Organization". The schema write must be
 * accepted, and the property must keep `referenceSemanticType` where the
 * render layer reads it: the schema as the API serves it back. A relative
 * spelling (`Organization`) in the same request shape is refused, so the
 * acceptance is the validator's verdict on the IRI and not a validator that
 * waves everything through.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const ORGANIZATION = 'https://schema.org/Organization'

/**
 * A product schema whose vendor names a semantic type.
 *
 * @param {string} slug         The slug.
 * @param {string} semanticType The `referenceSemanticType` value.
 * @return {Record<string, unknown>} The body.
 */
function product(slug: string, semanticType: string): Record<string, unknown> {
	return {
		title: `Product ${slug}`,
		slug,
		properties: {
			vendor: {
				type: 'string',
				format: 'uuid',
				title: 'Vendor',
				referenceSemanticType: semanticType,
			},
		},
	}
}

let admin: APIRequestContext
const schemaIds: string[] = []

test.describe('semantic-schema-references: a valid semantic reference', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		for (const id of schemaIds) {
			await admin.delete(`${API}/schemas/${id}`)
		}
		await admin?.dispose()
	})

	/**
	 * @e2e semantic-schema-references::valid-semantic-reference-accepted
	 */
	test('the schema is accepted and serves referenceSemanticType back on the property', async () => {
		const created = await admin.post(`${API}/schemas`, {
			data: product(`product-${RUN}`, ORGANIZATION),
		})
		expect(created.status(), await created.text()).toBe(201)
		const id = String((await created.json()).id)
		schemaIds.push(id)

		const read = await admin.get(`${API}/schemas/${id}`)
		expect(read.status(), await read.text()).toBe(200)
		const vendor = (await read.json()).properties.vendor
		expect(vendor.referenceSemanticType).toBe(ORGANIZATION)
		expect(vendor.format).toBe('uuid')

		const relative = await admin.post(`${API}/schemas`, {
			data: product(`product-relatief-${RUN}`, 'Organization'),
		})
		const text = await relative.text()
		if (relative.ok()) {
			schemaIds.push(String(JSON.parse(text).id))
		}
		expect(relative.status(), text).toBe(422)
		expect(text).toContain('invalid_semantic_reference')
	})
})
