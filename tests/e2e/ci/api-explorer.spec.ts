/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The API explorer in the app (api-explorer-in-the-app tasks 1.4 and 2.6).
 *
 * 1.4: the GraphQL explorer is bundled with the app. It opens, runs a query
 * against this instance and shows the answer, and NO request leaves the
 * instance while it does (the explorer used to load GraphiQL from unpkg.com).
 *
 * 2.6: a register's API page, reached from the register screen, runs a
 * schema's list operation as the signed-in user, shows the seeded object in
 * the response, and shows the curl sample for that same call.
 *
 * @e2e openspec/specs/graphql-api/spec.md#requirement-req-apix-001-the-api-can-be-tried-from-inside-the-app
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'

/** A unique suffix so a re-run against the same instance never collides. */
const RUN = Math.random().toString(36).slice(2, 10)
const REGISTER_SLUG = `e2e-apix-${RUN}`
const SCHEMA_SLUG = `e2e-apix-item-${RUN}`
const SEEDED_TITLE = `Seeded for the API page ${RUN}`

/** Every request the page makes, to check none leaves the instance. */
function recordRequests(page: Page): string[] {
	const urls: string[] = []
	page.on('request', (req) => urls.push(req.url()))

	return urls
}

/** Close any first-visit modal that would swallow clicks. */
async function dismissBlockingModals(page: Page): Promise<void> {
	const mask = page.locator('.modal-mask:visible')
	for (let attempt = 0; attempt < 3 && (await mask.count()) > 0; attempt++) {
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
}

test.describe.configure({ mode: 'serial' })

test.describe('api-explorer', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 900 } })
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let objectId = ''

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const register = await admin.post(`${API}/registers`, {
			data: { slug: REGISTER_SLUG, title: `e2e API page ${RUN}` },
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = String((await register.json()).id)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				slug: SCHEMA_SLUG,
				title: `e2e API item ${RUN}`,
				properties: { title: { type: 'string' } },
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = String((await schema.json()).id)

		const linked = await admin.put(`${API}/registers/${registerId}`, {
			data: {
				slug: REGISTER_SLUG,
				title: `e2e API page ${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(linked.ok(), await linked.text()).toBeTruthy()

		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: SEEDED_TITLE },
		})
		expect(object.ok(), await object.text()).toBeTruthy()
		const body = await object.json()
		objectId = String(body['@self']?.id ?? body.id)
	})

	test.afterAll(async () => {
		if (objectId !== '') {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
	})

	/**
	 * @e2e graphql-api::the-explorer-works-under-a-strict-policy
	 */
	test('the GraphQL explorer runs a query without a request leaving the instance', async ({
		page,
	}) => {
		const requests = recordRequests(page)

		const response = await page.goto(`${API}/graphql/explorer`, {
			waitUntil: 'domcontentloaded',
		})
		expect(response?.status(), 'the explorer page is served').toBe(200)

		const editor = page.locator('.graphiql-query-editor')
		await expect(editor, 'GraphiQL mounted from the app bundle').toBeVisible({
			timeout: 30_000,
		})

		// Replace whatever the editor starts with by the query, then run it.
		await editor.click()
		await page.keyboard.press('ControlOrMeta+A')
		await page.keyboard.press('Delete')
		await page.keyboard.type('{ __typename }')

		const answered = page.waitForResponse(
			(r) =>
				r.url().includes('/api/graphql')
				&& (r.request().postData() ?? '').includes('__typename'),
		)
		await page.keyboard.press('ControlOrMeta+Enter')
		const graphql = await answered
		expect(graphql.status()).toBe(200)
		expect(await graphql.json()).toMatchObject({ data: { __typename: 'Query' } })

		await expect(
			page.locator('.graphiql-response'),
			'the answer is shown',
		).toContainText('"__typename": "Query"')

		// The recorder saw the page's own traffic, so an empty "outside" list means something.
		expect(requests.some((url) => url.includes('/api/graphql'))).toBe(true)
		const origin = new URL(BASE).origin
		const outside = requests.filter(
			(url) =>
				!url.startsWith(origin)
				&& !url.startsWith('data:')
				&& !url.startsWith('blob:'),
		)
		expect(outside, 'no request left the instance').toEqual([])
	})

	/**
	 * @e2e graphql-api::a-developer-tries-a-call
	 */
	test('the register API page runs the list call and shows its curl sample', async ({
		page,
	}) => {
		await page.goto(`/index.php/apps/openregister/registers/${registerId}`, {
			waitUntil: 'domcontentloaded',
		})
		await dismissBlockingModals(page)

		const action = page.getByTestId('register-api-action')
		await expect(action, 'the register screen offers its API page').toBeVisible({
			timeout: 30_000,
		})
		await action.click()
		await expect(page).toHaveURL(new RegExp(`/registers/${registerId}/api$`))

		const listPath = `/objects/${REGISTER_SLUG}/${SCHEMA_SLUG}`
		const operation = page
			.locator('details.register-api__operation')
			.filter({
				has: page.locator('summary code', { hasText: /^GET$/ }),
			})
			.filter({
				has: page.locator('summary code', {
					hasText: new RegExp(`^${listPath}$`),
				}),
			})
		await expect(operation, 'the schema has a list operation').toHaveCount(1, {
			timeout: 30_000,
		})

		await operation.locator('summary').click()
		await operation.getByRole('button', { name: 'Send request' }).click()

		const result = operation.locator('.register-api__result')
		await expect(result.locator('h4')).toHaveText('Response: 200', {
			timeout: 15_000,
		})
		await expect(
			result.locator('pre'),
			'the seeded object is in the response',
		).toContainText(SEEDED_TITLE)

		const curl = operation.locator('.register-api__samples pre').first()
		await expect(curl).toContainText('curl')
		await expect(curl, 'the sample is for the same call').toContainText(listPath)
	})
})
