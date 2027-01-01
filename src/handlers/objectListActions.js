/*!
 * Row and bulk actions of the tables page that open one of OpenRegister's own
 * dialogs. The manifest names them as `handler` strings; main.js hands them to
 * CnAppRoot as `kind: 'handler'` registry entries, so the declared index page
 * offers the same actions SearchIndex wired by hand.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

/**
 * The stores, loaded on first use: the object store pulls in the library's
 * store plugins, which main.js must not load before it mounts.
 *
 * @return {Promise<{navigationStore: object, objectStore: object}>} The stores.
 */
function stores() {
	return import('../store/store.js')
}

/**
 * Makes a row the active object, then opens a modal or dialog for it.
 *
 * @param {object} row The row the action was chosen on.
 * @param {'modal'|'dialog'} kind Whether the target is a modal or a dialog.
 * @param {string} name The modal or dialog name the navigation store knows.
 * @return {Promise<void>}
 */
async function openForRow(row, kind, name) {
	if (!row) {
		return
	}
	const { navigationStore, objectStore } = await stores()
	objectStore.setObjectItem(row)
	if (kind === 'modal') {
		navigationStore.setModal(name)
	} else {
		navigationStore.setDialog(name)
	}
}

/**
 * Stages the selection for a mass dialog, then opens it.
 *
 * @param {{selectedIds: Array<string>}} scope The selection the strip hands over.
 * @param {'modal'|'dialog'} kind Whether the target is a modal or a dialog.
 * @param {string} name The modal or dialog name the navigation store knows.
 * @return {Promise<void>}
 */
async function openForSelection(scope, kind, name) {
	const ids = (scope?.selectedIds ?? []).map(String)
	if (ids.length === 0) {
		return
	}
	const { navigationStore, objectStore } = await stores()
	objectStore.setSelectedObjects(ids)
	if (kind === 'modal') {
		navigationStore.setModal(name)
	} else {
		navigationStore.setDialog(name)
	}
}

/**
 * Row action Merge: opens the merge modal for the row.
 *
 * @param {object} row The row.
 * @return {Promise<void>}
 * @spec openspec/changes/declarative-pages-own-gap-2-tables/specs/openregister-app-manifest/spec.md
 */
export function mergeObjectRow(row) {
	return openForRow(row, 'modal', 'mergeObject')
}

/**
 * Row action Save as template: opens the record-template dialog for the row.
 *
 * @param {object} row The row.
 * @return {Promise<void>}
 * @spec openspec/changes/declarative-pages-own-gap-2-tables/specs/openregister-app-manifest/spec.md
 */
export function saveObjectRowAsTemplate(row) {
	return openForRow(row, 'dialog', 'saveRecordTemplate')
}

/**
 * Bulk action Validate: opens the mass-validate dialog for the selection.
 *
 * @param {{selectedIds: Array<string>}} scope The selection.
 * @return {Promise<void>}
 * @spec openspec/changes/declarative-pages-own-gap-2-tables/specs/openregister-app-manifest/spec.md
 */
export function validateSelectedObjects(scope) {
	return openForSelection(scope, 'dialog', 'massValidateObjects')
}

/**
 * Bulk action Migrate: opens the migration modal for the selection.
 *
 * @param {{selectedIds: Array<string>}} scope The selection.
 * @return {Promise<void>}
 * @spec openspec/changes/declarative-pages-own-gap-2-tables/specs/openregister-app-manifest/spec.md
 */
export function migrateSelectedObjects(scope) {
	return openForSelection(scope, 'modal', 'migrationObject')
}

export default {
	mergeObjectRow,
	saveObjectRowAsTemplate,
	validateSelectedObjects,
	migrateSelectedObjects,
}
