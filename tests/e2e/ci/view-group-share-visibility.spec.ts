/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SAVED VIEWS — a view shared with a group reaches the group's members and
 * nobody else (openspec/specs/saved-search-views, requirement "A view can be
 * shared with groups in read or write mode").
 *
 * @e2e saved-search-views::a-department-sees-its-view-with-its-columns
 * @e2e saved-search-views::a-non-member-does-not-see-it
 *
 * Hermetic: its own schema, register, group, two accounts and view, removed
 * in afterAll.
 */
import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Page,
} from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const VIEWS = `${API}/v1/views`
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const SCHEMA_TITLE = `Verzoeken ${RUN}`
const REGISTER_TITLE = `Verzoekenregister ${RUN}`
const MEMBER = `member${RUN}`
const OUTSIDER = `outsider${RUN}`
const PASS = `Rd-${RUN}-4711-xQ`
const GROUP = `handhaving${RUN}`
const RECORD = `Verzoek ${RUN}`

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const views: string[] = []

/** Create a view over the API and remember it for cleanup. */
async function seedView(
	name: string,
	isPublic: boolean,
	extra: Record<string, unknown> = {},
): Promise<string> {
	const res = await api.post(VIEWS, {
		data: {
			name,
			isPublic,
			isDefault: false,
			query: {
				registers: [Number(registerId)],
				schemas: [Number(schemaId)],
				searchTerms: [],
				facetFilters: {},
				enabledFacets: {},
			},
			...extra,
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const id = String((body.view ?? body).id)
	views.push(id)
	return id
}

/** Open the Tables page as the given account and show the sidebar's Views tab. */
async function openViewsTab(
	browser: Browser,
	user: string,
): Promise<{ context: BrowserContext; page: Page }> {
	// A fresh browser session: the project's default Basic-auth header and admin storage state would log the page in as admin.
	const context = await browser.newContext({
		baseURL: BASE,
		viewport: { width: 1600, height: 1000 },
		extraHTTPHeaders: {},
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.locator('input[name="user"]').fill(user)
	await page.locator('input[name="password"]').fill(PASS)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL((url) => !url.pathname.includes('/login'))
	await page.goto('/index.php/apps/openregister/tables')
	for (const [testId, button] of [
		['cn-wizard-dialog', 'Cancel'],
		['cn-support-dialog', 'Close'],
	]) {
		const dialog = page.locator(`[data-testid-modal="${testId}"]`)
		if (
			await dialog.waitFor({ state: 'visible', timeout: 3_000 }).then(
				() => true,
				() => false,
			)
		) {
			await dialog.getByRole('button', { name: button }).click()
			await dialog.waitFor({ state: 'hidden' })
		}
	}
	await page.getByRole('tab', { name: 'Views' }).click()
	return { context, page }
}

test.describe.configure({ mode: 'serial' })

test.describe('a view shared with a group reaches its members only', () => {
	test.setTimeout(120_000)

	const sharedName = `Handhaving ${RUN}`
	const publicName = `Openbaar ${RUN}`
	let sharedId = ''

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
				title: SCHEMA_TITLE,
				slug: `verzoeken-${RUN}`,
				properties: {
					title: { type: 'string', title: 'Title' },
					status: {
						type: 'string',
						title: 'Status',
						enum: ['nieuw', 'open'],
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `verzoekenregister-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const group = await api.post('/ocs/v2.php/cloud/groups?format=json', {
			form: { groupid: GROUP },
		})
		expect(group.ok(), await group.text()).toBeTruthy()
		for (const userid of [MEMBER, OUTSIDER]) {
			const user = await api.post('/ocs/v2.php/cloud/users?format=json', {
				form: { userid, password: PASS },
			})
			expect(user.ok(), await user.text()).toBeTruthy()
		}
		const join = await api.post(
			`/ocs/v2.php/cloud/users/${MEMBER}/groups?format=json`,
			{ form: { groupid: GROUP } },
		)
		expect(join.ok(), await join.text()).toBeTruthy()

		sharedId = await seedView(sharedName, false, {
			sharedWith: [{ group: GROUP, mode: 'read' }],
			presentation: { viewType: 'table', columns: ['title'] },
		})
		await seedView(publicName, true)
	})

	test.afterAll(async () => {
		for (const id of views) await api.delete(`${VIEWS}/${id}`)
		if (registerId !== '') await api.delete(`${API}/registers/${registerId}`)
		if (schemaId !== '') await api.delete(`${API}/schemas/${schemaId}`)
		for (const userid of [MEMBER, OUTSIDER])
			await api.delete(`/ocs/v2.php/cloud/users/${userid}`)
		await api.delete(`/ocs/v2.php/cloud/groups/${GROUP}`)
		await api.dispose()
	})

	test('a member of the group sees the shared view with read access and its columns', async ({
		browser,
	}) => {
		// @e2e saved-search-views::a-department-sees-its-view-with-its-columns
		const { context, page } = await openViewsTab(browser, MEMBER)
		try {
			await expect(
				page.locator('.viewRow', { hasText: sharedName }),
			).toBeVisible()
			const listed = await page.evaluate(async (url) => {
				const res = await fetch(url, {
					headers: {
						Accept: 'application/json',
						'OCS-APIRequest': 'true',
					},
				})
				return res.json()
			}, `${VIEWS}`)
			const row = (listed.results ?? listed).find(
				(v: Record<string, any>) => String(v.id) === sharedId,
			)
			expect(row, 'the shared view is in the member list').toBeTruthy()
			expect(row['@self']?.access ?? row.access).toBe('read')
			expect(row.presentation?.columns).toEqual(['title'])
		} finally {
			await context.close()
		}
	})

	test('a user in none of the shared groups does not see the view', async ({
		browser,
	}) => {
		// @e2e saved-search-views::a-non-member-does-not-see-it
		const { context, page } = await openViewsTab(browser, OUTSIDER)
		try {
			// the public view proves the list loaded for this account
			await expect(
				page.locator('.viewRow', { hasText: publicName }),
			).toBeVisible()
			await expect(
				page.locator('.viewRow', { hasText: sharedName }),
			).toHaveCount(0)
		} finally {
			await context.close()
		}
	})
})
