import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A user follows a record quietly from its page: Follow, then turn
 * notifications off. The browser sends `PUT .../watch` with
 * `{"notify": false}`, the control shows following without notifications, and
 * a reload still shows that.
 *
 * The record is made through the API under run-scoped names and removed
 * afterwards; every THEN is read off the page or off the request the page sent.
 *
 * @e2e object-interactions::a-user-follows-a-record-quietly-from-its-page
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'

test.describe.configure({ mode: 'serial' })

test.describe('following a record from its page', () => {
	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let objectUuid = ''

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
			data: { title: `e2e follow register ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e follow schema ${RUN}`,
				description: 'e2e',
				properties: { key: { type: 'string', title: 'Key', maxLength: 255 } },
				// The switch is offered only on a schema that notifies its followers.
				'x-openregister-notifications': {
					keyChanged: {
						trigger: { type: 'updated' },
						recipients: [{ watchers: true }],
						channels: ['nc-notification'],
						subject: 'The object you follow changed',
					},
				},
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)

		const obj = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { key: `follow-${RUN}` },
		})
		expect(obj.ok(), `object create failed: ${await obj.text()}`).toBeTruthy()
		const body = await obj.json()
		objectUuid = String(body['@self']?.id ?? body.id ?? body.uuid)
		expect(objectUuid, 'no uuid came back from the object create').toBeTruthy()
	})

	test.afterAll(async () => {
		if (objectUuid) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${objectUuid}`)
			await admin.delete(`${API}/deleted/${objectUuid}`)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		await admin.dispose()
	})

	// @e2e object-interactions::a-user-follows-a-record-quietly-from-its-page
	test('Follow then notifications off sends notify false, shows it, and a reload still does', async ({ page }) => {
		await page.goto(`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${objectUuid}`)

		const follow = page.getByTestId('cn-follow-toggle-button').first()
		await expect(follow).toBeVisible({ timeout: 30_000 })
		await expect(follow, 'the record starts unfollowed').toHaveAttribute('aria-pressed', 'false')

		await follow.click()
		await expect(follow).toHaveAttribute('aria-pressed', 'true', { timeout: 15_000 })

		const notify = page.getByTestId('cn-follow-toggle-notify').first()
		await expect(notify, 'a followed record offers the notification switch').toBeVisible()
		await expect(notify).toHaveAttribute('aria-pressed', 'true')

		const sent = page.waitForRequest(
			(request) => request.method() === 'PUT' && /\/watch(\?|$)/.test(request.url()),
		)
		await notify.click()
		const request = await sent
		expect(request.postDataJSON()).toMatchObject({ notify: false })
		await expect(notify).toHaveAttribute('aria-pressed', 'false', { timeout: 15_000 })

		await page.reload()
		await expect(page.getByTestId('cn-follow-toggle-button').first()).toHaveAttribute('aria-pressed', 'true', { timeout: 30_000 })
		await expect(page.getByTestId('cn-follow-toggle-notify').first()).toHaveAttribute('aria-pressed', 'false')
	})
})
