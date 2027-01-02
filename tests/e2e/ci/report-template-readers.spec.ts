import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REPORT TEMPLATE READERS: who lists, reads and renders a report template, over HTTP.
 *
 * @e2e rapportage-bi-export::a-private-template-is-read-only-by-its-owner
 * @e2e rapportage-bi-export::a-shared-template-is-read-by-its-readers
 * @e2e rapportage-bi-export::templates-without-an-owner-keep-working
 * @e2e rapportage-bi-export::unnamed-properties-survive-a-save
 * @e2e rapportage-bi-export::a-user-cannot-claim-an-ownerless-template
 * @e2e rapportage-bi-export::a-user-cannot-delete-an-ownerless-template
 * @e2e rapportage-bi-export::an-administrator-still-maintains-bundled-templates
 * @e2e rapportage-bi-export::owners-keep-editing-their-own-templates
 *
 * The schema under test carries the `authorization` block and the properties
 * of the bundled `report-templates` schema, read from
 * lib/Settings/report_templates_register.json, so this proves the rule that
 * ships. It runs in its own register so the bundled templates do not leak in.
 *
 * Principals: `e2e-owner` and `e2e-other` (who is in `e2e-grantees`), seeded
 * by `tests/e2e/ci/seed.sh`, and the administrator as the control.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const OWNER = 'e2e-owner'
const OTHER = 'e2e-other'
const OTHER_GROUP = 'e2e-grantees'
const PASS = 'E2e-Share-Pass-123'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'

const REGISTER_FILE = path.resolve(__dirname, '../../../lib/Settings/report_templates_register.json')
const DECLARED = JSON.parse(fs.readFileSync(REGISTER_FILE, 'utf8')).components.schemas['report-templates']

