import type { APIRequestContext, Page } from '@playwright/test'
import type { AddressInfo, Server, Socket } from 'net'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SCHEDULED REPORT DELIVERY — what the owner of a scheduled report sees after
 * it ran: the notification in the header bell, its "Open files" action, and
 * the delivered file in Nextcloud Files.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 * @e2e scheduled-report-jobs::successful-run-delivers-file-and-notifies
 * @e2e scheduled-report-jobs::both-mode-delivery-succeeds-via-files-and-email
 * @e2e scheduled-report-jobs::delivered-notification-for-both-mode-mentions-files-and-email
 * @e2e scheduled-report-jobs::email-only-mode-never-touches-files
 * @e2e scheduled-report-jobs::email-leg-failure-under-both-mode-is-isolated-from-a-successful-files-leg
 * @e2e scheduled-report-jobs::delivered-notification-with-a-failed-email-leg-includes-a-note
 * @e2e scheduled-report-jobs::email-only-leg-failure-marks-the-report-failed
 * @e2e scheduled-report-jobs::delivery-folder-path-traversal-is-rejected
 * @e2e scheduled-report-jobs::recipients-default-to-the-owners-own-email-address
 * @e2e scheduled-report-jobs::owner-without-an-email-address-and-no-configured-recipients-fails-the-email-leg
 *
 * A scheduled report has no form in the UI (it is made over the API); its
 * outcome is what the owner sees. Each test makes a report over the API,
 * presses run-now, runs the queued job through occ as cron would, and then
 * reads the outcome in the browser.
 *
 * The mail leg is made deterministic: the spec points Nextcloud's SMTP
 * settings at a small SMTP sink it runs itself (delivery succeeds, and the
 * sink holds the mail and its attachment), or at a port nothing listens on
 * (delivery fails). The original mail settings are restored afterwards.
 *
 * Needs occ (`OR_OCC`, a local command such as `php /path/to/occ`) to run the
 * queued job and set the mail settings, and the instance must reach the
 * runner on 127.0.0.1 for the SMTP sink; without occ it skips and says why.
 *
 * Hermetic: its own register, schema, reports and folders, removed at the end.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { exec, execSync } from 'child_process'
import { createServer } from 'net'
import { promisify } from 'util'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()
const API = '/index.php/apps/openregister/api'
const ADMIN = process.env.NEXTCLOUD_ADMIN_USER ?? process.env.ADMIN_USER ?? 'admin'
const ADMIN_PASSWORD =
	process.env.NEXTCLOUD_ADMIN_PASSWORD ?? process.env.ADMIN_PASSWORD ?? 'admin'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const TODAY = new Date().toISOString().slice(0, 10)
const RECIPIENT = `rapport-${RUN}@example.com`
const OWNER_EMAIL = `eigenaar-${RUN}@example.com`
const MAIL_KEYS = [
	'mail_smtpmode',
	'mail_smtphost',
	'mail_smtpport',
	'mail_smtpsecure',
	'mail_smtpauth',
	'mail_from_address',
	'mail_domain',
	'mail_sendmailmode',
]

/**
 * Run an occ command on the instance under test, or null when none is reachable.
 *
 * @param args The occ arguments
 * @return The output, or null
 */
function occ(args: string): string | null {
	const prefix = occPrefix({ container: false })
	if (prefix === null) {
		return null
	}
	return execSync(`${prefix} ${args}`, {
		encoding: 'utf8',
		maxBuffer: 32 * 1024 * 1024,
	})
}

/**
 * A system config value, or null when it is not set.
 *
 * @param key The config key
 * @return The value, or null
 */
function systemValue(key: string): string | null {
	try {
		return String(occ(`config:system:get ${key}`)).trim()
	} catch {
		return null
	}
}

/**
 * Run an occ command without blocking this process, so the SMTP sink below
 * keeps answering while the command sends mail to it.
 *
 * @param args The occ arguments
 * @return The output
 */
async function occAsync(args: string): Promise<string> {
	const { stdout } = await promisify(exec)(
		`${occPrefix({ container: false })} ${args}`,
		{ encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 },
	)
	return stdout
}

interface SunkMail {
	from: string
	to: string[]
	data: string
}

/**
 * A minimal SMTP server that accepts every mail and keeps it.
 *
 * @param mails Where the received mails are pushed
 * @return The listening server
 */
