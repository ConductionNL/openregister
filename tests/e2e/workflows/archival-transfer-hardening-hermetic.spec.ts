import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E-DEPOT TRANSFER HARDENING, LIVE AND SELF-CONTAINED: BAGIT OUTPUT, DURABLE RETRY,
 * PROOF OF TRANSFER.
 *
 * The sibling archival-transfer-hardening.spec.ts asserts the same journeys on
 * fixtures that archival-transfer-hardening.seed.py draws up beforehand. This
 * one needs no seed step: it starts its own stand-in, seeds its own records and
 * lists, drives every job itself and cleans up, and it also checks the bag
 * manifests and Payload-Oxum byte for byte and the Archiving page's transfer tab.
 *
 * Scenario anchors, in the portable `<spec>::<slug>` form so they still resolve
 * once the change's specs are archived into `openspec/specs/`:
 *
 * @e2e edepot-bagit-output::connection-configured-for-bagit-produces-a-valid-bag
 * @e2e edepot-durable-retry::transport-failure-reschedules-instead-of-blocking
 * @e2e edepot-durable-retry::exhaustion-escalates-to-archivists
 * @e2e edepot-proof-of-transfer::proof-record-created-on-confirmation
 * @e2e edepot-proof-of-transfer::proof-survives-destruction-of-the-source
 *
 * THE E-DEPOT IS A STAND-IN. tests/e2e/support/edepot-stand-in.mjs listens on
 * a free loopback port in this process, takes the multipart `sip` part the
 * `rest_api` transport posts, keeps the bytes and answers with an ingest
 * reference. The transport uses its own Guzzle client, not Nextcloud's outbound
 * guard, so the instance reaches it when both run on one host. The packages
 * the specs inspect are the ones the stand-in received.
 *
 * WHAT IS SEEDED, AND WHAT IS NOT. A transfer list is written straight into the
 * `edepot-transfers` system register in the shape TransferListService::newList()
 * gives it, carrying the package format the connection is set to. The
 * eligibility sweep (TransferCheckJob) is not used: it scans every record on
 * the instance and would put other people's records on the list. Everything
 * after that is the real path: approve and create over the API, the queued
 * TransferExecutionJob, the transport, the result processing and the proofs.
 *
 * RUNNING THE JOBS. With `OR_OCC` (an occ command prefix, for example
 * `php /var/www/html/occ`) or `NC_CONTAINER`, the spec runs this run's own jobs
 * with `background-job:execute --force-execute`; the retry journey needs it,
 * because a retry is scheduled minutes ahead and the attempt cap is an app
 * config (`edepot_transfer_max_attempts`) with no API. Without occ the
 * transfer flows poll `/cron.php` and the retry journey is skipped by name.
 *
 * HERMETIC AND SELF-CLEANING. Register, schema, records, transfer lists,
 * destruction list, notifications, the e-Depot and archival settings and the
 * attempt cap are put back afterwards. Proofs of transfer are write-once by
 * design; the cleanup tries to remove them and the run reports any it could
 * not.
 */
import { exec } from 'child_process'
import { createHash } from 'crypto'
import * as fs from 'fs'
import * as net from 'net'
import * as path from 'path'
import { promisify } from 'util'
import { resolveBaseUrl } from '../base-url.ts'
import { readZip, startEdepotStandIn } from '../support/edepot-stand-in.mjs'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const NOTIFICATIONS = '/ocs/v2.php/apps/notifications/api/v2/notifications'
const JOB_CLASS = 'OCA\\OpenRegister\\BackgroundJob\\TransferExecutionJob'
const MAX_ATTEMPTS_KEY = 'edepot_transfer_max_attempts'
const STAND_IN_KEY = `standin-${RUN}`
const OCC_PREFIX = process.env.OR_OCC
	?? (process.env.NC_CONTAINER ? `docker exec -u www-data ${process.env.NC_CONTAINER} php occ` : null)
const run = promisify(exec)

type StandIn = Awaited<ReturnType<typeof startEdepotStandIn>>
type Json = Record<string, any>

