import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Duplicate Candidates view writes nothing by itself: a row offers one
 * action, Merge, which opens the merge wizard on a preview. Nothing is
 * written until the steward confirms in that wizard (mdm-merge).
 *
 * @e2e mdm-frontend::no-merge-or-write-action-is-present
 * @e2e mdm-merge::preview-is-reachable-and-read-only
 *
 * HERMETIC BY CONSTRUCTION. It creates its own register, schema and the two
 * objects of one duplicate pair, and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const REGISTER_SLUG = `mdm-preview-${RUN}`
const SCHEMA_SLUG = `mdm-preview-person-${RUN}`

/** The uuid of an object as the object API answers it. */
function uuidOf(body: Record<string, any>): string {
	return String(body['@self']?.id ?? body.id ?? body.uuid)
}

test.describe('the duplicate candidates view writes nothing by itself', () => {
	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	const objects: string[] = []

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Person ${RUN}`,
				slug: SCHEMA_SLUG,
				properties: { email: { type: 'string' }, name: { type: 'string' } },
				configuration: {
					'x-openregister-dedup': {
						matchRules: [
							{ field: 'email', method: 'exact' },
							{ field: 'name', method: 'normalized' },
						],
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBeLessThan(300)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `MDM preview ${RUN}`,
				slug: REGISTER_SLUG,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = String((await register.json()).id)

		for (const name of ['Anna de Vries', 'anna  de vries']) {
			const created = await admin.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{
					data: { email: `anna-${RUN}@example.org`, name },
				},
			)
			expect(created.status(), await created.text()).toBeLessThan(300)
			objects.push(uuidOf(await created.json()))
		}
	})

	test.afterAll(async () => {
		if (!admin) {
			return
		}
		for (const uuid of objects) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.dispose()
	})

	test('a row offers only Merge, and Merge opens a preview that writes nothing', async ({
		page,
	}) => {
		const writes: string[] = []
		page.on('request', (req) => {
			const url = new URL(req.url()).pathname
			const isWrite = ['POST', 'PUT', 'PATCH', 'DELETE'].includes(req.method())
			// The preview is a POST that computes and stores nothing; every other write counts.
			if (
				isWrite
				&& url.includes('/apps/openregister/api/')
				&& !/\/merge\/preview$/.test(url)
			) {
				writes.push(`${req.method()} ${url}`)
			}
		})

		await page.goto(
			`${APP}/duplicates?register=${REGISTER_SLUG}&schema=${SCHEMA_SLUG}`,
			{
				waitUntil: 'domcontentloaded',
			},
		)
		const modal = page.locator('[data-testid="cn-modal"]')
		if ((await modal.count()) > 0) {
			await modal.first().getByRole('button', { name: 'Close' }).click()
		}

		const row = page.locator('[data-testid="mdm-duplicate-row"]')
		await expect(row).toHaveCount(1, { timeout: 20_000 })

		// The only control in the table is the Merge launcher; no delete or edit anywhere on the view.
		const tableButtons = await page
			.locator('table.duplicatesTable button')
			.allInnerTexts()
		expect(tableButtons.map((t) => t.trim())).toEqual(['Merge'])
		await expect(
			page
				.locator('#app-content-vue, .app-content')
				.first()
				.getByRole('button', { name: /delete|remove|edit/i }),
		).toHaveCount(0)

		const previewed = page.waitForResponse((res) =>
			/\/merge\/preview$/.test(new URL(res.url()).pathname),
		)
		await row.getByTestId('mdm-merge-launch').click()
		expect((await previewed).status()).toBe(200)

		const wizard = page.getByRole('dialog', { name: 'Merge objects' })
		await expect(wizard).toBeVisible()
		await expect(
			wizard.getByText(
				'This is a preview only. No object or merge operation is written until you confirm.',
			),
		).toBeVisible()
		// Writing needs a reason and a confirmation inside the wizard; until then it cannot.
		await expect(
			wizard.getByRole('button', { name: 'Confirm merge' }),
		).toBeDisabled()

		await wizard.getByRole('button', { name: 'Cancel' }).click()
		await expect(wizard).toBeHidden()

		expect(writes).toEqual([])
		for (const uuid of objects) {
			const res = await admin.get(
				`${API}/objects/${registerId}/${schemaId}/${uuid}`,
			)
			expect(res.status(), `${uuid} is still there`).toBe(200)
		}
	})
})