/** Build an API context authenticated as one user. */
async function contextFor(user: string, password: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

test.describe.configure({ mode: 'serial' })

test.describe('report templates are read by their owner and readers', () => {
	let admin: APIRequestContext
	let owner: APIRequestContext
	let other: APIRequestContext
	let registerId: string
	let schemaId: string
	const ids: Record<string, string> = {}

	/** The names of the templates a user lists. */
	async function listed(ctx: APIRequestContext): Promise<string[]> {
		const response = await ctx.get(`${API}/objects/${registerId}/${schemaId}?_limit=50`)
		expect(response.status(), `listing failed: ${await response.text()}`).toBe(200)
		const body = await response.json()
		return ((body.results ?? []) as Array<Record<string, unknown>>).map((r) => String(r.name)).sort()
	}

	/** The status of a single read of one template. */
	async function readStatus(ctx: APIRequestContext, name: string): Promise<number> {
		return (await ctx.get(`${API}/objects/${registerId}/${schemaId}/${ids[name]}`)).status()
	}

	/** The status of rendering one template as JSON. */
	async function renderStatus(ctx: APIRequestContext, name: string): Promise<number> {
		const response = await ctx.post(`${API}/reports/generate`, {
			data: { templateId: ids[name], format: 'json', year: '2026' },
		})
		return response.status()
	}

	/** A template body with the given sharing fields. */
	function template(name: string, sharing: Record<string, unknown>): Record<string, unknown> {
		return {
			name,
			dataSource: { register: registerId, schema: schemaId, filters: { project: ['p-1', 'p-2'] } },
			sections: [{ key: 'templates', title: 'Templates', type: 'total', 'x-planninq-display': { chart: 'bar' } }],
			...sharing,
		}
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		owner = await contextFor(OWNER, PASS)
		other = await contextFor(OTHER, PASS)

		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e report templates ${RUN}`, slug: `e2e-report-templates-${RUN}` },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e report template ${RUN}`,
				slug: `e2e-report-template-${RUN}`,
				required: DECLARED.required,
				properties: DECLARED.properties,
				authorization: DECLARED.authorization,
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)

		const attach = await admin.put(`${API}/registers/${registerId}`, {
			data: { title: `e2e report templates ${RUN}`, slug: `e2e-report-templates-${RUN}`, schemas: [Number(schemaId)] },
		})
		expect(attach.ok(), `attaching the schema failed: ${await attach.text()}`).toBeTruthy()

		const bodies: Record<string, Record<string, unknown>> = {
			'owner private': { owner: OWNER, shared: 'private', readers: [OTHER], readerGroups: [OTHER_GROUP] },
			'owner to reader': { owner: OWNER, shared: 'readers', readers: [OTHER], readerGroups: [] },
			'owner to group': { owner: OWNER, shared: 'readers', readers: [], readerGroups: [OTHER_GROUP] },
			'other to nobody': { owner: OTHER, shared: 'readers', readers: ['e2e-nobody'], readerGroups: ['e2e-no-group'] },
			bundled: {},
		}
		for (const [name, sharing] of Object.entries(bodies)) {
			const created = await admin.post(`${API}/objects/${registerId}/${schemaId}`, { data: template(name, sharing) })
			expect(created.status(), `could not create ${name}: ${await created.text()}`).toBe(201)
			ids[name] = String((await created.json()).id)
		}
	})

	test.afterAll(async () => {
		for (const id of Object.values(ids)) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${id}`)
		}
		if (schemaId) await admin.delete(`${API}/schemas/${schemaId}`)
		if (registerId) await admin.delete(`${API}/registers/${registerId}`)
	})

	test('a private template is read only by its owner and an administrator', async () => {
		expect(await listed(other)).not.toContain('owner private')
		expect(await readStatus(other, 'owner private')).toBe(404)
		expect(await renderStatus(other, 'owner private')).toBe(404)

		expect(await listed(owner)).toContain('owner private')
		expect(await readStatus(owner, 'owner private')).toBe(200)
		expect(await listed(admin)).toContain('owner private')
	})

	test('a shared template is read by a listed reader and by a member of a listed group, and by nobody else', async () => {
		const seen = await listed(other)
		expect(seen).toContain('owner to reader')
		expect(seen).toContain('owner to group')
		expect(await readStatus(other, 'owner to group')).toBe(200)
		expect(await renderStatus(other, 'owner to reader')).toBe(200)

		expect(await listed(owner)).not.toContain('other to nobody')
		expect(await readStatus(owner, 'other to nobody')).toBe(404)
		expect(await listed(admin)).toContain('other to nobody')
	})

	test('a template without an owner is listed for every signed-in user', async () => {
		expect(await listed(owner)).toContain('bundled')
		expect(await listed(other)).toContain('bundled')
		expect(await renderStatus(other, 'bundled')).toBe(200)
	})

	test('the sharing fields and unnamed properties survive a save', async () => {
		const response = await owner.get(`${API}/objects/${registerId}/${schemaId}/${ids['owner private']}`)
		expect(response.status()).toBe(200)
		const body = await response.json()
		expect(body.owner).toBe(OWNER)
		expect(body.shared).toBe('private')
		expect(body.readers).toEqual([OTHER])
		expect(body.readerGroups).toEqual([OTHER_GROUP])
		expect(body.sections[0]['x-planninq-display']).toEqual({ chart: 'bar' })
		expect(body.dataSource.filters.project).toEqual(['p-1', 'p-2'])
	})

	test('a user who is not an administrator cannot claim or delete a template without an owner', async () => {
		const claim = await other.put(`${API}/objects/${registerId}/${schemaId}/${ids.bundled}`, {
			data: template('bundled', { owner: OTHER, shared: 'private' }),
		})
		expect([403, 404]).toContain(claim.status())
		const removal = await other.delete(`${API}/objects/${registerId}/${schemaId}/${ids.bundled}`)
		expect([403, 404]).toContain(removal.status())

		expect(await listed(other)).toContain('bundled')
		expect(await listed(owner)).toContain('bundled')
	})

	test('an administrator maintains a template without an owner', async () => {
		const update = await admin.put(`${API}/objects/${registerId}/${schemaId}/${ids.bundled}`, {
			data: template('bundled', {}),
		})
		expect(update.status(), `admin update failed: ${await update.text()}`).toBe(200)
	})

	test('an owner edits their own template and nobody else does', async () => {
		const foreign = await other.put(`${API}/objects/${registerId}/${schemaId}/${ids['owner to reader']}`, {
			data: template('owner to reader', { owner: OTHER, shared: 'readers', readers: [OTHER], readerGroups: [] }),
		})
		expect([403, 404]).toContain(foreign.status())

		const own = await owner.put(`${API}/objects/${registerId}/${schemaId}/${ids['owner to reader']}`, {
			data: template('owner to reader', { owner: OWNER, shared: 'readers', readers: [OTHER], readerGroups: [] }),
		})
		expect(own.status(), `owner update failed: ${await own.text()}`).toBe(200)
	})
})
