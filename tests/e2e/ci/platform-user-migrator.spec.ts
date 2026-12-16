import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PLATFORM USER MIGRATOR — a user's saved views and watches move to a second
 * instance through Nextcloud's user_migration app (`occ user:export` and
 * `occ user:import`).
 *
 * @e2e platform-user-migration::a-caseworkers-habits-move-with-them
 * @spec openspec/specs/platform-user-migration/spec.md
 *
 * What it proves: on the source a fictitious caseworker saves a view and
 * watches an object; the export carries both by slug and uuid, never the
 * object; on the target, which has the same register and schema slugs under
 * other ids, the import restores the view pointing at the target's own ids
 * and the watch on the object with the same uuid.
 *
 * It needs TWO instances with user_migration enabled and occ on both:
 *   NEXTCLOUD_URL / BASE_URL  the source (the usual base url)
 *   OR_OCC                    occ prefix for the source, e.g. `php /srv/nc/occ`
 *   OR_TARGET_URL             the target's base url
 *   OR_TARGET_OCC             occ prefix for the target
 *   OR_MIGRATION_DIR          a folder both occ commands can read and write
 *                             (default: the OS temp folder)
 * Without them the test skips and says why; one CI instance cannot run it.
 *
 * Hermetic: it creates its own user, register, schema and object on both
 * sides and removes them again.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import { mkdtempSync, readdirSync } from 'fs'
import { tmpdir } from 'os'
import { join } from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const API = '/index.php/apps/openregister/api'
const SOURCE = resolveBaseUrl()
const TARGET = process.env.OR_TARGET_URL ?? ''
const SOURCE_OCC = process.env.OR_OCC ?? ''
const TARGET_OCC = process.env.OR_TARGET_OCC ?? ''
const ADMIN = process.env.NEXTCLOUD_ADMIN_USER ?? 'admin'
const ADMIN_PASSWORD = process.env.NEXTCLOUD_ADMIN_PASSWORD ?? 'admin'

const RUN = Date.now().toString(36)
const USER = `mig-sanne-${RUN}`
const SOURCE_PASSWORD = `Bron-${RUN}-Wachtwoord!1`
const TARGET_PASSWORD = `Doel-${RUN}-Wachtwoord!2`
const REGISTER_SLUG = `migratie-register-${RUN}`
const SCHEMA_SLUG = `migratie-zaak-${RUN}`
const VIEW_NAME = 'Mijn lopende zaken'

/**
 * Run occ through a prefix with the password in the environment.
 *
 * @param prefix The occ command prefix
 * @param args The occ arguments
 * @param password Value for OC_PASS, when the command reads one
 * @return The output
 */
function occ(prefix: string, args: string, password = ''): string {
	return execSync(`${prefix} ${args}`, {
		encoding: 'utf8',
		maxBuffer: 32 * 1024 * 1024,
		env: { ...process.env, OC_PASS: password },
	})
}

/**
 * An API context for one instance and one user.
 *
 * @param baseURL The instance
 * @param user The user
 * @param password The password
 * @return The context
 */
