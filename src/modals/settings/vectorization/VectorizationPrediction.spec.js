/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import VectorizationPrediction from './VectorizationPrediction.vue'

describe('VectorizationPrediction', () => {
	it('shows the slot counts, then the estimated batches, duration and cost under its title', () => {
		const wrapper = mount(VectorizationPrediction, {
			props: {
				title: 'Prediction',
				batches: 12,
				duration: '4 minutes',
				cost: '0.40 EUR',
			},
			slots: { default: '<div class="stat counted">Objects: 600</div>' },
			global: { mocks: { t: (app, text) => text } },
		})
		expect(wrapper.find('h4').text()).toBe('📊 Prediction')
		const stats = wrapper.findAll('.stat')
		expect(stats[0].text()).toBe('Objects: 600')
		expect(
			stats
				.slice(1)
				.map((s) => [s.find('.label').text(), s.find('.value').text()]),
		).toEqual([
			['Estimated batches:', '12'],
			['Estimated duration:', '4 minutes'],
			['Estimated cost:', '0.40 EUR'],
		])
	})
})
