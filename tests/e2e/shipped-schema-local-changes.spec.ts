/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A local change to an app-shipped schema survives the app's update, and the
 * administrator decides each conflict (local-changes-to-app-shipped-configuration 5.3).
 *
 * The whole path, through the surfaces an administrator and an app use:
 *
 * 1. An app ships v1.0.0 of a schema. Set up through the seed directory: every
 *    file there imports through `ConfigurationService::importFromApp()` under
 *    its own app id, unattended, exactly the call an app's repair step makes.
 * 2. The administrator edits the description of one property and adds a
 *    maxLength to another (`PUT /api/schemas/{id}`). The explainer
 *    (`GET /api/configuration/effective?key=schema.shippedBaseline`) lists both
 *    parts as `local`, each with who changed it.
 * 3. The app ships v1.1.0: a new description for the same property and a new
 *    property. The import completes, both local changes stay, the new property
 *    lands, and the clash is held as one conflict with both definitions.
 * 4. The administrator takes the shipped definition for that one part
 *    (`POST .../shipped-baseline/conflicts/accept`): only that part changes, the
 *    local maxLength stays, and no conflict is left.
 * 5. The administrator opens the decided schema on its page.
 *
 * Shells out to occ (seed import), so it SKIPS, naming why, when occ is not
 * reachable (`OR_OCC` or `NC_CONTAINER`, see ./occ-prefix.ts). It ends on the schema page,
 * where the administrator reads the decided definition.
 *
 * @spec openspec/specs/schema-import/spec.md
 */

import { expect, test } from '@playwright/test'
import { execSync } from 'node:child_process'
import { mkdirSync, rmSync, writeFileSync } from 'node:fs'
import { SchemaDetails } from './_page-routes.ts'
import { occPrefix } from './occ-prefix.ts'

const API = '/index.php/apps/openregister/api'
const RUN = Date.now().toString(36)
const SLUG = `e2e-shipped-${RUN}`
const SEED_DIR = process.env.OR_SEED_DIR || `/tmp/openregister-e2e-seed-${RUN}`
const OCC = occPrefix()
const CONTAINER =
	OCC !== null && OCC.startsWith('docker exec')
		? (process.env.NC_CONTAINER ?? null)
		: null

/**
 * Run occ on the instance under test.
 *
 * @param args The occ arguments
 * @return {string} What occ printed
 */
function occ(args: string): string {
	return execSync(`${OCC} ${args}`, { encoding: 'utf8' })
}

/**
 * The seed file an app version ships: one register and one schema.
 *
 * @param version The app version
 * @return {string} The file's JSON
 */
function shipped(version: '1.0.0' | '1.1.0'): string {
	const properties: Record<string, Record<string, unknown>> = {
		titel: { type: 'string', title: 'Titel' },
		status: {
			type: 'string',
			title: 'Status',
			description: version === '1.0.0' ? 'Shipped v1.0' : 'Shipped v1.1',
		},
	}
	if (version === '1.1.0') {
		properties.zaaktype = { type: 'string', title: 'Zaaktype' }
	}
	return JSON.stringify({
		openapi: '3.0.0',
		info: { title: 'e2e shipped schema', version },
		'x-openregister': { type: 'application' },
		paths: {},
		components: {
			registers: {
				[SLUG]: {
					slug: SLUG,
					title: 'E2E shipped',
					version,
					schemas: [SLUG],
				},
			},
			schemas: {
				[SLUG]: {
					slug: SLUG,
					title: 'E2E shipped item',
					version,
					properties,
				},
			},
		},
	})
}

/**
 * Put a file into the seed directory, on the host or inside the container.
 *
 * @param content The file's content
 * @return {void}
 */
function writeSeed(content: string): void {
	if (CONTAINER !== null) {
		execSync(
			`docker exec -i ${CONTAINER} sh -c 'mkdir -p ${SEED_DIR} && cat > ${SEED_DIR}/${SLUG}.json'`,
			{ input: content },
		)
		return
	}
	mkdirSync(SEED_DIR, { recursive: true })
	writeFileSync(`${SEED_DIR}/${SLUG}.json`, content)
}

