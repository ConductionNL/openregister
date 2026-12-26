/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import VectorizationProgress from './VectorizationProgress.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcProgressBar: {
			name: 'NcProgressBar',
			props: ['value', 'error'],
			render() {
				return render(
					'div',
					{
						class: 'bar',
						'data-value': String(this.value),
						'data-error': String(this.error),
					},
					this.$slots.default?.(),
				)
			},
		},
	}
})

function mountWith(run, total = 200) {
	return mount(VectorizationProgress, {
		props: { run, total, unitLabel: 'objects' },
		global: { mocks: { t: (app, text) => text } },
	})
}

describe('VectorizationProgress', () => {
	it('shows nothing while no run is processing', () => {
		expect(
			mountWith({ processing: false }).find('.progress-section').exists(),
		).toBe(false)
	})

	it('shows processed of total as a rounded percentage, and how many were vectorized', () => {
		const wrapper = mountWith({
			processing: true,
			processed: 67,
			vectorized: 67,
			failed: 0,
		})
		const bar = wrapper.find('.bar')
		expect(bar.attributes('data-value')).toBe('34')
		expect(bar.attributes('data-error')).toBe('false')
		expect(bar.text().replace(/\s+/g, ' ')).toBe('67 / 200 objects')
		expect(wrapper.find('.success').text()).toBe('✓ 67 vectorized')
		expect(wrapper.find('.error').exists()).toBe(false)
	})

	it('marks the bar as erroring and counts the failures', () => {
		const wrapper = mountWith({
			processing: true,
			processed: 10,
			vectorized: 7,
			failed: 3,
		})
		expect(wrapper.find('.bar').attributes('data-error')).toBe('true')
		expect(wrapper.find('.error').text()).toBe('✗ 3 failed')
	})

	it('is at zero percent when there is nothing to do', () => {
		expect(
			mountWith(
				{ processing: true, processed: 0, vectorized: 0, failed: 0 },
				0,
			)
				.find('.bar')
				.attributes('data-value'),
		).toBe('0')
	})
})
