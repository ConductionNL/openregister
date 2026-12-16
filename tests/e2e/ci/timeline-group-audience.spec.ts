import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * NAMED GROUPS: a custodian and a handler read the same case.
 *
 * @e2e object-interactions::a-custodian-reads-an-entry-for-the-custodian-group
 * @e2e object-interactions::a-handler-does-not-see-it-nor-count-it
 *
 * A custodian (in `vertrouwenspersonen`) writes a timeline entry and a note for
 * that group on a case both may read and update. The handler, who is not in the
 * group, lists neither, counts neither, cannot open the note's history, finds
 * neither through the timeline search and cannot find the note's text in the
 * notes journal; the custodian sees both everywhere. The handler is the control
 * the other way round: a plain note written by the handler is listed for both,
 * so a filter that hid everything would fail.
 *
 * Hermetic: it creates its own group, users, register, schema and case and
 * removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const GROUP = `e2e-custodians-${RUN}`
const CUSTODIAN = `e2e-custodian-${RUN}`
const HANDLER = `e2e-handler-${RUN}`
const PASS = 'E2e-Group-Pass-123'
const API = '/index.php/apps/openregister/api'
const SECRET_NOTE = `Melder ${RUN} is bekend bij ons`
const SECRET_ENTRY = `Onthulling ${RUN} toegestaan`
const OPEN_NOTE = `Gebeld met de aanvrager ${RUN}`

/** Build an API context authenticated as one user. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/** The messages and total of a list response. */
async function messages(
	ctx: APIRequestContext,
	path: string,
): Promise<{ texts: string[]; total: number }> {
	const response = await ctx.get(path)
	expect(
		response.status(),
		`listing ${path} failed: ${await response.text()}`,
	).toBe(200)
	const body = await response.json()
	const results = (body.results ?? []) as Array<Record<string, unknown>>

	return {
		texts: results.map((r) => String(r.message ?? '')),
		total: Number(body.total ?? results.length),
	}
}

test.describe.configure({ mode: 'serial' })