async function contextFor(
	baseURL: string,
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/**
 * Create a register with one schema that every signed-in user may use.
 *
 * @param admin An administrator context on that instance
 * @return The register and schema ids
 */
async function registerWithSchema(
	admin: APIRequestContext,
): Promise<{ registerId: string; schemaId: string }> {
	const register = await admin.post(`${API}/registers`, {
		data: { title: 'Migratie register', slug: REGISTER_SLUG },
	})
	expect(
		register.status(),
		`register create failed: ${await register.text()}`,
	).toBe(201)
	const schema = await admin.post(`${API}/schemas`, {
		data: {
			title: 'Migratie zaak',
			slug: SCHEMA_SLUG,
			properties: { naam: { type: 'string' } },
			authorization: {
				read: ['authenticated'],
				create: ['authenticated'],
				update: ['authenticated'],
				delete: ['authenticated'],
			},
		},
	})
	expect(schema.status(), `schema create failed: ${await schema.text()}`).toBe(201)
	const registerId = String((await register.json()).id)
	const schemaId = String((await schema.json()).id)
	const linked = await admin.put(`${API}/registers/${registerId}`, {
		data: { schemas: [schemaId] },
	})
	expect(linked.ok(), 'the register carries the schema').toBeTruthy()
	return { registerId, schemaId }
}

test.describe.configure({ mode: 'serial' })

test.describe('platform user migrator across two instances', () => {
	test.skip(
		TARGET === '' || SOURCE_OCC === '' || TARGET_OCC === '',
		'needs a second instance: set OR_TARGET_URL, OR_OCC and OR_TARGET_OCC (and OR_MIGRATION_DIR when the two occ commands do not share a temp folder)',
	)

	const cleanup: Array<() => Promise<unknown>> = []

	test.afterAll(async () => {
		for (const step of cleanup.reverse()) {
			await step().catch(() => undefined)
		}
	})

	test("a caseworker's view and watch move with them", async () => {
		const dir = mkdtempSync(
			join(process.env.OR_MIGRATION_DIR ?? tmpdir(), 'or-user-migration-'),
		)

		// Source: a caseworker saves a view and watches an object.
		const sourceAdmin = await contextFor(SOURCE, ADMIN, ADMIN_PASSWORD)
		occ(SOURCE_OCC, `user:add --password-from-env ${USER}`, SOURCE_PASSWORD)
		cleanup.push(async () => occ(SOURCE_OCC, `user:delete ${USER}`))
		const src = await registerWithSchema(sourceAdmin)
		const created = await sourceAdmin.post(
			`${API}/objects/${src.registerId}/${src.schemaId}`,
			{ data: { naam: 'Zaak Dorpsstraat 4' } },
		)
		expect(
			created.status(),
			`object create failed: ${await created.text()}`,
		).toBe(201)
		const objectUuid = String((await created.json()).id)
		cleanup.push(async () => {
			await sourceAdmin.delete(
				`${API}/objects/${src.registerId}/${src.schemaId}/${objectUuid}`,
			)
			await sourceAdmin.delete(`${API}/schemas/${src.schemaId}`)
			await sourceAdmin.delete(`${API}/registers/${src.registerId}`)
		})

		const sanne = await contextFor(SOURCE, USER, SOURCE_PASSWORD)
		const view = await sanne.post(`${API}/views`, {
			data: {
				name: VIEW_NAME,
				query: {
					registers: [Number(src.registerId)],
					schemas: [Number(src.schemaId)],
				},
			},
		})
		expect(
			view.status(),
			`view create failed: ${await view.text()}`,
		).toBeLessThan(300)
		const watch = await sanne.put(
			`${API}/objects/${src.registerId}/${src.schemaId}/${objectUuid}/watch`,
		)
		expect(watch.ok(), `watch failed: ${await watch.text()}`).toBeTruthy()

		// Export: OpenRegister's part only, so the test does not depend on files or calendars.
		const exported = occ(
			SOURCE_OCC,
			`user:export --types=openregister ${USER} ${dir}`,
		)
		expect(exported).toContain('Export saved in')
		const archive = readdirSync(dir).find((name) => name.endsWith('.zip'))
		expect(archive, 'an export archive is written').toBeTruthy()

		// Target: the same slugs under other ids, and the object under the same uuid.
		const targetAdmin = await contextFor(TARGET, ADMIN, ADMIN_PASSWORD)
		const tgt = await registerWithSchema(targetAdmin)
		const copy = await targetAdmin.post(
			`${API}/objects/${tgt.registerId}/${tgt.schemaId}`,
			{ data: { id: objectUuid, naam: 'Zaak Dorpsstraat 4' } },
		)
		expect(
			copy.status(),
			`target object create failed: ${await copy.text()}`,
		).toBe(201)
		cleanup.push(async () => {
			await targetAdmin.delete(
				`${API}/objects/${tgt.registerId}/${tgt.schemaId}/${objectUuid}`,
			)
			await targetAdmin.delete(`${API}/schemas/${tgt.schemaId}`)
			await targetAdmin.delete(`${API}/registers/${tgt.registerId}`)
		})

		const imported = occ(TARGET_OCC, `user:import ${join(dir, String(archive))}`)
		cleanup.push(async () => occ(TARGET_OCC, `user:delete ${USER}`))
		expect(imported, 'OpenRegister reports what it restored').toContain(
			'OpenRegister: restored 2, not restored 0.',
		)

		// An export carries no password; give the imported account one to read as them.
		occ(
			TARGET_OCC,
			`user:resetpassword --password-from-env ${USER}`,
			TARGET_PASSWORD,
		)
		const sanneThere = await contextFor(TARGET, USER, TARGET_PASSWORD)

		const views = (await (await sanneThere.get(`${API}/views`)).json())
			.results as Array<{
			name: string
			query: { registers: unknown[]; schemas: unknown[] }
		}>
		const restored = views.find((v) => v.name === VIEW_NAME)
		expect(restored, 'the saved view is restored').toBeTruthy()
		expect(
			restored?.query.registers.map(String),
			'it points at the target register',
		).toEqual([tgt.registerId])
		expect(
			restored?.query.schemas.map(String),
			'it points at the target schema',
		).toEqual([tgt.schemaId])

		const object = await sanneThere.get(
			`${API}/objects/${tgt.registerId}/${tgt.schemaId}/${objectUuid}`,
		)
		expect(
			object.ok(),
			'the caseworker can read the object on the target',
		).toBeTruthy()
		expect(
			(await object.json())['@self'].watching,
			'the watch is restored',
		).toBe(true)
	})
})
