/**
 * A table column whose cell text wraps.
 *
 * @spec exclude Column definition shared by the list pages.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * @param {string} key The row member the column shows
 * @param {string} label The translated column heading
 * @return {{key: string, label: string, cellClass: string}} The column
 */
export function wrappedColumn(key, label) {
	return { key, label, cellClass: 'cn-cell--wrap' }
}
