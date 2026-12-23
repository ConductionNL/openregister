/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * e-Depot transfer hardening (archival-transfer-hardening): the three
 * durability journeys, against a live instance.
 *   1. BagIt output: a list drawn up while the connection writes BagIt reaches
 *      the e-Depot as an RFC 8493 bag (declaration, manifests, payload under
 *      data/), while a list drawn up under zip arrives as the plain SIP zip.
 *   2. Durable retry: an unreachable endpoint grows the attempt history and
 *      schedules the next attempt instead of failing; once the endpoint is
 *      back the next attempt completes. Left down, the list fails at the
 *      attempt cap and the archivist is notified.
 *   3. Proof of transfer: the completed transfer left a proof with the ingest
 *      reference and the package hash, the destruction workflow removed the
 *      source record, the proof is still there, and an edit of it is refused.
 *
 * There is no transfer screen in the app yet, so every journey is asserted
 * through the routes an archivist's screen would read (`/api/transfers`, the
 * proof object, the notifications API).
 *
 * Fixtures: `tests/e2e/workflows/archival-transfer-hardening.seed.py` drives
 * the real routes and background jobs against `edepot-stand-in.py` and prints
 * the OR_EDEPOT_* exports. OR_EDEPOT_RECEIVED_DIR is the stand-in's folder of
 * received packages. Without them the tests skip, naming what is missing.
 *
 * @e2e openspec/specs/edepot-bagit-output/spec.md#connection-configured-for-bagit-produces-a-valid-bag
 */

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import * as zlib from 'zlib'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API_BASE = '/index.php/apps/openregister/api'
const env = process.env

/**
 * The entries of a zip archive, read from its central directory.
 *
 * @param file The archive path.
 * @return Each entry's name and inflated content.
 */
function unzip(file: string): Map<string, Buffer> {
	const buffer = fs.readFileSync(file)
	const end = buffer.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]))
	const count = buffer.readUInt16LE(end + 10)
	let offset = buffer.readUInt32LE(end + 16)
	const entries = new Map<string, Buffer>()
	for (let i = 0; i < count; i++) {
		const method = buffer.readUInt16LE(offset + 10)
		const size = buffer.readUInt32LE(offset + 20)
		const nameLength = buffer.readUInt16LE(offset + 28)
		const extra =
			buffer.readUInt16LE(offset + 30) + buffer.readUInt16LE(offset + 32)
		const local = buffer.readUInt32LE(offset + 42)
		const name = buffer.toString('utf8', offset + 46, offset + 46 + nameLength)
		const start =
			local
			+ 30
			+ buffer.readUInt16LE(local + 26)
			+ buffer.readUInt16LE(local + 28)
		const raw = buffer.subarray(start, start + size)
		entries.set(name, method === 8 ? zlib.inflateRawSync(raw) : raw)
		offset += 46 + nameLength + extra
	}
	return entries
}

/**
 * The package the stand-in received for a completed transfer list.
 *
 * @param list The transfer list as `/api/transfers/{id}` answers it.
 * @return The path of the received package.
 */
function receivedPackage(list: Record<string, any>): string {
	const results = Object.values(list.transferResult?.objectResults ?? {}) as Array<
		Record<string, any>
	>
	const reference = String(results.find((r) => r.accepted)?.reference ?? '').split(
		'/',
	)[0]
	const dir = String(env.OR_EDEPOT_RECEIVED_DIR)
	const file = fs.readdirSync(dir).find((name) => name.startsWith(reference + '-'))
	expect(file, `the e-Depot received a package under ${reference}`).toBeTruthy()
	return path.join(dir, String(file))
}