/**
 * Run an occ command on the instance under test, or null when none is reachable.
 *
 * @param args The occ arguments
 * @return The output, or null
 */
async function occ(args: string): Promise<string | null> {
	if (OCC_PREFIX === null) {
		return null
	}
	// Asynchronous on purpose: a job occ runs posts to the stand-in in this
	// process, which a blocked event loop would never answer.
	const { stdout } = await run(`${OCC_PREFIX} ${args}`, { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 })
	return stdout
}

/**
 * An app config value through occ, or null when it is unset.
 *
 * @param key The openregister app config key
 * @return The value, or null
 */
async function appConfig(key: string): Promise<string | null> {
	try {
		return (await occ(`config:app:get openregister ${key}`))?.trim() ?? null
	} catch {
		return null
	}
}

/**
 * A loopback port nothing listens on: bind a free one and let it go again.
 *
 * @return The port
 */
async function closedPort(): Promise<number> {
	return new Promise((resolve, reject) => {
		const server = net.createServer()
		server.once('error', reject)
		server.listen(0, '127.0.0.1', () => {
			const port = (server.address() as net.AddressInfo).port
			server.close(() => resolve(port))
		})
	})
}

/**
 * The SHA-256 of some bytes, as lowercase hex.
 *
 * @param bytes The bytes
 * @return The digest
 */
function sha256(bytes: Buffer): string {
	return createHash('sha256').update(bytes).digest('hex')
}

/**
 * Read a BagIt `<checksum> <path>` manifest into a path to checksum map.
 *
 * @param text The manifest text
 * @return The checksums by path
 */
function manifest(text: string): Map<string, string> {
	const lines = text.split(/\r?\n/).filter((line) => line.trim() !== '')
	return new Map(lines.map((line) => {
		const [sum, ...rest] = line.trim().split(/\s+/)
		return [rest.join(' '), sum.toLowerCase()]
	}))
}

test.describe.configure({ mode: 'serial' })

