import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A FLOW READ FROM ITS OBJECT KEEPS TO ITS ORGANISATION.
 *
 * With the app setting `flows_read_from_objects` on, the flow list and the
 * flow detail read `flow` objects through the objects' RBAC and multitenancy
 * (FlowObjectReader) instead of the flow table. This spec checks the boundary
 * that move is for: a flow whose object belongs to another organisation is not
 * listed and opening it answers 404, the same answer as an unknown uuid.
 *
 * Like the cross-register tenancy spec it asserts an identity before the
 * negation: the owner reads the flow back from the object path first, so a
 * flow that never reached an object cannot make the "not listed" check pass.
 *
 * Needs occ (see occ-prefix.ts) to switch the setting and copy the flow into
 * its object; without occ the spec is skipped, and says so.
 *
 * @e2e flow-storage::a-user-who-cannot-read-the-object-cannot-read-the-flow
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()

/** A short unique suffix so repeated runs never collide. */
const RUN = Math.random().toString(36).slice(2, 10)

/* The two seeded accounts the object-sharing and tenancy specs use. */
const OWNER = 'e2e-owner'
const OTHER = 'e2e-other'
const PASS = 'E2e-Share-Pass-123'

const API = '/index.php/apps/openregister/api'
const SETTING = 'flows_read_from_objects'

/**
 * Run an occ command on the instance under test, or null when none is reachable.
 *
 * @param args The occ arguments
 * @return The output, or null
 */
function occ(args: string): string | null {
	const prefix = occPrefix()
	if (prefix === null) {
		return null
	}
	return execSync(`${prefix} ${args}`, {
		encoding: 'utf8',
		maxBuffer: 32 * 1024 * 1024,
	})
}

/** Build an API context authenticated as one user. */
async function contextFor(user: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/** The caller's active organisation uuid, or '' when they have none. */
async function activeOrganisation(ctx: APIRequestContext): Promise<string> {
	const active = await ctx.get(`${API}/organisations/active`)
	if (!active.ok()) {
		return ''
	}

	return String((await active.json()).activeOrganisation?.uuid ?? '')
}

/** Give one user their own organisation, make it active and return its uuid. */
async function ownOrganisation(
	ctx: APIRequestContext,
	name: string,
): Promise<string> {
	const created = await ctx.post(`${API}/organisations`, {
		data: { name, description: 'e2e flow tenancy fixture' },
	})
	expect(
		created.ok(),
		`could not create ${name}: ${await created.text()}`,
	).toBeTruthy()

	const uuid = String((await created.json()).organisation?.uuid ?? '')
	expect(uuid, 'the organisation create returned no uuid').toBeTruthy()

	const activated = await ctx.post(
		`${API}/organisations/${encodeURIComponent(uuid)}/set-active`,
	)
	expect(
		activated.ok(),
		`could not activate ${name}: ${await activated.text()}`,
	).toBeTruthy()
	expect(await activeOrganisation(ctx)).toBe(uuid)

	return uuid
}

/** The names of the flows a caller is listed. */
async function listedNames(ctx: APIRequestContext): Promise<string[]> {
	const listed = await ctx.get(`${API}/flows?limit=500`)
	expect(listed.ok(), await listed.text()).toBeTruthy()

	return ((await listed.json()).results ?? []).map((flow: { name?: string }) =>
		String(flow.name ?? ''),
	)
}

test.describe('flows read from flow objects keep to their organisation', () => {
	test("another organisation's flow is not listed and opening it answers 404", async () => {
		test.skip(
			occPrefix() === null,
			'needs occ to switch flows_read_from_objects and copy flows into objects',
		)

		const owner = await contextFor(OWNER)
		const other = await contextFor(OTHER)
		const ownerBefore = await activeOrganisation(owner)
		const otherBefore = await activeOrganisation(other)
		const settingBefore = (
			occ(`config:app:get openregister ${SETTING}`) ?? ''
		).trim()
		const name = `${RUN} tenancy flow`
		let flowId = ''

		try {
			const ownerOrg = await ownOrganisation(owner, `${RUN} flow owner org`)
			const otherOrg = await ownOrganisation(other, `${RUN} flow other org`)
			expect(
				otherOrg,
				'the two users ended up in the same organisation',
			).not.toBe(ownerOrg)

			const created = await owner.post(`${API}/flows`, {
				data: {
					name,
					description: 'e2e flow tenancy',
					trigger: 'manual',
					nodes: [],
					edges: [],
				},
			})
			expect(created.status(), await created.text()).toBe(201)
			flowId = String((await created.json()).id ?? '')
			expect(flowId, 'the flow create returned no id').toBeTruthy()

			occ('openregister:flows:to-objects --apply')
			occ(`config:app:set openregister ${SETTING} --value=true --type=boolean`)

			// Identity first: the owner reads the flow from its object.
			const ownRead = await owner.get(`${API}/flows/${flowId}`)
			expect(ownRead.status(), await ownRead.text()).toBe(200)
			expect(await listedNames(owner)).toContain(name)

			// Then the boundary: the other organisation neither lists nor opens it.
			expect(await listedNames(other)).not.toContain(name)
			const otherRead = await other.get(`${API}/flows/${flowId}`)
			expect(otherRead.status(), await otherRead.text()).toBe(404)
		} finally {
			if (settingBefore === '') {
				occ(`config:app:delete openregister ${SETTING}`)
			} else {
				occ(
					`config:app:set openregister ${SETTING} --value=${settingBefore} --type=boolean`,
				)
			}
			if (flowId !== '') {
				await owner.delete(`${API}/flows/${flowId}`)
			}
			if (ownerBefore !== '') {
				await owner.post(
					`${API}/organisations/${encodeURIComponent(ownerBefore)}/set-active`,
				)
			}
			if (otherBefore !== '') {
				await other.post(
					`${API}/organisations/${encodeURIComponent(otherBefore)}/set-active`,
				)
			}
			await owner.dispose()
			await other.dispose()
		}
	})
})