test.describe('local changes to an app-shipped schema', () => {
	test.skip(
		OCC === null,
		'occ is not reachable (set OR_OCC or NC_CONTAINER): the shipped versions import through occ openregister:seed:import',
	)

	let previousSeedDir = ''

	test.beforeAll(() => {
		try {
			previousSeedDir = occ(
				'config:system:get openregister.seed_directory',
			).trim()
		} catch {
			previousSeedDir = ''
		}
		occ(`config:system:set openregister.seed_directory --value=${SEED_DIR}`)
	})

	test.afterAll(() => {
		if (previousSeedDir === '') {
			occ('config:system:delete openregister.seed_directory')
		} else {
			occ(
				`config:system:set openregister.seed_directory --value=${previousSeedDir}`,
			)
		}
		if (CONTAINER !== null) {
			execSync(`docker exec ${CONTAINER} rm -rf ${SEED_DIR}`)
		} else {
			rmSync(SEED_DIR, { recursive: true, force: true })
		}
	})

	test('keeps local edits through an update and lets the administrator take the shipped part', async ({
		page,
		request,
	}) => {
		// 1. The app ships v1.0.0.
		writeSeed(shipped('1.0.0'))
		expect(occ('openregister:seed:import')).toContain(`${SLUG}.json: imported`)

		const list = await request.get(`${API}/schemas`, {
			params: { _search: SLUG, _limit: '50' },
		})
		expect(list.ok()).toBeTruthy()
		const listed = await list.json()
		const schema = (listed.results ?? listed).find(
			(item: { slug?: string }) => item.slug === SLUG,
		)
		expect(schema, `schema ${SLUG} after the v1.0.0 import`).toBeTruthy()
		const id = schema.id

		// 2. The administrator changes one description and adds a maxLength.
		const current = await (await request.get(`${API}/schemas/${id}`)).json()
		const properties = current.properties
		properties.status.description = 'Local wording'
		properties.titel.maxLength = 80
		const edit = await request.put(`${API}/schemas/${id}`, {
			data: { properties, acknowledgeBreaking: true },
		})
		expect(edit.status()).toBe(200)

		const explained = await (
			await request.get(`${API}/configuration/effective`, {
				params: { key: 'schema.shippedBaseline', subject: `schema:${SLUG}` },
			})
		).json()
		expect(explained.divergence.shipped).toBe(true)
		expect(explained.divergence.appVersion).toBe('1.0.0')
		const local = Object.fromEntries(
			explained.divergence.divergences.map((d: { path: string }) => [
				d.path,
				d,
			]),
		)
		expect(local['properties.status.description']).toMatchObject({
			state: 'local',
			shipped: 'Shipped v1.0',
			live: 'Local wording',
			changedCause: 'person',
		})
		expect(local['properties.status.description'].changedBy).toBeTruthy()
		expect(local['properties.titel.maxLength']).toMatchObject({
			state: 'local',
			shippedPresent: false,
			live: 80,
		})

		// 3. The app ships v1.1.0: the import completes and keeps both local changes.
		writeSeed(shipped('1.1.0'))
		expect(occ('openregister:seed:import')).toContain(`${SLUG}.json: imported`)

		const updated = await (await request.get(`${API}/schemas/${id}`)).json()
		expect(updated.properties.status.description).toBe('Local wording')
		expect(updated.properties.titel.maxLength).toBe(80)
		expect(updated.properties.zaaktype).toBeTruthy()

		const conflicts = await (
			await request.get(`${API}/schemas/${id}/shipped-baseline/conflicts`)
		).json()
		expect(conflicts.appVersion).toBe('1.1.0')
		expect(conflicts.conflicts).toEqual([
			expect.objectContaining({
				path: 'properties.status.description',
				shipped: 'Shipped v1.1',
				live: 'Local wording',
			}),
		])

		// 4. The administrator takes the shipped definition for that one part.
		const accept = await request.post(
			`${API}/schemas/${id}/shipped-baseline/conflicts/accept`,
			{
				data: { path: 'properties.status.description' },
			},
		)
		expect(accept.status()).toBe(200)
		expect(await accept.json()).toMatchObject({
			applied: true,
			from: 'Local wording',
			to: 'Shipped v1.1',
		})

		const decided = await (await request.get(`${API}/schemas/${id}`)).json()
		expect(decided.properties.status.description).toBe('Shipped v1.1')
		expect(decided.properties.titel.maxLength).toBe(80)
		const left = await (
			await request.get(`${API}/schemas/${id}/shipped-baseline/conflicts`)
		).json()
		expect(left.conflicts).toEqual([])

		// 5. The administrator opens the decided schema on its page.
		await page.goto(`/index.php/apps/openregister${SchemaDetails(id)}`)
		await expect(
			page.getByRole('heading', { name: 'E2E shipped item' }).first(),
		).toBeVisible({ timeout: 30000 })
	})
})
