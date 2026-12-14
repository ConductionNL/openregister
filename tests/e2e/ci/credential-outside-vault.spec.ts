import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A SECRET HELD IN AN OUTSIDE VAULT, USED THROUGH THE BROKER'S PROXY.
 *
 * Change `credential-outside-vault-reference` task 3.3 (spec `credential-broker`):
 *
 * @e2e credential-broker::an-administrator-keeps-a-source-password-in-hashicorp-vault
 *
 * Over HTTP against a real OpenBao: a vault connection (provider
 * `outside-vault`, token login) and an outside credential (`custody: outside`,
 * `vaultRef`) are created, a source is called through the proxy, and the
 * upstream reports the Authorization header it received. It carries the value
 * the vault holds, and after the value is changed in the vault the next call
 * carries the new one. The value never appears in the credential listing, and
 * an app the credential does not allow is refused.
 *
 * NEEDS THE RIG. tests/e2e/ci/outside-vault-rig.sh (run from the Nextcloud
 * root) starts OpenBao in dev mode behind TLS on https://vault.example.com and
 * an echo for the provider host https://api.mollie.com, both on 127.0.0.1 with
 * a certificate this Nextcloud trusts. Without it the tests skip and say so.
 *
 * HERMETIC. It creates its own credentials and vault entry and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const BAO_ADDR = process.env.OUTSIDE_VAULT_ADDR || 'http://127.0.0.1:8200'
const BAO_TOKEN = process.env.OUTSIDE_VAULT_ROOT_TOKEN || 'or-e2e-root'

const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const PATH = `openregister-e2e/${RUN}`
const APP = 'integriq'

test.describe.configure({ mode: 'serial', timeout: 120_000 })

test.describe('a secret held in an outside vault, used through the broker proxy', () => {
	let admin: APIRequestContext
	let bao: APIRequestContext
	let rigMissing = ''
	const made: string[] = []

	/** Put a value at the test's path in the vault's KV v2 mount. */
	async function putInVault(value: string): Promise<void> {
		const res = await bao.post(`/v1/secret/data/${PATH}`, {
			data: { data: { password: value } },
		})
		expect(res.ok(), `vault write failed: ${await res.text()}`).toBeTruthy()
	}

	/** Create a credential as the admin and remember it for cleanup. */
	async function createCredential(body: Record<string, unknown>): Promise<string> {
		const res = await admin.post(`${API}/credentials`, { data: body })
		expect(
			res.status(),
			`credential create failed: ${await res.text()}`,
		).toBeLessThan(300)
		const id = String((await res.json()).id)
		made.push(id)
		return id
	}

	/** Call the provider through the broker as an app; answer the upstream's JSON body. */
	async function callThroughProxy(id: string, appId: string) {
		return admin.post(`${API}/credentials/${id}/session-request`, {
			data: { appId, method: 'GET', path: '/v2/methods' },
		})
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
		bao = await pwRequest.newContext({
			baseURL: BAO_ADDR,
			extraHTTPHeaders: { 'X-Vault-Token': BAO_TOKEN },
		})
		const health = await bao.get('/v1/sys/health').catch(() => null)
		if (health === null || health.ok() === false) {
			rigMissing = `no OpenBao at ${BAO_ADDR}; run tests/e2e/ci/outside-vault-rig.sh`
		}
	})

	test.afterAll(async () => {
		for (const id of made.reverse()) {
			await admin.delete(`${API}/credentials/${id}`)
		}
		if (rigMissing === '') {
			await bao.delete(`/v1/secret/metadata/${PATH}`)
		}
	})

	test('a brokered call carries the value the vault holds, read again on the next call', async () => {
		test.skip(rigMissing !== '', rigMissing)

		await putInVault(`vault-value-${RUN}-1`)
		const connection = await createCredential({
			name: `e2e vault ${RUN}`,
			provider: 'outside-vault',
			secret: BAO_TOKEN,
			instanceBaseUrl: 'https://vault.example.com',
			vaultAuthMethod: 'token',
			vaultMount: 'secret',
		})
		const outside = await createCredential({
			name: `e2e outside ${RUN}`,
			provider: 'mollie',
			allowedApps: [APP],
			custody: 'outside',
			vaultRef: { connection, path: PATH, key: 'password' },
		})

		const first = await callThroughProxy(outside, APP)
		expect(first.status(), await first.text()).toBe(200)
		const upstream = JSON.parse((await first.json()).body)
		expect(upstream.authorization).toBe(`Bearer vault-value-${RUN}-1`)
		expect(upstream.uri).toBe('/v2/methods')

		await putInVault(`vault-value-${RUN}-2`)
		const second = await callThroughProxy(outside, APP)
		expect(second.status(), await second.text()).toBe(200)
		expect(JSON.parse((await second.json()).body).authorization).toBe(
			`Bearer vault-value-${RUN}-2`,
		)

		const listed = await admin.get(`${API}/credentials`)
		expect(listed.status()).toBe(200)
		const listing = await listed.text()
		expect(listing).not.toContain(`vault-value-${RUN}`)
		const row = (JSON.parse(listing).results ?? JSON.parse(listing)).find(
			(c: { id: string }) => c.id === outside,
		)
		expect(row?.custody).toBe('outside')
		expect(row?.vaultRef?.path).toBe(PATH)
		expect(row?.lastReadAt, 'a read the vault answered is stamped').toBeTruthy()
	})

	test('an app the credential does not allow is refused', async () => {
		test.skip(rigMissing !== '', rigMissing)

		const outside = made[1]
		test.skip(outside === undefined, 'needs the credential of the first test')
		const res = await callThroughProxy(outside, 'not-an-allowed-app')
		expect(res.status()).toBe(403)
		expect(await res.text()).not.toContain(`vault-value-${RUN}`)
	})
})
