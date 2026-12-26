/*!
 * BulkRecomputeDialog: a dry run over the selection first, then the real
 * recompute, and a queued run above the endpoint's limit.
 *
 * @spec exclude Unit tests of the bulk recompute dialog.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import BulkRecomputeDialog, { countsOf } from './BulkRecomputeDialog.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: (path) => path,
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (app, text) => text,
}))
jest.mock('@nextcloud/vue', () => {
	const { h } = require('vue')
	const pass = (name, tag = 'div') => ({
		name,
		inheritAttrs: true,
		render() {
			return h(tag, this.$attrs, [
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	})
	return {
		__esModule: true,
		NcDialog: pass('NcDialog'),
		NcLoadingIcon: pass('NcLoadingIcon', 'span'),
		NcButton: {
			name: 'NcButton',
			props: ['disabled'],
			emits: ['click'],
			render() {
				return h(
					'button',
					{
						...this.$attrs,
						disabled: !!this.disabled,
						onClick: () => this.$emit('click'),
					},
					this.$slots.default?.(),
				)
			},
		},
	}
})

const URL = '/apps/openregister/api/objects/3/7/recompute'

beforeEach(() => jest.clearAllMocks())

describe('countsOf', () => {
	it('counts the failed list and defaults missing counts to zero', () => {
		expect(countsOf({ touched: 2, failed: [{ id: 'x' }] })).toEqual({
			touched: 2,
			unchanged: 0,
			failed: 1,
		})
	})
})

describe('BulkRecomputeDialog', () => {
	/**
	 * Mount over three records, the dry run answering the given body.
	 *
	 * @param {object} body The dry run's answer.
	 * @return {Promise<object>} The wrapper.
	 */
	async function dialogWith(body) {
		axios.post.mockResolvedValueOnce({ status: 200, data: body })
		const wrapper = mount(BulkRecomputeDialog, {
			props: { register: 3, schema: 7, ids: ['a', 'b', 'c'] },
		})
		await flushPromises()
		return wrapper
	}

	it('opens with a dry run over the selection and shows its counts', async () => {
		const wrapper = await dialogWith({ touched: 2, unchanged: 1, failed: [] })
		expect(axios.post).toHaveBeenCalledWith(URL, {
			ids: ['a', 'b', 'c'],
			dryRun: true,
		})
		expect(wrapper.find('[data-testid="bulk-recompute-touched"]').text()).toBe(
			'2',
		)
		expect(wrapper.find('[data-testid="bulk-recompute-unchanged"]').text()).toBe(
			'1',
		)
		expect(wrapper.find('[data-testid="bulk-recompute-failed"]').text()).toBe(
			'0',
		)
		expect(wrapper.emitted('done')).toBeUndefined()
	})

	it('offers no apply when nothing would change', async () => {
		const wrapper = await dialogWith({ touched: 0, unchanged: 3, failed: [] })
		expect(
			wrapper
				.find('[data-testid="bulk-recompute-apply"]')
				.attributes('disabled'),
		).toBeDefined()
	})

	it('applies for real and tells the page', async () => {
		const wrapper = await dialogWith({ touched: 2, unchanged: 1, failed: [] })
		axios.post.mockResolvedValueOnce({
			status: 200,
			data: { touched: 2, unchanged: 1, failed: [] },
		})

		await wrapper.find('[data-testid="bulk-recompute-apply"]').trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenLastCalledWith(URL, {
			ids: ['a', 'b', 'c'],
			dryRun: false,
		})
		expect(wrapper.find('[data-testid="bulk-recompute-apply"]').exists()).toBe(
			false,
		)
		expect(wrapper.emitted('done')).toHaveLength(1)
	})

	it('says the run is queued when the endpoint answers 202', async () => {
		axios.post.mockResolvedValueOnce({
			status: 202,
			data: { run: { queued: true } },
		})
		const wrapper = mount(BulkRecomputeDialog, {
			props: { register: 3, schema: 7, ids: ['a'] },
		})
		await flushPromises()
		expect(wrapper.find('[data-testid="bulk-recompute-queued"]').exists()).toBe(
			true,
		)
	})

	it('shows the refusal the endpoint gives', async () => {
		axios.post.mockRejectedValueOnce({
			response: { data: { error: 'Register or schema not found' } },
		})
		const wrapper = mount(BulkRecomputeDialog, {
			props: { register: 3, schema: 7, ids: ['a'] },
		})
		await flushPromises()
		expect(wrapper.find('[data-testid="bulk-recompute-refusal"]').text()).toBe(
			'Register or schema not found',
		)
	})

	it("falls back to the error's own message, and the endpoint's message wins", async () => {
		axios.post.mockRejectedValueOnce(new Error('Network Error'))
		const wrapper = mount(BulkRecomputeDialog, {
			props: { register: 3, schema: 7, ids: ['a'] },
		})
		await flushPromises()
		expect(wrapper.vm.refusal).toBe('Network Error')
		expect(wrapper.vm.busy).toBe(false)

		axios.post.mockRejectedValueOnce({
			response: { data: { message: 'Too many', error: 'ignored' } },
		})
		await wrapper.vm.run(true)
		expect(wrapper.vm.refusal).toBe('Too many')

		axios.post.mockRejectedValueOnce({})
		await wrapper.vm.run(true)
		expect(wrapper.vm.refusal).toBe('')
	})

	it('posts the ids as strings and tells the page about a queued real run', async () => {
		axios.post.mockResolvedValueOnce({ status: 200, data: { touched: 1 } })
		const wrapper = mount(BulkRecomputeDialog, {
			props: { register: 3, schema: 7, ids: [1, 2] },
		})
		await flushPromises()
		expect(axios.post).toHaveBeenCalledWith(URL, {
			ids: ['1', '2'],
			dryRun: true,
		})
		expect(wrapper.emitted('done')).toBeUndefined()

		axios.post.mockResolvedValueOnce({
			status: 202,
			data: { run: { queued: true } },
		})
		await wrapper.vm.apply()
		expect(wrapper.vm.phase).toBe('queued')
		expect(wrapper.vm.counts).toBeNull()
		expect(wrapper.emitted('done')).toEqual([[{ run: { queued: true } }]])
	})
})
