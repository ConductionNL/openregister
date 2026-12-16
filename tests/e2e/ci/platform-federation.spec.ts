/**
 * A schema share sent to a second instance: accept, open, revoke, fail to open.
 *
 * Needs two Nextcloud instances with OpenRegister that can reach each other.
 * The instance under test (NEXTCLOUD_URL / BASE_URL) shares; the second one is
 * named in OR_REMOTE_URL and receives. Without OR_REMOTE_URL the spec skips.
 * When the two reach each other on plain http (a local pair), both need
 * `allow_local_remote_servers`, and the cloud id names the scheme so that
 * Nextcloud's OCM discovery does not try https first.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-05-platform-cloud-federation-provider/tasks.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'

const API = '/index.php/apps/openregister/api'
const REMOTE_URL = (process.env.OR_REMOTE_URL ?? '').replace(/\/$/, '')
const REMOTE_USER = process.env.OR_REMOTE_USER ?? 'admin'
const REMOTE_PASS = process.env.OR_REMOTE_PASS ?? 'admin'

/**
 * The address the remote instance uses to reach the instance under test.
 *
 * @param baseURL The base URL of the instance under test.
 * @return {string} OR_URL_FROM_REMOTE, or the base URL itself.
 */
function sharingInstanceAsSeenFromRemote(baseURL: string): string {
	return (process.env.OR_URL_FROM_REMOTE ?? baseURL).replace(/\/$/, '')
}

/**
 * The federated cloud id of the remote user, with the scheme when it is http.
 *
 * @return {string} For example `admin@http://localhost:8081`.
 */
function remoteCloudId(): string {
	const remote = REMOTE_URL.startsWith('https://')
		? REMOTE_URL.slice('https://'.length)
		: REMOTE_URL
	return `${REMOTE_USER}@${remote}`
}

/**
 * Create a JSON resource and return its body, failing on any non-2xx answer.
 *
 * @param api The request context of the instance.
 * @param path The API path below /apps/openregister/api.
 * @param data The JSON body.
 * @return {Promise<Record<string, unknown>>} The created resource.
 */
async function post(
	api: APIRequestContext,
	path: string,
	data: object,
): Promise<Record<string, unknown>> {
	const response = await api.post(`${API}${path}`, { data })
	expect(
		response.ok(),
		`POST ${path}: ${response.status()} ${await response.text()}`,
	).toBe(true)
	return response.json()
}

