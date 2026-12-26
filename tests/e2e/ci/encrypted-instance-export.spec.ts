/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ENCRYPTED INSTANCE EXPORT, end to end (exchange-encrypted-instance-export 5.2).
 *
 * An administrator makes an encrypted backup from the Configurations page
 * (passphrase typed twice, the lost-key warning confirmed), downloads it and
 * sees that the file does not hold a known record title in the clear. The
 * register is then removed; a load with the wrong passphrase is refused and
 * writes nothing, and a load with the right one brings the record back.
 *
 * The backup and the loads run as background jobs. The spec advances them by
 * calling Nextcloud's cron.php between polls, and gives up after two minutes.
 *
 * @e2e data-import-export::an-administrator-exports-a-register-encrypted
 * @e2e data-import-export::a-wrong-passphrase-writes-nothing
 *
 * HERMETIC BY CONSTRUCTION. Its register and schema carry a run suffix and are
 * removed at the end; the loads recreate only what the backup holds.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { readFileSync } from 'node:fs'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const SLUG = `encrypted-move-${RUN}`
const TITLE = `Vertrouwelijk dossier ${RUN}`
const PASSPHRASE = 'correct horse battery staple'

/** Wait for a bulk job to end, advancing cron between polls. */
async function finished(
	admin: APIRequestContext,
	id: number,
): Promise<Record<string, any>> {
	let job: Record<string, any> = { state: 'running' }
	const deadline = Date.now() + 120_000
	while (
		!['completed', 'failed', 'cancelled'].includes(job.state)
		&& Date.now() < deadline
	) {
		await admin.get('/cron.php')
		await new Promise((resolve) => setTimeout(resolve, 1_500))
		job = await (await admin.get(`${API}/bulk-jobs/${id}`)).json()
	}
	return job
}

/** Queue a load of the backup with a passphrase. */
async function load(
	admin: APIRequestContext,
	file: Buffer,
	passphrase: string,
): Promise<Record<string, any>> {
	const res = await admin.post(`${API}/instance-sets/load`, {
		multipart: {
			file: {
				name: 'backup.orsetenc',
				mimeType: 'application/octet-stream',
				buffer: file,
			},
			encryption: JSON.stringify({ mode: 'passphrase', passphrase }),
		},
	})
	expect(res.status(), await res.text()).toBe(202)
	return finished(admin, (await res.json()).id)
}

test.describe('an encrypted instance export', () => {
	let admin: APIRequestContext
	let uuid = ''
	let schemaId = 0
	let registerId = 0

	/** Remove the register and schema by id (DELETE takes an id, not a slug), whatever a load recreated. */
	async function removeFixture(): Promise<void> {
		for (const kind of ['registers', 'schemas']) {
			const found = await admin.get(`${API}/${kind}/${SLUG}`)
			if (found.ok()) {
				await admin.delete(`${API}/${kind}/${(await found.json()).id}`)
			}
		}
	}

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			},
		})
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Encrypted move ${RUN}`,
				slug: SLUG,
				properties: { title: { type: 'string' } },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = (await schema.json()).id
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Encrypted move ${RUN}`,
				slug: SLUG,
				schemas: [schemaId],
			},
		})
		expect([200, 201]).toContain(register.status())
		registerId = (await register.json()).id
		const object = await admin.post(`${API}/objects/${SLUG}/${SLUG}`, {
			data: { title: TITLE },
		})
		expect([200, 201]).toContain(object.status())
		const body = await object.json()
		uuid = body['@self']?.id || body.id
	})

	test.afterAll(async () => {
		await removeFixture()
		await admin.dispose()
	})

	// @e2e data-import-export::an-administrator-exports-a-register-encrypted
	// @e2e data-import-export::a-wrong-passphrase-writes-nothing
	test('is unreadable without its passphrase and loads only with it', async ({
		page,
	}) => {
		test.setTimeout(300_000)

		// The chromium project carries no storage state, so dismiss the walkthrough and the
		// first-time setup wizard the way global-setup does, before the page loads.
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
		await page.goto('/index.php/apps/openregister/configurations')
		// OrConfigurations board: the backup actions stand as their own row of outlined buttons.
		await page.getByRole('button', { name: 'Make an encrypted backup' }).click()
		const dialog = page.getByRole('dialog', { name: 'Make an encrypted backup' })
		await dialog.getByLabel('Passphrase', { exact: true }).fill(PASSPHRASE)
		await dialog.getByLabel('Repeat the passphrase').fill(PASSPHRASE)
		const start = dialog.getByRole('button', {
			name: 'Make an encrypted backup',
		})
		await expect(
			start,
			'the lost-key warning must be confirmed first',
		).toBeDisabled()
		await dialog
			.getByText(
				'I understand that a lost passphrase or export key means this backup can never be opened.',
			)
			.click()
		await expect(start).toBeEnabled()

		const queued = page.waitForResponse(
			(res) =>
				/\/instance-sets(\?|$)/.test(res.url())
				&& res.request().method() === 'POST',
		)
		await start.click()
		const job = await (await queued).json()
		expect(JSON.stringify(job)).not.toContain(PASSPHRASE)
		expect((await finished(admin, job.id)).state).toBe('completed')

		const download = page.waitForEvent('download')
		await dialog
			.getByRole('link', { name: 'Download' })
			.or(dialog.getByRole('button', { name: 'Download' }))
			.click()
		const file = readFileSync(await (await download).path())
		expect(file.subarray(0, 10).toString()).toBe('ORSETENC1\n')
		expect(
			file.includes(Buffer.from(TITLE)),
			'no record title in the clear',
		).toBe(false)

		// The second instance: the register is gone before the load.
		await admin.delete(`${API}/objects/${SLUG}/${SLUG}/${uuid}`)
		expect(
			(await admin.delete(`${API}/registers/${registerId}`)).ok(),
			'the register is removed',
		).toBe(true)
		expect(
			(await admin.delete(`${API}/schemas/${schemaId}`)).ok(),
			'the schema is removed',
		).toBe(true)
		expect(
			(await admin.get(`${API}/registers/${SLUG}`)).status(),
			'the register is gone before the load',
		).toBe(404)

		const wrong = await load(admin, file, 'not the passphrase at all')
		expect(wrong.state).toBe('failed')
		expect(wrong.report.error).toBe('This file was changed or the key is wrong.')
		expect(
			(await admin.get(`${API}/registers/${SLUG}`)).status(),
			'a refused load writes nothing',
		).toBe(404)

		const right = await load(admin, file, PASSPHRASE)
		expect(right.state, JSON.stringify(right.report)).toBe('completed')
		expect((await admin.get(`${API}/registers/${SLUG}`)).status()).toBe(200)
	})
})
