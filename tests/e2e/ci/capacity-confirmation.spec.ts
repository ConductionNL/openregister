/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A REVIEWER CONFIRMS THE SUGGESTED CAPACITY OF A PERSON — end to end.
 *
 * openspec/changes/detection-knows-the-person task 2.3 (REQ-DKP-001,
 * REQ-DKP-002). A decision letter is signed "Pieter de Vries, wethouder".
 * The reviewer marks the name as a person; the role word in the same
 * sentence makes OpenRegister suggest `public-office` with source
 * `role-words`. The entity page shows the suggestion and a Confirm capacity
 * control; confirming records the applied capacity, who confirmed it and
 * when, read back through the API.
 *
 * HERMETIC BY CONSTRUCTION. Extraction and the manual mark need no
 * detection backend: the person is marked by hand, which gets the same
 * suggestion detection gives. The spec uploads its own file, and afterAll
 * deletes the file and the marked entity and puts the file settings back.
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const DAV = `/remote.php/dav/files/${encodeURIComponent(ADMIN)}`

const RUN = Math.random().toString(36).slice(2, 10)
const FILE_NAME = `capacity-confirmation-${RUN}.txt`
const PERSON = `Pieter de Vries ${RUN}`
const TEXT = `Besluit op uw verzoek.\nGetekend, ${PERSON}, wethouder van Zuiddrecht.\n`

type Relation = {
	id: number
	capacity?: string | null
	capacitySource?: string | null
	capacityApplied?: string | null
	capacityConfirmedBy?: string | null
	capacityConfirmedAt?: string | null
}

let admin: APIRequestContext
let settingsBefore: Record<string, unknown> = {}
let fileId = 0
let entityId = 0
let relationId = 0

/**
 * The relation this spec marked, read through the API.
 *
 * @return The relation
 */
async function markedRelation(): Promise<Relation> {
	const listed = await admin.get(`${API}/entity-relations?fileId=${fileId}`)
	expect(listed.status(), `listing the relations failed: ${await listed.text()}`).toBe(200)
	const relation = (((await listed.json()).results ?? []) as Relation[]).find((row) => row.id === relationId)
	expect(relation, 'the marked relation is not listed for the file').toBeTruthy()
	return relation as Relation
}

test.describe.serial('a reviewer confirms the suggested capacity of a person (detection-knows-the-person 2.3)', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: { username: ADMIN, password: ADMIN_PASS, send: 'always' },
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})

		// A save replaces the file settings: send the whole set back with only extraction changed.
		const read = await admin.get(`${API}/settings/files`)
		expect(read.status(), `reading the file settings failed: ${await read.text()}`).toBe(200)
		settingsBefore = await read.json()
		delete settingsBefore.documentStore
		delete settingsBefore.openAnonymiserPasswordSet
		const prepared = await admin.patch(`${API}/settings/files`, {
			data: { ...settingsBefore, extractionScope: 'all', extractionMode: 'immediate' },
		})
		expect(prepared.status(), `preparing the file settings failed: ${await prepared.text()}`).toBe(200)
	})

	test.afterAll(async () => {
		if (entityId > 0) {
			await admin.delete(`${API}/entities/${entityId}`)
		}
		await admin.delete(`${DAV}/${FILE_NAME}`)
		await admin.patch(`${API}/settings/files`, { data: settingsBefore })
		await admin.dispose()
	})

	test('a marked person gets the public-office suggestion from the role word', async () => {
		const davPath = `${DAV}/${FILE_NAME}`
		const uploaded = await admin.put(davPath, { data: TEXT, headers: { 'Content-Type': 'text/plain' } })
		expect(uploaded.status(), 'uploading the fixture failed').toBe(201)

		const found = await admin.fetch(davPath, {
			method: 'PROPFIND',
			headers: { Depth: '0', 'Content-Type': 'application/xml' },
			data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
		})
		fileId = Number((/<oc:fileid>(\d+)<\/oc:fileid>/.exec(await found.text()) ?? [])[1] ?? 0)
		expect(fileId, 'the fixture has no file id').toBeGreaterThan(0)

		const extracted = await admin.post(`${API}/files/${fileId}/extract`)
		expect(extracted.status(), `extraction failed: ${await extracted.text()}`).toBe(200)

		const marked = await admin.post(`${API}/files/${fileId}/manual-entities`, {
			data: { value: PERSON, type: 'PERSON' },
		})
		expect(marked.status(), `marking the person failed: ${await marked.text()}`).toBeLessThan(300)
		const body = await marked.json()
		entityId = Number(body.entity?.id ?? 0)
		relationId = Number(body.relations?.[0]?.id ?? 0)
		expect(entityId, 'the mark returned no entity').toBeGreaterThan(0)
		expect(relationId, 'the mark found the name nowhere in the file').toBeGreaterThan(0)

		const relation = await markedRelation()
		expect(relation.capacity).toBe('public-office')
		expect(relation.capacitySource).toBe('role-words')
		expect(relation.capacityApplied ?? null).toBeNull()
	})

	test.describe('on the entity page', () => {
		test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })

		test('the reviewer confirms the suggestion and the API records who and when', async ({ page }) => {
			await page.goto(`/index.php/apps/openregister/entities/${entityId}`, { waitUntil: 'domcontentloaded' })

			const capacity = page.getByTestId('relation-capacity')
			await expect(capacity, 'the entity page shows no capacity suggestion').toBeVisible({ timeout: 30_000 })
			await expect(capacity).toHaveText(/(Suggested capacity|Voorgestelde hoedanigheid).*(Public office|Publiek ambt)/)

			const confirmed = page.waitForResponse(
				(response) => response.request().method() === 'PATCH'
					&& new URL(response.url()).pathname.endsWith(`/entity-relations/${relationId}`),
				{ timeout: 15_000 },
			)
			await page.getByTestId('relation-confirm-capacity').click()
			expect((await confirmed).status(), 'confirming the capacity failed').toBeLessThan(300)

			await expect(capacity).toHaveText(/(Confirmed capacity|Bevestigde hoedanigheid).*(Public office|Publiek ambt)/)
			await expect(page.getByTestId('relation-confirm-capacity')).toHaveCount(0)

			const relation = await markedRelation()
			expect(relation.capacityApplied).toBe('public-office')
			expect(relation.capacitySource).toBe('role-words')
			expect(relation.capacityConfirmedBy).toBe(ADMIN)
			expect(relation.capacityConfirmedAt, 'the confirmation has no moment').toBeTruthy()
		})
	})
})
