/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A BPMN model with a parallel split and join opens on the canvas and saves.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * ParallelGatewayImportTest pins what the importer makes of a gateway pair:
 * two `openregister.merge` steps, the converging one with `join: true`, and
 * every sequence flow as an edge. It cannot see whether the editor draws that
 * graph (both paths, the join marked "waits for all paths", the waits as
 * steps), or whether saving it from the canvas keeps the join and the edges.
 * An editor that dropped an unknown node field on save would lose the join
 * here and nowhere else.
 *
 * So the spec imports a model through `POST /api/flows/import/bpmn`, opens it,
 * drags one step, saves through the toolbar, and reads the flow back.
 *
 * HERMETIC BY CONSTRUCTION: it deletes the flow it imported.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-person-draws-parallel-paths-and-waits-in-the-flow-editor-and-the-flow-runs-as-drawn
 */

import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1440, height: 900 },
})

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)

const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'

/** Start, a split into two waits, a join, an end. */
const BPMN =
	'<?xml version="1.0" encoding="UTF-8"?>'
	+ '<bpmn:definitions xmlns:bpmn="http://www.omg.org/spec/BPMN/20100524/MODEL" id="D1" targetNamespace="urn:e2e">'
	+ `<bpmn:process id="P1" name="Vergunning ${RUN}" isExecutable="true">`
	+ '<bpmn:startEvent id="start"/>'
	+ '<bpmn:parallelGateway id="split"/>'
	+ '<bpmn:intermediateCatchEvent id="budget" name="Budget toetsen"><bpmn:messageEventDefinition/></bpmn:intermediateCatchEvent>'
	+ '<bpmn:intermediateCatchEvent id="permit" name="Vergunning toetsen"><bpmn:messageEventDefinition/></bpmn:intermediateCatchEvent>'
	+ '<bpmn:parallelGateway id="join" name="Beslissen"/>'
	+ '<bpmn:endEvent id="end"/>'
	+ '<bpmn:sequenceFlow id="f1" sourceRef="start" targetRef="split"/>'
	+ '<bpmn:sequenceFlow id="f2" sourceRef="split" targetRef="budget"/>'
	+ '<bpmn:sequenceFlow id="f3" sourceRef="split" targetRef="permit"/>'
	+ '<bpmn:sequenceFlow id="f4" sourceRef="budget" targetRef="join"/>'
	+ '<bpmn:sequenceFlow id="f5" sourceRef="permit" targetRef="join"/>'
	+ '<bpmn:sequenceFlow id="f6" sourceRef="join" targetRef="end"/>'
	+ '</bpmn:process></bpmn:definitions>'

const EDGES = [
	'start>split',
	'split>budget',
	'split>permit',
	'budget>join',
	'permit>join',
	'join>end',
]

test.describe('a BPMN model with a parallel split and join opens on the canvas and saves', () => {
	test.describe.configure({ mode: 'serial' })

	let admin: Awaited<ReturnType<typeof pwRequest.newContext>>
	let flowId = ''

	/** The stored flow, read fresh. */
	async function storedFlow(): Promise<Record<string, any>> {
		const res = await admin.get(`${API}/flows/${flowId}`)
		expect(res.status(), await res.text()).toBe(200)
		return res.json()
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

		const imported = await admin.post(`${API}/flows/import/bpmn`, {
			data: { xml: BPMN },
		})
		expect(imported.status(), await imported.text()).toBeLessThan(300)
		const body = await imported.json()
		flowId = String(body.flow?.uuid ?? body.uuid ?? body.flow?.id ?? body.id)
		expect(flowId).not.toBe('undefined')
	})

	test.afterAll(async () => {
		if (admin && flowId) {
			await admin.delete(`${API}/flows/${flowId}`)
		}
		await admin?.dispose()
	})

	test('the import stored the split, the join and every path', async () => {
		const flow = await storedFlow()
		const byId = Object.fromEntries(
			(flow.nodes ?? []).map((n: any) => [n.id, n]),
		)
		expect(byId.split?.type).toBe('openregister.merge')
		expect(byId.join?.type).toBe('openregister.merge')
		expect(byId.join?.join).toBe(true)
		expect(
			(flow.edges ?? []).map((e: any) => `${e.from}>${e.to}`).sort(),
		).toEqual([...EDGES].sort())
	})

	test('the canvas draws the graph, a moved step saves, and the join and paths survive', async ({
		page,
	}) => {
		const before = await storedFlow()
		const budgetBefore = (before.nodes ?? []).find((n: any) => n.id === 'budget')
		const xBefore = Number(budgetBefore?.position?.x ?? budgetBefore?.x ?? 0)

		await page.goto(`${APP}/flows/${flowId}`, { waitUntil: 'domcontentloaded' })
		const modal = page.locator('[data-testid="cn-modal"]')
		if ((await modal.count()) > 0) {
			await modal.first().getByRole('button', { name: 'Close' }).click()
		}

		const nodes = page.locator('.vue-flow__node')
		await expect(nodes).toHaveCount(6, { timeout: 20_000 })
		await expect(page.locator('.vue-flow__edge')).toHaveCount(6)
		await expect(
			page.locator(
				'.vue-flow__node[data-id="join"] [data-testid="flow-node-join"]',
			),
		).toBeVisible()
		await expect(
			page.locator(
				'.vue-flow__node[data-id="split"] [data-testid="flow-node-join"]',
			),
		).toHaveCount(0)

		// The two paths after the split are drawn side by side, not in one row.
		const budgetBox = await page
			.locator('.vue-flow__node[data-id="budget"]')
			.boundingBox()
		const permitBox = await page
			.locator('.vue-flow__node[data-id="permit"]')
			.boundingBox()
		expect(Math.abs(budgetBox!.x - permitBox!.x)).toBeLessThan(5)
		expect(Math.abs(budgetBox!.y - permitBox!.y)).toBeGreaterThan(40)

		const budget = page.locator('.vue-flow__node[data-id="budget"]')
		const box = await budget.boundingBox()
		expect(box).not.toBeNull()
		// Grab the step near its top-left corner, off its handles, and move in small steps.
		const startX = box!.x + 20
		const startY = box!.y + 10
		await page.mouse.move(startX, startY)
		await page.mouse.down()
		for (let i = 1; i <= 20; i++) {
			await page.mouse.move(startX + i * 8, startY + i * 6)
		}
		await page.mouse.up()

		const save = page.locator('[data-testid="flow-save-button"]')
		await expect(save).toBeEnabled()
		const saved = page.waitForResponse(
			(r) =>
				r.url().includes(`/flows/${flowId}`)
				&& ['PUT', 'PATCH'].includes(r.request().method()),
		)
		await save.click()
		const response = await saved
		expect(response.status(), await response.text()).toBeLessThan(300)

		const after = await storedFlow()
		const byId = Object.fromEntries(
			(after.nodes ?? []).map((n: any) => [n.id, n]),
		)
		const xAfter = Number(byId.budget?.position?.x ?? byId.budget?.x ?? 0)
		expect(xAfter, 'the dragged step kept its new place').toBeGreaterThan(
			xBefore + 40,
		)
		expect(byId.join?.join, 'the join still waits for all paths').toBe(true)
		expect(byId.join?.type).toBe('openregister.merge')
		expect(
			(after.edges ?? []).map((e: any) => `${e.from}>${e.to}`).sort(),
		).toEqual([...EDGES].sort())
	})
})
