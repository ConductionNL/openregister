/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A calendar edit moves the deadlines that run on it (calendar-change-recomputes-timers 3.2).
 *
 * A task with a business-day term runs on a per-run working calendar. The
 * administrator adds a closure day inside that term on the admin page and
 * saves; the save queues RecomputeTimersForCalendarJob, the job runs, and the
 * task's due date moves one working day later. No API reads a timer's ledger,
 * so the task's due date (the timer's projection) is what this spec reads; the
 * ledger itself is asserted by tests/Integration/Flow/CalendarRecomputeLiveTest.php.
 *
 * Needs occ to run the job (OR_OCC, or NC_CONTAINER for docker exec); without
 * it the job step is skipped, not failed.
 *
 * SELF-CLEANING: the task is cancelled (which cancels its timer, so the
 * calendar may be deleted), then the calendar and the flow are removed.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import path from 'path'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const ADMIN_ROUTE = '/index.php/settings/admin/openregister#flows'
const API = '/index.php/apps/openregister/api'
const CALENDARS = `${API}/objects/flow-timers/working-calendar`
const RUN = `e2e-${Date.now().toString(36)}`
const CAL_SLUG = `${RUN}-recompute`

let admin: APIRequestContext
let calendarId = ''
let flowId = ''
let taskUuid = ''
let dueBefore = ''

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

/**
 * The first weekday at least three days from today, as YYYY-MM-DD: inside a ten-working-day term.
 *
 * @return The date
 */
function closureDate(): string {
	const day = new Date()
	day.setUTCDate(day.getUTCDate() + 3)
	while (day.getUTCDay() === 0 || day.getUTCDay() === 6) {
		day.setUTCDate(day.getUTCDate() + 1)
	}
	return day.toISOString().slice(0, 10)
}

/**
 * The task's current due date.
 *
 * @return The dueAt value
 */
async function dueAt(): Promise<string> {
	const response = await admin.get(`${API}/flow-tasks/${taskUuid}`)
	expect(response.status(), await response.text()).toBe(200)
	return String((await response.json()).dueAt ?? '')
}

