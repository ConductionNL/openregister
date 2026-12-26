/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE KVK EXAMPLE SET PUTS GROENWERK'S BRANCH IN AMERSFOORT.
 *
 * @e2e example-sets::the-mock-kvk-branch-of-the-bv
 *
 * The `kvk` example set's cast places Groenwerk Van Dijk B.V. at Veenbloemweg 5,
 * 3812ZX Amersfoort, and its mock KVK register carries that as the bezoekadres
 * of branch 990000733101. A user opens the KVK register's branches on the
 * Tables page, searches for the branch number, and must see exactly that one
 * branch with that visiting address.
 *
 * The set is installed through occ (`openregister:example-set:install kvk`)
 * when the instance does not hold it yet, and removed again afterwards only
 * when this spec installed it. Without occ (OR_OCC or NC_CONTAINER, see
 * ../occ-prefix.ts) and without the set the test is skipped with that reason.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'

/** The branch number the scenario searches for. */
const BRANCH = '990000733101'

/** Run occ on the instance under test; null when no occ is reachable. */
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

/** The branches the mock KVK register holds for one branch number. */
async function branchesNumbered(
	api: APIRequestContext,
	number: string,
): Promise<Array<Record<string, any>>> {
	const resp = await api.get(
		`${API}/objects/kvk/vestiging?vestigingsnummer=${number}`,
	)
	if (resp.status() !== 200) {
		return []
	}
	return (await resp.json()).results ?? []
}

/** Close the first-run wizard and the support dialog when they open over the page. */
async function clearDialogs(page: Page): Promise<void> {
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	if (await wizard.isVisible({ timeout: 3_000 }).catch(() => false)) {
		await wizard.getByRole('button', { name: 'Cancel' }).click()
		await wizard.waitFor({ state: 'hidden', timeout: 5_000 })
	}
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible().catch(() => false)) {
		await support.getByRole('button', { name: 'Close' }).click()
		await support.waitFor({ state: 'hidden', timeout: 5_000 })
	}
}

test.describe.configure({ mode: 'serial' })

test.describe('the kvk example set on the Tables page', () => {
	let api: APIRequestContext
	let installedHere = false
	let registerId = ''
	let schemaId = ''

	test.beforeAll(async () => {
		test.setTimeout(180_000)
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		if (
			(await branchesNumbered(api, BRANCH)).length === 0
			&& occ('openregister:example-set:install kvk') !== null
		) {
			installedHere = true
		}
		const branch = (await branchesNumbered(api, BRANCH))[0]
		registerId = String(branch?.['@self']?.register ?? '')
		schemaId = String(branch?.['@self']?.schema ?? '')
	})

	test.afterAll(async () => {
		if (installedHere) {
			occ('openregister:example-set:remove kvk')
		}
		await api?.dispose()
	})

	test('searching the KVK branches for 990000733101 shows Groenwerk at Veenbloemweg 5, 3812ZX Amersfoort', async ({
		page,
	}) => {
		test.skip(
			registerId === '',
			'the kvk example set is not installed and occ is not reachable to install it (set OR_OCC or NC_CONTAINER)',
		)

		await page.goto(
			`/index.php/apps/openregister/tables?register=${registerId}&schema=${schemaId}`,
			{ waitUntil: 'domcontentloaded' },
		)
		await clearDialogs(page)
		await expect(
			page.getByText('KVK (Kamer van Koophandel) / Vestiging'),
		).toBeVisible({ timeout: 30_000 })
		const rows = page.locator('table tbody tr')
		// The set holds ten branches: the unsearched list shows more than the one asked for.
		await expect.poll(() => rows.count(), { timeout: 30_000 }).toBeGreaterThan(1)

		await page.getByPlaceholder('Type to search...').fill(BRANCH)

		await expect(rows).toHaveCount(1, { timeout: 30_000 })
		const row = rows.first()
		await expect(row).toContainText(BRANCH)
		await expect(row).toContainText('Groenwerk Van Dijk B.V.')
		const visiting = row
			.locator('td')
			.filter({ hasText: '"type":"bezoekadres"' })
		await expect(visiting).toHaveCount(1)
		await expect(visiting).toContainText('"straatnaam":"Veenbloemweg"')
		await expect(visiting).toContainText('"huisnummer":5')
		await expect(visiting).toContainText('"postcode":"3812ZX"')
		await expect(visiting).toContainText('"plaats":"Amersfoort"')
	})
})
