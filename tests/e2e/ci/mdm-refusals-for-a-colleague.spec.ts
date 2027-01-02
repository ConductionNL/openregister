import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHAT A COLLEAGUE WITHOUT THE RIGHTS SEES WHEN THEY TRY TO MERGE OR OVERRIDE.
 *
 * @e2e mdm-merge::a-handler-without-the-medical-domain-cannot-merge-two-clients
 * @e2e mdm-merge::execute-enforces-rbac
 * @e2e mdm-survivorship::unauthorised-caller-is-rejected
 *
 * A handler (an ordinary user, in no group) works in three registers the
 * administrator set up:
 *
 * 1. Clients whose `medicalNote` only the care team may read. The handler
 *    opens a duplicate pair in the merge wizard: the wizard refuses, naming
 *    `medicalNote` and never its value, offers no Confirm, and both client
 *    records carry a `merge.refused` audit entry. Neither is changed.
 * 2. Modules every user may read but only administrators may change. The
 *    preview opens, but Confirm merge is refused in the wizard, which stays
 *    open; neither module is marked merged and no merge operation is stored.
 * 3. Survivorship records every user may read but only administrators may
 *    change. Resolve conflicts lets the handler pick a value, but Save is
 *    refused and no override is stored.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own user, group, registers, schemas
 * and objects, and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const OCS = '/ocs/v1.php/cloud'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const HANDLER = `behandelaar${RUN}`
const CARE_TEAM = `zorgteam${RUN}`
const PASS = `Samenvoegen-${RUN}-e2e!`
const MEDICAL_NOTE = 'Diagnose staat in het dossier'

test.describe.configure({ mode: 'serial', timeout: 120_000 })

let admin: APIRequestContext
let handlerPage: Page
const schemaIds: string[] = []
const registerIds: string[] = []
const created: Array<[string, string, string]> = []

/**
 * A browser page signed in as one user.
 *
 * @param browser The browser.
 * @param uid The user.
 */
async function signedInAs(browser: Browser, uid: string): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE,
		viewport: { width: 1600, height: 1000 },
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${uid}:${PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
	await context.addInitScript(() => {
		const read = Storage.prototype.getItem
		Storage.prototype.getItem = function (key: string) {
			if (
				typeof key === 'string'
				&& key.startsWith('cn-support-dialog-shown:')
			) {
				return '1'
			}
			return read.call(this, key)
		}
	})
	const page = await context.newPage()
	await page.goto('/index.php/apps/dashboard/', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator('#user-menu, header [aria-label="Settings menu"]').first(),
	).toBeVisible({ timeout: 60_000 })
	const me = await page.evaluate(
		() =>
			(
				window as unknown as {
					OC?: { getCurrentUser?: () => { uid: string } }
				}
			).OC?.getCurrentUser?.().uid,
	)
	expect(me).toBe(uid)

	return page
}

/**
 * Dismiss the first-run setup wizard if it is open.
 *
 * @param page The page.
 */
async function dismissSetupWizard(page: Page): Promise<void> {
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) === 0) {
		return
	}

	await modal.first().getByRole('button', { name: 'Close' }).click()
	await expect(modal).toHaveCount(0, { timeout: 15_000 })
}

/**
 * A register holding one new schema, both made by the administrator.
 *
 * @param slug The schema and register slug.
 * @param schema The schema body without title and slug.
 */
async function registerWith(
	slug: string,
	schema: Record<string, unknown>,
): Promise<[string, string]> {
	const madeSchema = await admin.post(`${API}/schemas`, {
		data: { title: slug, slug, ...schema },
	})
	expect(madeSchema.status(), await madeSchema.text()).toBeLessThan(300)
	const schemaId = String((await madeSchema.json()).id)
	schemaIds.push(schemaId)

	const register = await admin.post(`${API}/registers`, {
		data: { title: slug, slug, schemas: [Number(schemaId)] },
	})
	expect(register.status(), await register.text()).toBeLessThan(300)
	const registerId = String((await register.json()).id)
	registerIds.push(registerId)

	return [registerId, schemaId]
}

/**
 * Create an object as the administrator and remember it for cleanup.
 *
 * @param registerId The register.
 * @param schemaId The schema.
 * @param data The object.
 */
async function createObject(
	registerId: string,
	schemaId: string,
	data: Record<string, unknown>,
): Promise<string> {
	const res = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
		data,
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const uuid = String(body['@self']?.id ?? body.id)
	created.push([registerId, schemaId, uuid])

	return uuid
}

/**
 * One object as the administrator reads it.
 *
 * @param registerId The register.
 * @param schemaId The schema.
 * @param uuid The object.
 */
