/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

/**
 * The record's own data as the Data tab prints it: its properties without the
 * `@self` metadata block (the Metadata tab draws that). The object API answers
 * the properties at the top level; an item that still carries them under
 * `object` (the older shape) is printed from there.
 *
 * @param {object|false|null} item The store's object item.
 * @return {string} Pretty-printed JSON, or '' when there is no item.
 * @spec openspec/changes/object-data-tab-shows-the-data/tasks.md
 */
export function objectDataJson(item) {
	if (!item || typeof item !== 'object') {
		return ''
	}
	if (item.object && typeof item.object === 'object') {
		return JSON.stringify(item.object, null, 2)
	}
	const data = Object.fromEntries(
		Object.entries(item).filter(([key]) => key !== '@self'),
	)
	return JSON.stringify(data, null, 2)
}