test.describe('e-Depot transfer hardening, live and self-contained', () => {
	let admin: APIRequestContext
	let standIn: StandIn
	let downStandIn: StandIn | null = null
	let previousSettings: Json | null = null
	let previousArchival: Json | null = null
	const touchedConfig = new Map<string, string | null>()
	let registerId = ''
	let schemaId = ''
	let listRegisterId = ''
	let listSchemaId = ''
	const records: string[] = []
	const transferLists: string[] = []
	const destructionLists: string[] = []
	const leftovers: string[] = []
	let bagitList = ''
	let zipList = ''
	let delivered = false

	const recordUrl = (uuid: string): string => `${API}/objects/${registerId}/${schemaId}/${uuid}`
	const proofsUrl = `${API}/objects/edepot-transfers/edepotTransferProof`

	/**
	 * Create something and return its JSON, failing with the server's answer.
	 *
	 * @param url Where to POST
	 * @param data The body
	 * @return The created resource
	 */
	async function created(url: string, data: Json): Promise<Json> {
		const res = await admin.post(url, { data })
		expect(res.ok(), `create at ${url} failed: ${await res.text()}`).toBeTruthy()
		return res.json()
	}

	/**
	 * Set an app config value through occ, remembering what to put back.
	 *
	 * @param key The openregister app config key
	 * @param value The value
	 */
	async function setAppConfig(key: string, value: string): Promise<void> {
		if (!touchedConfig.has(key)) {
			touchedConfig.set(key, await appConfig(key))
		}
		await occ(`config:app:set openregister ${key} --value=${JSON.stringify(value)}`)
	}

	/**
	 * Point the e-Depot connection at an endpoint, with a package format.
	 *
	 * @param endpointUrl The endpoint
	 * @param packageFormat zip or bagit
	 */
	async function connect(endpointUrl: string, packageFormat: 'zip' | 'bagit'): Promise<void> {
		const res = await admin.put(`${API}/settings/edepot`, {
			data: { endpointUrl, transport: 'rest_api', authenticationType: 'api_key', apiKey: STAND_IN_KEY, packageFormat },
		})
		expect(res.status(), `e-Depot settings: ${await res.text()}`).toBe(200)
	}

	/**
	 * Seed an approved transfer list for records, in the connection's current package format.
	 *
	 * @param uuids The records on the list
	 * @return The list uuid
	 */
	async function approvedList(uuids: string[]): Promise<string> {
		const settings = await (await admin.get(`${API}/settings/edepot`)).json()
		const list = await created(`${API}/objects/edepot-transfers/edepotTransfer`, {
			status: 'in_review',
			objectReferences: uuids.map((uuid) => ({ uuid, schema: Number(schemaId), register: Number(registerId) })),
			exclusions: [],
			attempts: [],
			transferResult: null,
			packageFormat: settings.packageFormat,
			createdAt: new Date().toISOString(),
		})
		const uuid = String(list.id)
		transferLists.push(uuid)

		const approved = await admin.post(`${API}/transfers/${uuid}/approve`, { data: {} })
		expect(approved.status(), `approve: ${await approved.text()}`).toBe(200)
		expect((await approved.json()).status).toBe('approved')
		return uuid
	}

	/**
	 * Dispatch a transfer over the API and expect it queued.
	 *
	 * @param uuid The list uuid
	 */
	async function dispatch(uuid: string): Promise<void> {
		const res = await admin.post(`${API}/transfers`, { data: { transferListUuid: uuid } })
		expect(res.status(), `create: ${await res.text()}`).toBe(202)
		expect(await res.json()).toMatchObject({ transferListUuid: uuid, status: 'queued' })
	}

	/**
	 * The queued execution jobs of one transfer list, through occ.
	 *
	 * @param uuid The list uuid
	 * @return The jobs with their attempt number
	 */
	async function jobsFor(uuid: string): Promise<Array<{ id: string, attempt: number }>> {
		const listed = await occ(`background-job:list --output=json --limit=1000 --class="${JOB_CLASS.replace(/\\/g, '\\\\')}"`)
		return (JSON.parse(listed ?? '[]') as Array<{ id: string | number, argument: string }>)
			.map((job) => ({ id: String(job.id), argument: JSON.parse(job.argument || '{}') }))
			.filter((job) => job.argument.transferListId === uuid)
			.map((job) => ({ id: job.id, attempt: Number(job.argument.attempt) }))
	}

	/**
	 * Read one transfer list over the API.
	 *
	 * @param uuid The list uuid
	 * @return The list
	 */
	async function transfer(uuid: string): Promise<Json> {
		const res = await admin.get(`${API}/transfers/${uuid}`)
		expect(res.status(), `show: ${await res.text()}`).toBe(200)
		return res.json()
	}

	/**
	 * Run the next attempt of a transfer and return the list afterwards.
	 *
	 * With occ the one queued job of this list runs now, scheduled or not;
	 * without it /cron.php is polled until the attempt history grows.
	 *
	 * @param uuid The list uuid
	 * @return The list after the attempt
	 */
	async function runAttempt(uuid: string): Promise<Json> {
		const before = ((await transfer(uuid)).attempts ?? []).length
		if (OCC_PREFIX !== null) {
			const jobs = await jobsFor(uuid)
			expect(jobs, 'exactly one queued attempt for this list').toHaveLength(1)
			await occ(`background-job:execute ${jobs[0].id} --force-execute`)
			return transfer(uuid)
		}
		const deadline = Date.now() + 150_000
		let list = await transfer(uuid)
		while ((list.attempts ?? []).length === before && Date.now() < deadline) {
			await admin.get('/cron.php')
			await new Promise((resolve) => setTimeout(resolve, 1_500))
			list = await transfer(uuid)
		}
		return list
	}

	/**
	 * The proof of transfer for one record, or null.
	 *
	 * @param objectUuid The transferred record
	 * @return The proof
	 */
	async function proofOf(objectUuid: string): Promise<Json | null> {
		const res = await admin.get(`${proofsUrl}?objectUuid=${objectUuid}`)
		expect(res.status(), await res.text()).toBe(200)
		const rows = ((await res.json()).results ?? []) as Json[]
		return rows.find((row) => row.objectUuid === objectUuid) ?? null
	}

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		standIn = await startEdepotStandIn()

		// MDTO's `identificatie` needs the organisation; it has no settings API.
		if (OCC_PREFIX !== null && (await appConfig('organisation_identifier')) === null) {
			await setAppConfig('organisation_identifier', `e2e-${RUN}`)
		}

		const settings = await admin.get(`${API}/settings/edepot`)
		expect(settings.status(), 'read the e-Depot settings').toBe(200)
		previousSettings = await settings.json()

		const schema = await created(`${API}/schemas`, {
			title: `e2e edepot besluit ${RUN}`,
			slug: `e2e-edepot-besluit-${RUN}`,
			description: 'e2e',
			properties: { titel: { type: 'string', maxLength: 128 } },
			archive: { enabled: true, defaultNominatie: 'bewaren', defaultBewaartermijn: 'P20Y' },
		})
		schemaId = String(schema.id)
		const register = await created(`${API}/registers`, {
			title: `e2e edepot ${RUN}`,
			slug: `e2e-edepot-${RUN}`,
			description: 'e2e',
		})
		registerId = String(register.id)
		const attach = await admin.put(`${API}/registers/${registerId}`, {
			data: { title: `e2e edepot ${RUN}`, schemas: [Number(schemaId)] },
		})
		expect(attach.ok(), `attach schema: ${await attach.text()}`).toBeTruthy()

		for (const titel of ['Besluit 2001-001', 'Besluit 2001-002', 'Besluit 2001-003', 'Besluit 2001-004']) {
			const record = await created(`${API}/objects/${registerId}/${schemaId}`, { titel })
			records.push(String(record['@self'].id))
			expect(record['@self'].retention.bewaartermijn, 'the schema gives every record a retention period').toBe('P20Y')
		}
	})

	test.afterAll(async () => {
		if (previousSettings !== null) {
			const restore: Json = {
				endpointUrl: previousSettings.endpointUrl,
				transport: previousSettings.transport,
				authenticationType: previousSettings.authenticationType,
				packageFormat: previousSettings.packageFormat,
			}
			if (previousSettings.apiKey !== '***') {
				restore.apiKey = previousSettings.apiKey
			}
			await admin.put(`${API}/settings/edepot`, { data: restore }).catch(() => {})
		}
		if (previousArchival !== null) {
			await admin.patch(`${API}/settings/archival`, { data: previousArchival }).catch(() => {})
		}
		for (const [key, previous] of touchedConfig) {
			if (previous === null) {
				await occ(`config:app:delete openregister ${key}`)
			} else {
				await occ(`config:app:set openregister ${key} --value=${JSON.stringify(previous)}`)
			}
		}
		if (OCC_PREFIX !== null) {
			for (const uuid of transferLists) {
				for (const job of await jobsFor(uuid)) {
					// background-job:delete asks for a confirmation; answer it.
					await run(`echo y | ${OCC_PREFIX} background-job:delete ${job.id}`)
				}
			}
		}

		const notes = await admin.get(`${NOTIFICATIONS}?format=json`).catch(() => null)
		if (notes?.ok()) {
			for (const note of ((await notes.json()).ocs?.data ?? []) as Json[]) {
				// The transfer notifications, and the "register was updated" ones this run's registers raised.
				const ours = (note.object_type === 'transfer_list' && transferLists.includes(note.object_id))
					|| String(note.subject ?? '').includes(RUN)
				if (ours) {
					await admin.delete(`${NOTIFICATIONS}/${note.notification_id}`).catch(() => {})
				}
			}
		}

		for (const objectUuid of records) {
			const proof = await proofOf(objectUuid).catch(() => null)
			if (proof !== null) {
				await admin.delete(`${proofsUrl}/${proof.id}`)
				await admin.delete(`${API}/deleted/${proof.id}?force=true`)
				if ((await proofOf(objectUuid).catch(() => null)) !== null) {
					leftovers.push(`proof ${proof.id}`)
				}
			}
		}
		for (const uuid of transferLists) {
			await admin.delete(`${API}/objects/edepot-transfers/edepotTransfer/${uuid}`)
			await admin.delete(`${API}/deleted/${uuid}?force=true`)
		}
		for (const uuid of destructionLists) {
			await admin.delete(`${API}/objects/${listRegisterId}/${listSchemaId}/${uuid}`)
			await admin.delete(`${API}/deleted/${uuid}?force=true`)
		}
		for (const uuid of records) {
			await admin.delete(recordUrl(uuid))
			await admin.delete(`${API}/deleted/${uuid}?force=true`)
		}
		for (const [reg, sch] of [[registerId, schemaId], [listRegisterId, listSchemaId]]) {
			if (sch !== '') {
				await admin.delete(`${API}/schemas/${sch}`)
			}
			if (reg !== '') {
				await admin.delete(`${API}/registers/${reg}`)
			}
		}
		if (leftovers.length > 0) {
			// Write-once by design (edepot-proof-of-transfer); named so a reviewer can see what stayed.
			console.warn(`[archival-transfer-hardening] not removable: ${leftovers.join(', ')}`)
		}
		await standIn?.close()
		await downStandIn?.close()
		await admin?.dispose()
	})

	test('a BagIt connection sends a valid bag, and a zip connection still sends the plain SIP', async () => {
		test.setTimeout(240_000)

		await connect(standIn.url, 'bagit')
		bagitList = await approvedList([records[0]])
		expect((await transfer(bagitList)).packageFormat).toBe('bagit')
		await dispatch(bagitList)
		const sentBag = await runAttempt(bagitList)
		test.skip(
			OCC_PREFIX === null && (sentBag.attempts ?? []).length === 0,
			'without occ (OR_OCC or NC_CONTAINER) the spec polls /cron.php, and the instance queue did not reach the transfer job in 150 s',
		)
		test.skip(
			String(sentBag.attempts?.[0]?.error ?? '').includes('organisation_identifier'),
			'the instance has no organisation_identifier app config, and without occ (OR_OCC or NC_CONTAINER) the spec cannot set it',
		)
		expect(sentBag.status, JSON.stringify(sentBag.attempts)).toBe('completed')

		const bag = standIn.received.at(-1)
		expect(bag, 'the stand-in received a package').toBeTruthy()
		expect(bag!.headers['x-api-key'], 'the configured credential travels').toBe(STAND_IN_KEY)
		const entries = readZip(bag!.bytes)
		const names = [...entries.keys()]

		expect(entries.get('bagit.txt')?.toString('utf8')).toMatch(/BagIt-Version: 1\.0\r?\nTag-File-Character-Encoding: UTF-8/)
		const info = entries.get('bag-info.txt')?.toString('utf8') ?? ''
		expect(info).toContain(`External-Identifier: ${bagitList}`)
		expect(info).toMatch(/Bagging-Date: \d{4}-\d{2}-\d{2}/)
		expect(info).toMatch(/Payload-Oxum: \d+\.\d+/)

		const payload = names.filter((name) => name.startsWith('data/'))
		expect(payload).toContain('data/mets.xml')
		expect(payload.some((name) => name.startsWith(`data/objects/${records[0]}/`)), 'the record sits under data/').toBe(true)
		const tags = names.filter((name) => !name.startsWith('data/'))
		expect(tags.sort()).toEqual(['bag-info.txt', 'bagit.txt', 'manifest-sha256.txt', 'tagmanifest-sha256.txt'])

		const manifestSums = manifest(entries.get('manifest-sha256.txt')!.toString('utf8'))
		expect([...manifestSums.keys()].sort(), 'the manifest lists every payload file').toEqual(payload.sort())
		for (const name of payload) {
			expect(manifestSums.get(name), `checksum of ${name}`).toBe(sha256(entries.get(name)!))
		}
		const oxum = /Payload-Oxum: (\d+)\.(\d+)/.exec(info)!
		expect(Number(oxum[2]), 'Payload-Oxum counts the payload files').toBe(payload.length)
		expect(Number(oxum[1]), 'Payload-Oxum sums the payload bytes').toBe(payload.reduce((sum, name) => sum + entries.get(name)!.length, 0))
		const tagSums = manifest(entries.get('tagmanifest-sha256.txt')!.toString('utf8'))
		for (const name of ['bagit.txt', 'bag-info.txt', 'manifest-sha256.txt']) {
			expect(tagSums.get(name), `tag checksum of ${name}`).toBe(sha256(entries.get(name)!))
		}

		await connect(standIn.url, 'zip')
		zipList = await approvedList([records[1]])
		await dispatch(zipList)
		const sentZip = await runAttempt(zipList)
		expect(sentZip.status, JSON.stringify(sentZip.attempts)).toBe('completed')
		expect(sentZip.packageFormat).toBe('zip')

		const plain = readZip(standIn.received.at(-1)!.bytes)
		const plainNames = [...plain.keys()]
		expect(plainNames).toContain('mets.xml')
		expect(plainNames.some((name) => name.startsWith(`objects/${records[1]}/`))).toBe(true)
		expect(plainNames.filter((name) => name.startsWith('data/') || /^(bag-info|bagit|manifest-|tagmanifest-)/.test(name)), 'no bag files in a plain SIP').toEqual([])

		const listed = await admin.get(`${API}/transfers`)
		expect(listed.status()).toBe(200)
		const rows = ((await listed.json()).results ?? []) as Json[]
		expect(rows.filter((row) => [bagitList, zipList].includes(row.uuid)).map((row) => [row.uuid, row.status]).sort())
			.toEqual([[bagitList, 'completed'], [zipList, 'completed']].sort())
		delivered = true
	})

	test('a confirmed record has a proof that names the ingest reference and the package', async () => {
		test.skip(!delivered, 'the BagIt and zip transfers did not complete')
		const list = await transfer(bagitList)
		const reference = standIn.received.find((entry) => entry.reference !== null && entry.bytes.length > 0)?.reference
		expect(list.transferResult.objectResults[records[0]]).toMatchObject({ accepted: true, reference })
		expect(list.attempts.at(-1)).toMatchObject({ attempt: 1, transport: 'rest_api' })

		const proof = await proofOf(records[0])
		expect(proof, 'one proof per confirmed record').not.toBeNull()
		expect(proof).toMatchObject({
			objectUuid: records[0],
			transferUuid: bagitList,
			eDepotReference: reference,
			transportName: 'rest_api',
			packageId: bagitList,
			packageFormat: 'bagit',
		})
		// These records carry no payload files, so the per-file list is empty (and an
		// empty list is not stored); the manifest hash is the hash of that list as sent.
		const fileChecksums = proof!.fileChecksums ?? []
		expect(fileChecksums).toEqual([])
		expect(proof!.packageManifestSha256).toBe(sha256(Buffer.from(JSON.stringify(fileChecksums))))
		expect(Date.parse(proof!.confirmedAt)).not.toBeNaN()

		const record = await (await admin.get(recordUrl(records[0]))).json()
		expect(record['@self'].retention).toMatchObject({
			archiefstatus: 'transferred',
			eDepotReferentie: reference,
			transferProof: proof!.id,
		})
	})

	test('the archival page lists the transfers with their package format', async ({ browser }) => {
		test.skip(!delivered || !fs.existsSync(STORAGE_STATE), 'no completed transfer, or no logged-in session')
		const context = await browser.newContext({ storageState: STORAGE_STATE })
		const page = await context.newPage()
		try {
			await page.goto(`${BASE}/index.php/apps/openregister/archival`)
			await page.getByRole('tab', { name: 'Transfer to e-Depot' }).click()
			const table = page.locator('table').filter({ hasText: 'Transferred' }).first()
			await expect(table).toBeVisible({ timeout: 20_000 })
			await expect(table.getByText('bagit').first()).toBeVisible()
			await expect(table.getByText('zip').first()).toBeVisible()
		} finally {
			await context.close()
		}
	})

	test('an unreachable e-Depot grows the attempt history, recovers, and escalates once attempts run out', async () => {
		test.setTimeout(240_000)
		test.skip(OCC_PREFIX === null, 'needs occ (OR_OCC or NC_CONTAINER): retries are scheduled minutes ahead and the attempt cap has no API')

		await setAppConfig(MAX_ATTEMPTS_KEY, '3')

		// Journey one: down, then back before the cap.
		const port = await closedPort()
		await connect(`http://127.0.0.1:${port}/ingest`, 'zip')
		const recovering = await approvedList([records[2]])
		await dispatch(recovering)

		const failed = await runAttempt(recovering)
		expect(failed.status, 'a failed attempt is not a hard failure').toBe('in_progress')
		expect(failed.attempts).toHaveLength(1)
		expect(failed.attempts[0]).toMatchObject({ attempt: 1, transport: 'rest_api' })
		expect(failed.attempts[0].outcome).not.toBe('completed')
		expect(failed.attempts[0].error, 'the attempt says why it failed').toBeTruthy()
		expect((await jobsFor(recovering)).map((job) => job.attempt), 'the next attempt is scheduled, not run in-process').toEqual([2])

		downStandIn = await startEdepotStandIn({ port })
		const recovered = await runAttempt(recovering)
		expect(recovered.status, JSON.stringify(recovered.attempts)).toBe('completed')
		expect(recovered.attempts.map((a: Json) => a.attempt)).toEqual([1, 2])
		expect(downStandIn.received.filter((entry) => entry.reference !== null)).toHaveLength(1)
		expect(await jobsFor(recovering), 'nothing left scheduled after success').toEqual([])
		expect(await proofOf(records[2]), 'the recovered transfer has its proof').not.toBeNull()
		await downStandIn.close()
		downStandIn = null

		// Journey two: down until the cap, then the archivist hears about it.
		const exhausting = await approvedList([records[3]])
		await dispatch(exhausting)
		let list: Json = {}
		for (let attempt = 1; attempt <= 3; attempt++) {
			list = await runAttempt(exhausting)
			expect(list.attempts, `attempt ${attempt} is recorded`).toHaveLength(attempt)
		}
		expect(list.status).toBe('failed')
		expect(await jobsFor(exhausting), 'no automatic retry after exhaustion').toEqual([])
		expect(await proofOf(records[3]), 'a failed record has no proof').toBeNull()
		const record = await (await admin.get(recordUrl(records[3]))).json()
		expect(record['@self'].retention.archiefstatus).not.toBe('transferred')

		const notes = await admin.get(`${NOTIFICATIONS}?format=json`)
		expect(notes.status(), await notes.text()).toBe(200)
		const escalations = ((await notes.json()).ocs.data as Json[])
			.filter((note) => note.app === 'openregister' && note.object_type === 'transfer_list' && note.object_id === exhausting)
		expect(escalations, 'the archivist is notified once').toHaveLength(1)
		expect((await notes.json()).ocs.data.filter((note: Json) => note.object_id === recovering), 'no escalation for the recovered transfer').toEqual([])
	})
	test('the proof outlives the destruction of its record, and an edit of it is refused', async () => {
		test.setTimeout(240_000)
		test.skip(!delivered, 'the BagIt and zip transfers did not complete')
		const proof = (await proofOf(records[0]))!
		// A transferred record is read-only and only a destruction run removes it, so
		// every record this run transferred goes on the list, which also cleans up.
		const transferred: string[] = []
		for (const uuid of records) {
			const record = await (await admin.get(recordUrl(uuid))).json()
			if (record['@self']?.retention?.archiefstatus === 'transferred') {
				transferred.push(uuid)
			}
		}
		expect(transferred).toContain(records[0])

		const before = await admin.get(`${API}/settings/archival`)
		expect(before.status(), 'read the archival settings').toBe(200)
		previousArchival = await before.json()
		const listSchema = await created(`${API}/schemas`, {
			title: `e2e edepot destruction list ${RUN}`,
			slug: `e2e-edepot-destruction-list-${RUN}`,
			description: 'e2e',
			properties: {
				status: { type: 'string' },
				objects: { type: 'array' },
				excluded: { type: 'array' },
				approvals: { type: 'array' },
				decisions: { type: 'array' },
				createdBy: { type: 'string' },
				createdAt: { type: 'string' },
			},
		})
		listSchemaId = String(listSchema.id)
		listRegisterId = String((await created(`${API}/registers`, {
			title: `e2e edepot destruction lists ${RUN}`,
			slug: `e2e-edepot-destruction-lists-${RUN}`,
			description: 'e2e',
		})).id)
		const attach = await admin.put(`${API}/registers/${listRegisterId}`, {
			data: { title: `e2e edepot destruction lists ${RUN}`, schemas: [Number(listSchemaId)] },
		})
		expect(attach.ok(), await attach.text()).toBeTruthy()
		const patched = await admin.patch(`${API}/settings/archival`, {
			data: { ...previousArchival, destructionListRegister: Number(listRegisterId), destructionListSchema: Number(listSchemaId) },
		})
		expect(patched.status(), await patched.text()).toBeLessThan(300)

		const list = await created(`${API}/objects/${listRegisterId}/${listSchemaId}`, {
			status: 'in_review',
			createdBy: 'e2e',
			createdAt: new Date().toISOString(),
			objects: transferred.map((uuid) => ({ uuid, title: uuid, reviewer: null })),
			excluded: [],
			approvals: [],
			decisions: [],
		})
		const listId = String(list.id)
		destructionLists.push(listId)
		for (const uuid of transferred) {
			const entry = `${API}/archival/destruction-lists/${listId}/entries/${uuid}`
			const assigned = await admin.put(`${entry}/reviewer`, { data: { reviewer: ADMIN } })
			expect(assigned.status(), await assigned.text()).toBe(200)
			const decided = await admin.post(`${entry}/decision`, { data: { answer: 'destroy', reason: 'Overgebracht naar het e-Depot' } })
			expect(decided.status(), await decided.text()).toBe(200)
		}
		const approved = await admin.post(`${API}/archival/destruction-lists/${listId}/approve`, { data: {} })
		expect(approved.status(), await approved.text()).toBe(200)

		const destructionJob = 'OCA\\OpenRegister\\BackgroundJob\\DestructionExecutionJob'
		const deadline = Date.now() + 150_000
		let gone = false
		while (!gone && Date.now() < deadline) {
			const queued = await occ(`background-job:list --output=json --limit=1000 --class="${destructionJob.replace(/\\/g, '\\\\')}"`)
			if (queued !== null) {
				for (const job of JSON.parse(queued) as Array<{ id: string | number, argument: string }>) {
					if (JSON.parse(job.argument || '{}').destructionListUuid === listId) {
						await occ(`background-job:execute ${job.id} --force-execute`)
					}
				}
			} else {
				await admin.get('/cron.php')
				await new Promise((resolve) => setTimeout(resolve, 1_500))
			}
			gone = true
			for (const uuid of transferred) {
				gone = gone && (await admin.get(recordUrl(uuid))).status() === 404
			}
		}
		expect(gone, 'the destruction run removed the transferred records').toBe(true)

		const survivor = await admin.get(`${proofsUrl}/${proof.id}`)
		expect(survivor.status(), 'the proof is still retrievable').toBe(200)
		expect(await survivor.json()).toMatchObject({ objectUuid: records[0], eDepotReference: proof.eDepotReference })

		const edit = await admin.put(`${proofsUrl}/${proof.id}`, {
			data: { ...proof, eDepotReference: 'EDITED-AFTER-THE-FACT' },
		})
		expect(edit.status(), `an edit of a proof is refused: ${await edit.text()}`).toBeGreaterThanOrEqual(400)
		expect((await (await admin.get(`${proofsUrl}/${proof.id}`)).json()).eDepotReference).toBe(proof.eDepotReference)
	})
})
