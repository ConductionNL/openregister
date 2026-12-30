/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ACCENT-INSENSITIVE SEARCH: `cafe` finds "Café de Flore", `reunie` finds "reünie".
 *
 * @e2e search-accent-insensitive::an-unaccented-term-finds-the-accented-record
 * @e2e search-accent-insensitive::exact-accents-on-request
 *
 * openspec/changes/search-accent-insensitive task 3.1. The object API and the
 * index page (Tables, with the search term in the address) are searched with
 * the unaccented words, and the API once more with `_accents=exact`, which must
 * find neither record.
 *
 * Folding needs PostgreSQL's `unaccent` (or MariaDB's accent-insensitive
 * collation). Where the instance reports it unavailable, the folded scenarios
 * are skipped with the reason the settings endpoint gives, so a red here is an
 * app red, never a missing extension.
 *
 * Hermetic: it creates its own schema, register and records and removes them.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const SCHEMA_TITLE = `Accents ${RUN}`
const REGISTER_TITLE = `Accents register ${RUN}`
const TITLES = ['Café de Flore', 'reünie', 'Bakkerij Jansen']

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let folding = true
let foldingReason = ''
const uuids: string[] = []

/** The titles of the records a search over the object API returns. */
async function found(term: string, extra = ''): Promise<string[]> {
	const response = await api.get(
		`${API}/objects/${registerId}/${schemaId}?_limit=50&_search=${encodeURIComponent(term)}${extra}`,
	)
	expect(response.status(), await response.text()).toBe(200)
	const body = await response.json()
	return (body.results ?? []).map((row: Record<string, unknown>) =>
		String(row.title ?? ''),
	)
}

/** Close the support dialog and the first-time setup wizard when either opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	if (await wizard.isVisible({ timeout: 3_000 }).catch(() => false)) {
		await wizard
			.getByRole('button', { name: 'Cancel' })
			.click()
			.catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible().catch(() => false)) {
		await support
			.getByRole('button', { name: 'Close' })
			.click()
			.catch(() => {})
		await support.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
}

test.describe.configure({ mode: 'serial' })

test.describe('accent-insensitive search', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const setting = await api.get(`${API}/settings/search-backend`)
		if (setting.ok()) {
			const body = await setting.json()
			const accents = body.accentInsensitive ?? body.accents ?? {}
			folding = accents.available !== false && accents.enabled !== false
			foldingReason = String(
				accents.reason ?? 'accent folding is not available on this instance',
			)
		}

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: SCHEMA_TITLE,
				slug: `accents-${RUN}`,
				properties: { title: { type: 'string', title: 'Title' } },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `accents-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		for (const title of TITLES) {
			const created = await api.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: { title } },
			)
			expect(created.status(), await created.text()).toBe(201)
			const body = await created.json()
			uuids.push(String(body['@self']?.id ?? body.id))
		}
	})

	test.afterAll(async () => {
		for (const uuid of uuids) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('the object API finds the accented records with unaccented words', async () => {
		test.skip(!folding, foldingReason)

		expect(await found('cafe')).toEqual(['Café de Flore'])
		expect(await found('reunie')).toEqual(['reünie'])
		// The accented word still finds itself.
		expect(await found('café')).toEqual(['Café de Flore'])
	})

	test('_accents=exact compares accents as written', async () => {
		expect(await found('cafe', '&_accents=exact')).toEqual([])
		expect(await found('reunie', '&_accents=exact')).toEqual([])
		expect(await found('Café', '&_accents=exact')).toEqual(['Café de Flore'])
	})

	test('the index page finds the accented record with an unaccented word', async ({
		page,
	}) => {
		test.skip(!folding, foldingReason)

		await page.goto(
			`/index.php/apps/openregister/tables?register=${registerId}&schema=${schemaId}&q=cafe`,
		)
		await clearDialogs(page)
		const rows = page.locator('table tbody tr')
		await expect(rows).toHaveCount(1)
		await expect(rows.first()).toContainText('Café de Flore')

		await page.goto(
			`/index.php/apps/openregister/tables?register=${registerId}&schema=${schemaId}&q=reunie`,
		)
		await clearDialogs(page)
		await expect(rows).toHaveCount(1)
		await expect(rows.first()).toContainText('reünie')
	})
})
