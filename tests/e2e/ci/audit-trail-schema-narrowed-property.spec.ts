/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AUDIT TRAIL: A NARROWED PROPERTY IS ON THE TRAIL, AND THE CHAIN HOLDS.
 *
 * Schema edits write a sealed audit row on the same hash chain as object
 * changes (audit-trail-immutable, "Schema and register edits write a sealed
 * audit row"). This spec narrows `omschrijving` from maxLength 200 to 80 the
 * way the schema editor saves it (a PUT of the whole schema, acknowledging
 * that a tightened constraint is a breaking change) and reads the row back
 * from the administrative category of the audit trail list: action
 * `schema.updated`, the administrator as user, and exactly one field entry
 * `properties.omschrijving.maxLength` 200 -> 80.
 *
 * Rows are sealed by AuditSealJob, out of band. The spec runs that job once
 * through occ (as audit-hash-chain-verification-ui.spec.ts does) before it
 * asks /api/audit-trails/verify, so "the chain is still valid" is asked of a
 * chain that includes the new row. Without an occ on the instance under test
 * the verify half cannot be asked honestly, and the test skips.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const SLUG = `melding-${RUN}`

/**
 * The schema body with `omschrijving` at a given maxLength.
 *
 * @param {number} maxLength The maximum length.
 * @return {Record<string, unknown>} The body.
 */
function melding(maxLength: number): Record<string, unknown> {
	return {
		title: `Melding ${RUN}`,
		slug: SLUG,
		properties: {
			omschrijving: { type: 'string', title: 'Omschrijving', maxLength },
		},
	}
}

/** Run the audit seal job once, so every row carries its hash. */
function sealTrail(prefix: string): void {
	const listing = execSync(
		`${prefix} background-job:list --class='OCA\\OpenRegister\\BackgroundJob\\AuditSealJob' --output=json`,
		{ encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 },
	)
	for (const job of JSON.parse(listing.slice(listing.indexOf('[')))) {
		execSync(`${prefix} background-job:execute ${job.id} --force-execute`, {
			encoding: 'utf8',
		})
	}
}

let admin: APIRequestContext
let schemaId = ''

test.describe('audit-trail-immutable: a narrowed property', () => {
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const created = await admin.post(`${API}/schemas`, { data: melding(200) })
		expect(created.status(), await created.text()).toBeLessThan(300)
		schemaId = String((await created.json()).id)
	})

	test.afterAll(async () => {
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin?.dispose()
	})

	/**
	 * @e2e audit-trail-immutable::an-administrator-sees-a-narrowed-property
	 */
	test('the update row names the administrator and maxLength 200 -> 80, and the chain verifies', async () => {
		const prefix = occPrefix()
		test.skip(
			prefix === null,
			'no occ on the instance under test, so the seal job cannot run',
		)

		const narrowed = await admin.put(
			`${API}/schemas/${schemaId}?acknowledgeBreaking=true`,
			{ data: melding(80) },
		)
		expect(narrowed.status(), await narrowed.text()).toBe(200)

		const list = await admin.get(
			`${API}/audit-trails?category=administrative&schema=${schemaId}&_limit=200`,
		)
		expect(list.status(), await list.text()).toBe(200)
		const rows = ((await list.json()).results ?? []).filter(
			(row: Record<string, unknown>) =>
				row.action === 'schema.updated' && String(row.schema) === schemaId,
		)
		expect(rows, 'one schema.updated row for this schema').toHaveLength(1)
		const row = rows[0]
		expect(row.user).toBe(ADMIN)
		expect(row.changed.fields).toEqual([
			{ path: 'properties.omschrijving.maxLength', old: 200, new: 80 },
		])

		sealTrail(prefix as string)
		const verify = await admin.get(`${API}/audit-trails/verify`)
		expect(verify.status(), await verify.text()).toBe(200)
		const report = await verify.json()
		expect(report.valid, JSON.stringify(report)).toBe(true)
		expect(
			report.unsealedAfterCutover,
			'the new row is sealed, not skipped',
		).toBe(0)
		expect(report.entriesVerified).toBeGreaterThan(0)
	})
})
