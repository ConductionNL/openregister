/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import TabErrorState from './TabErrorState.vue'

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

describe('TabErrorState', () => {
	it('shows the given name and description under the alert icon', () => {
		const wrapper = mount(TabErrorState, {
			props: { name: 'Could not load', description: 'Try again' },
		})
		expect(wrapper.find('h2').text()).toBe('Could not load')
		expect(wrapper.find('p').text()).toBe('Try again')
		expect(
			wrapper.find('.empty').element.querySelector('svg, span'),
		).not.toBeNull()
	})

	it('leaves the description empty when none is given', () => {
		const wrapper = mount(TabErrorState, { props: { name: 'Failed' } })
		expect(wrapper.find('p').text()).toBe('')
	})
})
