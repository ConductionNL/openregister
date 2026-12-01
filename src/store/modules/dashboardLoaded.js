/**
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
	return [store.chartData, store.statisticsData].some(
		(group) => Object.values(group || {}).some((value) => value !== null && value !== undefined),
	)
}
