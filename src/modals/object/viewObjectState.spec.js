/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	attachmentState,
	dialogState,
	editorState,
	filesPage,
	newObjectSelection,
	propertySaveState,
	viewObjectTabs,
} from './viewObjectState.js'

describe('viewObjectState', () => {
	it('starts the dialog without an outcome', () => {
		expect(dialogState()).toMatchObject({
			isUpdated: false,
			isCopied: false,
			error: null,
			success: null,
			registerTitle: '',
			schemaTitle: '',
		})
	})

	it('starts the editors empty and not yet mounted', () => {
		expect(editorState()).toMatchObject({
			formData: {},
			jsonData: '',
			activeTab: 0,
			isInternalUpdate: false,
			isMounted: false,
			objectEditors: {},
		})
	})

	it('lists the seven tabs in order', () => {
		expect(viewObjectTabs()).toEqual([
			'Properties',
			'Metadata',
			'Data',
			'Uses',
			'Used by',
			'Contracts',
			'Files',
		])
	})

	it('starts the files tab on its first page of ten', () => {
		expect(filesPage()).toEqual({ filesCurrentPage: 1, filesPerPage: 10 })
	})

	it('starts without an unconfirmed new-object selection', () => {
		expect(newObjectSelection()).toEqual({
			selectedRegisterForNewObject: null,
			selectedSchemaForNewObject: null,
			registerSchemaSelectionConfirmed: false,
		})
	})

	it('starts the attachments and the property saves empty', () => {
		expect(attachmentState()).toMatchObject({
			selectedAttachments: [],
			editingLabelsFileId: null,
			labelsLoading: false,
		})
		expect(propertySaveState()).toMatchObject({
			selectedProperty: null,
			isSaving: false,
			propertyChangeDebounceTimers: {},
			pendingNotifications: {},
		})
	})

	it.each([
		['dialogState', dialogState, 'activeAttachment'],
		['editorState', editorState, 'objectEditors'],
		['attachmentState', attachmentState, 'selectedAttachments'],
		['propertySaveState', propertySaveState, 'pendingNotifications'],
	])(
		'%s returns fresh objects so two modals share nothing',
		(name, factory, key) => {
			const first = factory()
			const second = factory()
			expect(first).not.toBe(second)
			if (typeof first[key] === 'object' && first[key] !== null) {
				expect(first[key]).not.toBe(second[key])
			}
		},
	)
})
