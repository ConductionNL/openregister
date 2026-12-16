import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Contacts tab of a record groups the people linked to it by role.
 *
 * @e2e integration-contacts::tab-groups-by-role
 *
 * Real stack, no stubs: a schema that lists `contacts` in its linkedTypes, one
 * record, and three people written to the administrator's address book and
 * linked to the record through POST /objects/{register}/{schema}/{id}/contacts/new
 * (Jan as applicant, Piet as handler, Klaas with no role). The schema names
 * its roles (configuration.linkRoles: Applicants, Handlers, Other), and the tab
 * must show those three sections, each holding only its own person.
 *
 * Needs the Contacts app (the provider's requiredApp); tests/e2e/ci/seed.sh
 * installs it. The vCards and the register are removed afterwards.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const PEOPLE = [
	{ name: `Jan ${RUN}`, role: 'applicant' },
	{ name: `Piet ${RUN}`, role: 'handler' },
	{ name: `Klaas ${RUN}`, role: '' },
]

let api: APIRequestContext
let schemaId = ''
let schemaSlug = ''
let registerId = ''
let registerSlug = ''
let objectUuid = ''
const vcards: string[] = []

/** Close any modal (support dialog, setup wizard) that opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	for (let attempt = 0; attempt < 3; attempt++) {
		if ((await page.locator('.modal-mask:visible').count()) === 0) {
			return
		}
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

test.describe('contacts on a record', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
			},
		})

		const apps = await api.get(
			'/ocs/v2.php/cloud/apps?filter=enabled&format=json',
		)
		const enabled: string[] = apps.ok()
			? ((await apps.json()).ocs?.data?.apps ?? [])
			: []
		expect(
			enabled,
			'the Contacts app must be enabled (tests/e2e/ci/seed.sh)',
		).toContain('contacts')

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Aanvraag ${RUN}`,
				slug: `aanvraag-${RUN}`,
				properties: { titel: { type: 'string' } },
				// The tab's section headers are the schema's role vocabulary
				// (party-model linkRoles); the server groups by role key and
				// files a link without a role under `other`.
				configuration: {
					linkedTypes: ['contacts'],
					linkRoles: [
						{ key: 'applicant', label: 'Applicants' },
						{ key: 'handler', label: 'Handlers' },
						{ key: 'other', label: 'Other' },
					],
				},
			},
		})
		expect(
			schema.ok(),
			`schema create: ${schema.status()} ${await schema.text()}`,
		).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaSlug = schemaBody.slug

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Aanvragen ${RUN}`,
				slug: `aanvragen-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		const object = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}`,
			{ data: { titel: 'Dakkapel' } },
		)
		expect(object.ok(), `object create: ${object.status()}`).toBeTruthy()
		const objectBody = await object.json()
		objectUuid = objectBody.id ?? objectBody['@self']?.id

		for (const person of PEOPLE) {
			const linked = await api.post(
				`${API}/objects/${registerSlug}/${schemaSlug}/${objectUuid}/contacts/new`,
				{
					data: {
						displayName: person.name,
						email: `${person.name.split(' ')[0].toLowerCase()}-${RUN}@example.org`,
						role: person.role,
					},
				},
			)
			expect(linked.status(), `contact create: ${await linked.text()}`).toBe(
				201,
			)
			const body = await linked.json()
			if (body.addressbookId && body.contactUri) {
				vcards.push(`${body.addressbookId}|${body.contactUri}`)
			}
		}
	})

	test.afterAll(async () => {
		const books = await api
			.fetch(`/remote.php/dav/addressbooks/users/${ADMIN}/`, {
				method: 'PROPFIND',
				headers: { Depth: '1' },
			})
			.catch(() => null)
		const bookHrefs = books
			? [...(await books.text()).matchAll(/<d:href>([^<]+)<\/d:href>/g)].map(
					(m) => m[1],
				)
			: []
		for (const entry of vcards) {
			const uri = entry.split('|')[1]
			for (const href of bookHrefs) {
				await api.delete(`${href}${uri}`).catch(() => {})
			}
		}
		if (objectUuid) {
			await api
				.delete(`${API}/objects/${registerSlug}/${schemaSlug}/${objectUuid}`)
				.catch(() => {})
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		await api?.dispose()
	})

	test('the Contacts tab groups the linked people by role', async ({ page }) => {
		await page.goto(
			`/index.php/apps/openregister/objects/${registerSlug}/${schemaSlug}/${objectUuid}`,
			{ waitUntil: 'domcontentloaded' },
		)
		const integrations = page.getByRole('tab', {
			name: 'Integrations',
			exact: true,
		})
		await expect(
			integrations,
			'no Integrations tab on the object detail page',
		).toBeVisible({ timeout: 30_000 })
		await expect(async () => {
			await clearDialogs(page)
			await integrations.click()
			await expect(integrations).toHaveAttribute('aria-selected', 'true', {
				timeout: 2_000,
			})
			await expect(
				page.getByTestId('cn-integration-widget-tab-contacts'),
			).toBeVisible({ timeout: 5_000 })
		}).toPass({ timeout: 40_000 })

		await page.getByTestId('cn-integration-widget-tab-contacts').click()
		const groups = page.locator('.cn-contacts-tab__group')
		await expect(groups).toHaveCount(3, { timeout: 20_000 })

		const section = (title: string) =>
			page.locator('.cn-contacts-tab__group', {
				has: page.locator('.cn-contacts-tab__group-title', {
					hasText: new RegExp(`^\\s*${title}\\b`),
				}),
			})
		const expected: Array<[string, string]> = [
			['Applicants', PEOPLE[0].name],
			['Handlers', PEOPLE[1].name],
			['Other', PEOPLE[2].name],
		]
		for (const [title, name] of expected) {
			const group = section(title)
			await expect(group, `no "${title}" section`).toHaveCount(1)
			await expect(group).toContainText(name)
			for (const other of PEOPLE.map((p) => p.name).filter(
				(n) => n !== name,
			)) {
				await expect(group).not.toContainText(other)
			}
		}
	})
})
