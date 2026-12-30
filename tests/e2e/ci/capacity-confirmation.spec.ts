/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A PERSON'S SUGGESTED CAPACITY IS CONFIRMED ON THE ENTITY PAGE (detection-knows-the-person 2.3, REQ-DKP-002).
 *
 * The fixture is a text file in which "Jan Bakker" is named as burgemeester.
 * After text extraction the person is marked by hand (POST manual-entities, the
 * operator path), and the capacity suggester gives the occurrence the suggestion
 * `public-office` from the role word. The entity page shows that suggestion with a
 * Confirm capacity control; confirming it records who confirmed it and when, read
 * back through the API.
 *
 * HERMETIC BY CONSTRUCTION. It uploads its own file and deletes it at the end,
 * and puts the entity recognition setting back as it found it.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const FILE = `capacity-${RUN}.txt`
const PERSON = `Jan Bakker ${RUN.slice(0, 4)}`

test.describe('a suggested capacity', () => {
	let admin: APIRequestContext
	let entityId = 0
	let previous: Record<string, unknown> = {}

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			},
		})
		const settings = await (await admin.get(`${API}/settings/files`)).json()
		previous = {
			entityRecognitionEnabled: settings.entityRecognitionEnabled,
			entityRecognitionMethod: settings.entityRecognitionMethod,
		}
		await admin.patch(`${API}/settings/files`, {
			data: {
				entityRecognitionEnabled: true,
				entityRecognitionMethod: 'regex',
			},
		})

		const put = await admin.put(`/remote.php/dav/files/${ADMIN}/${FILE}`, {
			data: `Het besluit is genomen door burgemeester ${PERSON} op 3 december.`,
		})
		expect([201, 204]).toContain(put.status())
		const propfind = await admin.fetch(
			`/remote.php/dav/files/${ADMIN}/${FILE}`,
			{
				method: 'PROPFIND',
				headers: { Depth: '0', 'Content-Type': 'application/xml' },
				data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
			},
		)
		const fileId = Number((await propfind.text()).match(/<oc:fileid>(\d+)/)?.[1])
		expect(fileId).toBeGreaterThan(0)

		expect(
			(
				await admin.post(`${API}/files/${fileId}/extract`, {
					data: { forceReExtract: true },
				})
			).ok(),
		).toBe(true)
		const marked = await admin.post(`${API}/files/${fileId}/manual-entities`, {
			data: { value: PERSON, type: 'PERSON' },
		})
		expect(marked.ok(), await marked.text()).toBe(true)
		entityId = (await marked.json()).entity.id
	})

	test.afterAll(async () => {
		await admin.delete(`/remote.php/dav/files/${ADMIN}/${FILE}`)
		await admin.patch(`${API}/settings/files`, { data: previous })
		await admin.dispose()
	})

	test('is shown with a confirm control and the confirmation is recorded', async ({
		page,
	}) => {
		const before = (
			await (await admin.get(`${API}/entities/${entityId}`)).json()
		).relations[0]
		expect(before.capacity).toBe('public-office')
		expect(before.capacitySource).toBe('role-words')
		expect(before.capacityConfirmedBy).toBeNull()

		await page.addInitScript(() => {
			window.localStorage.setItem(
				'cn-walkthrough-seen:openregister',
				'999.0.0',
			)
			for (let v = 0; v <= 20; v++) {
				window.localStorage.setItem(
					`cn-setup-wizard-dismissed:openregister:${v}`,
					'1',
				)
			}
		})
		await page.goto(`/index.php/apps/openregister/entities/${entityId}`)
		const confirm = page.getByTestId('relation-confirm-capacity')
		await expect(confirm).toBeVisible({ timeout: 30_000 })
		const patched = page.waitForResponse(
			(res) =>
				/\/entity-relations\/\d+/.test(res.url())
				&& res.request().method() === 'PATCH',
		)
		await confirm.click()
		expect((await patched).ok()).toBe(true)

		const after = (await (await admin.get(`${API}/entities/${entityId}`)).json())
			.relations[0]
		expect(after.capacity).toBe('public-office')
		expect(after.capacityConfirmedBy).toBe(ADMIN)
		expect(after.capacityConfirmedAt).not.toBeNull()
		expect(after.capacityApplied).toBe('public-office')
		expect(
			after.redactionDecision,
			'the capacity policy decides a public office: release',
		).toBe('release')
		expect(
			after.skipAnonymization,
			'a released occurrence is not anonymised',
		).toBe(true)
	})
})