test.describe('platform cloud federation', () => {
	test.skip(REMOTE_URL === '', 'OR_REMOTE_URL names no second instance')
	test.setTimeout(120_000)

	test('a share to a second instance is accepted, opened, revoked and then refused', async ({
		request,
		baseURL,
	}) => {
		const remote = await playwrightRequest.newContext({
			baseURL: REMOTE_URL,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Authorization: `Basic ${Buffer.from(`${REMOTE_USER}:${REMOTE_PASS}`).toString('base64')}`,
			},
		})
		const suffix = Date.now().toString(36)
		const cleanup: Array<() => Promise<unknown>> = []

		try {
			// The sharing side: a schema that declares it may be federated, in a register, with one object.
			const schema = await post(request, '/schemas', {
				title: `Gedeeld bericht ${suffix}`,
				slug: `gedeeld-bericht-${suffix}`,
				properties: { titel: { type: 'string' } },
				configuration: { federatable: true },
			})
			cleanup.push(() => request.delete(`${API}/schemas/${schema.id}`))
			const register = await post(request, '/registers', {
				title: `Federatie ${suffix}`,
				slug: `federatie-${suffix}`,
				schemas: [schema.id],
			})
			cleanup.push(() => request.delete(`${API}/registers/${register.id}`))
			const object = await post(
				request,
				`/objects/${register.slug}/${schema.slug}`,
				{ titel: 'Bericht over de Lindelaan' },
			)

			// Share the schema with the remote user; the far side has not answered yet.
			const share = await post(request, '/federation/shares', {
				scope: 'schema',
				register: register.id,
				schema: schema.id,
				permissions: 'read',
				sharedWith: remoteCloudId(),
				remoteInstanceUrl: REMOTE_URL,
			})
			expect(share.direction).toBe('outgoing')
			expect(share.status).toBe('pending')
			const token = String(share.shareToken)
			cleanup.push(() =>
				request.delete(`${API}/federation/shares/${share.id}`),
			)

			// The remote holds it as a pending incoming share and accepts it.
			const incomingList = await (
				await remote.get(`${API}/federation/shares?direction=incoming`)
			).json()
			const incoming = (
				incomingList.results as Array<Record<string, unknown>>
			).find(
				(candidate) =>
					String(candidate.remoteProviderId) === String(share.id)
					&& candidate.status === 'pending',
			)
			expect(incoming, 'the remote received the share').toBeTruthy()
			const accepted = await post(
				remote,
				`/federation/shares/${incoming!.id}/accept`,
				{},
			)
			expect(accepted.status).toBe('accepted')

			// The accept reached the sharing side.
			await expect
				.poll(async () => {
					const list = await (
						await request.get(
							`${API}/federation/shares?direction=outgoing`,
						)
					).json()
					return (list.results as Array<Record<string, unknown>>).find(
						(candidate) => candidate.id === share.id,
					)?.status
				})
				.toBe('accepted')

			// Open: a shadow schema on the remote reads the shared object live.
			const shadow = await post(remote, '/schemas', {
				title: `Gedeelde berichten ${suffix}`,
				slug: `gedeelde-berichten-${suffix}`,
				properties: { titel: { type: 'string' } },
				configuration: {
					'x-openregister-object-source': {
						provider: 'federated',
						readOnly: true,
						config: {
							remoteUrl: sharingInstanceAsSeenFromRemote(baseURL!),
							shareToken: token,
						},
					},
				},
			})
			cleanup.push(() => remote.delete(`${API}/schemas/${shadow.id}`))
			const partner = await post(remote, '/registers', {
				title: `Partner ${suffix}`,
				slug: `partner-${suffix}`,
				schemas: [shadow.id],
			})
			cleanup.push(() => remote.delete(`${API}/registers/${partner.id}`))

			const opened = await remote.get(
				`${API}/objects/${partner.slug}/${shadow.slug}`,
			)
			expect(opened.status()).toBe(200)
			const openedBody = await opened.json()
			expect(
				openedBody.results.map((row: Record<string, unknown>) => row.id),
			).toContain(object.id)
			expect(
				openedBody.results.find(
					(row: Record<string, unknown>) => row.id === object.id,
				).titel,
			).toBe('Bericht over de Lindelaan')

			// Revoke on the sharing side; the remote learns of it.
			const revoked = await request.delete(
				`${API}/federation/shares/${share.id}`,
			)
			expect(revoked.status()).toBe(200)
			expect((await revoked.json()).status).toBe('revoked')
			await expect
				.poll(async () => {
					const list = await (
						await remote.get(
							`${API}/federation/shares?direction=incoming`,
						)
					).json()
					return (list.results as Array<Record<string, unknown>>).find(
						(candidate) => candidate.id === incoming!.id,
					)?.status
				})
				.toBe('revoked')

			// Fail to open: the shadow schema shows nothing and the token is refused at the source.
			const afterRevoke = await (
				await remote.get(`${API}/objects/${partner.slug}/${shadow.slug}`)
			).json()
			expect(
				afterRevoke.results.map((row: Record<string, unknown>) => row.id),
			).not.toContain(object.id)
			const direct = await remote.get(
				`${sharingInstanceAsSeenFromRemote(baseURL!)}${API}/federation/${token}/objects`,
				{
					headers: { Authorization: `Bearer ${token}` },
				},
			)
			expect(direct.status()).toBe(403)
		} finally {
			for (const undo of cleanup.reverse()) {
				await undo().catch(() => undefined)
			}
			await remote.dispose()
		}
	})
})
