/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import VectorizationActions from './VectorizationActions.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			props: ['variant', 'disabled'],
			emits: ['click'],
			render() {
				return render(
					'button',
					{
						'data-variant': this.variant,
						disabled: this.disabled,
						onClick: (e) => this.$emit('click', e),
					},
					[
						render('span', { class: 'icon' }, this.$slots.icon?.()),
						render('span', { class: 'label' }, this.$slots.default?.()),
					],
				)
			},
		},
		NcLoadingIcon: {
			name: 'NcLoadingIcon',
			render: () => render('i', { class: 'loading' }),
		},
	}
})
jest.mock('vue-material-design-icons/PlayCircle.vue', () => ({
	name: 'PlayCircle',
	render: () => require('vue').h('i', { class: 'play' }),
}))

function mountWith(props) {
	return mount(VectorizationActions, {
		props,
		global: { mocks: { t: (app, text) => text } },
	})
}

describe('VectorizationActions', () => {
	it('offers Cancel and an enabled primary Start vectorization while idle', () => {
		const [cancel, start] = mountWith({
			processing: false,
			empty: false,
		}).findAll('button')
		expect(cancel.find('.label').text()).toBe('Cancel')
		expect(start.attributes('data-variant')).toBe('primary')
		expect(start.attributes('disabled')).toBeUndefined()
		expect(start.find('.label').text()).toBe('Start vectorization')
		expect(start.find('.play').exists()).toBe(true)
	})

	it('disables start and spins while processing', () => {
		const start = mountWith({ processing: true, empty: false }).findAll(
			'button',
		)[1]
		expect(start.attributes('disabled')).toBeDefined()
		expect(start.find('.label').text()).toBe('Processing...')
		expect(start.find('.loading').exists()).toBe(true)
		expect(start.find('.play').exists()).toBe(false)
	})

	it('disables start when there is nothing to vectorize', () => {
		expect(
			mountWith({ processing: false, empty: true })
				.findAll('button')[1]
				.attributes('disabled'),
		).toBeDefined()
	})

	it('emits cancel and start', async () => {
		const wrapper = mountWith({ processing: false, empty: false })
		await wrapper.findAll('button')[0].trigger('click')
		await wrapper.findAll('button')[1].trigger('click')
		expect(wrapper.emitted('cancel')).toHaveLength(1)
		expect(wrapper.emitted('start')).toHaveLength(1)
	})
})
