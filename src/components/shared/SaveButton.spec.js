/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import SaveButton from './SaveButton.vue'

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

describe('SaveButton', () => {
	it('is the primary Save button with the save icon', () => {
		const wrapper = mount(SaveButton)
		expect(wrapper.find('button').attributes('data-variant')).toBe('primary')
		expect(wrapper.find('.label').text()).toBe('Save')
		expect(wrapper.find('.loading').exists()).toBe(false)
		expect(wrapper.find('.icon').element.children.length).toBeGreaterThan(0)
	})

	it('shows a spinner in place of the icon while saving', () => {
		const wrapper = mount(SaveButton, { props: { saving: true } })
		expect(wrapper.find('.loading').exists()).toBe(true)
	})

	it('passes the click on with its event', async () => {
		const wrapper = mount(SaveButton)
		await wrapper.find('button').trigger('click')
		expect(wrapper.emitted('click')).toHaveLength(1)
		expect(wrapper.emitted('click')[0][0]).toBeInstanceOf(Event)
	})
})