async function smtpSink(mails: SunkMail[]): Promise<Server> {
	const server = createServer((socket: Socket) => {
		let buffer = ''
		let inData = false
		let current: SunkMail = { from: '', to: [], data: '' }
		socket.write('220 sink ESMTP\r\n')
		socket.on('data', (chunk) => {
			buffer += chunk.toString('utf8')
			for (;;) {
				if (inData) {
					const end = buffer.indexOf('\r\n.\r\n')
					if (end === -1) {
						return
					}
					current.data = buffer.slice(0, end)
					buffer = buffer.slice(end + 5)
					mails.push(current)
					current = { from: '', to: [], data: '' }
					inData = false
					socket.write('250 OK queued\r\n')
					continue
				}
				const eol = buffer.indexOf('\r\n')
				if (eol === -1) {
					return
				}
				const line = buffer.slice(0, eol)
				buffer = buffer.slice(eol + 2)
				const verb = line.slice(0, 4).toUpperCase()
				if (verb === 'EHLO') {
					socket.write('250-sink\r\n250 8BITMIME\r\n')
				} else if (verb === 'HELO') {
					socket.write('250 sink\r\n')
				} else if (verb === 'MAIL') {
					current.from = line
					socket.write('250 OK\r\n')
				} else if (verb === 'RCPT') {
					current.to.push(
						line.replace(/^RCPT TO:\s*/i, '').replace(/[<>]/g, ''),
					)
					socket.write('250 OK\r\n')
				} else if (verb === 'DATA') {
					inData = true
					socket.write('354 go ahead\r\n')
				} else if (verb === 'QUIT') {
					socket.end('221 bye\r\n')
					return
				} else {
					socket.write('250 OK\r\n')
				}
			}
		})
		socket.on('error', () => undefined)
	})
	await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve))
	return server
}

/**
 * A TCP port on 127.0.0.1 that nothing listens on.
 *
 * @return The port
 */
async function closedPort(): Promise<number> {
	const probe = createServer()
	await new Promise<void>((resolve) => probe.listen(0, '127.0.0.1', resolve))
	const port = (probe.address() as AddressInfo).port
	await new Promise<void>((resolve) => probe.close(() => resolve()))
	return port
}

/**
 * Point Nextcloud's outgoing mail at an SMTP port on 127.0.0.1.
 *
 * @param port The port
 */
function mailTo(port: number): void {
	occ('config:system:set mail_smtpmode --value=smtp')
	occ('config:system:set mail_smtphost --value=127.0.0.1')
	occ(`config:system:set mail_smtpport --value=${port} --type=integer`)
	occ('config:system:set mail_smtpsecure --value=')
	occ('config:system:set mail_smtpauth --value=false --type=boolean')
	occ('config:system:set mail_from_address --value=rapporten')
	occ('config:system:set mail_domain --value=example.com')
}

test.describe.configure({ mode: 'serial' })

