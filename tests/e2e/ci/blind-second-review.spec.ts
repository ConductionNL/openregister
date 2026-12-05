/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A BLIND SECOND REVIEW — end to end.
 *
 * openspec/changes/reviewer-owns-their-decisions task 2.2. A schema declares
 * `x-openregister-review` with `ownership: decider` and `hideOthers: true`.
 * One reviewer decides four of ten detections in a document of an object of
 * that schema. A second reviewer then reads the same ten detections: the four
 * decided ones come back as `decision: "hidden"` without their ground, and the
 * entity page shows them as "Decided by another reviewer" while the six
 * undecided ones carry no such mark.
 *
 * HERMETIC BY CONSTRUCTION. Detection uses the built-in regex method with the
 * Dutch pattern set (no Presidio, no LLM). Every BSN is random and passes the
 * eleven test, so the run shares no entity with any other run. afterAll
 * deletes the object, register, schema, users and group and puts the file
 * settings back as they were read.
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const PAGE = '/index.php/apps/openregister'

/** A short unique suffix so parallel runs never collide. */
const RUN = Date.now().toString(36) + Math.random().toString(36).slice(2, 8)
const GROUP = `or-blind-${RUN}`
const FIRST = `or-blind-a-${RUN}`
const SECOND = `or-blind-b-${RUN}`
const PASS = `Rv!${RUN}-Zq9-${Math.random().toString(36).slice(2)}`

/**
 * A random BSN that passes the eleven test.
 *
 * @return Nine digits
 */
function bsn(): string {
	for (;;) {
		const d = Array.from({ length: 8 }, () => Math.floor(Math.random() * 10))
		d[0] = 1 + Math.floor(Math.random() * 9)
		const last = d.reduce((sum, v, i) => sum + v * (9 - i), 0) % 11
		if (last < 10) {
			return d.join('') + last
		}
	}
}

const NUMBERS = Array.from({ length: 10 }, () => bsn())

type Relation = { id: number, decision: string | null, bases: string[] | null, skipAnonymization: boolean | null }

let admin: APIRequestContext
let first: APIRequestContext
let second: APIRequestContext
let settingsBefore: Record<string, unknown> = {}
let registerId = 0
let schemaId = 0
let objectId = ''
const entityIds: Record<string, number> = {}

/**
 * An API context signed in as one user.
 *
 * @param user The user id
 * @param password The password
 * @return The request context
 */
