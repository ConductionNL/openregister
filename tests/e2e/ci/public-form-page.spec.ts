import type { APIRequestContext, Browser } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A VISITOR WITHOUT AN ACCOUNT FILLS IN A PUBLIC FORM.
 *
 * form-and-journey-registry (openspec/specs/form-and-journey-registry/spec.md),
 * its two scenarios that happen on the public form page
 * (/apps/openregister/forms/{formId}, PublicFormPage.vue): an anonymous form
 * is shown, filled in and sent, and lands as a record; a form whose access is
 * not anonymous is not shown and writes nothing.
 *
 * The visitor is a browser context with no session AND no Authorization
 * header (the project's admin Basic auth would otherwise sign every request).
 *
 * HERMETIC: the suite makes its own register, schemas and forms, and removes
 * the register afterwards.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'

let admin: APIRequestContext
let registerId = ''
let meldingSchemaId = ''
let openFormId = ''
let closedFormId = ''
const OTHER_TITLE = `Losliggende stoeptegel Kerkstraat ${RUN}`

/** The uuid an object create answers with, whichever shape it uses. */
function uuidOf(body: Record<string, unknown>): string {
	const self = (body['@self'] ?? {}) as Record<string, unknown>
	return String(self.id ?? body.id ?? body.uuid)
}

/** Create a schema in the test register and return its id. */
async function schema(data: Record<string, unknown>): Promise<string> {
	const res = await admin.post(`${API}/schemas`, {
		data: { description: 'e2e', ...data },
	})
	expect(res.ok(), `schema create failed: ${await res.text()}`).toBeTruthy()
	const id = String((await res.json()).id)
	const reg = await admin.get(`${API}/registers/${registerId}`)
	const schemas: Array<string | number> = ((await reg.json()).schemas ?? []).map(
		(one: unknown) =>
			typeof one === 'object' && one !== null
				? (one as { id: string }).id
				: one,
	)
	const put = await admin.put(`${API}/registers/${registerId}`, {
		data: { schemas: [...schemas, id] },
	})
	expect(put.ok(), `register attach failed: ${await put.text()}`).toBeTruthy()
	return id
}

/** The melding records, read as admin. */
async function meldingen(): Promise<Array<Record<string, any>>> {
	const res = await admin.get(`${API}/objects/${registerId}/${meldingSchemaId}`, {
		params: { _limit: '100' },
	})
	expect(res.ok(), await res.text()).toBe(true)
	return (await res.json()).results ?? []
}

/** A browser page with no session and no credentials at all. */
async function visitorPage(browser: Browser) {
	const context = await browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {},
		viewport: { width: 1280, height: 1000 },
	})
	return { context, page: await context.newPage() }
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('the public form page', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e public form ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		meldingSchemaId = await schema({
			title: `e2e melding ${RUN}`,
			required: ['onderwerp'],
			authorization: {
				read: ['authenticated'],
				create: ['public'],
				update: ['authenticated'],
				delete: ['authenticated'],
			},
			properties: {
				onderwerp: {
					type: 'string',
					title: 'Wat is er aan de hand',
					maxLength: 200,
				},
				locatie: { type: 'string', title: 'Waar' },
			},
		})
		const formSchemaId = await schema({
			title: `e2e form ${RUN}`,
			properties: {
				title: { type: 'string' },
				status: { type: 'string' },
				access: { type: 'string' },
				destination: { type: 'object' },
			},
		})
		const form = async (body: Record<string, unknown>): Promise<string> => {
			const res = await admin.post(
				`${API}/objects/${registerId}/${formSchemaId}`,
				{
					data: {
						status: 'published',
						destination: {
							register: registerId,
							schema: meldingSchemaId,
						},
						...body,
					},
				},
			)
			expect(res.ok(), `form create failed: ${await res.text()}`).toBeTruthy()
			return uuidOf(await res.json())
		}
		openFormId = await form({
			title: `Melding openbare ruimte ${RUN}`,
			access: 'anonymous',
		})
		closedFormId = await form({
			title: `Melding voor medewerkers ${RUN}`,
			access: 'authenticated',
		})

		// Another resident's report, which the visitor must never see.
		const other = await admin.post(
			`${API}/objects/${registerId}/${meldingSchemaId}`,
			{
				data: { onderwerp: OTHER_TITLE, locatie: 'Kerkstraat 4' },
			},
		)
		expect(other.ok(), await other.text()).toBe(true)
	})

	test.afterAll(async () => {
		if (registerId !== '') {
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		}
		await admin.dispose()
	})

	/**
	 * @e2e form-and-journey-registry::a-resident-reports-a-broken-lamp-post
	 */
	test('a visitor without an account fills in the anonymous form and sees a confirmation, and the report is a record', async ({
		browser,
	}) => {
		const before = await meldingen()
		const { context, page } = await visitorPage(browser)
		try {
			const response = await page.goto(
				`/index.php/apps/openregister/forms/${openFormId}`,
				{ waitUntil: 'domcontentloaded' },
			)
			expect(response?.status()).toBe(200)
			await expect(
				page.getByText(`Melding openbare ruimte ${RUN}`).first(),
			).toBeVisible({ timeout: 30_000 })

			await page
				.getByLabel(/Wat is er aan de hand/)
				.fill(`Lantaarnpaal brandt niet ${RUN}`)
			await page.getByLabel(/Waar/).fill('Lindelaan 12')
			await page
				.getByRole('button', {
					name: /^(Submit|Send|Verzenden|Versturen)$/i,
				})
				.click()

			await expect(page.getByText('Thank you, it was added.')).toBeVisible({
				timeout: 30_000,
			})
			// No other record reaches the visitor.
			await expect(page.getByText(OTHER_TITLE)).toHaveCount(0)
			await expect(page.locator('body')).not.toContainText('Kerkstraat 4')
		} finally {
			await context.close()
		}

		const after = await meldingen()
		expect(after).toHaveLength(before.length + 1)
		const made = after.find(
			(one) => one.onderwerp === `Lantaarnpaal brandt niet ${RUN}`,
		)
		expect(made, JSON.stringify(after)).toBeTruthy()
		expect(made?.locatie).toBe('Lindelaan 12')
	})

	/**
	 * @e2e form-and-journey-registry::a-form-that-needs-an-account-stays-closed
	 */
	test('a form whose access is not anonymous is not shown to a visitor and writes nothing', async ({
		browser,
	}) => {
		const before = await meldingen()
		const { context, page } = await visitorPage(browser)
		try {
			const response = await page.goto(
				`/index.php/apps/openregister/forms/${closedFormId}`,
				{ waitUntil: 'domcontentloaded' },
			)
			expect(response?.status()).toBe(404)
			await expect(page.getByText('Not available')).toBeVisible({
				timeout: 30_000,
			})
			await expect(
				page.getByText(`Melding voor medewerkers ${RUN}`),
			).toHaveCount(0)
			await expect(page.getByLabel(/Wat is er aan de hand/)).toHaveCount(0)
			await expect(
				page.getByRole('button', {
					name: /^(Submit|Send|Verzenden|Versturen)$/i,
				}),
			).toHaveCount(0)
		} finally {
			await context.close()
		}
		expect(await meldingen()).toHaveLength(before.length)
	})
})