test.describe('a note and an entry for named groups', () => {
	let admin: APIRequestContext
	let custodian: APIRequestContext
	let handler: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let casePath = ''
	let noteId = 0

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		const group = await admin.post('/ocs/v1.php/cloud/groups?format=json', {
			form: { groupid: GROUP },
		})
		expect(group.ok(), `group: ${await group.text()}`).toBeTruthy()
		for (const user of [CUSTODIAN, HANDLER]) {
			const created = await admin.post('/ocs/v1.php/cloud/users?format=json', {
				form: { userid: user, password: PASS },
			})
			expect(
				created.ok(),
				`user ${user}: ${await created.text()}`,
			).toBeTruthy()
		}
		const member = await admin.post(
			`/ocs/v1.php/cloud/users/${CUSTODIAN}/groups?format=json`,
			{ form: { groupid: GROUP } },
		)
		expect(member.ok(), `membership: ${await member.text()}`).toBeTruthy()

		const register = await admin.post(`${API}/registers`, {
			data: { title: `e2e named groups ${RUN}`, slug: `e2e-ng-${RUN}` },
		})
		expect(register.ok(), `register: ${await register.text()}`).toBeTruthy()
		registerId = String((await register.json()).id)
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e zaak ${RUN}`,
				slug: `e2e-zaak-${RUN}`,
				properties: { title: { type: 'string' } },
				authorization: {
					read: ['authenticated'],
					create: ['authenticated'],
					update: ['authenticated'],
				},
			},
		})
		expect(schema.ok(), `schema: ${await schema.text()}`).toBeTruthy()
		schemaId = String((await schema.json()).id)
		const linked = await admin.put(`${API}/registers/${registerId}`, {
			data: { schemas: [Number(schemaId)] },
		})
		expect(linked.ok(), `link schema: ${await linked.text()}`).toBeTruthy()

		const created = await admin.post(
			`${API}/objects/e2e-ng-${RUN}/e2e-zaak-${RUN}`,
			{ data: { title: 'Melding integriteit' } },
		)
		expect(created.ok(), `case: ${await created.text()}`).toBeTruthy()
		casePath = `${API}/objects/e2e-ng-${RUN}/e2e-zaak-${RUN}/${(await created.json()).id}`

		custodian = await contextFor(CUSTODIAN, PASS)
		handler = await contextFor(HANDLER, PASS)
	})

	test.afterAll(async () => {
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		for (const user of [CUSTODIAN, HANDLER]) {
			await admin.delete(`/ocs/v1.php/cloud/users/${user}?format=json`)
		}
		await admin.delete(`/ocs/v1.php/cloud/groups/${GROUP}?format=json`)
	})

	test('the custodian writes a note and an entry for the group; the handler writes a plain note', async () => {
		const note = await custodian.post(`${casePath}/notes`, {
			data: { message: SECRET_NOTE, audienceGroups: [GROUP] },
		})
		expect(note.status(), await note.text()).toBe(201)
		const written = await note.json()
		expect(written.audienceGroups).toEqual([GROUP])
		noteId = Number(written.id)

		const entry = await custodian.post(`${casePath}/timeline`, {
			data: { message: SECRET_ENTRY, audienceGroups: [GROUP] },
		})
		expect(entry.status(), await entry.text()).toBe(201)

		const open = await handler.post(`${casePath}/notes`, {
			data: { message: OPEN_NOTE },
		})
		expect(open.status(), await open.text()).toBe(201)

		const publicWithGroups = await custodian.post(`${casePath}/notes`, {
			data: { message: 'x', visibility: 'public', audienceGroups: [GROUP] },
		})
		expect(publicWithGroups.status()).toBe(400)
	})

	test('the custodian reads both, everywhere', async () => {
		const notes = await messages(custodian, `${casePath}/notes`)
		expect(notes.texts).toEqual(expect.arrayContaining([SECRET_NOTE, OPEN_NOTE]))

		const timeline = await messages(custodian, `${casePath}/timeline`)
		expect(timeline.texts).toContain(SECRET_ENTRY)

		expect(
			(await custodian.get(`${casePath}/notes/${noteId}/versions`)).status(),
		).toBe(200)

		const search = await custodian.get(
			`${API}/timeline/search?q=${encodeURIComponent(RUN)}`,
		)
		expect(search.status()).toBe(200)
		expect(JSON.stringify(await search.json())).toContain(SECRET_ENTRY)

		const journal = await custodian.get(`${casePath}/notes-journal`)
		expect(journal.status()).toBe(200)
		expect(await journal.text()).toContain(SECRET_NOTE)
	})

	test('the handler sees neither, counts neither and cannot reach the note', async () => {
		const notes = await messages(handler, `${casePath}/notes`)
		expect(notes.texts).toContain(OPEN_NOTE)
		expect(notes.texts).not.toContain(SECRET_NOTE)
		expect(notes.total).toBe(notes.texts.length)

		const timeline = await messages(handler, `${casePath}/timeline`)
		expect(timeline.texts).not.toContain(SECRET_ENTRY)
		expect(timeline.texts.some((text) => text.includes(SECRET_NOTE))).toBe(false)

		expect(
			(await handler.get(`${casePath}/notes/${noteId}/versions`)).status(),
		).toBe(404)
		expect(
			(
				await handler.put(`${casePath}/notes/${noteId}`, {
					data: { message: 'overschreven' },
				})
			).status(),
		).toBe(404)
		expect(
			(
				await handler.post(`${casePath}/notes`, {
					data: { message: 'antwoord', parentId: noteId },
				})
			).status(),
		).toBe(422)
		expect(
			(await handler.post(`${casePath}/notes/${noteId}/lock`)).status(),
		).toBe(404)
		const removed = await handler.delete(`${casePath}/notes/${noteId}`)
		expect(removed.status(), await removed.text()).toBe(404)

		const search = await handler.get(
			`${API}/timeline/search?q=${encodeURIComponent(RUN)}`,
		)
		expect(search.status()).toBe(200)
		const found = JSON.stringify(await search.json())
		expect(found).not.toContain(SECRET_ENTRY)
		expect(found).not.toContain(SECRET_NOTE)

		const journal = await handler.get(`${casePath}/notes-journal`)
		expect(journal.status()).toBe(200)
		const sheet = await journal.text()
		expect(sheet).toContain(OPEN_NOTE)
		expect(sheet).not.toContain(SECRET_NOTE)
	})

	test("the note survived the handler's attempts", async () => {
		const notes = await messages(custodian, `${casePath}/notes`)
		expect(notes.texts).toContain(SECRET_NOTE)
	})

	test('the administrator is not a member either', async () => {
		const notes = await messages(admin, `${casePath}/notes`)
		expect(notes.texts).not.toContain(SECRET_NOTE)
		const timeline = await messages(admin, `${casePath}/timeline`)
		expect(timeline.texts).not.toContain(SECRET_ENTRY)
	})
})
