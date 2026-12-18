/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Render a long list in batches: the first batch at once, every next batch when the
 * browser is idle. A register of a fleet install lists ~200 schemas and the dashboard's
 * Objects by Schema table ~400 rows; rendering every card or row in one go was one
 * 300-700 ms task during the page load. In batches each task stays short and every
 * item still renders.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboards-objects-by-schema-table-gets-its-rows-in-batches
 */

/** How many cards mount at once. */
export const FIRST_BATCH = 24

/** How many cards mount per idle callback after the first batch. */
export const BATCH = 24

/**
 * Run `then` when the browser is idle (at the latest after 200 ms), or on the next
 * macrotask without requestIdleCallback.
 *
 * @param {function(): void} then What to run.
 * @return {function(): void} Cancels the call.
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches
 */
export function whenIdle(then) {
	if (
		typeof window !== 'undefined'
		&& typeof window.requestIdleCallback === 'function'
	) {
		const handle = window.requestIdleCallback(then, { timeout: 200 })
		return () => window.cancelIdleCallback?.(handle)
	}
	const handle = setTimeout(then, 0)
	return () => clearTimeout(handle)
}

/**
 * Grow a rendered count up to `total` in batches.
 *
 * `onCount` receives the first count at once (at least `first`, never more than
 * `total`), then each larger count, one batch per `schedule` call, until `total`.
 *
 * @param {object} options The batching.
 * @param {number} options.total How many cards there are.
 * @param {function(number): void} options.onCount Receives each count to render.
 * @param {number} [options.first] How many to render at once.
 * @param {number} [options.step] How many to add per batch.
 * @param {function(function(): void): function(): void} [options.schedule] Schedules the next batch; returns a cancel function.
 * @return {function(): void} Stops the batches.
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches
 */
export function renderInBatches({
	total,
	onCount,
	first = FIRST_BATCH,
	step = BATCH,
	schedule = whenIdle,
}) {
	let count = Math.min(total, Math.max(first, 0))
	let cancel = null
	let stopped = false
	const more = (next) => {
		cancel = count < total ? schedule(next) : cancel
	}
	const grow = () => {
		if (stopped) {
			return
		}
		count = Math.min(total, count + Math.max(step, 1))
		onCount(count)
		more(grow)
	}
	onCount(count)
	more(grow)
	return () => {
		stopped = true
		cancel?.()
	}
}
