/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MIGRATION PACKS ON A RIG WITH STACKIQ (migration-pack-editor-ui 5.2).
 *
 * tests/e2e/ci/migration-pack-pages.spec.ts proves the editor against copies
 * of stackiq's TOPdesk packs that it creates itself. This file proves the same
 * editor against the packs stackiq really stores: seeded by stackiq's repair
 * step as built-in packs, carrying stackiq's `x-stackiq` marker, and read by
 * stackiq's CMDB import. It needs stackiq enabled on the instance, so it is
 * not in the CI allow-list (CI installs OpenRegister alone); run it with the
 * root config:
 *
 *   PLAYWRIGHT_BASE_URL=http://localhost:<port> STACKIQ_DIR=<stackiq checkout> \
 *     npx playwright test tests/e2e/migration-pack-editor-stackiq.spec.ts
 *
 * STACKIQ_DIR defaults to the stackiq app beside this one in `apps/`; the
 * import reads its anonymised TOPdesk export fixture from there.
 *
 * The packs are instance-wide. Every test that saves one puts back the exact
 * definition it read (marker included, so stackiq counts it as unedited
 * again) in a `finally`. The import writes for a municipality created per run;
 * `afterAll` removes it and what the import wrote for it.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from './base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const PACKS = '/index.php/apps/openregister/api/migration-packs'
const STACKIQ_CONFIG = '/index.php/apps/stackiq/api/voorzieningen/config'
const STACKIQ_MAPPING = '/index.php/apps/stackiq/api/settings/cmdb-import/mapping'
const STACKIQ_IMPORT = '/index.php/apps/stackiq/api/cmdb-import'

const STACKIQ_DIR =
	process.env.STACKIQ_DIR || path.resolve(__dirname, '../../../stackiq')
const EXPORT_FIXTURE = path.join(
	STACKIQ_DIR,
	'tests/fixtures/cmdb/topdesk-export-anonymised.xlsx',
)

/** The four packs stackiq stores in OpenRegister; the municipality pack stays in its files (design D-2). */
const STORED_SLUGS = [
	'stackiq-topdesk-business-owner',
	'stackiq-topdesk-manufacturer',
	'stackiq-topdesk-module',
	'stackiq-topdesk-usage',
]

const RUN = Math.random().toString(36).slice(2, 10)
const MUNICIPALITY_NAME = `Gemeente Packrig ${RUN}`

type Definition = Record<string, any>

interface StoredPack {
	id: number
	packSlug: string
	name: string
	version: string
	builtin: boolean
	updatedAt: string
	definition: Definition
}

interface StackiqConfig {
	register: string
	organisatie_schema: string
	gebruik_schema: string
	module_schema: string
	contactpersoon_schema: string
}

let admin: APIRequestContext
let config: StackiqConfig
let municipalityUuid = ''

async function stackiqPacks(): Promise<Record<string, StoredPack>> {
	const response = await admin.get(PACKS)
	expect(response.status(), await response.text()).toBe(200)
	const bySlug: Record<string, StoredPack> = {}
	for (const pack of (await response.json()).results as StoredPack[]) {
		if (pack.packSlug.startsWith('stackiq-topdesk-')) {
			bySlug[pack.packSlug] = pack
		}
	}
	return bySlug
}

async function readPack(id: number): Promise<StoredPack> {
	const response = await admin.get(`${PACKS}/${id}`)
	expect(response.status(), `pack ${id} could not be read`).toBe(200)
	return (await response.json()) as StoredPack
}

async function putBack(id: number, definition: Definition): Promise<void> {
	const response = await admin.put(`${PACKS}/${id}`, { data: { definition } })
	expect(
		response.status(),
		`pack ${id} not put back: ${await response.text()}`,
	).toBe(200)
}

async function usageEdited(): Promise<boolean | null> {
	const response = await admin.get(STACKIQ_MAPPING)
	expect(response.status(), await response.text()).toBe(200)
	const usage = (
		(await response.json()).packs as Array<{
			target: string
			edited: boolean | null
		}>
	).find((pack) => pack.target === 'usage')
	return usage?.edited ?? null
}

async function findAll(schema: string): Promise<Array<Record<string, any>>> {
	const response = await admin.get(
		`/index.php/apps/openregister/api/objects/${config.register}/${schema}?_limit=5000`,
	)
	if (!response.ok()) {
		return []
	}
	const body = await response.json()
	return Array.isArray(body?.results) ? body.results : []
}

