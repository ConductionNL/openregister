/**
 * Platform team resource provider: a team page lists the objects that name the
 * team, and a schema that did not opt in stays off it.
 *
 * API-level, against Nextcloud's own Teams endpoint, so it proves what the
 * Contacts team page reads: `GET /ocs/v2.php/teams/{teamId}/resources`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-05-platform-team-resource-provider/tasks.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { randomBytes } from 'crypto'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const API = '/index.php/apps/openregister/api'
const RUN = randomBytes(4).toString('hex')
const ADMIN = process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.OR_PASS || 'admin'

/** The JSON body of a response, failing the test with its text when it is not 2xx. */
async function ok(
	response: Awaited<ReturnType<APIRequestContext['get']>>,
	what: string,
): Promise<any> {
	expect(
		response.ok(),
		`${what}: ${response.status()} ${await response.text()}`,
	).toBe(true)
	return response.json()
}

test.describe('team resources', () => {
	test.setTimeout(90_000)

	let admin: APIRequestContext
	let teamId = ''
	const created: { registers: number[]; schemas: number[] } = {
		registers: [],
		schemas: [],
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

		const team = await ok(
			await admin.post('/ocs/v2.php/apps/circles/circles', {
				data: { name: `Team Vergunningen ${RUN}` },
			}),
			'create the team',
		)
		teamId = team.ocs.data.id
	})

	test.afterAll(async () => {
		for (const id of created.registers) {
			await admin.delete(`${API}/registers/${id}`)
		}
		for (const id of created.schemas) {
			await admin.delete(`${API}/schemas/${id}`)
		}
		if (teamId !== '') {
			await admin.delete(`/ocs/v2.php/apps/circles/circles/${teamId}`)
		}
		await admin.dispose()
	})

	test('a team page lists its cases and leaves an opted-out schema off', async () => {
		const properties = { title: { type: 'string' }, team: { type: 'string' } }
		const caseSchema = await ok(
			await admin.post(`${API}/schemas`, {
				data: {
					title: 'Zaak',
					slug: `zaak-team-${RUN}`,
					properties,
					configuration: {
						'x-openregister-team-resources': { teamProperty: 'team' },
					},
				},
			}),
			'create the opted-in schema',
		)
		const noteSchema = await ok(
			await admin.post(`${API}/schemas`, {
				data: { title: 'Notitie', slug: `notitie-team-${RUN}`, properties },
			}),
			'create the opted-out schema',
		)
		created.schemas.push(caseSchema.id, noteSchema.id)

		const register = await ok(
			await admin.post(`${API}/registers`, {
				data: {
					title: `Team ${RUN}`,
					slug: `team-${RUN}`,
					schemas: [caseSchema.id, noteSchema.id],
				},
			}),
			'create the register',
		)
		created.registers.push(register.id)

		const theCase = await ok(
			await admin.post(`${API}/objects/${register.id}/${caseSchema.id}`, {
				data: { title: 'Dakkapel Lindelaan 4', team: teamId },
			}),
			'create the case',
		)
		const otherCase = await ok(
			await admin.post(`${API}/objects/${register.id}/${caseSchema.id}`, {
				data: { title: 'Schutting Beukenhof 2', team: 'another-team' },
			}),
			"create another team's case",
		)
		const note = await ok(
			await admin.post(`${API}/objects/${register.id}/${noteSchema.id}`, {
				data: { title: 'Interne notitie', team: teamId },
			}),
			'create the note',
		)

		const page = await ok(
			await admin.get(`/ocs/v2.php/teams/${teamId}/resources`),
			'read the team page',
		)
		const ours = (
			page.ocs.data.resources as Array<{
				id: string
				label: string
				url: string
				provider: { id: string }
			}>
		).filter((resource) => resource.provider.id === 'openregister')
		const ids = ours.map((resource) => resource.id)

		expect(ids, "the team's case is on its page").toContain(theCase.id)
		expect(ids, 'a case of another team is not').not.toContain(otherCase.id)
		expect(ids, 'a schema that did not opt in stays off the page').not.toContain(
			note.id,
		)

		const listed = ours.find((resource) => resource.id === theCase.id)
		expect(listed?.label).toBe('Dakkapel Lindelaan 4')
		expect(listed?.url).toContain(
			`/apps/openregister/objects/${register.id}/${caseSchema.id}/${theCase.id}`,
		)
	})
})
