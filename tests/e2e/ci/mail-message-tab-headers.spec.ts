/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An .eml file's parsed headers on the Files sidebar's Message tab
 * (text-extraction-eml, structured parse returns populated headers).
 *
 * A mail with a full header block (From, two To recipients, Date, Subject)
 * and a plain-text body is uploaded to the administrator's Files. Its
 * sidebar's Message tab, which reads the structured parse of the file, shows
 * the subject as its heading, the sender, both recipients and the date, and
 * the body.
 *
 * Hermetic: the file is removed afterwards.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const NAME = `melding-${RUN}.eml`

const EML = [
	'From: Meldpunt Zuiddrecht <meldpunt@zuiddrecht.example>',
	'To: Team Openbare Ruimte <ruimte@zuiddrecht.example>, Wijkbeheer <wijk@zuiddrecht.example>',
	'Date: Mon, 11 May 2026 14:00:00 +0200',
	`Subject: Lantaarnpaal kapot ${RUN}`,
	'MIME-Version: 1.0',
	'Content-Type: text/plain; charset=utf-8',
	'',
	`De lantaarnpaal op de Dorpsstraat brandt niet meer (${RUN}).`,
	'',
].join('\r\n')

test.describe('the Message tab of an .eml file', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	let api: APIRequestContext
	let fileId = 0
	const dav = `/remote.php/dav/files/${ADMIN}/${NAME}`

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			},
		})
		const put = await api.put(dav, {
			data: EML,
			headers: { 'Content-Type': 'message/rfc822' },
		})
		expect(put.status(), `uploading ${NAME} failed`).toBeLessThan(300)
		const found = await api.fetch(dav, {
			method: 'PROPFIND',
			headers: { Depth: '0', 'Content-Type': 'application/xml' },
			data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
		})
		fileId = Number(/<oc:fileid>(\d+)</.exec(await found.text())?.[1])
		expect(fileId, `no file id for ${NAME}`).toBeGreaterThan(0)
	})

	test.afterAll(async () => {
		await api.delete(dav)
		await api.dispose()
	})

	// @e2e text-extraction-eml::structured-parse-returns-populated-headers
	test('shows the subject, sender, both recipients, the date and the body', async ({
		page,
	}) => {
		await page.goto(
			`/index.php/apps/files/files/${fileId}?dir=/&opendetails=true`,
			{ waitUntil: 'domcontentloaded' },
		)
		const tab = page.getByRole('tab', { name: 'Message' })
		await expect(tab, 'the Files sidebar has no Message tab').toBeVisible({
			timeout: 30_000,
		})
		await tab.click()

		const message = page.locator('.mail-message-tab__message')
		await expect(message.locator('.mail-message-tab__subject')).toHaveText(
			`Lantaarnpaal kapot ${RUN}`,
			{ timeout: 20_000 },
		)
		const meta = message.locator('.mail-message-tab__meta')
		await expect(meta, 'the sender').toContainText('meldpunt@zuiddrecht.example')
		await expect(meta, 'the first recipient').toContainText(
			'ruimte@zuiddrecht.example',
		)
		await expect(meta, 'the second recipient').toContainText(
			'wijk@zuiddrecht.example',
		)
		await expect(meta, 'the date, as the header gave it').toContainText(
			'2026-05-11T14:00:00+02:00',
		)
		await expect(
			message.locator('.mail-message-tab__plain'),
			'the plain-text body',
		).toContainText(
			`De lantaarnpaal op de Dorpsstraat brandt niet meer (${RUN}).`,
		)
	})
})
