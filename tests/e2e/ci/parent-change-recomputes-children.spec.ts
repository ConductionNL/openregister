/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A RENAMED CASE TYPE REACHES ITS CASES, and the run that did it shows on the
 * operations console (openspec/changes/archive/2026-12-05-recompute-and-reindex-on-demand 2.3,
 * REQ-RRD-002).
 *
 * A case schema materialises its case type's name through
 * `@ref.caseType.name`. Up to the refresher's sync limit the rename's own save
 * refreshes the cases; at the limit (200) it queues one recorded
 * CalculationRecomputeJob instead. This spec seeds exactly 200 cases, renames
 * the type, runs the queued job (through occ when OR_OCC or NC_CONTAINER names
 * it, else by driving `/cron.php` in ajax mode) until the run is recorded, and then reads the new name on the cases, finds them all with a
 * filter on it, and sees the run in the console's run history.
 *
 * @e2e computed-fields::renaming-a-case-type-updates-its-cases-derived-label
 *
 * Hermetic: it creates its own schemas, register and objects and removes them.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import { randomBytes } from 'crypto'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const PAGE = '/index.php/apps/openregister/operations'
const JOB = 'OCA\\OpenRegister\\BackgroundJob\\CalculationRecomputeJob'

const RUN = randomBytes(4).toString('hex')
const CASES = 200
const OLD_NAME = `Kapvergunning ${RUN}`
const NEW_NAME = `Omgevingsvergunning kappen ${RUN}`

/**
 * Run occ when the rig names how (OR_OCC, or NC_CONTAINER for docker); null otherwise.
 *
 * @param args The occ arguments.
 * @return The command output, or null when no occ is available.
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

/**
 * Run the queued recompute jobs the way cron does: through occ when the rig has
 * it, else one `/cron.php` tick (ajax mode runs one due job per request, so on a
 * busy instance this alone can take minutes).
 *
 * @param admin      The admin API context.
 * @param registerId This spec's register; only its runs are executed.
 */
async function tickRecompute(
	admin: APIRequestContext,
	registerId: string,
): Promise<void> {
	const listed = occ(
		`background-job:list --output=json --class="${JOB.replace(/\\/g, '\\\\')}"`,
	)
	if (listed === null) {
		await admin.get('/cron.php')
		return
	}
	for (const job of JSON.parse(listed) as Array<{
		id: number | string
		argument?: string
	}>) {
		// Only this spec's run: another lane's queued run may name a register that is gone.
		const argument = JSON.parse(job.argument ?? 'null') as {
			register?: number | string
		} | null
		if (String(argument?.register ?? '') === registerId) {
			occ(`background-job:execute ${job.id} --force-execute`)
		}
	}
}

type JobRunRow = {
	id: number
	jobClass?: string
	outcome?: string
	started?: string
	details?: Record<string, unknown>
}

