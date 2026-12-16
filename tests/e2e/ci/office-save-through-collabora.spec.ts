import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AN OBJECT'S DOCUMENT IN NEXTCLOUD OFFICE, SAVED THROUGH A REAL COLLABORA.
 *
 * Change `object-files-follow-object-access` task 5.4, requirement REQ-OFOA-006
 * (spec `file-actions`):
 *
 * @e2e file-actions::an-update-holder-edits-the-document-and-it-is-saved-as-a-new-version
 * @e2e file-actions::a-read-only-holder-opens-the-document-read-only
 * @e2e file-actions::a-person-without-access-cannot-open-the-document
 *
 * Three real accounts over HTTP and one browser: `e2e-owner` may update the
 * case, `e2e-other` may only read it, `e2e-outsider` may not read it. The
 * owner opens the document on OpenRegister's Office page, Collabora loads it
 * through richdocuments' WOPI routes with the token OpenRegister issued, the
 * text is changed and saved through Collabora's own PostMessage API, and the
 * file is then read back over OpenRegister's API: same file id, one more
 * version, written by the owner. The read-only token's PutFile is refused at
 * richdocuments' WOPI route and the file does not change.
 *
 * NEEDS A STACK WITH OFFICE. richdocuments 12.0.x enabled and pointed at a
 * Collabora CODE server that allows this Nextcloud as WOPI host, and
 * files_antivirus with a working scanner (uploads are refused without one).
 * When the open request answers 409 (Office not available) the tests skip and
 * say so. Run it with:
 *
 *   docker run -d --network host --privileged \
 *     -e aliasgroup1=http://localhost:8080 \
 *     -e "extra_params=--o:ssl.enable=false --o:net.proto=IPv4" collabora/code
 *   php occ config:app:set richdocuments wopi_url --value=http://localhost:9980
 *   php occ config:app:set richdocuments wopi_allowlist --value=127.0.0.1,::1
 *   php occ config:system:set allow_local_remote_servers --value=true --type=boolean
 *
 * HERMETIC. It creates its own accounts, register, schema, object and file and
 * removes the objects it made.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const OWNER = process.env.E2E_OWNER_USER || 'e2e-owner'
const OTHER = process.env.E2E_OTHER_USER || 'e2e-other'
const OUTSIDER = process.env.E2E_OUTSIDER_USER || 'e2e-outsider'
const PASS = process.env.E2E_SEED_PASSWORD || 'E2e-Share-Pass-123'

const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const ODT = path.resolve(__dirname, '../../Data/Word/word-structures.odt')
const ODT_TYPE = 'application/vnd.oasis.opendocument.text'

type OfficeSession = {
	urlSrc: string
	wopiSrc: string
	frameAction: string
	token: string
	tokenTtl: number
	readOnly: boolean
}

type Version = {
	versionId: string
	size: number
	author: string
	isCurrent: boolean
}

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

