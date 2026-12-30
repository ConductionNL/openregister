/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The deleted page's named row and bulk handlers, and the refresh bridge.
 *
 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
 */
import { emit } from '@nextcloud/event-bus'
import { setActivePinia } from 'pinia'
import handlers, {
	finishRestoreWithRelated,
	PURGE_DIALOG,
	purgeDeletedObject,
	purgeSelectedDeleted,
	refreshDeletedPageAfterChanges,
	RESTORE_DIALOG,
	RESTORE_WITH_RELATED_DIALOG,
	restoreDeletedObject,
	restoreDeletedWithRelated,
	restoreSelectedDeleted,
	restoreWithRelatedId,
	selectedDeletedRows,
} from './deletedRowActions.js'
import eventBus from './eventBus.js'
import manifest from './manifest.json'
import pinia from './pinia.js'
import { useDeletedStore } from './store/modules/deleted.js'
import { useNavigationStore } from './store/modules/navigation.js'

jest.mock('@nextcloud/event-bus', () => ({
	...jest.requireActual('@nextcloud/event-bus'),
	emit: jest.fn(),
}))

describe('deletedRowActions', () => {
	beforeEach(() => {
		setActivePinia(pinia)
		useDeletedStore(pinia).setSelectedForBulkAction([])
		useNavigationStore(pinia).setDialog(false)
		useNavigationStore(pinia).setTransferData(null)
		emit.mockClear()
	})

	it('opens the restore dialog for one row', () => {
		const row = { id: 'a1', '@self': { name: 'Alpha' } }
		expect(restoreDeletedObject(row)).toBe(true)
		expect(useDeletedStore(pinia).selectedForBulkAction).toEqual([row])
		expect(useNavigationStore(pinia).dialog).toBe(RESTORE_DIALOG)
	})

	it('opens the purge dialog for one row', () => {
		const row = { id: 'b2' }
		expect(purgeDeletedObject(row)).toBe(true)
		expect(useDeletedStore(pinia).selectedForBulkAction).toEqual([row])
		expect(useNavigationStore(pinia).dialog).toBe(PURGE_DIALOG)
	})

	it('opens nothing without a row', () => {
		expect(restoreDeletedObject(null)).toBe(false)
		expect(purgeDeletedObject(undefined)).toBe(false)
		expect(useNavigationStore(pinia).dialog).toBeFalsy()
	})

	it('opens the restore-with-related preview for a row, by its id', () => {
		expect(restoreDeletedWithRelated({ '@self': { id: 'd4' } })).toBe(true)
		expect(useNavigationStore(pinia).dialog).toBe(RESTORE_WITH_RELATED_DIALOG)
		expect(restoreWithRelatedId()).toBe('d4')
		expect(restoreDeletedWithRelated({ id: 'e5' })).toBe(true)
		expect(restoreWithRelatedId()).toBe('e5')
	})

	it('opens no preview for a row without an id', () => {
		expect(restoreDeletedWithRelated({})).toBe(false)
		expect(useNavigationStore(pinia).dialog).toBeFalsy()
		expect(restoreWithRelatedId()).toBeNull()
	})

	it('closes the preview after a restore and announces the restored id', () => {
		const heard = jest.fn()
		eventBus.on('deleted-objects-restored', heard)
		restoreDeletedWithRelated({ id: 'f6' })
		finishRestoreWithRelated()
		eventBus.off('deleted-objects-restored', heard)
		expect(useNavigationStore(pinia).dialog).toBe(false)
		expect(restoreWithRelatedId()).toBeNull()
		expect(heard).toHaveBeenCalledWith(['f6'])
	})

	it('restores a selection given as ids', () => {
		expect(restoreSelectedDeleted({ selectedIds: ['a1', 'b2'], count: 2 })).toBe(true)
		expect(useDeletedStore(pinia).selectedForBulkAction).toEqual([{ id: 'a1' }, { id: 'b2' }])
		expect(useNavigationStore(pinia).dialog).toBe(RESTORE_DIALOG)
	})

	it('purges a selection given as rows', () => {
		const rows = [{ id: 'a1' }, { id: 'c3' }]
		expect(purgeSelectedDeleted({ selectedRows: rows, selectedIds: ['a1'] })).toBe(true)
		expect(useDeletedStore(pinia).selectedForBulkAction).toEqual(rows)
		expect(useNavigationStore(pinia).dialog).toBe(PURGE_DIALOG)
	})

	it('opens nothing for an empty selection', () => {
		expect(restoreSelectedDeleted({ selectedIds: [] })).toBe(false)
		expect(purgeSelectedDeleted(undefined)).toBe(false)
		expect(useNavigationStore(pinia).dialog).toBeFalsy()
	})

	it('reads rows before ids, and ignores a malformed scope', () => {
		expect(selectedDeletedRows({ selectedRows: [], selectedIds: ['x'] })).toEqual([{ id: 'x' }])
		expect(selectedDeletedRows({ selectedIds: 'x' })).toEqual([])
		expect(selectedDeletedRows(null)).toEqual([])
	})

	it('re-reads the page when a dialog finished, until stopped', () => {
		const stop = refreshDeletedPageAfterChanges()
		eventBus.emit('deleted-objects-restored', ['a1'])
		eventBus.emit('deleted-objects-permanently-deleted', ['b2'])
		expect(emit).toHaveBeenCalledTimes(2)
		expect(emit).toHaveBeenCalledWith('cn:page:refresh', { source: 'deleted' })

		stop()
		eventBus.emit('deleted-objects-restored', ['c3'])
		expect(emit).toHaveBeenCalledTimes(2)
	})

	it('exports exactly the handlers the manifest names', () => {
		const page = manifest.pages.find((entry) => entry.id === 'deleted')
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe('/apps/openregister/api/deleted')
		// The search box searches on the server, which takes `_search`.
		expect(page.config.sourceConfig.searchParam).toBe('_search')
		const named = [...page.config.actions, ...page.config.bulkActions].map((action) => action.handler)
		expect([...new Set(named)].sort()).toEqual(Object.keys(handlers).sort())
		named.forEach((name) => expect(typeof handlers[name]).toBe('function'))
	})

	it('keeps the purge date as a column', () => {
		const page = manifest.pages.find((entry) => entry.id === 'deleted')
		const keys = page.config.columns.map((column) => column.key)
		expect(keys).toEqual(expect.arrayContaining(['@self.deleted.deletedAt', '@self.deleted.destroyableFrom']))
	})
})