test.describe('a renamed case type reaches its cases', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(420_000)

	let admin: APIRequestContext
	let registerId = ''
	let typeSchemaId = ''
	let caseSchemaId = ''
	let caseTypeUuid = ''
	const cases: string[] = []

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		for (const uuid of [...cases, caseTypeUuid].filter(Boolean)) {
			const schema = uuid === caseTypeUuid ? typeSchemaId : caseSchemaId
			await admin.delete(`${API}/objects/${registerId}/${schema}/${uuid}`)
		}
		if (registerId) await admin.delete(`${API}/registers/${registerId}`)
		for (const id of [caseSchemaId, typeSchemaId].filter(Boolean)) {
			await admin.delete(`${API}/schemas/${id}`)
		}
		await admin.dispose()
	})

	test('the rename is one recorded run that every case reads, visible on the console', async ({
		page,
	}) => {
		// GIVEN a case type schema, a case schema reading the type's name, and a register holding both.
		const typeSchema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Case type ${RUN}`,
				slug: `casetype-${RUN}`,
				properties: { name: { type: 'string' } },
			},
		})
		expect(typeSchema.status(), await typeSchema.text()).toBe(201)
		typeSchemaId = String((await typeSchema.json()).id)

		const caseSchema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Case ${RUN}`,
				slug: `case-${RUN}`,
				properties: {
					title: { type: 'string' },
					caseType: { type: 'string' },
					caseTypeName: { type: 'string' },
				},
				configuration: {
					'x-openregister-references': {
						caseType: {
							schema: `casetype-${RUN}`,
							mode: 'relatedObject',
							field: 'caseType',
						},
					},
					'x-openregister-calculations': {
						caseTypeName: {
							type: 'string',
							materialise: true,
							expression: { prop: '@ref.caseType.name' },
						},
					},
				},
			},
		})
		expect(caseSchema.status(), await caseSchema.text()).toBe(201)
		caseSchemaId = String((await caseSchema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Recompute ${RUN}`,
				slug: `recompute-${RUN}`,
				schemas: [Number(typeSchemaId), Number(caseSchemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		// AND a case type with as many cases as one save refreshes.
		const caseType = await admin.post(
			`${API}/objects/${registerId}/${typeSchemaId}`,
			{ data: { name: OLD_NAME } },
		)
		expect(caseType.ok(), await caseType.text()).toBeTruthy()
		const typeBody = await caseType.json()
		caseTypeUuid = String(typeBody['@self']?.id ?? typeBody.id ?? typeBody.uuid)

		// The first case alone: it creates the magic table, which parallel first writes race for.
		const createCase = (i: number) =>
			admin.post(`${API}/objects/${registerId}/${caseSchemaId}`, {
				data: { title: `Boom ${i}`, caseType: caseTypeUuid },
			})
		const opening = await createCase(0)
		expect(opening.ok(), await opening.text()).toBeTruthy()
		const openingBody = await opening.json()
		cases.push(
			String(openingBody['@self']?.id ?? openingBody.id ?? openingBody.uuid),
		)

		for (let start = 1; start < CASES; start += 20) {
			const batch = await Promise.all(
				Array.from({ length: Math.min(20, CASES - start) }, (_, i) =>
					createCase(start + i),
				),
			)
			for (const res of batch) {
				expect(res.ok(), await res.text()).toBeTruthy()
				const body = await res.json()
				cases.push(String(body['@self']?.id ?? body.id ?? body.uuid))
			}
		}
		const first = await admin.get(
			`${API}/objects/${registerId}/${caseSchemaId}/${cases[0]}`,
		)
		expect(
			(await first.json()).caseTypeName,
			'a case materialises the type name at save',
		).toBe(OLD_NAME)

		const before = await admin.get(`${API}/operations/runs`, {
			params: { job: JOB, limit: 1 },
		})
		expect(before.ok(), await before.text()).toBeTruthy()
		const lastBefore = Number(
			((await before.json()).results?.[0] as JobRunRow | undefined)?.id ?? 0,
		)

		// WHEN the case type is renamed.
		const renamed = await admin.put(
			`${API}/objects/${registerId}/${typeSchemaId}/${caseTypeUuid}`,
			{ data: { name: NEW_NAME } },
		)
		expect(renamed.ok(), await renamed.text()).toBeTruthy()

		// THEN one recompute run is recorded once cron has picked it up.
		let run: JobRunRow | undefined
		const deadline = Date.now() + 300_000
		while (Date.now() < deadline && run === undefined) {
			await tickRecompute(admin, registerId)
			const res = await admin.get(`${API}/operations/runs`, {
				params: { job: JOB, limit: 20 },
			})
			expect(res.ok(), await res.text()).toBeTruthy()
			// The runs list names no register, so this spec's run is the one that touched its 200 cases.
			run = ((await res.json()).results ?? []).find(
				(row: JobRunRow) =>
					Number(row.id) > lastBefore
					&& row.outcome === 'completed'
					&& Number(row.details?.touched) === CASES,
			)
			if (run === undefined)
				await new Promise((resolve) => setTimeout(resolve, 2_000))
		}
		expect(run, 'no recompute run was recorded after the rename').toBeDefined()
		expect(run?.details?.failed, JSON.stringify(run)).toEqual([])

		// AND every case reads the new name, and a filter on it finds them all.
		const last = await admin.get(
			`${API}/objects/${registerId}/${caseSchemaId}/${cases[CASES - 1]}`,
		)
		expect((await last.json()).caseTypeName).toBe(NEW_NAME)
		const found = await admin.get(
			`${API}/objects/${registerId}/${caseSchemaId}`,
			{ params: { caseTypeName: NEW_NAME, _limit: 1 } },
		)
		expect(found.ok(), await found.text()).toBeTruthy()
		expect(
			Number((await found.json()).total),
			'not every case is found under the new name',
		).toBe(CASES)

		// AND the run shows in the console's run history.
		const runsLoaded = page.waitForResponse(
			(resp) =>
				/\/operations\/runs\?/.test(resp.url())
				&& resp.request().method() === 'GET',
		)
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		expect((await runsLoaded).status()).toBe(200)
		const history = page.locator('section', {
			has: page.getByRole('heading', {
				name: /Run history|Uitvoergeschiedenis/,
			}),
		})
		await expect(
			history.getByText(/CalculationRecomputeJob/).first(),
		).toBeVisible({ timeout: 30_000 })
	})
})
