/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The contacts tab as a reader sees it: the linked contacts it lists, the
 * empty state when the Contacts app is missing, the error state and the
 * change it reports after an unlink.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ContactsTab from './ContactsTab.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), delete: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		'/index.php' + path.replace(/{(\w+)}/g, (m, key) => params[key]),
}))
jest.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: { name: 'NcLoadingIcon', render: () => null },
	NcButton: {
		name: 'NcButton',
		emits: ['click'],
		template: '<button class="add" @click="$emit(\'click\')"><slot /></button>',
	},
	NcEmptyContent: {
		name: 'NcEmptyContent',
		props: ['name', 'description'],
		template: '<div class="empty">{{ name }}|{{ description }}</div>',
	},
}))
jest.mock('vue-material-design-icons/AccountOff.vue', () => ({
	name: 'AccountOff',
	render: () => null,
}))
jest.mock('vue-material-design-icons/AccountOutline.vue', () => ({
	name: 'AccountOutline',
	render: () => null,
}))
jest.mock('vue-material-design-icons/AccountPlus.vue', () => ({
	name: 'AccountPlus',
	render: () => null,
}))
jest.mock('../shared/TabErrorState.vue', () => ({
	name: 'TabErrorState',
	props: ['name', 'description'],
	template: '<div class="tab-error">{{ name }}|{{ description }}</div>',
}))
jest.mock('./UnlinkButton.vue', () => ({
	name: 'UnlinkButton',
	emits: ['unlink'],
	template: '<button class="unlink" @click="$emit(\'unlink\')" />',
}))

const PROPS = { register: 'zaken', schema: 'zaak', objectId: 'obj-1' }

const contacts = [
	{ uid: 'ABC', fullName: 'Anna Jansen', email: 'anna@example.nl', role: 'Owner' },
	{ uid: 'DEF', displayName: 'Bram Visser', email: 'bram@example.nl' },
]

/**
 * @return {Promise<object>} The mounted tab, once its first load settled
 */
async function mountTab() {
	const wrapper = mount(ContactsTab, { propsData: PROPS })
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	setActivePinia(createPinia())
	jest.clearAllMocks()
})

describe('ContactsTab scenarios', () => {
	it('fetches the contacts of the object and lists name, email and role per row', async () => {
		axios.get.mockResolvedValue({ data: contacts })

		const wrapper = await mountTab()

		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(axios.get.mock.calls[0][0]).toBe(
			'/index.php/apps/openregister/api/v1/objects/zaken/zaak/obj-1/contacts',
		)
		const rows = wrapper.findAll('li.contacts-tab__item')
		expect(rows).toHaveLength(2)
		expect(rows[0].find('.contacts-tab__name').text()).toBe('Anna Jansen')
		expect(rows[0].find('.contacts-tab__email').text()).toBe('anna@example.nl')
		expect(rows[0].find('.contacts-tab__role').text()).toBe('Owner')
		expect(rows[1].find('.contacts-tab__name').text()).toBe('Bram Visser')
		expect(rows[1].find('.contacts-tab__role').exists()).toBe(false)
	})

	it('a 501 from the server shows the missing-app message and hides the add button', async () => {
		axios.get.mockRejectedValue({ response: { status: 501 } })

		const wrapper = await mountTab()

		expect(wrapper.find('.empty').text()).toBe(
			'Contacts integration is not available|The Nextcloud Contacts app is not installed or enabled on this server.',
		)
		expect(wrapper.find('button.add').exists()).toBe(false)
		expect(wrapper.find('.tab-error').exists()).toBe(false)
	})

	it('another failure shows the error state with the server message', async () => {
		axios.get.mockRejectedValue({
			message: 'Network Error',
			response: { status: 500, data: { error: 'CardDAV down' } },
		})

		const wrapper = await mountTab()

		expect(wrapper.find('.tab-error').text()).toBe(
			'Failed to load linked contacts|CardDAV down',
		)
		expect(wrapper.find('li.contacts-tab__item').exists()).toBe(false)
	})

	it('unlinking a row deletes it and reports the new count as contacts-changed', async () => {
		axios.get.mockResolvedValue({ data: contacts })
		axios.delete.mockResolvedValue({ data: {} })

		const wrapper = await mountTab()
		await wrapper.findAll('button.unlink')[0].trigger('click')
		await flushPromises()

		expect(axios.delete).toHaveBeenCalledTimes(1)
		expect(axios.delete.mock.calls[0][0]).toMatch(/\/contacts\/ABC$/)
		expect(wrapper.emitted('contacts-changed')).toEqual([[1]])
		expect(wrapper.findAll('li.contacts-tab__item')).toHaveLength(1)
	})

	it('the add button asks the parent to open the dialog', async () => {
		axios.get.mockResolvedValue({ data: contacts })

		const wrapper = await mountTab()
		await wrapper.find('button.add').trigger('click')

		expect(wrapper.emitted('add-contact')).toHaveLength(1)
	})
})