test.describe('scheduled report delivery, as the owner sees it', () => {
	let api: APIRequestContext
	let registerId = 0
	let schemaId = 0
	let sink: Server | null = null
	let sinkPort = 0
	const mails: SunkMail[] = []
	const reportIds: number[] = []
	const folders: string[] = []
	const savedMail: Record<string, string | null> = {}
	let savedEmail: string | null = null

	test.beforeAll(async () => {
		test.skip(
			occ('status') === null,
			'no occ: set OR_OCC (CI finds the server occ itself) to run the queued report job and the mail settings',
		)

		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASSWORD}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const reg = await api.post(`${API}/registers`, {
			data: { title: `Rapportage ${RUN}`, slug: `e2e-rapportage-${RUN}` },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = Number((await reg.json()).id)
		const sch = await api.post(`${API}/schemas`, {
			data: {
				title: `Meldingen ${RUN}`,
				slug: `e2e-meldingen-${RUN}`,
				properties: { title: { type: 'string' } },
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = Number((await sch.json()).id)
		const attach = await api.put(`${API}/registers/${registerId}`, {
			data: {
				title: `Rapportage ${RUN}`,
				slug: `e2e-rapportage-${RUN}`,
				schemas: [schemaId],
			},
		})
		expect(
			attach.ok(),
			`attaching the schema failed: ${await attach.text()}`,
		).toBeTruthy()
		for (const title of [
			'Losse stoeptegel Kerkstraat',
			'Kapotte lantaarnpaal Dorpsplein',
		]) {
			const made = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data: { title },
			})
			expect(
				made.ok(),
				`object create failed: ${await made.text()}`,
			).toBeTruthy()
		}

		for (const key of MAIL_KEYS) {
			savedMail[key] = systemValue(key)
		}
		const me = await (
			await api.get(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`)
		).json()
		savedEmail = me?.ocs?.data?.email ?? null

		sink = await smtpSink(mails)
		sinkPort = (sink.address() as AddressInfo).port
	})

	test.afterAll(async () => {
		if (api === undefined) {
			return
		}
		for (const key of MAIL_KEYS) {
			if (savedMail[key] === null || savedMail[key] === undefined) {
				occ(`config:system:delete ${key}`)
			} else {
				occ(
					`config:system:set ${key} --value=${JSON.stringify(savedMail[key])}`,
				)
			}
		}
		for (const id of reportIds) {
			await api.delete(`${API}/scheduled-reports/${id}`).catch(() => undefined)
		}
		for (const folder of folders) {
			await api
				.fetch(
					`/remote.php/dav/files/${ADMIN}/${encodeURIComponent(folder)}`,
					{ method: 'DELETE' },
				)
				.catch(() => undefined)
		}
		await api.delete(`${API}/registers/${registerId}`).catch(() => undefined)
		await api.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		if (savedEmail !== null) {
			await api
				.put(`/ocs/v2.php/cloud/users/${ADMIN}`, {
					form: { key: 'email', value: savedEmail },
				})
				.catch(() => undefined)
		}
		await api.dispose()
		sink?.close()
	})

	/**
	 * Make a report, run it now and run the queued job as cron would.
	 *
	 * @param name The report name
	 * @param fields The delivery fields
	 * @return The report as stored after the run
	 */
	async function makeAndRun(
		name: string,
		fields: Record<string, unknown>,
	): Promise<{ id: number; lastStatus?: string; lastError?: string | null }> {
		const made = await api.post(`${API}/scheduled-reports`, {
			data: {
				name,
				registerId,
				schemaId,
				format: 'csv',
				scheduleType: 'daily',
				scheduleHour: 3,
				...fields,
			},
		})
		expect(
			made.status(),
			`report create failed: ${await made.text()}`,
		).toBeLessThan(300)
		const id = Number((await made.json()).id)
		reportIds.push(id)

		const queued = await api.post(`${API}/scheduled-reports/${id}/run-now`)
		expect(queued.status(), 'run-now queues the run').toBe(202)
		const listed = occ(
			'background-job:list --output=json --limit=500 --class="OCA\\\\OpenRegister\\\\Notifications\\\\BackgroundJob\\\\ScheduledReportRunNowJob"',
		)
		// occ prints the argument as a JSON string; older releases as an object.
		const jobs = (
			JSON.parse(String(listed)) as Array<{
				id: number | string
				argument?: unknown
			}>
		).filter((job) => {
			const argument =
				typeof job.argument === 'string'
					? JSON.parse(job.argument)
					: job.argument
			return (
				Number(
					(argument as { scheduledReportId?: unknown } | null)
						?.scheduledReportId,
				) === id
			)
		})
		expect(jobs.length, 'the run is queued as a background job').toBeGreaterThan(
			0,
		)
		for (const job of jobs) {
			await occAsync(`background-job:execute ${job.id} --force-execute`)
		}

		return await (await api.get(`${API}/scheduled-reports/${id}`)).json()
	}

	/**
	 * Open the header notification list and find the report's notification.
	 *
	 * @param page The page
	 * @param subject The notification subject to find
	 * @return The notification
	 */
	async function notificationFor(page: Page, subject: string) {
		await page.goto('/index.php/apps/dashboard/', {
			waitUntil: 'domcontentloaded',
		})
		await page
			.locator('#notifications button, header [aria-label="Notifications"]')
			.first()
			.click()
		const notification = page
			.locator('.notification')
			.filter({ hasText: subject })
		await expect(notification).toBeVisible({ timeout: 30_000 })
		return notification
	}

	/**
	 * Whether a folder exists in the owner's Files.
	 *
	 * @param folder The folder name
	 * @return True when it exists
	 */
	async function folderExists(folder: string): Promise<boolean> {
		const found = await api.fetch(
			`/remote.php/dav/files/${ADMIN}/${encodeURIComponent(folder)}`,
			{ method: 'PROPFIND', headers: { Depth: '0' } },
		)
		return found.status() === 207
	}

	test('a files report run lands in Files and the owner is notified with a link to it', async ({
		page,
	}) => {
		const name = `Meldingen ${RUN} files`
		const folder = `Rapporten-${RUN}-files`
		folders.push(folder)
		const file = `meldingen-${RUN}-files_${TODAY}.csv`

		const report = await makeAndRun(name, {
			deliveryMode: 'files',
			deliveryFolder: `${folder}/`,
		})
		expect(report.lastStatus, `the run record: ${report.lastError}`).toBe(
			'success',
		)

		const notification = await notificationFor(
			page,
			`Scheduled report "${name}" delivered`,
		)
		await expect(notification).toContainText(
			`ran and was saved to ${folder}/${file}`,
		)
		await notification
			.getByRole('link', { name: 'Open files' })
			.or(notification.getByRole('button', { name: 'Open files' }))
			.first()
			.click()
		await expect(page).toHaveURL(/apps\/files/)
		await expect(
			page.locator(`[data-cy-files-list-row-name="${file}"]`),
		).toBeVisible({ timeout: 30_000 })
	})

	test('a both report goes to Files and by mail, and the notification says both', async ({
		page,
	}) => {
		mailTo(sinkPort)
		const name = `Meldingen ${RUN} both`
		const folder = `Rapporten-${RUN}-both`
		folders.push(folder)
		const file = `meldingen-${RUN}-both_${TODAY}.csv`
		const before = mails.length

		const report = await makeAndRun(name, {
			deliveryMode: 'both',
			deliveryFolder: `${folder}/`,
			recipients: [RECIPIENT],
		})
		expect(report.lastStatus, `the run record: ${report.lastError}`).toBe(
			'success',
		)

		const sent = mails
			.slice(before)
			.filter((mail) => mail.to.includes(RECIPIENT))
		expect(
			sent.length,
			`one mail reached the recipient; the sink holds ${JSON.stringify(mails.map((m) => m.to))}`,
		).toBe(1)
		expect(sent[0].data, 'the export is attached').toMatch(
			new RegExp(`filename="?${file.replace(/\./g, '\\.')}`),
		)

		const notification = await notificationFor(
			page,
			`Scheduled report "${name}" delivered`,
		)
		await expect(notification).toContainText(
			`ran, was saved to ${folder}/${file}, and emailed to its recipients.`,
		)
		await expect(notification).not.toContainText('email delivery failed')
		await notification
			.getByRole('link', { name: 'Open files' })
			.or(notification.getByRole('button', { name: 'Open files' }))
			.first()
			.click()
		await expect(
			page.locator(`[data-cy-files-list-row-name="${file}"]`),
		).toBeVisible({ timeout: 30_000 })
	})

	test('an email report is mailed and never written to Files', async ({
		page,
	}) => {
		mailTo(sinkPort)
		const name = `Meldingen ${RUN} email`
		const folder = `Rapporten-${RUN}-email`
		folders.push(folder)
		const before = mails.length

		const report = await makeAndRun(name, {
			deliveryMode: 'email',
			deliveryFolder: `${folder}/`,
			recipients: [RECIPIENT],
		})
		expect(report.lastStatus, `the run record: ${report.lastError}`).toBe(
			'success',
		)
		expect(
			mails.slice(before).filter((mail) => mail.to.includes(RECIPIENT)).length,
			'the recipient got the export',
		).toBe(1)

		const notification = await notificationFor(
			page,
			`Scheduled report "${name}" delivered`,
		)
		await expect(notification).toContainText(
			'ran and was emailed to its recipients.',
		)
		await expect(notification.getByText('Open files')).toHaveCount(0)
		expect(await folderExists(folder), 'no Files write was attempted').toBe(
			false,
		)
	})

	test('when the mail leg of a both report fails, the file is still delivered and the notification notes the failure', async ({
		page,
	}) => {
		mailTo(await closedPort())
		const name = `Meldingen ${RUN} mailfails`
		const folder = `Rapporten-${RUN}-mailfails`
		folders.push(folder)
		const file = `meldingen-${RUN}-mailfails_${TODAY}.csv`

		const report = await makeAndRun(name, {
			deliveryMode: 'both',
			deliveryFolder: `${folder}/`,
			recipients: [RECIPIENT],
		})
		expect(report.lastStatus, 'a failed mail leg is not a failed report').toBe(
			'email_failed',
		)
		expect(String(report.lastError ?? '')).not.toBe('')

		const notification = await notificationFor(
			page,
			`Scheduled report "${name}" delivered`,
		)
		await expect(notification).toContainText(`was saved to ${folder}/${file}`)
		await expect(notification).toContainText('Note: email delivery failed')
		await notification
			.getByRole('link', { name: 'Open files' })
			.or(notification.getByRole('button', { name: 'Open files' }))
			.first()
			.click()
		await expect(
			page.locator(`[data-cy-files-list-row-name="${file}"]`),
		).toBeVisible({ timeout: 30_000 })
	})

	test('when an email-only report cannot be mailed, the run is failed and nothing is delivered', async ({
		page,
	}) => {
		mailTo(await closedPort())
		const name = `Meldingen ${RUN} emailfails`
		const folder = `Rapporten-${RUN}-emailfails`
		folders.push(folder)

		const report = await makeAndRun(name, {
			deliveryMode: 'email',
			deliveryFolder: `${folder}/`,
			recipients: [RECIPIENT],
		})
		expect(report.lastStatus).toBe('failed')

		const notification = await notificationFor(
			page,
			`Scheduled report "${name}" failed`,
		)
		await expect(notification).toContainText(
			`Your scheduled report "${name}" could not be generated:`,
		)
		expect(await folderExists(folder), 'nothing was delivered to Files').toBe(
			false,
		)
	})

	test("a delivery folder that climbs out of the owner's home is refused and the run is failed", async ({
		page,
	}) => {
		const name = `Meldingen ${RUN} traversal`

		const report = await makeAndRun(name, {
			deliveryMode: 'files',
			deliveryFolder: '../../etc',
		})
		expect(report.lastStatus).toBe('failed')

		const notification = await notificationFor(
			page,
			`Scheduled report "${name}" failed`,
		)
		await expect(notification).toContainText(
			'Delivery folder contains a path-traversal segment and was rejected.',
		)
	})

	test("without recipients the report is mailed to the owner's own address", async ({
		page,
	}) => {
		mailTo(sinkPort)
		const set = await api.put(`/ocs/v2.php/cloud/users/${ADMIN}`, {
			form: { key: 'email', value: OWNER_EMAIL },
		})
		expect(
			set.ok(),
			`setting the owner's email failed: ${await set.text()}`,
		).toBeTruthy()
		const name = `Meldingen ${RUN} owner`
		const before = mails.length

		const report = await makeAndRun(name, {
			deliveryMode: 'email',
			recipients: [],
		})
		expect(report.lastStatus, `the run record: ${report.lastError}`).toBe(
			'success',
		)
		const sent = mails.slice(before)
		expect(sent.length, 'one mail went out').toBe(1)
		expect(sent[0].to, 'it went to the owner').toEqual([OWNER_EMAIL])

		const notification = await notificationFor(
			page,
			`Scheduled report "${name}" delivered`,
		)
		await expect(notification).toContainText(
			'ran and was emailed to its recipients.',
		)
	})

	test('without recipients and without an owner address the mail leg fails, and the owner is told why', async ({
		page,
	}) => {
		mailTo(sinkPort)
		const cleared = await api.put(`/ocs/v2.php/cloud/users/${ADMIN}`, {
			form: { key: 'email', value: '' },
		})
		expect(
			cleared.ok(),
			`clearing the owner's email failed: ${await cleared.text()}`,
		).toBeTruthy()
		const name = `Meldingen ${RUN} noaddress`
		const before = mails.length

		const report = await makeAndRun(name, {
			deliveryMode: 'email',
			recipients: [],
		})
		expect(report.lastStatus).toBe('failed')
		expect(mails.length - before, 'no mail went out').toBe(0)

		const notification = await notificationFor(
			page,
			`Scheduled report "${name}" failed`,
		)
		await expect(notification).toContainText(
			'No valid recipient email address available',
		)
	})
})
