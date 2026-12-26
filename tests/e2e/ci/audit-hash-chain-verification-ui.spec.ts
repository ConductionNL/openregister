/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The administrator verifies the audit trail's hash chain on the settings page.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * AuditHashServiceTest pins the hash arithmetic. These tests press "Verify chain"
 * in the Log integrity section of the real admin page and read what an
 * administrator reads: an intact chain says how many entries matched, and an
 * entry altered in the database after it was sealed stops the walk and names
 * that entry.
 *
 * The tamper test writes the audit table directly, which a browser cannot do.
 * It runs when `OR_E2E_SQL` names a command prefix that runs one SQL statement
 * against the instance's database (for example
 * `psql -h /tmp/pgd -p 5439 -U nc nc -c`), and skips otherwise. It puts the
 * original value back at the end, so the chain is whole again.
 *
 * SELF-CLEANING. The register, schema and object are created under a per-run
 * slug and removed in `afterAll`.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { execSync } from 'child_process'
import * as path from 'path'
import { occPrefix } from '../occ-prefix.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const PAGE = '/index.php/settings/admin/openregister#retention'
const RUN_ID = `e2e${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}

/** POST one entity and answer its id (schemas, registers) or uuid (objects). */
async function create(
	request: APIRequestContext,
	url: string,
	data: Record<string, unknown>,
	key = 'id',
): Promise<string> {
	const resp = await request.post(url, { headers: JSON_HEADERS, data })
	expect(
		resp.status(),
		`POST ${url} is accepted: ${await resp.text()}`,
	).toBeLessThan(300)
	const body = await resp.json()
	return String(
		key === 'uuid'
			? (body['@self']?.id ?? body.uuid ?? body.id)
			: (body['@self']?.id ?? body.id),
	)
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

/** Run the audit seal job once, so every entry the test made carries its hash. */
function sealTrail(): void {
	const listing = occ(
		"background-job:list --class='OCA\\OpenRegister\\BackgroundJob\\AuditSealJob' --output=json",
	)
	if (listing === null) {
		return
	}
	for (const job of JSON.parse(listing.slice(listing.indexOf('[')))) {
		occ(`background-job:execute ${job.id} --force-execute`)
	}
}

/**
 * Run one SQL statement on the database of the instance under test.
 *
 * @param sql The statement
 * @return The output
 */
function sql(sql: string): string {
	return execSync(`${process.env.OR_E2E_SQL} ${JSON.stringify(sql)}`, {
		encoding: 'utf8',
	})
}

/** Open the Log integrity section and press Verify chain. */
async function verifyChain(page: Page) {
	await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
	const section = page.locator('#log-integrity')
	await expect(section).toBeVisible({ timeout: 60_000 })
	const verified = page.waitForResponse(
		(resp) =>
			/\/audit-trails\/verify/.test(resp.url())
			&& resp.request().method() === 'GET',
	)
	await section.getByRole('button', { name: 'Verify chain' }).click()
	expect((await verified).status(), 'the verification answers').toBe(200)
	return section
}

test.describe.configure({ mode: 'serial' })

test.describe('audit-hash-chain-verification-ui', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(150_000)

	let registerId = ''
	let schemaId = ''
	let objectUuid = ''

	test.beforeAll(async ({ playwright }) => {
		const request = await playwright.request.newContext({
			storageState: STORAGE_STATE,
			baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost:8080',
		})
		schemaId = await create(request, `${API}/schemas`, {
			title: `Chain ${RUN_ID}`,
			slug: `chain-${RUN_ID}`,
			version: '1.0.0',
			properties: { name: { type: 'string' } },
		})
		registerId = await create(request, `${API}/registers`, {
			title: `Chain ${RUN_ID}`,
			slug: `chain-reg-${RUN_ID}`,
			schemas: [Number(schemaId)],
		})
		objectUuid = await create(
			request,
			`${API}/objects/${registerId}/${schemaId}`,
			{ name: 'first' },
			'uuid',
		)
		// One update, so the object has a second entry chained onto the first.
		const update = await request.put(
			`${API}/objects/${registerId}/${schemaId}/${objectUuid}`,
			{ headers: JSON_HEADERS, data: { name: 'second' } },
		)
		expect(update.status(), 'the object is updated').toBeLessThan(300)
		sealTrail()
		await request.dispose()
	})

	test.afterAll(async ({ playwright }) => {
		const request = await playwright.request.newContext({
			storageState: STORAGE_STATE,
			baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost:8080',
		})
		await request.delete(
			`${API}/objects/${registerId}/${schemaId}/${objectUuid}`,
			{ headers: JSON_HEADERS },
		)
		await request.delete(`${API}/registers/${registerId}`, {
			headers: JSON_HEADERS,
		})
		await request.delete(`${API}/schemas/${schemaId}`, { headers: JSON_HEADERS })
		await request.dispose()
	})

	// @e2e audit-trail-immutable::hash-chain-integrity
	test('verifying an untouched chain reports it intact and how many entries matched', async ({
		page,
	}) => {
		const section = await verifyChain(page)
		await expect(section.getByText('Chain intact')).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			section.getByText(
				/Verified [\d.,]+ entries against their stored hashes with no mismatch/,
			),
		).toBeVisible()
		await expect(section.getByText('Chain broken')).toHaveCount(0)
		const matched = Number(
			(await section.getByText(/Verified [\d.,]+ entries/).innerText())
				.match(/Verified ([\d.,]+) entries/)?.[1]
				.replace(/[.,]/g, ''),
		)
		expect(
			matched,
			'the entries this run wrote are among those verified',
		).toBeGreaterThanOrEqual(2)
	})

	// @e2e audit-trail-immutable::detect-tampered-entry
	test('an entry altered after it was sealed stops the verification and is named', async ({
		page,
	}) => {
		test.skip(
			!process.env.OR_E2E_SQL,
			'OR_E2E_SQL names no command that can write the audit table, so no entry can be altered',
		)
		const rows = sql(
			`select id, user_name from oc_openregister_audit_trails where object_uuid = '${objectUuid}' and hash is not null order by id desc limit 1`,
		)
		const sealed = rows.match(/^\s*(\d+)\s*\|/m)
		test.skip(
			sealed === null,
			'the entries of this run carry no hash, so there is nothing sealed to alter',
		)
		const entryId = Number(sealed?.[1])
		const original = (
			rows.match(/^\s*\d+\s*\|\s*(.*?)\s*$/m)?.[1] ?? ''
		).replace(/'/g, "''")
		try {
			sql(
				`update oc_openregister_audit_trails set user_name = 'tampered-${RUN_ID}' where id = ${entryId}`,
			)
			const section = await verifyChain(page)
			await expect(section.getByText('Chain broken')).toBeVisible({
				timeout: 60_000,
			})
			await expect(
				section.getByText(
					new RegExp(
						`Verification stopped at entry ${entryId} after [\\d.,]+ entries matched`,
					),
				),
			).toBeVisible()
			await expect(
				section.getByText('occ openregister:rechain-audit-trail'),
			).toBeVisible()
			await expect(section.getByText('Chain intact')).toHaveCount(0)
		} finally {
			sql(
				`update oc_openregister_audit_trails set user_name = '${original}' where id = ${entryId}`,
			)
		}
		const healed = await verifyChain(page)
		await expect(healed.getByText('Chain intact')).toBeVisible({
			timeout: 60_000,
		})
	})
})
