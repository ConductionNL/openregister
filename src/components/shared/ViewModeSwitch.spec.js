/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import ViewModeSwitch from './ViewModeSwitch.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'value', 'title', 'type', 'name'],
			emits: ['update:modelValue'],
			render() {
				return render(
					'label',
					{
						'data-value': this.value,
						'data-checked': String(this.modelValue === this.value),
						title: this.title,
						onClick: () => this.$emit('update:modelValue', this.value),
					},
					this.$slots.default?.(),
				)
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('ViewModeSwitch', () => {
	const props = {
		modelValue: 'cards',
		cardsTitle: 'Show as cards',
		tableTitle: 'Show as table',
	}

	it('offers Cards and Table with their titles, the current one checked', () => {
		const wrapper = mount(ViewModeSwitch, { props })
		const [cards, table] = wrapper.findAll('label')
		expect(cards.text()).toBe('Cards')
		expect(cards.attributes('title')).toBe('Show as cards')
		expect(cards.attributes('data-checked')).toBe('true')
		expect(table.text()).toBe('Table')
		expect(table.attributes('title')).toBe('Show as table')
		expect(table.attributes('data-checked')).toBe('false')
	})

	it('emits the chosen mode', async () => {
		const wrapper = mount(ViewModeSwitch, { props })
		await wrapper.findAll('label')[1].trigger('click')
		expect(wrapper.emitted('update:modelValue')).toEqual([['table']])
	})
})
