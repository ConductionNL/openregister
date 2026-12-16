import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Linking an existing contact to a record with a role.
 *
 * @e2e integration-contacts::link-with-role-workflow
 *
 * Real stack, no stubs: a schema that lists `contacts` in its linkedTypes and
 * names its roles (configuration.linkRoles: Applicants, Handlers, Advisors,
 * Other). Jan is written to the administrator's address book by linking him to
 * a second record ("Bron"), so he exists in Contacts but not on the record
 * under test. On that record's Contacts tab the user opens Link contact,
 * searches Jan, picks the role Advisors and links him: the tab shows him in an
 * "Advisors" section, and the record's contact read stores role `advisor`.
 *
 * Needs the Contacts app (tests/e2e/ci/seed.sh installs it). The vCard and the
 * register are removed afterwards.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const JAN = `Jan ${RUN}`

let api: APIRequestContext
let schemaId = ''
let schemaSlug = ''
let registerId = ''
let registerSlug = ''
let objectUuid = ''
let sourceUuid = ''
let vcardUri = ''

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

test.describe('link a contact to a record with a role', () => {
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
				title: `Vergunning ${RUN}`,
				slug: `vergunning-${RUN}`,
				properties: { titel: { type: 'string' } },
				configuration: {
					linkedTypes: ['contacts'],
					linkRoles: [
						{ key: 'applicant', label: 'Applicants' },
						{ key: 'handler', label: 'Handlers' },
						{ key: 'advisor', label: 'Advisors' },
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
				title: `Vergunningen ${RUN}`,
				slug: `vergunningen-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		for (const titel of ['Dakkapel', 'Bron']) {
			const object = await api.post(
				`${API}/objects/${registerSlug}/${schemaSlug}`,
				{ data: { titel } },
			)
			expect(object.ok(), `object create: ${object.status()}`).toBeTruthy()
			const body = await object.json()
			const uuid = body.id ?? body['@self']?.id
			if (titel === 'Dakkapel') {
				objectUuid = uuid
			} else {
				sourceUuid = uuid
			}
		}

		// Jan in the address book, through another record, so the picker finds him.
		const made = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}/${sourceUuid}/contacts/new`,
			{
				data: {
					displayName: JAN,
					email: `jan-${RUN}@example.org`,
					role: 'applicant',
				},
			},
		)
		expect(made.status(), `contact create: ${await made.text()}`).toBe(201)
		vcardUri = (await made.json()).contactUri ?? ''
	})

	test.afterAll(async () => {
		if (vcardUri) {
			const books = await api
				.fetch(`/remote.php/dav/addressbooks/users/${ADMIN}/`, {
					method: 'PROPFIND',
					headers: { Depth: '1' },
				})
				.catch(() => null)
			const hrefs = books
				? [
						...(await books.text()).matchAll(
							/<d:href>([^<]+)<\/d:href>/g,
						),
					].map((m) => m[1])
				: []
			for (const href of hrefs) {
				await api.delete(`${href}${vcardUri}`).catch(() => {})
			}
		}
		for (const uuid of [objectUuid, sourceUuid]) {
			if (uuid) {
				await api
					.delete(`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}`)
					.catch(() => {})
			}
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		await api?.dispose()
	})

	test('a contact linked as advisor is stored with that role and shows under Advisors', async ({
		page,
	}) => {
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

		const tab = page.locator('.cn-contacts-tab')
		await expect(tab.getByText('No contacts linked')).toBeVisible({
			timeout: 20_000,
		})
		await tab.getByRole('button', { name: 'Link contact' }).first().click()

		const picker = page.locator('.cn-contact-picker')
		await expect(picker).toBeVisible()
		await picker.getByLabel('Search contacts').fill(JAN)
		const row = picker
			.getByTestId('cn-contact-picker-row')
			.filter({ hasText: JAN })
			.first()
		await expect(row).toBeVisible({ timeout: 20_000 })
		await row.click()

		await picker.getByTestId('cn-contact-picker-role').click()
		await page.getByRole('option', { name: 'Advisors', exact: true }).click()

		const linked = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& new URL(r.url()).pathname.endsWith(`/${objectUuid}/contacts`),
		)
		await page.getByRole('button', { name: 'Link contact' }).last().click()
		expect((await linked).ok(), 'the link POST was refused').toBeTruthy()

		// THEN Jan shows in an Advisors section, and only there.
		const advisors = page.locator('.cn-contacts-tab__group', {
			has: page.locator('.cn-contacts-tab__group-title', {
				hasText: /^\s*Advisors\b/,
			}),
		})
		await expect(advisors).toHaveCount(1, { timeout: 20_000 })
		await expect(advisors).toContainText(JAN)
		await expect(page.locator('.cn-contacts-tab__group')).toHaveCount(1)

		// AND the link stores role advisor.
		const read = await api.get(
			`${API}/objects/${registerSlug}/${schemaSlug}/${objectUuid}/contacts`,
		)
		expect(read.ok(), `contacts read: ${read.status()}`).toBeTruthy()
		const body = await read.json()
		const rows: Array<{
			displayName?: string
			role?: string
			addressbookId?: number | null
			contactUri?: string | null
		}> = body.results ?? body.contacts ?? (Array.isArray(body) ? body : [])
		const jan = rows.find((r) => r.displayName === JAN)
		expect(
			jan,
			`Jan not in the record's contacts: ${JSON.stringify(body)}`,
		).toBeTruthy()
		expect(jan?.role).toBe('advisor')
		// AND the link points at Jan's stored card, so the record can read it back.
		expect(
			jan?.addressbookId,
			`no address book on the link: ${JSON.stringify(jan)}`,
		).toBeTruthy()
		expect(
			jan?.contactUri,
			`no card uri on the link: ${JSON.stringify(jan)}`,
		).toMatch(/\.vcf$/)
	})
})
