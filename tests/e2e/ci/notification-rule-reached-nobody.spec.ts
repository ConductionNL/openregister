/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * NOTIFICATIE-ENGINE: A RULE THAT REACHED NOBODY IS SHOWN TO THE ADMINISTRATOR.
 *
 * A notification rule whose recipients resolve to nobody sends nothing and
 * tells nobody. The engine writes a log line for it, and also writes the rule
 * to a ledger that the administrator's notification settings read, so the
 * answer to "do my rules reach anybody" is on a page, not only in a log.
 *
 * The rule here addresses a group created empty for this run (the default
 * state of a newly provisioned group). One object is created. Notification rules
 * are dispatched by AnnotationNotificationDispatchJob, so the spec runs that job
 * through occ before it opens the page. The Notifications tab of the admin
 * settings must then name the rule and how often it reached nobody.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const GROUP = `nieuwe-ploeg-${RUN}`
const RULE = `onbemand-${RUN}`

/** Run every queued notification dispatch, so the rule is evaluated. */
function runDeferredEvents(prefix: string): void {
	const listing = execSync(
		`${prefix} background-job:list --class='OCA\\OpenRegister\\BackgroundJob\\AnnotationNotificationDispatchJob' --output=json`,
		{ encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 },
	)
	for (const job of JSON.parse(listing.slice(listing.indexOf('[')))) {
		execSync(`${prefix} background-job:execute ${job.id} --force-execute`, {
			encoding: 'utf8',
		})
	}
}

let admin: APIRequestContext
let registerId = ''
let schemaId = ''
let objectId = ''

test.describe('notificatie-engine: a rule that reached nobody', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const group = await admin.post('/ocs/v1.php/cloud/groups', {
			form: { groupid: GROUP },
		})
		expect(group.status(), await group.text()).toBe(200)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Aanvraag ${RUN}`,
				slug: `aanvraag-${RUN}`,
				properties: { key: { type: 'string', title: 'Key' } },
				'x-openregister-notifications': {
					[RULE]: {
						trigger: { type: 'created' },
						recipients: [{ kind: 'group', group: GROUP }],
						channels: ['nc-notification'],
						subject: 'Nieuwe aanvraag',
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBeLessThan(300)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Aanvragen ${RUN}`,
				slug: `aanvragen-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = String((await register.json()).id)
	})

	test.afterAll(async () => {
		if (admin === undefined) {
			return
		}
		if (objectId !== '') {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.delete(`/ocs/v1.php/cloud/groups/${GROUP}`)
		await admin.dispose()
	})

	/**
	 * @e2e notificatie-engine::an-administrator-sees-that-a-rule-is-unstaffed
	 * @e2e notificatie-engine::nothing-depends-on-searching-the-log
	 */
	test('the notification settings name the rule and how often it reached nobody', async ({
		page,
	}) => {
		const prefix = occPrefix()
		test.skip(
			prefix === null,
			'no occ on the instance under test, so the notification dispatch cannot run',
		)

		const created = await admin.post(
			`${API}/objects/${registerId}/${schemaId}`,
			{
				data: { key: 'eerste' },
			},
		)
		expect(created.status(), await created.text()).toBeLessThan(300)
		const body = await created.json()
		objectId = String(body?.['@self']?.id ?? body?.id)
		runDeferredEvents(prefix as string)

		await page.goto('/index.php/settings/admin/openregister#notifications', {
			waitUntil: 'domcontentloaded',
		})
		const section = page.locator('#notification-rule-reach')
		await expect(section).toBeVisible({ timeout: 60_000 })
		await expect(section).toContainText('Notification rules that reached nobody')

		const rule = section.locator('.rule-reach__rule').filter({ hasText: RULE })
		await expect(rule, 'the rule is named on the page').toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(rule).toContainText(/Times reached nobody: \d+\./)
	})
})