test.describe
	.serial('a calendar edit moves the deadlines on it (calendar-change-recomputes-timers 3.2)', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: {
				username: ADMIN,
				password: ADMIN_PASS,
				send: 'always',
			},
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})

		const calendar = await admin.post(CALENDARS, {
			data: {
				slug: CAL_SLUG,
				title: `E2E recompute calendar ${RUN}`,
				workingWeekdays: [1, 2, 3, 4, 5],
				hoursPerWorkingDay: 8,
				rules: [{ kind: 'fixed', month: 1, day: 1, name: 'Nieuwjaarsdag' }],
				exceptions: [],
			},
		})
		expect(calendar.status(), await calendar.text()).toBeLessThan(300)
		calendarId = String((await calendar.json())['@self']?.id)

		const flow = await admin.post(`${API}/flows`, {
			data: {
				name: `${RUN} recompute`,
				description: 'Created by the calendar-recompute e2e spec.',
				trigger: 'manual',
				enabled: true,
				nodes: [
					{
						id: 'ask',
						type: 'openregister.user-task',
						config: {
							title: `${RUN} ask`,
							assignee: ADMIN,
							outcomes: 'approved',
							sla: { value: 10, unit: 'businessDays' },
							calendar: CAL_SLUG,
						},
						position: { x: 0, y: 0 },
					},
					{ id: 'end', type: 'openregister.end', config: {} },
				],
				edges: [{ id: 'e1', from: 'ask', to: 'end' }],
			},
		})
		expect(flow.status(), await flow.text()).toBe(201)
		const body = await flow.json()
		flowId = String(body.uuid ?? body.id)

		const run = await admin.post(`${API}/flow-runs/test`, {
			data: { flowId, seedItems: [{ json: { name: 'one' } }] },
		})
		expect(run.status(), await run.text()).toBeLessThan(300)
		await expect
			.poll(
				async () => {
					const tasks = await admin.get(
						`${API}/flow-tasks?scope=all&isTerminal=false&flow=${flowId}&limit=10`,
					)
					const rows = (await tasks.json()).results as Array<
						Record<string, unknown>
					>
					taskUuid = String(rows[0]?.uuid ?? '')
					return taskUuid
				},
				{ timeout: 30_000 },
			)
			.not.toBe('')
		dueBefore = await dueAt()
		expect(dueBefore, "the task carries the timer's due date").not.toBe('')
	})

	test.afterAll(async () => {
		if (taskUuid !== '') {
			await admin.post(`${API}/flow-tasks/${taskUuid}/cancel`, {
				data: { reason: 'e2e cleanup' },
			})
		}
		if (calendarId !== '') {
			await admin.delete(`${CALENDARS}/${calendarId}`)
		}
		if (flowId !== '') {
			await admin.delete(`${API}/flows/${flowId}`)
		}
		await admin.dispose()
	})

	test.describe('the admin page', () => {
		test.use({ storageState: STORAGE_STATE })

		test('a closure day saved on the calendar moves the task one working day later', async ({
			page,
		}) => {
			const closure = closureDate()
			await page.goto(ADMIN_ROUTE, { waitUntil: 'domcontentloaded' })
			await page
				.locator(`[data-testid="working-calendar-edit-${CAL_SLUG}"]`)
				.click()

			const form = page.locator('[data-testid="working-calendar-form"]')
			await expect(form).toBeVisible({ timeout: 30_000 })
			await form
				.locator('[data-testid="working-calendar-add-exception"]')
				.click()
			const row = form
				.locator('[data-testid="working-calendar-exception"]')
				.last()
			await row.locator('input[type="date"]').fill(closure)
			await row
				.locator('input[type="text"]')
				.first()
				.fill('Lokale sluitingsdag')
			// Save sits in the dialog's action bar, outside the form element.
			await page.locator('[data-testid="working-calendar-save"]').click()
			await expect(form).toBeHidden({ timeout: 30_000 })

			// The save queued the recompute for this calendar; run every one queued for it.
			const listing = occ(
				"background-job:list --class='OCA\\OpenRegister\\BackgroundJob\\RecomputeTimersForCalendarJob' --output=json",
			)
			test.skip(
				listing === null,
				'occ not reachable (set OR_OCC or NC_CONTAINER)',
			)
			const ours = (
				JSON.parse(listing ?? '[]') as Array<{
					id: string
					argument: string
				}>
			).filter((job) => JSON.parse(job.argument ?? '{}').slug === CAL_SLUG)
			expect(
				ours.length,
				'saving the calendar queued a recompute naming it',
			).toBeGreaterThan(0)
			for (const job of ours) {
				occ(`background-job:execute ${job.id} --force-execute`)
			}

			// The term now skips the closure day: the deadline lands one working day later.
			await expect.poll(dueAt, { timeout: 30_000 }).not.toBe(dueBefore)
			const before = new Date(dueBefore)
			const after = new Date(await dueAt())
			expect(after.getTime()).toBeGreaterThan(before.getTime())
			// A deadline at midnight is the end of the day before it, so count by the last day of each term.
			const workingDaysMoved = (() => {
				let count = 0
				const cursor = new Date(before.getTime() - 1)
				const last = new Date(after.getTime() - 1)
				cursor.setUTCDate(cursor.getUTCDate() + 1)
				while (
					cursor.toISOString().slice(0, 10)
					<= last.toISOString().slice(0, 10)
				) {
					if (cursor.getUTCDay() !== 0 && cursor.getUTCDay() !== 6) {
						count++
					}
					cursor.setUTCDate(cursor.getUTCDate() + 1)
				}
				return count
			})()
			expect(
				workingDaysMoved,
				`due ${dueBefore} -> ${after.toISOString()}`,
			).toBe(1)
		})
	})
})
