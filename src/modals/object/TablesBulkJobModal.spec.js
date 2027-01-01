/*!
 * The tables page's Transition and Recompute bulk actions resolve the picked
 * register and schema slugs to the numeric ids the bulk job dialogs post.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-bulk-job-can-move-selected-records-through-one-lifecycle-action
 * @license EUPL-1.2
 * @copyright 2027 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import { showError } from '@nextcloud/dialogs'
import { flushPromises, shallowMount } from '@vue/test-utils'
import TablesBulkJobModal, { numericIdOf } from './TablesBulkJobModal.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn() },
}))
jest.mock('@nextcloud/dialogs', () => ({
	__esModule: true,
	showError: jest.fn(),
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: (path) => path,
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (app, text) => text,
}))
jest.mock('./BulkTransitionDialog.vue', () => ({ name: 'BulkTransitionDialog', render: () => null }))
jest.mock('./BulkRecomputeDialog.vue', () => ({ name: 'BulkRecomputeDialog', render: () => null }))

/**
 * Mount the modal on an address with the given query.
 *
 * @param {object} props The modal's props.
 * @param {object} query The route query.
 * @return {object} The wrapper.
 */
function modal(props, query) {
	return shallowMount(TablesBulkJobModal, {
		props,
		global: { mocks: { $route: { query } } },
	})
}

beforeEach(() => {
	axios.get.mockReset()
	showError.mockReset()
})

describe('numericIdOf', () => {
	it('keeps a numeric key without asking the server', async () => {
		expect(await numericIdOf('registers', '7')).toBe(7)
		expect(axios.get).not.toHaveBeenCalled()
	})

	it('looks a slug up by the registers or schemas route', async () => {
		axios.get.mockResolvedValue({ data: { id: '12' } })

		expect(await numericIdOf('schemas', 'case type')).toBe(12)
		expect(axios.get).toHaveBeenCalledWith('/apps/openregister/api/schemas/case%20type')
	})
})

describe('TablesBulkJobModal', () => {
	it('shows the transition dialog with the resolved ids and the selection', async () => {
		axios.get
			.mockResolvedValueOnce({ data: { id: 3 } })
			.mockResolvedValueOnce({ data: { id: 9 } })
		const wrapper = modal({ job: 'transition', selectedIds: ['a', 'b'] }, { register: 'zaken', schema: 'zaak' })
		await flushPromises()

		const dialog = wrapper.findComponent({ name: 'BulkTransitionDialog' })
		expect(dialog.exists()).toBe(true)
		expect(dialog.vm.$attrs).toMatchObject({ register: 3, schema: 9, ids: ['a', 'b'] })
		expect(wrapper.findComponent({ name: 'BulkRecomputeDialog' }).exists()).toBe(false)
	})

	it('shows the recompute dialog for the recompute job', async () => {
		const wrapper = modal({ job: 'recompute', selectedIds: [1] }, { register: '1', schema: '2' })
		await flushPromises()

		const dialog = wrapper.findComponent({ name: 'BulkRecomputeDialog' })
		expect(dialog.vm.$attrs).toMatchObject({ register: 1, schema: 2, ids: ['1'] })
	})

	it('closes with a message when no register or schema is picked', async () => {
		const wrapper = modal({ job: 'transition', selectedIds: ['a'] }, { register: 'zaken' })
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('Select a register and schema')
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('closes with a message when the register cannot be found', async () => {
		axios.get.mockRejectedValue(new Error('404'))
		const wrapper = modal({ job: 'recompute', selectedIds: ['a'] }, { register: 'gone', schema: 'x' })
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('Register not found')
		expect(wrapper.emitted('close')).toHaveLength(1)
	})
})
