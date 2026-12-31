/*!
 * QualityPageFrame shows the page's heading, then exactly one of the states
 * before its content: nothing selected, loading, nothing to show, or the
 * content itself; a page without a selector skips the "select" state.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of the quality pages' shared frame.
 */

import { mount } from '@vue/test-utils'
import QualityPageFrame from './QualityPageFrame.vue'
import { qualityStore } from '../../store/store.js'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/vue', () => ({
	NcEmptyContent: {
		name: 'NcEmptyContent',
		props: ['name', 'description'],
		template:
			'<div class="empty" :data-name="name" :data-description="description"><slot name="icon" /></div>',
	},
	NcLoadingIcon: { name: 'NcLoadingIcon', template: '<i class="loading" />' },
}))
jest.mock('./RegisterSchemaSelector.vue', () => ({
	name: 'RegisterSchemaSelector',
	template: '<div class="selector" />',
}))
jest.mock('../../store/store.js', () => {
	const { reactive } = require('vue')
	return { qualityStore: reactive({ hasSelection: false, isLoading: false }) }
})

function frame(props = {}) {
	return mount(QualityPageFrame, {
		props: { title: 'Duplicates', description: 'Find them', ...props },
		global: { mocks: { t: (app, text) => text } },
		slots: {
			default: '<p class="content">rows</p>',
			icon: '<b class="icon" />',
		},
	})
}

describe('QualityPageFrame', () => {
	beforeEach(() => {
		qualityStore.hasSelection = true
		qualityStore.isLoading = false
	})

	it('shows the title, the description and the selector', () => {
		const wrapper = frame()

		expect(wrapper.find('h1').text()).toBe('Duplicates')
		expect(wrapper.find('.viewHeader p').text()).toBe('Find them')
		expect(wrapper.find('.selector').exists()).toBe(true)
	})

	it('asks for a register and schema before anything is selected', () => {
		qualityStore.hasSelection = false
		const wrapper = frame({ selectDescription: 'Pick both' })

		expect(wrapper.find('.empty').attributes('data-name')).toBe(
			'Select a register and schema',
		)
		expect(wrapper.find('.empty').attributes('data-description')).toBe(
			'Pick both',
		)
		expect(wrapper.find('.content').exists()).toBe(false)
		expect(wrapper.find('.icon').exists()).toBe(true)
	})

	it('shows the loading icon while the store loads', () => {
		qualityStore.isLoading = true
		const wrapper = frame()

		expect(wrapper.find('.loading').exists()).toBe(true)
		expect(wrapper.find('.content').exists()).toBe(false)
	})

	it('asks for a selection before it shows loading', () => {
		qualityStore.hasSelection = false
		qualityStore.isLoading = true

		expect(frame().find('.loading').exists()).toBe(false)
	})

	it('shows the empty state when there is nothing to show', () => {
		const wrapper = frame({
			empty: true,
			emptyName: 'No duplicates',
			emptyDescription: 'All clean',
		})

		expect(wrapper.find('.empty').attributes('data-name')).toBe('No duplicates')
		expect(wrapper.find('.empty').attributes('data-description')).toBe(
			'All clean',
		)
		expect(wrapper.find('.content').exists()).toBe(false)
	})

	it('shows the content when selected, loaded and not empty', () => {
		const wrapper = frame()

		expect(wrapper.find('.content').text()).toBe('rows')
		expect(wrapper.find('.empty').exists()).toBe(false)
		expect(wrapper.find('.loading').exists()).toBe(false)
	})

	it('skips the selector and the select state without one', () => {
		qualityStore.hasSelection = false
		const wrapper = frame({ noSelector: true })

		expect(wrapper.find('.selector').exists()).toBe(false)
		expect(wrapper.find('.content').text()).toBe('rows')
	})

	it('renders the toolbar slot between the selector and the states', () => {
		const wrapper = mount(QualityPageFrame, {
			props: { title: 'T', description: 'D' },
			global: { mocks: { t: (app, text) => text } },
			slots: {
				toolbar: '<div class="toolbar" />',
				default: '<p class="content" />',
			},
		})

		expect(wrapper.find('.toolbar').exists()).toBe(true)
	})
})
