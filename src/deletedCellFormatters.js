/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The deleted page's column formatters, so the declared index shows what the
 * hand-written DeletedIndex view showed: the register and schema by name
 * instead of by id, and a title even for an object without a name.
 *
 * CnAppRoot hands these to every index page as `formatters`
 * (`pages[].config.columns[].formatter`); a formatter is called as
 * `(value, row, property)` and returns the text of the cell. The register and
 * schema lists live in the app's stores; the first name lookup on an empty
 * list starts loading both lists once, and the cells show the names as soon
 * as the reactive lists arrive.
 *
 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
 */
import { translate as t } from '@nextcloud/l10n'
import pinia from './pinia.js'
import { useRegisterStore } from './store/modules/register.js'
import { useSchemaStore } from './store/modules/schema.js'

/**
 * Where a deleted object's title may be found, in order of preference, after
 * the `@self.name` the column reads. The row's id is the last fallback.
 */
const TITLE_PATHS = [
	['title'],
	['fileName'],
	['name'],
	['object', 'title'],
	['object', 'name'],
]

let listsRequested = false

/**
 * Start loading the register and schema lists, once, when one is still empty.
 *
 * @return {void}
 */
function requestLists() {
	if (listsRequested) {
		return
	}
	const registers = useRegisterStore(pinia)
	const schemas = useSchemaStore(pinia)
	if (registers.registerList.length > 0 && schemas.schemaList.length > 0) {
		return
	}
	listsRequested = true
	Promise.all([
		refreshIfEmpty(registers.registerList, () => registers.refreshRegisterList()),
		refreshIfEmpty(schemas.schemaList, () => schemas.refreshSchemaList()),
	]).catch(() => {
		listsRequested = false
	})
}

/**
 * Refresh a store list only when it is still empty.
 *
 * @param {Array} list The store list.
 * @param {function(): Promise} refresh Loads the list.
 * @return {Promise|null} The refresh, or null when the list is loaded.
 */
function refreshIfEmpty(list, refresh) {
	return list.length > 0 ? null : refresh()
}

/**
 * The title of the entry with this id in a list, or null.
 *
 * @param {Array<object>} list The registers or schemas.
 * @param {string|number} id The id the deleted object carries.
 * @return {string|null} The title.
 */
function titleIn(list, id) {
	const entry = list.find((candidate) => String(candidate.id) === String(id))
	return entry?.title || null
}

/**
 * Column formatter: the register's name for the id in `@self.register`.
 *
 * @param {string|number|null} value The register id.
 * @return {string} The register's title, `Register <id>` while it is not known, or "Unknown register".
 */
export function deletedRegisterName(value) {
	if (value === null || value === undefined || value === '') {
		return t('openregister', 'Unknown register')
	}
	requestLists()
	return titleIn(useRegisterStore(pinia).registerList, value) || `${t('openregister', 'Register')} ${value}`
}

/**
 * Column formatter: the schema's name for the id in `@self.schema`.
 *
 * @param {string|number|null} value The schema id.
 * @return {string} The schema's title, `Schema <id>` while it is not known, or "Unknown schema".
 */
export function deletedSchemaName(value) {
	if (value === null || value === undefined || value === '') {
		return t('openregister', 'Unknown schema')
	}
	requestLists()
	return titleIn(useSchemaStore(pinia).schemaList, value) || `${t('openregister', 'Schema')} ${value}`
}

/**
 * Column formatter: the deleted object's title, with the old page's fallbacks.
 *
 * @param {string|null} value The object's `@self.name`.
 * @param {object} row The deleted object.
 * @return {string} The name, another title field, or the object's id.
 */
export function deletedTitle(value, row) {
	if (typeof value === 'string' && value !== '') {
		return value
	}
	return titleFromRow(row)
}

/**
 * The first title-like field of a deleted row, else its id.
 *
 * @param {object} row The deleted object's row.
 * @return {string} The title.
 */
function titleFromRow(row) {
	const path = TITLE_PATHS.find((candidate) => candidate.reduce((at, key) => at?.[key], row))
	if (path) {
		return String(path.reduce((at, key) => at?.[key], row))
	}
	return String(row?.id ?? row?.['@self']?.id ?? '')
}

/**
 * Let the next empty-list lookup ask for the lists again (for tests).
 *
 * @return {void}
 */
export function resetDeletedListRequest() {
	listsRequested = false
}

export default {
	deletedRegisterName,
	deletedSchemaName,
	deletedTitle,
}
