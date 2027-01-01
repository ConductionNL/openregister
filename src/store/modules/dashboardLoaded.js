/*!
 * What the dashboard store has loaded, without the store itself: views and
 * the store's own watcher ask it without importing the HTTP client.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * Whether any chart or statistics panel holds an answer.
 *
 * @param {object} store The dashboard store.
 * @return {boolean} True once a panel has been loaded.
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
export function hasLoadedPanels(store) {
	return [store.chartData, store.statisticsData].some(holdsAnswer)
}

/**
 * Whether any chart holds an answer. The store starts with every chart key
 * present and null, so a key count does not tell loaded from empty.
 *
 * @param {object} store The dashboard store.
 * @return {boolean} True once a chart has been loaded.
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
export function hasLoadedCharts(store) {
	return holdsAnswer(store.chartData)
}

/**
 * Whether a group of panels holds at least one answer.
 *
 * @param {object|null|undefined} group Panel key to answer (null while not loaded).
 * @return {boolean} True when a value is neither null nor undefined.
 */
function holdsAnswer(group) {
	return Object.values(group || {}).some(
		(value) => value !== null && value !== undefined,
	)
}
