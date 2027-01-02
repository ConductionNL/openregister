/*!
 * SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Asserts what a reader sees for a link they may not open: the server's
 * translated title, the link as pasted, and nothing of the target.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
import { mount } from '@vue/test-utils'
import NoAccessReferenceWidget from './NoAccessReferenceWidget.vue'

const REFERENCE = {
	richObjectType: 'conduction-no-access',
	richObject: { app: 'dossiq' },
	openGraphObject: {
		name: 'Geen toegang',
		link: 'https://cloud.example.nl/apps/dossiq/cases/550e8400-e29b-41d4-a716-446655440000',
	},
}

describe('NoAccessReferenceWidget card', () => {
	it('shows the translated title the server sent', () => {
		const wrapper = mount(NoAccessReferenceWidget, {
			propsData: { reference: REFERENCE },
		})

		expect(wrapper.find('.openregister-no-access-widget__title').text()).toBe('Geen toegang')
	})

	it('links to the url as pasted and opens it safely in a new tab', () => {
		const wrapper = mount(NoAccessReferenceWidget, {
			propsData: { reference: REFERENCE },
		})
		const link = wrapper.find('a')

		expect(link.attributes('href')).toBe(REFERENCE.openGraphObject.link)
		expect(link.attributes('target')).toBe('_blank')
		expect(link.attributes('rel')).toBe('noopener noreferrer')
	})

	it('renders an empty card without throwing when the reference is missing', () => {
		const wrapper = mount(NoAccessReferenceWidget)

		expect(wrapper.find('.openregister-no-access-widget__title').text()).toBe('')
	})
})