async function contextFor(user: string, password: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		httpCredentials: { username: user, password, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
}

/**
 * The relations of one entity as a reader sees them.
 *
 * @param reader The reader's context
 * @param entityId The entity id
 * @return The relations
 */
async function relationsOf(reader: APIRequestContext, entityId: number): Promise<Relation[]> {
	const response = await reader.get(`${API}/entities/${entityId}`)
	expect(response.status(), `reading entity ${entityId} failed: ${await response.text()}`).toBe(200)
	return (await response.json()).relations as Relation[]
}

test.describe.serial('a second reviewer sees decided detections without their ground (reviewer-owns-their-decisions 2.2)', () => {
	test.use({
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${SECOND}:${PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})

	test.beforeAll(async () => {
		test.setTimeout(180_000)
		admin = await contextFor(ADMIN, ADMIN_PASS)

		expect((await admin.post('/ocs/v2.php/cloud/groups?format=json', { data: { groupid: GROUP } })).ok()).toBeTruthy()
		for (const user of [FIRST, SECOND]) {
			const made = await admin.post('/ocs/v2.php/cloud/users?format=json', { data: { userid: user, password: PASS, groups: [GROUP] } })
			expect(made.ok(), `creating ${user} failed: ${await made.text()}`).toBeTruthy()
		}
		first = await contextFor(FIRST, PASS)
		second = await contextFor(SECOND, PASS)

		// A save replaces the file settings, so send the whole set back with only recognition changed.
		const stored = await admin.get(`${API}/settings/files`)
		expect(stored.status()).toBe(200)
		settingsBefore = await stored.json()
		delete settingsBefore.documentStore
		delete settingsBefore.openAnonymiserPasswordSet
		const on = await admin.patch(`${API}/settings/files`, {
			data: { ...settingsBefore, entityRecognitionEnabled: true, entityRecognitionMethod: 'regex', entityPatternSets: ['nl'] },
		})
		expect(on.status(), `turning recognition on failed: ${await on.text()}`).toBe(200)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Blind review ${RUN}`,
				slug: `blind-review-${RUN}`,
				properties: { titel: { type: 'string' } },
				authorization: { read: [GROUP], update: [GROUP] },
				configuration: { 'x-openregister-review': { ownership: 'decider', hideOthers: true } },
			},
		})
		expect(schema.ok(), `schema create failed: ${await schema.text()}`).toBeTruthy()
		schemaId = (await schema.json()).id

		const register = await admin.post(`${API}/registers`, {
			data: { title: `Blind review ${RUN}`, slug: `blind-review-reg-${RUN}`, schemas: [schemaId] },
		})
		expect(register.ok(), `register create failed: ${await register.text()}`).toBeTruthy()
		registerId = (await register.json()).id

		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, { data: { titel: 'Verzoek' } })
		expect(object.ok(), `object create failed: ${await object.text()}`).toBeTruthy()
		const created = await object.json()
		objectId = created.id ?? created['@self']?.id

		const lines = NUMBERS.map((n, i) => `Betrokkene ${i + 1} heeft burgerservicenummer ${n}.`).join('\n')
		const file = await admin.post(`${API}/objects/${registerId}/${schemaId}/${objectId}/files`, {
			data: { name: `blind-${RUN}.txt`, content: lines },
		})
		expect(file.ok(), `file upload failed: ${await file.text()}`).toBeTruthy()
		const fileId = (await file.json()).id
		const extracted = await admin.post(`${API}/files/${fileId}/extract`)
		expect(extracted.ok(), `extraction failed: ${await extracted.text()}`).toBeTruthy()

		for (const n of NUMBERS) {
			const found = await admin.get(`${API}/entities?type=SSN&search=${n}&limit=50`)
			expect(found.status()).toBe(200)
			const match = ((await found.json()).data as Array<{ id: number, value: string }>).filter((e) => e.value === n)
			expect(match, `no single entity holds ${n}`).toHaveLength(1)
			entityIds[n] = match[0].id
		}

		// The first reviewer decides four of the ten.
		for (const n of NUMBERS.slice(0, 4)) {
			const [relation] = await relationsOf(first, entityIds[n])
			const decided = await first.patch(`${API}/entity-relations/${relation.id}`, {
				data: { skipAnonymization: false, bases: ['5.1.2e'], decisionNote: 'Gevoelig' },
			})
			expect(decided.status(), `deciding ${n} failed: ${await decided.text()}`).toBe(200)
		}
	})

	test.afterAll(async () => {
		if (objectId !== '') {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${objectId}`)
		}
		if (registerId !== 0) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== 0) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.patch(`${API}/settings/files`, { data: settingsBefore })
		for (const user of [FIRST, SECOND]) {
			await admin.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
		}
		await admin.delete(`/ocs/v2.php/cloud/groups/${GROUP}?format=json`)
		await Promise.all([admin, first, second].filter(Boolean).map((c) => c.dispose()))
	})

	test('the second reviewer reads ten detections, four decided without their ground', async () => {
		const seen = await Promise.all(NUMBERS.map(async (n) => (await relationsOf(second, entityIds[n]))[0]))
		expect(seen).toHaveLength(10)

		const hidden = seen.filter((r) => r.decision === 'hidden')
		expect(hidden).toHaveLength(4)
		for (const relation of hidden) {
			expect(relation.bases).toBeNull()
			expect(relation.skipAnonymization).toBeNull()
		}
		for (const relation of seen.slice(4)) {
			expect(relation.decision).toBeNull()
		}
	})

	test('the first reviewer still reads their own ground', async () => {
		const [own] = await relationsOf(first, entityIds[NUMBERS[0]])
		expect(own.decision).not.toBe('hidden')
		expect(own.bases).toEqual(['5.1.2e'])
	})

	test('the entity page marks a decided detection and leaves an undecided one alone', async ({ page }) => {
		await page.goto(`${PAGE}/entities/${entityIds[NUMBERS[0]]}`, { waitUntil: 'domcontentloaded' })
		await expect(page.getByTestId('relation-decided-elsewhere')).toHaveCount(1)
		await expect(page.getByTestId('relation-decided-elsewhere')).toHaveText(/Decided by another reviewer|Besloten door een andere beoordelaar/)

		await page.goto(`${PAGE}/entities/${entityIds[NUMBERS[9]]}`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('.relationCard')).toHaveCount(1)
		await expect(page.getByTestId('relation-decided-elsewhere')).toHaveCount(0)
	})
})
