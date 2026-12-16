import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * EACH SCHEMA CARD ON A REGISTER PAGE COUNTS ITS OWN OBJECTS.
 *
 * @e2e register-service-extensions::stats-are-attached-to-expanded-schemas
 *
 * A register holds two schemas; five objects live in the first and none in
 * the second. The register page asks for the register with its schemas
 * expanded and their stats attached, and each schema card shows its own
 * Total objects: 5 on the first, 0 on the second.
 *
 * HERMETIC. It creates its own register, schemas and objects and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1600, height: 1000 },
})
test.describe.configure({ mode: 'serial' })

let admin: APIRequestContext
let registerId = ''
const schemaIds: string[] = []
const titles = [`e2e gevuld ${RUN}`, `e2e leeg ${RUN}`]

test.beforeAll(async () => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
	for (const title of titles) {
		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title,
				description: 'e2e',
				properties: {
					naam: { type: 'string', title: 'Naam', maxLength: 255 },
				},
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaIds.push(String((await sch.json()).id))
	}
	const reg = await admin.post(`${API}/registers`, {
		data: {
			title: `e2e telling ${RUN}`,
			description: 'e2e',
			schemas: schemaIds.map(Number),
		},
	})
	expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
	registerId = String((await reg.json()).id)

	for (let i = 1; i <= 5; i++) {
		const obj = await admin.post(
			`${API}/objects/${registerId}/${schemaIds[0]}`,
			{ data: { naam: `object ${i}` } },
		)
		expect(obj.ok(), `object create failed: ${await obj.text()}`).toBeTruthy()
	}
})

test.afterAll(async () => {
	if (registerId !== '') {
		await admin.delete(`${API}/registers/${registerId}`)
	}
	for (const id of schemaIds) {
		await admin.delete(`${API}/schemas/${id}`)
	}
	await admin.dispose()
})

test("the register page shows 5 objects on the filled schema's card and 0 on the empty one", async ({
	page,
}) => {
	await page.goto(`/index.php/apps/openregister/registers/${registerId}`, {
		waitUntil: 'domcontentloaded',
	})

	const card = (title: string) =>
		page
			.locator('.cardGrid .card')
			.filter({ has: page.locator('h3', { hasText: title }) })
	const total = (title: string) =>
		card(title)
			.locator('.statItem')
			.filter({ hasText: 'Total objects' })
			.locator('.statValue')

	await expect(card(titles[0])).toBeVisible({ timeout: 30_000 })
	await expect(card(titles[1])).toBeVisible()
	await expect(total(titles[0])).toHaveText('5', { timeout: 30_000 })
	await expect(total(titles[1])).toHaveText('0')
})
