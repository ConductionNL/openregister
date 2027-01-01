/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import CountListItem from './CountListItem.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			props: ['variant'],
			render() {
				return render(
					'button',
					{
						class: 'nc-button',
						'data-variant': this.variant,
						onClick: (event) => this.$emit('click', event),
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
			render() {
				return render('i', { class: 'loading' })
			},
		},
		NcEmptyContent: {
			name: 'NcEmptyContent',
			props: ['name', 'description'],
			render() {
				return render('div', { class: 'empty' }, [
					render('h2', this.name),
					render('p', this.description),
					this.$slots.icon?.(),
				])
			},
		},
		NcListItem: {
			name: 'NcListItem',
			props: ['name', 'bold'],
			render() {
				return render('li', [
					render('b', this.name),
					this.$slots.icon?.(),
					render('small', this.$slots.subname?.()),
				])
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('CountListItem', () => {
	it('shows the name, the translated count and the icon slot', () => {
		const wrapper = mount(CountListItem, {
			props: { name: 'admin', subname: '3 searches' },
			slots: { icon: '<em class="user-icon" />' },
		})
		expect(wrapper.find('b').text()).toBe('admin')
		expect(wrapper.find('small').text()).toBe('3 searches')
		expect(wrapper.find('.user-icon').exists()).toBe(true)
	})

	it('renders without props', () => {
		const wrapper = mount(CountListItem)
		expect(wrapper.find('b').text()).toBe('')
		expect(wrapper.find('small').text()).toBe('')
	})
})