/** Sign one account in through Nextcloud's login form. */
async function signIn(page: Page, user: string): Promise<void> {
	await page.goto(`${BASE}/login`)
	await page.fill('#user', user)
	await page.fill('#password', PASS)
	await page.click('button[type=submit]')
	await page.waitForURL(/\/apps\//, { timeout: 60_000 })
}

// Loading a document in Collabora and saving it takes far longer than 30 s on a cold server.
test.describe.configure({ mode: 'serial', timeout: 240_000 })

test.describe('an object document saved through Collabora by the object rule', () => {
	let admin: APIRequestContext
	let owner: APIRequestContext
	let other: APIRequestContext
	let outsider: APIRequestContext
	let registerId: string
	let schemaId: string
	let objectId: string
	let fileId: number
	let officeMissing = ''

	const objectUrl = (suffix = '') =>
		`${API}/objects/${registerId}/${schemaId}/${objectId}${suffix}`

	/** The file's versions as one reader sees them. */
	async function versions(ctx: APIRequestContext): Promise<Version[]> {
		const res = await ctx.get(objectUrl(`/files/${fileId}/versions`))
		expect(res.status(), await res.text()).toBe(200)
		return (await res.json()).versions as Version[]
	}

	/** Ask OpenRegister for an Office session as one user. */
	async function openOffice(ctx: APIRequestContext) {
		return ctx.post(objectUrl(`/files/${fileId}/office`))
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		for (const uid of [OWNER, OTHER, OUTSIDER]) {
			// 102 (already exists) is fine: seed.sh may have made the first two.
			await admin.post('/ocs/v2.php/cloud/users?format=json', {
				form: { userid: uid, password: PASS },
			})
		}
		owner = await contextFor(OWNER, PASS)
		other = await contextFor(OTHER, PASS)
		outsider = await contextFor(OUTSIDER, PASS)

		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e office ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e office schema ${RUN}`,
				description: 'e2e',
				properties: {
					key: { type: 'string', title: 'Key', maxLength: 255 },
				},
				authorization: {
					create: ['authenticated'],
					read: [`user:${OWNER}`, `user:${OTHER}`],
					update: [`user:${OWNER}`],
					delete: [`user:${OWNER}`],
				},
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)

		const obj = await owner.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { key: 'zaak' },
		})
		expect(obj.ok(), `object create failed: ${await obj.text()}`).toBeTruthy()
		const body = await obj.json()
		objectId = String(body['@self']?.id ?? body.id ?? body.uuid)

		const stored = await owner.post(objectUrl('/folder/upload'), {
			multipart: {
				path: '',
				'files[]': {
					name: 'report.odt',
					mimeType: ODT_TYPE,
					buffer: fs.readFileSync(ODT),
				},
			},
		})
		expect(
			stored.status(),
			`upload failed (files_antivirus configured?): ${await stored.text()}`,
		).toBe(201)
		fileId = (await stored.json()).stored[0].id

		const probe = await openOffice(owner)
		if (probe.status() === 409) {
			officeMissing =
				(await probe.json()).error ?? 'Nextcloud Office is not available'
		}
	})

	test.afterAll(async () => {
		if (objectId) {
			await admin.delete(objectUrl())
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
	})

	test('an update holder edits the document in Collabora and it is saved as a new version by them', async ({
		browser,
	}) => {
		test.skip(
			officeMissing !== '',
			`needs Nextcloud Office with Collabora: ${officeMissing}`,
		)

		const before = await versions(owner)

		const session = (await (await openOffice(owner)).json()) as OfficeSession
		expect(session.readOnly).toBe(false)
		const info = await owner.get(
			`${session.wopiSrc}?access_token=${session.token}`,
		)
		expect(info.status(), await info.text()).toBe(200)
		const checkFileInfo = await info.json()
		expect(checkFileInfo.UserCanWrite).toBe(true)
		expect(checkFileInfo.UserId).toBe(OWNER)

		// A clean context: the suite's admin session and Basic header would otherwise sign the page in as admin.
		const context = await browser.newContext({
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {},
		})
		const page = await context.newPage()
		await signIn(page, OWNER)

		// Collabora answers the host page with PostMessage; keep what it says.
		await page.addInitScript(() => {
			const w = window as unknown as { coolMessages: string[] }
			w.coolMessages = []
			window.addEventListener('message', (e) => {
				w.coolMessages.push(
					typeof e.data === 'string' ? e.data : JSON.stringify(e.data),
				)
			})
		})
		await page.goto(
			`${BASE}/index.php/apps/openregister/office/${registerId}/${schemaId}/${objectId}/${fileId}`,
		)
		await page.getByRole('button', { name: 'Open document' }).click()

		const said = (id: string) =>
			page.waitForFunction(
				(id) =>
					(
						window as unknown as { coolMessages: string[] }
					).coolMessages.some((m) => m.includes(id)),
				id,
				{ timeout: 120_000 },
			)
		await said('"Document_Loaded"')

		const origin = new URL(session.urlSrc).origin
		const post = (message: Record<string, unknown>) =>
			page.evaluate(
				({ message, origin }) =>
					(
						document.getElementById(
							'openregister-office-frame',
						) as HTMLIFrameElement
					).contentWindow?.postMessage(
						JSON.stringify({ ...message, SendTime: Date.now() }),
						origin,
					),
				{ message, origin },
			)
		await post({ MessageId: 'Host_PostmessageReady' })
		await post({
			MessageId: 'Send_UNO_Command',
			Values: {
				Command: '.uno:InsertText',
				Args: {
					Text: {
						type: 'string',
						value: `Aangepast door de behandelaar ${RUN}. `,
					},
				},
			},
		})
		await said('"Modified":true')
		await post({
			MessageId: 'Action_Save',
			Values: {
				DontTerminateEdit: true,
				DontSaveIfUnmodified: false,
				Notify: true,
			},
		})
		await said('"Action_Save_Resp"')
		const saveResp = await page.evaluate(() =>
			(window as unknown as { coolMessages: string[] }).coolMessages.find(
				(m) => m.includes('"Action_Save_Resp"'),
			),
		)
		expect(JSON.parse(String(saveResp)).Values.success).toBe(true)
		await context.close()

		const listed = await owner.get(objectUrl('/files'))
		expect(listed.status()).toBe(200)
		const files = JSON.stringify(await listed.json())
		expect(files, 'the saved document keeps its file id').toContain(
			`"id":${fileId}`,
		)

		// Read as the other reader: with no recorded author the listing falls back to the caller.
		const after = await versions(other)
		expect(after.length, 'one more version than before').toBe(before.length + 1)
		const current = after.find((v) => v.isCurrent)
		expect(current?.author, 'the save is attributed to the editor').toBe(OWNER)
		expect(current?.size).not.toBe(before.find((v) => v.isCurrent)?.size)
	})

	test('a read-only holder gets a read-only session and a save with that token is refused', async () => {
		test.skip(
			officeMissing !== '',
			`needs Nextcloud Office with Collabora: ${officeMissing}`,
		)

		const before = await versions(other)
		const session = (await (await openOffice(other)).json()) as OfficeSession
		expect(session.readOnly).toBe(true)

		const info = await other.get(
			`${session.wopiSrc}?access_token=${session.token}`,
		)
		expect(info.status(), await info.text()).toBe(200)
		expect((await info.json()).UserCanWrite).toBe(false)

		// What Collabora sends on save: PutFile on the WOPI contents route.
		const put = await other.post(
			`${session.wopiSrc}/contents?access_token=${session.token}`,
			{
				headers: {
					'X-WOPI-Override': 'PUT',
					'Content-Type': 'application/octet-stream',
				},
				data: Buffer.from('overschreven door een lezer'),
			},
		)
		expect(put.status(), await put.text()).toBeGreaterThanOrEqual(400)

		const after = await versions(other)
		expect(after.length, 'no version was added').toBe(before.length)
		expect(after.find((v) => v.isCurrent)?.size).toBe(
			before.find((v) => v.isCurrent)?.size,
		)
	})

	test('a person who may not read the case gets 404 and no token', async () => {
		test.skip(
			officeMissing !== '',
			`needs Nextcloud Office with Collabora: ${officeMissing}`,
		)

		const res = await openOffice(outsider)
		expect(res.status()).toBe(404)
		const body = await res.json()
		expect(body.token).toBeUndefined()
		expect(body.wopiSrc).toBeUndefined()
	})
})
