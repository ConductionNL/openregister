/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import VectorizationModeChoice from './VectorizationModeChoice.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'value', 'type', 'name'],
			emits: ['update:modelValue'],
			render() {
				return render(
					'label',
					{
						'data-value': this.value,
						'data-checked': String(this.modelValue === this.value),
						onClick: () => this.$emit('update:modelValue', this.value),
					},
					this.$slots.default?.(),
				)
			},
		},
	}
})

function mountWith(modelValue) {
	return mount(VectorizationModeChoice, {
		props: {
			modelValue,
			serialText: 'One batch at a time.',
			parallelText: 'Several batches at once.',
		},
		global: { mocks: { t: (app, text) => text } },
	})
}

describe('VectorizationModeChoice', () => {
	it('offers serial and parallel with the current mode checked, and says what each does', () => {
		const wrapper = mountWith('parallel')
		expect(wrapper.find('h3').text()).toBe('Execution mode')
		expect(
			wrapper
				.findAll('label')
				.map((l) => [
					l.attributes('data-value'),
					l.attributes('data-checked'),
				]),
		).toEqual([
			['serial', 'false'],
			['parallel', 'true'],
		])
		expect(wrapper.findAll('.mode-descriptions p').map((p) => p.text())).toEqual(
			['Serial: One batch at a time.', 'Parallel: Several batches at once.'],
		)
	})

	it('emits the chosen mode', async () => {
		const wrapper = mountWith('parallel')
		await wrapper.findAll('label')[0].trigger('click')
		expect(wrapper.emitted('update:modelValue')).toEqual([['serial']])
	})
})
