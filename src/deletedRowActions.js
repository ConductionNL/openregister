/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The deleted page's row and bulk actions as named handlers, so the manifest
 * can declare them (`config.actions[].handler`, `config.bulkActions[].handler`)
 * instead of the hand-written DeletedIndex view.
 *
 * Restore and Delete permanently open the same review dialogs the old page
 * opened (RestoreMultiple and PurgeMultiple, mounted by Modals.vue), so the
 * confirmation step and the server calls are unchanged. When a dialog has
 * finished it announces it on the app's event bus; `refreshDeletedPageAfterChanges`
 * passes that on as `cn:page:refresh`, which makes the declared index read
 * its rows again.
 *
 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
 */
import { emit } from '@nextcloud/event-bus'
import eventBus from './eventBus.js'
import pinia from './pinia.js'
import { useDeletedStore } from './store/modules/deleted.js'
import { useNavigationStore } from './store/modules/navigation.js'

/** The dialog that reviews and restores a selection of deleted objects. */
export const RESTORE_DIALOG = 'restoreMultiple'

/** The dialog that reviews and permanently deletes a selection. */
export const PURGE_DIALOG = 'permanentlyDeleteMultiple'

/** The dialog that previews and restores an object with its related records. */
export const RESTORE_WITH_RELATED_DIALOG = 'restoreWithRelated'

/** The app events the two dialogs emit when they are done. */
export const DELETED_CHANGE_EVENTS = [
	'deleted-objects-restored',
	'deleted-objects-permanently-deleted',
]

/**
 * The rows a bulk action acts on. The index hands the selected rows when it
 * has them; with only ids, each becomes a row carrying its id, which is all
 * the dialogs need to restore or delete it.
 *
 * @param {{selectedRows?: Array<object>, selectedIds?: Array<string>}} scope The selection.
 * @return {Array<object>} The rows, possibly empty.
 */
export function selectedDeletedRows(scope) {
	if (Array.isArray(scope?.selectedRows) && scope.selectedRows.length > 0) {
		return scope.selectedRows
	}
	const ids = Array.isArray(scope?.selectedIds) ? scope.selectedIds : []
	return ids.map((id) => ({ id }))
}

/**
 * Hand rows to a review dialog and open it. Nothing opens without rows.
 *
 * @param {Array<object>} rows The deleted objects.
 * @param {string} dialog The dialog's name.
 * @return {boolean} True when the dialog was opened.
 */
function openDialogFor(rows, dialog) {
	if (rows.length === 0) {
		return false
	}
	useDeletedStore(pinia).setSelectedForBulkAction(rows)
	useNavigationStore(pinia).setDialog(dialog)
	return true
}

/**
 * Row action Restore: review and restore this deleted object.
 *
 * @param {object} row The deleted object.
 * @return {boolean} True when the dialog was opened.
 */
export function restoreDeletedObject(row) {
	return openDialogFor(row ? [row] : [], RESTORE_DIALOG)
}

/**
 * Row action Delete permanently: review and purge this deleted object.
 *
 * @param {object} row The deleted object.
 * @return {boolean} True when the dialog was opened.
 */
export function purgeDeletedObject(row) {
	return openDialogFor(row ? [row] : [], PURGE_DIALOG)
}

/**
 * Row action Restore with related records: open the preview of what comes
 * back with this object, which restores it once confirmed.
 *
 * @param {object} row The deleted object.
 * @return {boolean} True when the dialog was opened.
 */
export function restoreDeletedWithRelated(row) {
	const id = row?.id ?? row?.['@self']?.id ?? null
	if (id === null) {
		return false
	}
	const navigation = useNavigationStore(pinia)
	navigation.setTransferData({ deletedId: id })
	navigation.setDialog(RESTORE_WITH_RELATED_DIALOG)
	return true
}

/**
 * The id the restore-with-related dialog previews.
 *
 * @return {string|number|null} The deleted object's id.
 */
export function restoreWithRelatedId() {
	return useNavigationStore(pinia).transferData?.deletedId ?? null
}

/**
 * Close the restore-with-related dialog after a restore and let the page
 * re-read its rows, which the restore shortened by more than one.
 *
 * @return {void}
 */
export function finishRestoreWithRelated() {
	const id = restoreWithRelatedId()
	const navigation = useNavigationStore(pinia)
	navigation.setDialog(false)
	navigation.setTransferData(null)
	eventBus.emit('deleted-objects-restored', id === null ? [] : [id])
}

/**
 * Bulk action Restore: review and restore the selected deleted objects.
 *
 * @param {{selectedRows?: Array<object>, selectedIds?: Array<string>}} scope The selection.
 * @return {boolean} True when the dialog was opened.
 */
export function restoreSelectedDeleted(scope) {
	return openDialogFor(selectedDeletedRows(scope), RESTORE_DIALOG)
}

/**
 * Bulk action Delete permanently: review and purge the selected deleted objects.
 *
 * @param {{selectedRows?: Array<object>, selectedIds?: Array<string>}} scope The selection.
 * @return {boolean} True when the dialog was opened.
 */
export function purgeSelectedDeleted(scope) {
	return openDialogFor(selectedDeletedRows(scope), PURGE_DIALOG)
}

/**
 * Re-read the declared page after a restore or purge dialog finished.
 * Called once at boot; returns the function that stops listening.
 *
 * @return {function(): void} Stops the bridge.
 */
export function refreshDeletedPageAfterChanges() {
	const refresh = () => emit('cn:page:refresh', { source: 'deleted' })
	DELETED_CHANGE_EVENTS.forEach((event) => eventBus.on(event, refresh))
	return () => DELETED_CHANGE_EVENTS.forEach((event) => eventBus.off(event, refresh))
}

export default {
	restoreDeletedObject,
	restoreDeletedWithRelated,
	purgeDeletedObject,
	restoreSelectedDeleted,
	purgeSelectedDeleted,
}