async function readObject(
	registerId: string,
	schemaId: string,
	uuid: string,
): Promise<Record<string, any>> {
	const res = await admin.get(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
	expect(res.status(), await res.text()).toBe(200)

	return res.json()
}

/**
 * Open the duplicates page on one register and schema and launch the merge
 * wizard on its only pair, as the handler.
 *
 * @param registerId The register.
 * @param schemaId The schema.
 */
async function openMergeWizard(registerId: string, schemaId: string): Promise<void> {
	await handlerPage.goto(
		`${APP}/duplicates?register=${registerId}&schema=${schemaId}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await dismissSetupWizard(handlerPage)
	const row = handlerPage.getByTestId('cn-object-row')
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await row.getByRole('button', { name: 'Merge' }).click()
	await expect(
		handlerPage.getByRole('dialog', { name: 'Merge objects' }),
	).toBeVisible()
}

/** The dedup rules both merge schemas use: same e-mail, same normalised name. */
const DEDUP = {
	'x-openregister-dedup': {
		matchRules: [
			{ field: 'name', method: 'normalized', weight: 0.5 },
			{ field: 'email', method: 'exact', weight: 0.5 },
		],
		threshold: 0.85,
	},
}

test.beforeAll(async ({ browser }) => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
	const user = await admin.post(`${OCS}/users`, {
		form: { userid: HANDLER, password: PASS },
	})
	expect(user.ok(), await user.text()).toBe(true)
	const group = await admin.post(`${OCS}/groups`, { form: { groupid: CARE_TEAM } })
	expect(group.ok(), await group.text()).toBe(true)

	handlerPage = await signedInAs(browser, HANDLER)
})

test.afterAll(async () => {
	if (!admin) {
		return
	}

	for (const [registerId, schemaId, uuid] of created.reverse()) {
		await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
	}
	for (const id of registerIds) {
		await admin.delete(`${API}/registers/${id}`)
	}
	for (const id of schemaIds) {
		await admin.delete(`${API}/schemas/${id}`)
	}
	await admin.delete(`${OCS}/users/${HANDLER}`)
	await admin.delete(`${OCS}/groups/${CARE_TEAM}`)
	await handlerPage?.context().close()
	await admin.dispose()
})

test('a handler outside the care team cannot merge two clients: the wizard names medicalNote, not its value, and both are audited', async () => {
	const [registerId, schemaId] = await registerWith(`clients${RUN}`, {
		properties: {
			name: { type: 'string' },
			email: { type: 'string' },
			medicalNote: { type: 'string', authorization: { read: [CARE_TEAM] } },
		},
		authorization: {
			read: ['authenticated'],
			create: ['authenticated'],
			update: ['authenticated'],
		},
		configuration: DEDUP,
	})
	const first = await createObject(registerId, schemaId, {
		name: 'Jan Jansen',
		email: `jan-${RUN}@example.test`,
		medicalNote: MEDICAL_NOTE,
	})
	const second = await createObject(registerId, schemaId, {
		name: 'jan jansen ',
		email: `jan-${RUN}@example.test`,
		medicalNote: MEDICAL_NOTE,
	})

	const previewed = handlerPage.waitForResponse((res) =>
		/\/merge\/preview$/.test(new URL(res.url()).pathname),
	)
	await openMergeWizard(registerId, schemaId)
	expect((await previewed).status()).toBe(403)

	const wizard = handlerPage.getByRole('dialog', { name: 'Merge objects' })
	await expect(wizard).toContainText(
		'This merge touches properties you may not read: medicalNote.',
	)
	await expect(wizard).not.toContainText(MEDICAL_NOTE)
	await expect(wizard.getByTestId('mdm-merge-confirm')).toBeDisabled()

	// Both records carry the attempt; neither was changed.
	for (const uuid of [first, second]) {
		const trail = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}/audit-trails?_limit=50`,
		)
		expect(trail.status(), await trail.text()).toBe(200)
		const rows = ((await trail.json()).results ?? []) as Array<
			Record<string, any>
		>
		expect(
			rows.map((r) => r.action),
			`audit trail of ${uuid}`,
		).toContain('merge.refused')
		const object = await readObject(registerId, schemaId, uuid)
		expect(object.medicalNote).toBe(MEDICAL_NOTE)
		expect(object.status ?? null).toBeNull()
	}
})

