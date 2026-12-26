/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches
 */

import { BATCH, FIRST_BATCH, renderInBatches, whenIdle } from './renderInBatches.js'

/**
 * A schedule that keeps its callbacks until the test runs them.
 *
 * @return {{schedule: Function, runNext: Function, pending: Function}} The schedule.
 */
function manualSchedule() {
	const queue = []
	return {
		schedule: (then) => {
			const entry = { then, cancelled: false }
			queue.push(entry)
			return () => {
				entry.cancelled = true
			}
		},
		runNext: () => {
			const entry = queue.shift()
			if (entry && !entry.cancelled) {
				entry.then()
			}
		},
		pending: () => queue.filter((entry) => !entry.cancelled).length,
	}
}

describe('renderInBatches', () => {
	it('renders the first batch at once and one batch per scheduled call up to the total', () => {
		const counts = []
		const clock = manualSchedule()

		renderInBatches({
			total: 60,
			first: 24,
			step: 24,
			onCount: (count) => counts.push(count),
			schedule: clock.schedule,
		})
		expect(counts).toEqual([24])

		clock.runNext()
		clock.runNext()
		expect(counts).toEqual([24, 48, 60])
		expect(clock.pending()).toBe(0)
	})

	it('renders a short list at once without scheduling anything', () => {
		const counts = []
		const clock = manualSchedule()

		renderInBatches({
			total: 4,
			onCount: (count) => counts.push(count),
			schedule: clock.schedule,
		})

		expect(counts).toEqual([4])
		expect(clock.pending()).toBe(0)
	})

	it('starts from a larger first count, so a refreshed list keeps the cards it had', () => {
		const counts = []
		const clock = manualSchedule()

		renderInBatches({
			total: 100,
			first: 72,
			step: 24,
			onCount: (count) => counts.push(count),
			schedule: clock.schedule,
		})
		clock.runNext()
		clock.runNext()

		expect(counts).toEqual([72, 96, 100])
	})

	it('stops when told to, and renders nothing more', () => {
		const counts = []
		const clock = manualSchedule()

		const stop = renderInBatches({
			total: 100,
			first: 24,
			step: 24,
			onCount: (count) => counts.push(count),
			schedule: clock.schedule,
		})
		stop()
		clock.runNext()

		expect(counts).toEqual([24])
		expect(clock.pending()).toBe(0)
	})

	it('uses batches of 24 by default', () => {
		expect(FIRST_BATCH).toBe(24)
		expect(BATCH).toBe(24)
	})
})

describe('whenIdle', () => {
	afterEach(() => {
		delete window.requestIdleCallback
		delete window.cancelIdleCallback
		jest.useRealTimers()
	})

	it('waits for an idle callback with a 200 ms timeout and can be cancelled', () => {
		window.requestIdleCallback = jest.fn(() => 7)
		window.cancelIdleCallback = jest.fn()
		const then = jest.fn()

		const cancel = whenIdle(then)
		cancel()

		expect(window.requestIdleCallback).toHaveBeenCalledWith(then, {
			timeout: 200,
		})
		expect(window.cancelIdleCallback).toHaveBeenCalledWith(7)
	})

	it('falls back to a timeout without requestIdleCallback', () => {
		jest.useFakeTimers()
		const then = jest.fn()

		whenIdle(then)
		jest.runAllTimers()

		expect(then).toHaveBeenCalledTimes(1)
	})
})
