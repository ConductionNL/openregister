import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A TRACKING PIXEL DOES NOT FIRE (instance-hardening REQ-IHC-004), in the
 * Files sidebar's "Message" tab of a collected `.eml` file.
 *
 * @e2e instance-hardening::a-tracking-pixel-does-not-fire
 *
 * WHAT THIS FILE PROVES. A message whose HTML body holds a remote image is
 * uploaded to the administrator's Files. Opening its Message tab shows the
 * body with the image held: the tab says external content is blocked, the
 * rendered frame carries no reference to the remote host, and the browser
 * sends no request to it. Only when the handler chooses "Show external
 * content for this message" does the frame carry the image again. The choice
 * is recorded: the audit trail holds it, and on a fresh visit the tab no
 * longer asks and the frame carries the image straight away.
 *
 * KNOWN GAP, not asserted: the Files page's own Content-Security-Policy
 * (img-src 'self' data: blob: and a few map hosts) is inherited by the
 * srcdoc frame, so even an allowed remote image is not fetched by the
 * browser. The test therefore proves the hold and the recorded choice, not
 * that an allowed image loads.
 *
 * The remote host is answered by the test itself (page.route), so nothing
 * leaves the machine and a request that WOULD have left is counted.
 *
 * HERMETIC BY CONSTRUCTION. The file name carries a run suffix and the file
 * is deleted afterwards; the consent is stored against that file's id only.
 */
import { join } from 'node:path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'

const RUN = Math.random().toString(36).slice(2, 10)
const PIXEL_HOST = `pixel-${RUN}.example.org`
const PIXEL = `https://${PIXEL_HOST}/open.gif?m=${RUN}`
/** A 1x1 transparent GIF. */
const GIF = Buffer.from(
	'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7',
	'base64',
)

/** The message: an HTML body with one remote image. */
function eml(): string {
	return [
		'From: Gemeente Nieuwlanden <noreply@nieuwlanden.example>',
		'To: Behandelaar <behandelaar@nieuwlanden.example>',
		`Subject: Uw melding ${RUN}`,
		'Date: Tue, 01 Dec 2026 10:00:00 +0100',
		'MIME-Version: 1.0',
		'Content-Type: text/html; charset=utf-8',
		'',
		`<p>Uw melding is ontvangen.</p><img alt="logo" src="${PIXEL}" width="1" height="1">`,
		'',
	].join('\r\n')
}

test.describe('a tracking pixel does not fire', () => {
	test.use({
		storageState: join(__dirname, '..', '.auth', 'admin.json'),
		viewport: { width: 1440, height: 1000 },
	})

	let api: APIRequestContext
	const dav = `/remote.php/dav/files/${ADMIN}/melding-${RUN}.eml`
	let fileId = 0

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const put = await api.put(dav, {
			data: eml(),
			headers: { 'Content-Type': 'message/rfc822' },
		})
		expect(put.status(), 'uploading the message failed').toBeLessThan(300)
		const found = await api.fetch(dav, {
			method: 'PROPFIND',
			headers: { Depth: '0', 'Content-Type': 'application/xml' },
			data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
		})
		fileId = Number(/<oc:fileid>(\d+)</.exec(await found.text())?.[1])
		expect(fileId, 'no file id for the message').toBeGreaterThan(0)
	})

	test.afterAll(async () => {
		await api.delete(dav)
		await api.dispose()
	})

	/**
	 * Count every request to the pixel host and answer it with a GIF.
	 *
	 * @param page The browser page
	 * @return The running count
	 */
	async function countPixelHits(page: Page): Promise<{ hits: number }> {
		const counter = { hits: 0 }
		await page.context().route(`**/${PIXEL_HOST}/**`, async (route) => {
			counter.hits++
			await route.fulfill({ status: 200, contentType: 'image/gif', body: GIF })
		})
		return counter
	}

	/**
	 * Open the message's Files sidebar on the Message tab.
	 *
	 * @param page The browser page
	 * @return The tab panel
	 */
	async function openMessageTab(page: Page) {
		await page.goto(
			`/index.php/apps/files/files/${fileId}?dir=/&opendetails=true`,
			{ waitUntil: 'domcontentloaded' },
		)
		const tab = page.getByRole('tab', { name: 'Message' })
		await expect(tab, 'the Files sidebar has no Message tab').toBeVisible({
			timeout: 30_000,
		})
		await tab.click()
		const panel = page.locator('.mail-message-tab')
		await expect(panel.locator('.mail-message-tab__subject')).toHaveText(
			`Uw melding ${RUN}`,
			{ timeout: 20_000 },
		)
		return panel
	}

	test('the image is held until the handler allows it, and the choice is recorded', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const counter = await countPixelHits(page)
		const started = Date.now()

		const panel = await openMessageTab(page)
		const frame = panel.locator('iframe.mail-message-tab__body')
		await expect(frame).toBeVisible()
		await expect(panel.locator('.mail-message-tab__held')).toContainText(
			'External images and content are blocked to protect your privacy.',
		)
		// The frame renders the body, without the remote reference.
		await expect(
			page
				.frameLocator('iframe.mail-message-tab__body')
				.getByText('Uw melding is ontvangen.'),
		).toBeVisible()
		expect(await frame.getAttribute('srcdoc')).not.toContain(PIXEL_HOST)
		await page.waitForTimeout(1_500)
		expect(
			counter.hits,
			'the pixel was fetched before the handler allowed it',
		).toBe(0)
		await page.screenshot({
			path: test.info().outputPath('message-remote-held.png'),
		})

		// The handler allows external content for this message: now the image loads.
		const allowed = page.waitForResponse((response) =>
			response.url().includes(`/files/${fileId}/message/remote-content`),
		)
		await panel
			.getByRole('button', { name: 'Show external content for this message' })
			.click()
		expect((await allowed).status()).toBe(200)
		await expect(panel.locator('.mail-message-tab__held')).toHaveCount(0)
		expect(await frame.getAttribute('srcdoc')).toContain(PIXEL)

		// The choice is recorded: the audit trail holds it for this file.
		// (The audit API masks the changed values, so the row is matched by action, actor and time.)
		const trail = await (
			await api.get(
				`${API}/audit-trails?action=message.remote_content_allowed&_limit=50`,
			)
		).json()
		const rows = ((trail.results ?? trail) as Array<Record<string, any>>).filter(
			(row) =>
				row.action === 'message.remote_content_allowed'
				&& row.user === ADMIN
				&& Date.parse(row.created) >= started - 2_000,
		)
		expect(rows, 'exactly one audit row records this allowance').toHaveLength(1)
		expect(Object.keys(rows[0].changed ?? {}).sort()).toEqual([
			'fileId',
			'heldReferences',
		])

		// And on a fresh visit the tab no longer asks: the frame carries the image at once.
		const again = await openMessageTab(page)
		await expect(
			page
				.frameLocator('iframe.mail-message-tab__body')
				.getByText('Uw melding is ontvangen.'),
		).toBeVisible()
		await expect(again.locator('.mail-message-tab__held')).toHaveCount(0)
		expect(
			await again
				.locator('iframe.mail-message-tab__body')
				.getAttribute('srcdoc'),
		).toContain(PIXEL)
	})
})
