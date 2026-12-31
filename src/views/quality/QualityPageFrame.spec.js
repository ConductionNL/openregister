/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import QualityPageFrame from './QualityPageFrame.vue'
import { qualityStore } from '../../store/store.js'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcEmptyContent: {
			name: 'NcEmptyContent',
			props: ['name', 'description'],
			render() {
				return render(
					'div',
					{
						class: 'empty',
						'data-name': this.name,
						'data-description': this.description,
					},
					this.$slots.icon?.(),
				)
			},
		},
		NcLoadingIcon: {
			name: 'NcLoadingIcon',
			render: () => render('i', { class: 'loading' }),
		},
	}
})
jest.mock('./RegisterSchemaSelector.vue', () => ({
	name: 'RegisterSchemaSelector',
	render: () => require('vue').h('div', { class: 'selector' }),
}))
jest.mock('../../store/store.js', () => ({
	qualityStore: { hasSelection: false, isLoading: false },
}))

function mountWith(props = {}) {
	return mount(QualityPageFrame, {
		props: {
			title: 'Duplicates',
			description: 'Objects that look alike',
			selectDescription: 'Pick a register first',
			...props,
		},
		slots: {
			default: '<div class="content">rows</div>',
			icon: '<i class="page-icon" />',
			toolbar: '<div class="toolbar" />',
		},
		global: { mocks: { t: (app, text) => text } },
	})
}

describe('QualityPageFrame', () => {
	beforeEach(() => {
		qualityStore.hasSelection = false
		qualityStore.isLoading = false
	})

	it('asks for a register and schema until one is selected', () => {
		const wrapper = mountWith()
		expect(wrapper.find('h1').text()).toBe('Duplicates')
		expect(wrapper.find('.viewHeader p').text()).toBe('Objects that look alike')
		expect(wrapper.find('.selector').exists()).toBe(true)
		expect(wrapper.find('.toolbar').exists()).toBe(true)
		const empty = wrapper.find('.empty')
		expect(empty.attributes('data-name')).toBe('Select a register and schema')
		expect(empty.attributes('data-description')).toBe('Pick a register first')
		expect(empty.find('.page-icon').exists()).toBe(true)
		expect(wrapper.find('.content').exists()).toBe(false)
	})

	it('spins while the selection loads', () => {
		qualityStore.hasSelection = true
		qualityStore.isLoading = true
		const wrapper = mountWith()
		expect(wrapper.find('.loading').exists()).toBe(true)
		expect(wrapper.find('.content').exists()).toBe(false)
	})

	it('says there is nothing to show when the page is empty', () => {
		qualityStore.hasSelection = true
		const empty = mountWith({
			empty: true,
			emptyName: 'No duplicates',
			emptyDescription: 'Every object is unique',
		}).find('.empty')
		expect(empty.attributes('data-name')).toBe('No duplicates')
		expect(empty.attributes('data-description')).toBe('Every object is unique')
	})

	it('shows the content once selected, loaded and not empty', () => {
		qualityStore.hasSelection = true
		const wrapper = mountWith()
		expect(wrapper.find('.content').exists()).toBe(true)
		expect(wrapper.find('.empty').exists()).toBe(false)
	})

	it('has no selector and no select state on a page that reads no register', () => {
		const wrapper = mountWith({ noSelector: true })
		expect(wrapper.find('.selector').exists()).toBe(false)
		expect(wrapper.find('.content').exists()).toBe(true)
	})
})
