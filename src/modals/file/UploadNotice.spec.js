/**
 * UploadNotice reports an upload's outcome (success, or the failure and the
 * server's reason) and offers the add button, which a disabled panel withholds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of a presentational upload prompt.
 */
import { mount } from '@vue/test-utils'
import UploadNotice from './UploadNotice.vue'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		inheritAttrs: false,
		emits: ['click'],
		template:
			'<button :disabled="$attrs.disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['type'],
		template: '<div class="note" :data-type="type"><slot /></div>',
	},
}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({
	name: 'Plus',
	render: () => null,
}))
jest.mock('vue-material-design-icons/TrayArrowDown.vue', () => ({
	name: 'TrayArrowDown',
	render: () => null,
}))

function notes (wrapper) {
  return wrapper.findAll('.note').map((n) => [n.attributes('data-type'), n.text()])
}

describe('UploadNotice', () => {
	it('shows no outcome before an upload', () => {
		const wrapper = mount(UploadNotice, { props: { success: null } })

		expect(notes(wrapper)).toEqual([])
	})

	it('reports success', () => {
		const wrapper = mount(UploadNotice, { props: { success: true } })

		expect(notes(wrapper)).toEqual([['success', 'Files added successfully']])
	})

	it('reports a failure and the reason', () => {
		const wrapper = mount(UploadNotice, {
			props: { success: false, error: 'Quota exceeded' },
		})

		expect(notes(wrapper)).toEqual([
			['error', 'Something went wrong while adding files'],
			['error', 'Quota exceeded'],
		])
	})

	it('hides the failure when the upload succeeded', () => {
		const wrapper = mount(UploadNotice, {
			props: { success: true, error: 'stale' },
		})

		expect(notes(wrapper)).toEqual([['success', 'Files added successfully']])
	})

	it('emits add from the button', async () => {
		const wrapper = mount(UploadNotice, { props: { success: null } })

		await wrapper.find('button').trigger('click')

		expect(wrapper.emitted('add')).toHaveLength(1)
	})

	it('disables the button and dims the panel when disabled', () => {
		const wrapper = mount(UploadNotice, {
			props: { success: null, disabled: true },
		})

		expect(wrapper.find('button').attributes('disabled')).toBeDefined()
		expect(wrapper.find('.filesListDragDropNoticeWrapper').classes()).toContain(
			'filesListDragDropNoticeWrapper--disabled',
		)
	})
})
