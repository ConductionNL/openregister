/*!
 * The items a run carried, for the run page: an exact count, the sample the
 * API serves, and that sample in pages.
 *
 * The run read serves the first few items of a run and of each place, with
 * `itemCount` exact and `itemsTruncated` set when items were left out
 * (`FlowRunSampledJson`). A large sync run carried thousands of items; serving
 * them whole made this page take a minute to open, so the page shows the
 * sample and states how many items there were.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/** How many sampled items one page of the items panel shows. */
export const ITEM_PAGE_SIZE = 10

/**
 * The run's own items: the sample, the exact count and whether items were left out.
 *
 * @param {object} run The run record.
 * @return {{items: Array, count: number, truncated: boolean}} The items.
 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-the-run-page-shows-a-runs-items-as-a-count-and-a-paged-sample
 */
export function runItemSample(run) {
	const items = Array.isArray(run?.items) ? run.items : []
	const count = Number.isInteger(run?.itemCount) ? run.itemCount : items.length
	return { items, count, truncated: run?.itemsTruncated === true }
}

/**
 * One page of a list, clamped to the pages that exist.
 *
 * @param {Array} items The list.
 * @param {number} page The page asked for, counted from 1.
 * @return {{items: Array, page: number, pages: number}} The page.
 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-the-run-page-shows-a-runs-items-as-a-count-and-a-paged-sample
 */
export function itemPage(items, page) {
	const pages = Math.max(1, Math.ceil(items.length / ITEM_PAGE_SIZE))
	const current = Math.min(Math.max(1, Math.trunc(page) || 1), pages)
	const start = (current - 1) * ITEM_PAGE_SIZE
	return {
		items: items.slice(start, start + ITEM_PAGE_SIZE),
		page: current,
		pages,
	}
}

/**
 * The places that hold items, each with its sample, in the order the run lists them.
 *
 * @param {object} run The run record.
 * @return {Array<{place: string, items: Array}>} The places with items.
 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-the-run-page-shows-a-runs-items-as-a-count-and-a-paged-sample
 */
export function placeSamples(run) {
	const places = run?.placeItems
	if (places === null || typeof places !== 'object') {
		return []
	}
	return Object.entries(places)
		.map(([place, bucket]) => ({ place, items: bucketItems(bucket) }))
		.filter((entry) => entry.items.length > 0)
}

/**
 * A place's items as a list: an array as it is, a keyed bucket by its values,
 * anything else as no items.
 *
 * @param {unknown} bucket The place's stored items.
 * @return {Array} The items.
 */
function bucketItems(bucket) {
	if (Array.isArray(bucket)) {
		return bucket
	}
	return bucket !== null && typeof bucket === 'object' ? Object.values(bucket) : []
}