async function dismissBlockingModals(page: Page): Promise<void> {
	const mask = page.locator('.modal-mask:visible')
	for (let attempt = 0; attempt < 3; attempt++) {
		if ((await mask.count()) === 0) {
			return
		}
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
	await expect(
		mask,
		'a modal is still covering the page after three Escapes',
	).toHaveCount(0)
}

async function openEditor(page: Page, pack: StoredPack): Promise<void> {
	await page.goto(`/index.php/apps/openregister/migration-packs/${pack.id}`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(
		page.getByRole('heading', { level: 2, name: pack.name, exact: true }),
		'MigrationPackDetail did not open the pack',
	).toBeVisible({ timeout: 30_000 })
	await dismissBlockingModals(page)
}

function saveButton(page: Page) {
	return page.getByRole('button', { name: 'Save', exact: true })
}

async function saveInEditor(
	page: Page,
	pack: StoredPack,
	version: string,
): Promise<void> {
	const answer = page.waitForResponse(
		(response) =>
			response.request().method() === 'PUT'
			&& new RegExp(`/api/(v1/)?migration-packs/${pack.id}$`).test(
				response.url(),
			),
	)
	await saveButton(page).click()
	const response = await answer
	expect(response.status(), `the save was refused: ${await response.text()}`).toBe(
		200,
	)
	await expect(
		page.getByText(`Saved as version ${version}.`, { exact: true }),
	).toBeVisible()
}

function nextPatch(version: string): string {
	const [major, minor, patch] = version.split('.').map(Number)
	return `${major}.${minor}.${patch + 1}`
}

test.describe.serial('migration packs on a rig with stackiq', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const probe = await admin.get(STACKIQ_CONFIG)
		expect(
			probe.status(),
			'stackiq is not enabled on this instance; this file needs a rig with stackiq',
		).toBe(200)
		config = (await probe.json()).config as StackiqConfig
		expect(
			config?.register,
			'stackiq has no voorzieningen register configured',
		).toBeTruthy()
		expect(
			fs.existsSync(EXPORT_FIXTURE),
			`no TOPdesk export at ${EXPORT_FIXTURE}; set STACKIQ_DIR`,
		).toBe(true)

		const created = await admin.post(
			`/index.php/apps/openregister/api/objects/${config.register}/${config.organisatie_schema}`,
			{ data: { name: MUNICIPALITY_NAME, type: 'Municipality' } },
		)
		expect(
			created.ok(),
			`municipality not created: ${await created.text()}`,
		).toBe(true)
		const body = await created.json()
		municipalityUuid = String(body?.id ?? body?.['@self']?.id ?? '')
		expect(municipalityUuid).not.toBe('')
	})

	test.afterAll(async () => {
		if (municipalityUuid !== '') {
			for (const schema of [
				config.gebruik_schema,
				config.contactpersoon_schema,
				config.module_schema,
			]) {
				for (const row of await findAll(schema)) {
					if (!JSON.stringify(row).includes(municipalityUuid)) {
						continue
					}
					const id = String(row.id ?? row['@self']?.id ?? '')
					if (id !== '') {
						await admin.delete(
							`/index.php/apps/openregister/api/objects/${config.register}/${schema}/${id}`,
						)
					}
				}
			}
			await admin.delete(
				`/index.php/apps/openregister/api/objects/${config.register}/${config.organisatie_schema}/${municipalityUuid}`,
			)
		}
		await admin?.dispose()
	})

	// @e2e migration-mapping-packs::the-pack-editor-must-save-a-definition-without-losing-what-it-does-not-show
	test('the four packs stackiq stores are listed as built-in', async ({
		page,
	}) => {
		const stored = await stackiqPacks()
		expect(Object.keys(stored).sort()).toEqual(STORED_SLUGS)
		expect(
			stored['stackiq-topdesk-municipality'],
			"the municipality pack stays in stackiq's files",
		).toBeUndefined()

		await page.goto('/index.php/apps/openregister/migration-packs', {
			waitUntil: 'domcontentloaded',
		})
		await expect(
			page.getByRole('heading', {
				level: 2,
				name: 'Migration packs',
				exact: true,
			}),
			'MigrationPacksIndex did not render its heading',
		).toBeVisible({ timeout: 30_000 })
		await dismissBlockingModals(page)
		const table = page.locator('.migration-packs__table')
		await expect(
			table,
			'MigrationPacksIndex did not render its table',
		).toBeVisible()
		const builtinColumn = await table.getByRole('columnheader').allInnerTexts()
		const builtinIndex = builtinColumn.findIndex(
			(label) => label.trim() === 'Built-in',
		)
		expect(
			builtinIndex,
			'the list has no Built-in column',
		).toBeGreaterThanOrEqual(0)
		for (const slug of STORED_SLUGS) {
			expect(stored[slug].builtin, `${slug} is not built-in`).toBe(true)
			const row = table
				.locator('tbody tr')
				.filter({ has: page.locator('code', { hasText: slug }) })
			await expect(row, `${slug} is not in the list`).toHaveCount(1)
			await expect(row.locator('td').nth(builtinIndex)).toHaveText('Yes')
		}
	})

	test('an unedited stored pack offers no save, and a name-only save keeps every other byte', async ({
		page,
	}) => {
		test.setTimeout(480_000)
		const stored = await stackiqPacks()
		for (const slug of STORED_SLUGS) {
			const pack = stored[slug]
			const before = (await readPack(pack.id)).definition
			expect(
				before['x-stackiq'],
				`${slug} carries no stackiq marker`,
			).toBeTruthy()
			await openEditor(page, pack)

			await expect(
				saveButton(page),
				`${slug}: an unedited pack shows unsaved changes`,
			).toBeDisabled()
			const nameBox = page.getByRole('textbox', { name: 'Name', exact: true })
			await nameBox.fill(`${pack.name} x`)
			await expect(saveButton(page)).toBeEnabled()
			await nameBox.fill(pack.name)
			await expect(
				saveButton(page),
				`${slug}: a change undone by hand still counts as unsaved`,
			).toBeDisabled()
			expect(JSON.stringify((await readPack(pack.id)).definition)).toBe(
				JSON.stringify(before),
			)

			const name = `${pack.name} (rig ${RUN})`
			try {
				await nameBox.fill(name)
				const version = nextPatch(before.version)
				await saveInEditor(page, pack, version)
				// Key for key and in the same order, the stackiq marker included.
				expect(
					JSON.stringify((await readPack(pack.id)).definition),
					`${slug} changed beyond its name and version`,
				).toBe(JSON.stringify({ ...before, name, version }))
			} finally {
				await putBack(pack.id, before)
			}
			expect(JSON.stringify((await readPack(pack.id)).definition)).toBe(
				JSON.stringify(before),
			)
		}
		expect(await usageEdited(), 'the packs put back count as unedited').toBe(
			false,
		)
	})

	test('a lookup value edited in the editor is what the next CMDB import writes', async ({
		page,
	}) => {
		test.setTimeout(480_000)
		const pack = (await stackiqPacks())['stackiq-topdesk-usage']
		const before = (await readPack(pack.id)).definition
		expect(before.fieldMappings[0].source).toBe('Applicatie Status')
		expect(before.fieldMappings[0].transform.map['In productie']).toBe(
			'In production',
		)

		try {
			await openEditor(page, pack)
			await page.getByRole('button', { name: 'Transform of row 1' }).click()
			const dialog = page.getByRole('dialog', { name: 'Transform for row 1' })
			await expect(dialog).toBeVisible()
			const sources = dialog.getByRole('textbox', {
				name: /^Value in the source of row \d+$/,
			})
			let number = 0
			for (let index = 0; index < (await sources.count()); index++) {
				if ((await sources.nth(index).inputValue()) === 'In productie') {
					number = index + 1
				}
			}
			expect(
				number,
				'the Applicatie Status lookup has no row for In productie',
			).toBeGreaterThan(0)
			await dialog
				.getByRole('textbox', {
					name: `Stored value of row ${number}`,
					exact: true,
				})
				.fill('Planned')
			await dialog.getByRole('button', { name: 'Apply', exact: true }).click()
			await expect(dialog).toBeHidden()
			const version = nextPatch(before.version)
			await saveInEditor(page, pack, version)

			const expected = structuredClone(before)
			expected.fieldMappings[0].transform.map['In productie'] = 'Planned'
			expected.version = version
			expect(JSON.stringify((await readPack(pack.id)).definition)).toBe(
				JSON.stringify(expected),
			)
			expect(await usageEdited(), 'stackiq does not see the edit').toBe(true)

			const answer = await admin.post(STACKIQ_IMPORT, {
				multipart: {
					cmdbFile: {
						name: 'topdesk-export-anonymised.xlsx',
						mimeType:
							'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
						buffer: fs.readFileSync(EXPORT_FIXTURE),
					},
					municipalityUuid,
				},
				timeout: 180_000,
			})
			expect(answer.status(), await answer.text()).toBe(200)
			expect((await answer.json()).importWarnings).toEqual([])

			const usages = (await findAll(config.gebruik_schema)).filter((usage) =>
				JSON.stringify(usage.consumer ?? '').includes(municipalityUuid),
			)
			expect(usages).toHaveLength(2)
			// The "Beheerde" row is "In productie" in the export: only the edit makes it Planned.
			const managed = usages.find((usage) =>
				String(usage.interneAnnotation ?? '').startsWith(
					'Beheer geregeld: ja',
				),
			)
			expect(managed?.status, 'the usage of the "Beheerde" row').toBe(
				'Planned',
			)
		} finally {
			await putBack(pack.id, before)
		}
		expect(
			await usageEdited(),
			'the definition put back counts as unedited',
		).toBe(false)
	})
})
