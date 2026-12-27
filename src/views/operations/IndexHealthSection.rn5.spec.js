import axios from '@nextcloud/axios'
/**
 * IndexHealthSection runs the index probes and lists only the index ones,
 * previews and applies a repair, starts a reindex of the form's selection and
 * reads its progress from the run log; a failed request shows its reason.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of the console section's request wiring.
 */
import { flushPromises, mount } from '@vue/test-utils'
import IndexHealthSection from './IndexHealthSection.vue'
import { REINDEX_JOB } from './indexHealth.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({ t: (app, text) => text }))
jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
jest.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		inheritAttrs: false,
		emits: ['click'],
		template:
			'<button :disabled="$attrs.disabled" :data-testid="$attrs[\'data-testid\']" @click="$emit(\'click\')"><slot /></button>',
	},
	NcTextField: {
		name: 'NcTextField',
		inheritAttrs: false,
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template:
			'<input :value="modelValue" :data-testid="$attrs[\'data-testid\']" @input="$emit(\'update:modelValue\', $event.target.value)" />',
	},
}))

const consistency = {
	findings: [
		{ slug: 'index-missing', title: 'Missing', description: 'd', count: 3 },
		{ slug: 'index-clean', title: 'Clean', description: 'd', count: 0 },
		{
			slug: 'index-off',
			title: 'Off',
			description: 'd',
			count: 0,
			unavailable: 'No Solr',
		},
		{ slug: 'db-other', title: 'Other', description: 'd', count: 9 },
	],
}

const byId = (wrapper, id) => wrapper.find(`[data-testid="${id}"]`)

async function checked() {
	axios.get.mockResolvedValueOnce({ data: consistency })
	const wrapper = mount(IndexHealthSection)
	await byId(wrapper, 'index-health-check').trigger('click')
	await flushPromises()
	return wrapper
}

describe('IndexHealthSection', () => {
	beforeEach(() => {
		axios.get.mockReset()
		axios.post.mockReset()
	})

	it('lists only the index probes, with their counts', async () => {
		const wrapper = await checked()

		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/operations/consistency',
		)
		expect(byId(wrapper, 'index-probe-index-missing').exists()).toBe(true)
		expect(byId(wrapper, 'index-probe-db-other').exists()).toBe(false)
		expect(byId(wrapper, 'index-probe-count-index-missing').text()).toBe('3')
		expect(byId(wrapper, 'index-probe-count-index-off').text()).toBe(
			'Not available',
		)
	})

	it('offers a preview only for a probe with findings', async () => {
		const wrapper = await checked()

		expect(byId(wrapper, 'index-probe-preview-index-missing').exists()).toBe(
			true,
		)
		expect(byId(wrapper, 'index-probe-preview-index-clean').exists()).toBe(false)
		expect(byId(wrapper, 'index-probe-preview-index-off').exists()).toBe(false)
	})

	it('previews the repair, then applies it and runs the probes again', async () => {
		const wrapper = await checked()
		axios.get.mockResolvedValueOnce({ data: { action: 'reindex', count: 3 } })

		await byId(wrapper, 'index-probe-preview-index-missing').trigger('click')
		await flushPromises()

		expect(axios.get).toHaveBeenLastCalledWith(
			'/apps/openregister/api/operations/repair-plan',
			{ params: { check: 'index-missing' } },
		)
		expect(byId(wrapper, 'index-probe-plan-index-missing').text()).toBe(
			'reindex (3)',
		)

		axios.post.mockResolvedValueOnce({ data: {} })
		axios.get.mockResolvedValueOnce({ data: { findings: [] } })
		await byId(wrapper, 'index-probe-apply-index-missing').trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/operations/repair',
			{ check: 'index-missing' },
		)
		expect(byId(wrapper, 'index-probe-index-missing').exists()).toBe(false)
	})

	it('drops a previewed plan when the probes run again', async () => {
		const wrapper = await checked()
		axios.get.mockResolvedValueOnce({ data: { action: 'reindex', count: 3 } })
		await byId(wrapper, 'index-probe-preview-index-missing').trigger('click')
		await flushPromises()
		expect(byId(wrapper, 'index-probe-plan-index-missing').exists()).toBe(true)

		axios.get.mockResolvedValueOnce({ data: consistency })
		await byId(wrapper, 'index-health-check').trigger('click')
		await flushPromises()

		expect(byId(wrapper, 'index-probe-plan-index-missing').exists()).toBe(false)
		expect(byId(wrapper, 'index-probe-apply-index-missing').exists()).toBe(false)
	})

	it('shows the reason when the probes fail', async () => {
		axios.get.mockRejectedValueOnce({
			response: { data: { message: 'Admins only' } },
		})
		const wrapper = mount(IndexHealthSection)

		await byId(wrapper, 'index-health-check').trigger('click')
		await flushPromises()

		expect(wrapper.find('[role="alert"]').text()).toBe('Admins only')
	})

	it('reindexes the register and schema of the form', async () => {
		axios.post.mockResolvedValueOnce({ data: { run: 'r1', total: 40 } })
		const wrapper = mount(IndexHealthSection)

		await byId(wrapper, 'index-reindex-register').setValue(' 7 ')
		await byId(wrapper, 'index-reindex-schema').setValue('12')
		await byId(wrapper, 'index-reindex-start').trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/operations/reindex',
			{ register: '7', schema: '12' },
		)
		expect(byId(wrapper, 'index-reindex-progress').text()).toBe('0 / 40')
	})

	it('reindexes a list of ids in preference to a register', async () => {
		axios.post.mockResolvedValueOnce({ data: { total: 2 } })
		const wrapper = mount(IndexHealthSection)

		await byId(wrapper, 'index-reindex-register').setValue('7')
		await byId(wrapper, 'index-reindex-ids').setValue('a, b')
		await byId(wrapper, 'index-reindex-start').trigger('click')
		await flushPromises()

		expect(axios.post.mock.calls[0][1]).toEqual({ ids: ['a', 'b'] })
	})

	it('reads the run progress and failures from the run log', async () => {
		axios.post.mockResolvedValueOnce({ data: { total: 40 } })
		const wrapper = mount(IndexHealthSection)
		await byId(wrapper, 'index-reindex-start').trigger('click')
		await flushPromises()
		axios.get.mockResolvedValueOnce({
			data: {
				results: [{ details: { processed: 25, total: 40, failed: 2 } }],
			},
		})

		await byId(wrapper, 'index-reindex-refresh').trigger('click')
		await flushPromises()

		expect(axios.get).toHaveBeenLastCalledWith(
			'/apps/openregister/api/operations/runs',
			{ params: { job: REINDEX_JOB, hours: 24, limit: 1 } },
		)
		expect(byId(wrapper, 'index-reindex-progress').text()).toBe('25 / 40')
		expect(byId(wrapper, 'index-reindex-run').text()).toContain('Failed: 2')
	})

	it('shows the reason when the reindex is refused', async () => {
		axios.post.mockRejectedValueOnce(new Error('Pick one selection'))
		const wrapper = mount(IndexHealthSection)

		await byId(wrapper, 'index-reindex-start').trigger('click')
		await flushPromises()

		expect(wrapper.find('[role="alert"]').text()).toBe('Pick one selection')
		expect(byId(wrapper, 'index-reindex-run').exists()).toBe(false)
	})
})
