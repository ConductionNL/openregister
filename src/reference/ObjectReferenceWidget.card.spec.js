/**
 * SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Asserts what the object reference card shows a reader of a mail or a
 * Text document: icon, heading, subtitle, properties, updated stamp, link.
 *
 * @spec openspec/specs/mail-smart-picker/spec.md
 */
import { mount } from '@vue/test-utils'
import ObjectReferenceWidget from './ObjectReferenceWidget.vue'

const mockTranslate = jest.fn((app, text) => `nl:${text}`)
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => mockTranslate(app, text),
}))

const RICH_OBJECT = {
	title: 'Kinderopvangtoeslag',
	url: '/apps/opencatalogi/#/catalogi/abc',
	icon_url: '/apps/opencatalogi/img/app.svg',
	schema: { title: 'Producten' },
	register: { title: 'Gemeente' },
	properties: [
		{ label: 'Status', value: 'Open' },
		{ label: 'Eigenaar', value: 'Jan' },
	],
	updated: '2024-03-05T10:20:00Z',
}

describe('ObjectReferenceWidget card', () => {
	it('renders icon, heading, subtitle, properties and the updated stamp as one link', () => {
		const wrapper = mount(ObjectReferenceWidget, {
			props: { richObject: RICH_OBJECT },
		})

		const card = wrapper.find('a.openregister-reference-widget')
		expect(card.attributes('href')).toBe(RICH_OBJECT.url)
		expect(wrapper.find('img').attributes('src')).toBe(RICH_OBJECT.icon_url)
		expect(wrapper.find('h3').text()).toBe('Kinderopvangtoeslag')
		expect(wrapper.find('.openregister-reference-widget__subtitle').text()).toBe(
			'nl:Schema: Producten|nl:Register: Gemeente',
		)
		const rows = wrapper
			.findAll('.openregister-reference-widget__property')
			.map((row) => row.text())
		expect(rows).toEqual(['Status:Open', 'Eigenaar:Jan'])
		expect(
			wrapper.find('.openregister-reference-widget__updated').text(),
		).toContain('nl:Updated')
	})

	it('takes every visible label from the translation function', () => {
		mockTranslate.mockClear()
		mount(ObjectReferenceWidget, { props: { richObject: RICH_OBJECT } })

		const asked = mockTranslate.mock.calls.map((call) => call[1])
		expect(asked).toEqual(
			expect.arrayContaining(['Schema', 'Register', 'Updated']),
		)
	})

	it('shows no updated line and no property list when the object has none', () => {
		const wrapper = mount(ObjectReferenceWidget, {
			props: { richObject: { title: 'Kaal' } },
		})

		expect(
			wrapper.find('.openregister-reference-widget__updated').exists(),
		).toBe(false)
		expect(
			wrapper.find('.openregister-reference-widget__properties').exists(),
		).toBe(false)
	})
})
