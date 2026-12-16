import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * rules-compose-read-transitions-and-time 5.4: an administered validation's
 * message reaches the person saving, verbatim and in their language.
 *
 * The surface is the save response itself, which every client renders: a
 * `refuse` validation answers 422 with the administrator's sentence and the
 * property it concerns; a `warn` validation lets the save through and carries
 * its sentence on `OpenRegister-Warnings` and `@self.warnings`. A Dutch user
 * reads the Dutch sentence, an English user the English one.
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/object-lifecycle/spec.md
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 8)
const PASS = `Regel-${RUN}-wachtwoord!`
const DUTCH = `av-nl-${RUN}`
const ENGLISH = `av-en-${RUN}`

const REASON_NL = 'Geef een reden op voor een spoedaanvraag.'
const REASON_EN = 'Give a reason for an urgent request.'
const PHONE_NL = 'Controleer een telefonische aanvraag bij de aanvrager.'

/** An API context for one account. */
async function as(user: string, password: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
		},
	})
}

test.describe.configure({ mode: 'serial' })

test.describe("an administered validation speaks the administrator's sentence", () => {
	let admin: APIRequestContext
	const users: Record<string, APIRequestContext> = {}
	let registerId = 0
	let schemaId = 0
	const created: string[] = []

	test.beforeAll(async () => {
		admin = await as(ADMIN, ADMIN_PASS)
		for (const [user, language] of [
			[DUTCH, 'nl'],
			[ENGLISH, 'en'],
		]) {
			const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				data: { userid: user, password: PASS },
			})
			expect(made.ok(), await made.text()).toBeTruthy()
			const lang = await admin.put(
				`/ocs/v2.php/cloud/users/${user}?format=json`,
				{ data: { key: 'language', value: language } },
			)
			expect(lang.ok(), await lang.text()).toBeTruthy()
			users[user] = await as(user, PASS)
		}

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `av aanvraag ${RUN}`,
				slug: `av-aanvraag-${RUN}`,
				properties: {
					titel: { type: 'string' },
					spoed: { type: 'boolean' },
					reden: { type: 'string' },
					bron: { type: 'string' },
				},
				authorization: {
					read: ['authenticated'],
					create: ['authenticated'],
					update: ['authenticated'],
				},
				configuration: {
					'x-openregister-validations': {
						spoedreden: {
							condition: {
								and: [
									{ '==': [{ var: 'spoed' }, true] },
									{ '!': [{ var: 'reden' }] },
								],
							},
							severity: 'refuse',
							properties: ['reden'],
							message: { nl: REASON_NL, en: REASON_EN },
						},
						telefonisch: {
							condition: { '==': [{ var: 'bron' }, 'telefoon'] },
							severity: 'warn',
							properties: ['bron'],
							message: {
								nl: PHONE_NL,
								en: 'Check a request made by phone with the applicant.',
							},
						},
					},
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = Number((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: { title: `av ${RUN}`, slug: `av-${RUN}`, schemas: [schemaId] },
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = Number((await register.json()).id)
	})

	test.afterAll(async () => {
		for (const uuid of created) {
			await admin
				.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
				.catch(() => undefined)
		}
		await admin.delete(`${API}/registers/${registerId}`).catch(() => undefined)
		await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		for (const [user, ctx] of Object.entries(users)) {
			await ctx.dispose()
			await admin
				.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
				.catch(() => undefined)
		}
		await admin.dispose()
	})

	test("a refusing validation answers 422 with the sentence, in the reader's language", async () => {
		const objects = `${API}/objects/${registerId}/${schemaId}`

		const dutch = await users[DUTCH].post(objects, {
			data: { titel: 'Spoed zonder reden', spoed: true },
		})
		expect(dutch.status(), await dutch.text()).toBe(422)
		const dutchBody = await dutch.text()
		expect(dutchBody).toContain(REASON_NL)
		expect(dutchBody).toContain('reden')

		const english = await users[ENGLISH].post(objects, {
			data: { titel: 'Urgent without reason', spoed: true },
		})
		expect(english.status(), await english.text()).toBe(422)
		expect(await english.text()).toContain(REASON_EN)

		const list = await admin.get(`${objects}?_limit=50`)
		expect(
			((await list.json()).results ?? []).length,
			'a refused save stored nothing',
		).toBe(0)
	})

	test('the same request with a reason saves', async () => {
		const res = await users[DUTCH].post(
			`${API}/objects/${registerId}/${schemaId}`,
			{ data: { titel: 'Spoed met reden', spoed: true, reden: 'Lekkage' } },
		)
		expect(res.status(), await res.text()).toBe(201)
		created.push((await res.json()).id)
	})

	test('a warning saves and carries its sentence on the response', async () => {
		const res = await users[DUTCH].post(
			`${API}/objects/${registerId}/${schemaId}`,
			{ data: { titel: 'Belde net', bron: 'telefoon' } },
		)
		expect(res.status(), await res.text()).toBe(201)
		const body = await res.json()
		created.push(body.id)

		expect(
			res.headers()['openregister-warnings'] ?? '',
			'the warnings header',
		).toContain(PHONE_NL)
		expect(
			JSON.stringify(body['@self']?.warnings ?? []),
			'@self.warnings',
		).toContain(PHONE_NL)
	})
})