test.describe('archival-transfer-hardening: e-Depot durability', () => {
	test.use({ storageState: STORAGE_STATE })

	test.beforeEach(async () => {
		test.skip(
			!fs.existsSync(STORAGE_STATE),
			'storageState not present: the app is not reachable in this environment',
		)
	})

	/**
	 * @e2e openspec/specs/edepot-bagit-output/spec.md#connection-configured-for-bagit-produces-a-valid-bag
	 * @e2e openspec/specs/edepot-bagit-output/spec.md#default-connections-are-unaffected
	 */
	test('a bagit connection delivers a bag, a zip connection the plain SIP', async ({
		request,
	}) => {
		test.skip(
			!env.OR_EDEPOT_BAGIT_FIXTURE
				|| !env.OR_EDEPOT_ZIP_FIXTURE
				|| !env.OR_EDEPOT_RECEIVED_DIR,
			'OR_EDEPOT_BAGIT_FIXTURE, OR_EDEPOT_ZIP_FIXTURE and OR_EDEPOT_RECEIVED_DIR come from archival-transfer-hardening.seed.py',
		)

		const bag = await (
			await request.get(`${API_BASE}/transfers/${env.OR_EDEPOT_BAGIT_FIXTURE}`)
		).json()
		expect(bag.packageFormat).toBe('bagit')
		expect(bag.status).toBe('completed')
		const bagEntries = unzip(receivedPackage(bag))
		const names = [...bagEntries.keys()]
		const declaration = names.find((name) => name.endsWith('bagit.txt'))
		expect(declaration, 'the bag declares itself').toBeTruthy()
		expect(bagEntries.get(String(declaration))!.toString()).toContain(
			'BagIt-Version: 1.0',
		)
		const root = String(declaration).replace(/bagit\.txt$/, '')
		expect(names).toContain(root + 'bag-info.txt')
		expect(names).toContain(root + 'tagmanifest-sha256.txt')
		const manifest = bagEntries
			.get(root + 'manifest-sha256.txt')!
			.toString()
			.trim()
			.split('\n')
		const payload = names.filter(
			(name) => name.startsWith(root + 'data/') && !name.endsWith('/'),
		)
		expect(payload.length, 'the payload sits under data/').toBeGreaterThan(0)
		expect(manifest.length, 'every payload file is in the manifest').toBe(
			payload.length,
		)

		const zip = await (
			await request.get(`${API_BASE}/transfers/${env.OR_EDEPOT_ZIP_FIXTURE}`)
		).json()
		expect(zip.packageFormat).toBe('zip')
		expect(zip.status).toBe('completed')
		const zipNames = [...unzip(receivedPackage(zip)).keys()]
		expect(
			zipNames.some((name) => name.endsWith('bagit.txt')),
			'a zip connection writes no bag',
		).toBe(false)
	})

	/**
	 * @e2e openspec/specs/edepot-durable-retry/spec.md#transport-failure-reschedules-instead-of-blocking
	 * @e2e openspec/specs/edepot-durable-retry/spec.md#exhaustion-escalates-to-archivists
	 */
	test('an unreachable endpoint is retried, and escalates once attempts run out', async ({
		request,
	}) => {
		test.skip(
			!env.OR_EDEPOT_RETRY_FIXTURE || !env.OR_EDEPOT_ESCALATE_FIXTURE,
			'OR_EDEPOT_RETRY_FIXTURE and OR_EDEPOT_ESCALATE_FIXTURE come from archival-transfer-hardening.seed.py',
		)

		const retried = await (
			await request.get(`${API_BASE}/transfers/${env.OR_EDEPOT_RETRY_FIXTURE}`)
		).json()
		expect(retried.attempts.map((a: any) => a.outcome)).toEqual([
			'failed',
			'completed',
		])
		expect(retried.attempts[0].error, 'the failed attempt says why').toContain(
			'Failed to connect',
		)
		expect(retried.status).toBe('completed')
		expect(
			env.OR_EDEPOT_RETRY_QUEUED,
			'the failure queued attempt 2 instead of failing the list',
		).toBe('2')

		const exhausted = await (
			await request.get(
				`${API_BASE}/transfers/${env.OR_EDEPOT_ESCALATE_FIXTURE}`,
			)
		).json()
		expect(exhausted.attempts.map((a: any) => a.outcome)).toEqual([
			'failed',
			'failed',
		])
		expect(exhausted.status).toBe('failed')

		const notifications = await request.get(
			'/ocs/v2.php/apps/notifications/api/v2/notifications?format=json',
			{
				headers: { 'OCS-APIRequest': 'true' },
			},
		)
		const escalation = ((await notifications.json()).ocs.data as any[]).find(
			(n) =>
				n.object_type === 'transfer_list'
				&& n.object_id === env.OR_EDEPOT_ESCALATE_FIXTURE,
		)
		expect(escalation, 'the archivist is notified').toBeTruthy()
		expect(escalation.subject).toBe('A transfer to the e-Depot failed')
	})

	/**
	 * @e2e openspec/specs/edepot-proof-of-transfer/spec.md#proof-record-created-on-confirmation
	 * @e2e openspec/specs/edepot-proof-of-transfer/spec.md#proof-survives-destruction-of-the-source
	 * @e2e openspec/specs/edepot-proof-of-transfer/spec.md#proof-records-cannot-be-altered
	 */
	test('a proof outlives its destroyed source and refuses an edit', async ({
		request,
	}) => {
		test.skip(
			!env.OR_EDEPOT_PROOF_FIXTURE || !env.OR_EDEPOT_SOURCE_FIXTURE,
			'OR_EDEPOT_PROOF_FIXTURE and OR_EDEPOT_SOURCE_FIXTURE come from archival-transfer-hardening.seed.py',
		)
		const [register, schema, id] = String(env.OR_EDEPOT_PROOF_FIXTURE).split('/')
		const proofUrl = `${API_BASE}/objects/${register}/${schema}/${id}`

		const source = await request.get(
			`${API_BASE}/objects/${env.OR_EDEPOT_SOURCE_FIXTURE}`,
		)
		expect(
			source.status(),
			'the destruction workflow removed the source record',
		).toBe(404)

		const proof = await request.get(proofUrl)
		expect(proof.status(), 'the proof is still retrievable').toBe(200)
		const body = await proof.json()
		expect(body.objectUuid).toBe(
			String(env.OR_EDEPOT_SOURCE_FIXTURE).split('/')[2],
		)
		expect(body.eDepotReference).toMatch(/^EDEPOT-/)
		expect(body.packageManifestSha256).toMatch(/^[0-9a-f]{64}$/)

		const edit = await request.patch(proofUrl, {
			headers: { 'Content-Type': 'application/json' },
			data: { eDepotReference: 'changed afterwards' },
		})
		expect(edit.status(), 'an edit of a proof is refused').toBe(405)
		expect((await (await request.get(proofUrl)).json()).eDepotReference).toBe(
			body.eDepotReference,
		)
	})
})