test('a handler who may read but not change modules is refused at Confirm merge, and nothing is merged', async () => {
	const [registerId, schemaId] = await registerWith(`modules${RUN}`, {
		properties: {
			name: { type: 'string' },
			email: { type: 'string' },
			status: { type: 'string' },
		},
		authorization: {
			read: ['authenticated'],
			create: ['admin'],
			update: ['admin'],
			delete: ['admin'],
		},
		configuration: DEDUP,
	})
	const first = await createObject(registerId, schemaId, {
		name: 'Zaaksysteem',
		email: `zs-${RUN}@example.test`,
		status: 'active',
	})
	const second = await createObject(registerId, schemaId, {
		name: 'zaaksysteem ',
		email: `zs-${RUN}@example.test`,
		status: 'active',
	})

	const previewed = handlerPage.waitForResponse((res) =>
		/\/merge\/preview$/.test(new URL(res.url()).pathname),
	)
	await openMergeWizard(registerId, schemaId)
	expect((await previewed).status()).toBe(200)

	const wizard = handlerPage.getByRole('dialog', { name: 'Merge objects' })
	const confirm = wizard.getByTestId('mdm-merge-confirm')
	await wizard.getByTestId('mdm-merge-reason').click()
	await handlerPage.getByRole('option', { name: 'Confirmed duplicate' }).click()
	await expect(confirm).toBeEnabled()

	const executed = handlerPage.waitForResponse((res) =>
		/\/merge\/execute$/.test(new URL(res.url()).pathname),
	)
	await confirm.click()
	const status = (await executed).status()
	expect([403, 404]).toContain(status)

	// The wizard stays open and says the merge failed.
	await expect(wizard).toBeVisible()
	await expect(wizard.locator('.notecard--error')).toBeVisible()
	await expect(confirm).toHaveCount(1)

	// Read back: both modules unchanged, no merge operation for either.
	for (const uuid of [first, second]) {
		expect((await readObject(registerId, schemaId, uuid)).status).toBe('active')
	}
	const operations = await admin.get(
		`${API}/objects/merge-operation/mergeOperation?_limit=200`,
	)
	expect(operations.status(), await operations.text()).toBe(200)
	const mine = (
		((await operations.json()).results ?? []) as Array<Record<string, any>>
	).filter((row) => [first, second].includes(row.mergedIntoUuid))
	expect(mine).toEqual([])
})

test('a handler who may read but not change a survivorship record cannot save an override', async () => {
	const [registerId, schemaId] = await registerWith(`golden${RUN}`, {
		properties: {
			name: { type: 'string' },
			sources: { type: 'array', items: { type: 'object' } },
			goldenRecord: { type: 'object' },
			attributeProvenance: { type: 'object' },
			attributeOverrides: { type: 'object' },
		},
		authorization: {
			read: ['authenticated'],
			create: ['admin'],
			update: ['admin'],
			delete: ['admin'],
		},
		configuration: {
			'x-openregister-survivorship': {
				sourceLinkField: 'sources',
				overridesField: 'attributeOverrides',
				tierOrder: ['discard', 'bronze', 'silver', 'gold'],
				defaultTier: 'bronze',
			},
		},
	})
	const person = await createObject(registerId, schemaId, {
		name: `person-${RUN}`,
		sources: [
			{ sourceSystem: 'crm', values: { name: 'Anna de Vries' } },
			{ sourceSystem: 'brp', values: { name: 'Anna de Vries-Jansen' } },
		],
	})
	const before = await readObject(registerId, schemaId, person)
	const other =
		before.goldenRecord.name === 'Anna de Vries'
			? 'Anna de Vries-Jansen (brp)'
			: 'Anna de Vries (crm)'

	await handlerPage.goto(
		`${APP}/master-entities?register=${registerId}&schema=${schemaId}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await dismissSetupWizard(handlerPage)
	const row = handlerPage
		.getByTestId('mdm-master-entity-row')
		.filter({ hasText: person })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await row.getByTestId('mdm-view-golden-record').click()
	await handlerPage.getByTestId('mdm-resolve-conflicts').click()

	const conflicts = handlerPage.getByTestId('conflict-row')
	await expect(conflicts).toHaveCount(1, { timeout: 20_000 })
	await conflicts.first().getByTestId('mdm-conflict-source-select').click()
	await handlerPage
		.locator('.vs__dropdown-menu')
		.getByText(other, { exact: true })
		.click()
	await conflicts.first().getByText('One-off (this record only)').click()

	const saved = handlerPage.waitForResponse(
		(res) =>
			/survivorship/.test(new URL(res.url()).pathname)
			&& res.request().method() !== 'GET',
	)
	await handlerPage.getByTestId('mdm-conflict-save').click()
	expect([403, 404]).toContain((await saved).status())

	// The dialog stays open with an error, and nothing was stored.
	await expect(conflicts).toHaveCount(1)
	await expect(
		handlerPage
			.getByRole('dialog', { name: 'Resolve conflicts' })
			.locator('.notecard--error'),
	).toBeVisible()
	const after = await readObject(registerId, schemaId, person)
	expect(after.goldenRecord.name).toBe(before.goldenRecord.name)
	expect(after.attributeOverrides?.name ?? null).toBeNull()
})
