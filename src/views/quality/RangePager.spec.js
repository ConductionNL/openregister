/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import RangePager from './RangePager.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			props: ['disabled'],
			render() {
				return render(
					'button',
					{
						disabled: this.disabled,
						onClick: (event) => this.$emit('click', event),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcEmptyContent: {
			name: 'NcEmptyContent',
			props: ['name', 'description'],
			render() {
				return render('div', { class: 'empty' }, [
					render('h2', this.name),
					render('p', this.description),
					render('i', { class: 'icon' }, this.$slots.icon?.()),
				])
			},
		},
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'type'],
			emits: ['update:modelValue'],
			render() {
				return render('label', [
					render('input', {
						type: 'checkbox',
						checked: this.modelValue,
						'data-type': this.type,
						onChange: (event) =>
							this.$emit('update:modelValue', event.target.checked),
					}),
					this.$slots.default?.(),
				])
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		vars
			? Object.entries(vars).reduce(
					(out, [key, value]) => out.replace('{' + key + '}', value),
					text,
				)
			: text,
	t: (app, text, vars) =>
		vars
			? Object.entries(vars).reduce(
					(out, [key, value]) => out.replace('{' + key + '}', value),
					text,
				)
			: text,
}))

describe('RangePager', () => {
	it('says which range of the total is shown', () => {
		const wrapper = mount(RangePager, {
			props: { total: 45 },
			attrs: { offset: 20, limit: 20 },
		})
		expect(wrapper.find('.paginationInfo').text()).toBe('Showing 21-40 of 45')
	})

	it('shows the short last range', () => {
		const wrapper = mount(RangePager, {
			props: { total: 45 },
			attrs: { offset: 40, limit: 20 },
		})
		expect(wrapper.find('.paginationInfo').text()).toBe('Showing 41-45 of 45')
	})

	it('passes previous and next on', async () => {
		const wrapper = mount(RangePager, {
			props: { total: 45 },
			attrs: { offset: 20, limit: 20 },
		})
		const [previous, next] = wrapper.findAll('button')
		await previous.trigger('click')
		await next.trigger('click')
		expect(wrapper.emitted('previous')).toHaveLength(1)
		expect(wrapper.emitted('next')).toHaveLength(1)
	})
})
