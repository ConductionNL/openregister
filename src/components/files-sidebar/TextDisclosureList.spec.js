/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Files sidebar list of services outside this server that received a
 * file's text (REQ-ADI-005).
 *
 * @spec exclude Unit test of the client-side disclosures list.
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import TextDisclosureList from './TextDisclosureList.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		'/index.php' + path.replace(/{(\w+)}/g, (m, key) => params[key]),
}))
jest.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: { name: 'NcLoadingIcon', render: () => null },
}))

const URL = '/index.php/apps/openregister/api/files/9/anonymisation/disclosures'

/**
 * Mount the list for file 9 and let its request settle.
 *
 * @return {Promise<object>} The wrapper
 */
async function mountList() {
	const wrapper = mount(TextDisclosureList, { propsData: { fileId: 9 } })
	await flushPromises()
	return wrapper
}

describe('TextDisclosureList', () => {
	beforeEach(() => {
		axios.get.mockReset()
	})

	it('names the service, its host, the moment and the size of each disclosure', async () => {
		axios.get.mockResolvedValue({
			data: {
				fileId: 9,
				disclosures: [
					{
						service: 'presidio',
						host: 'presidio.example.org',
						at: '2026-12-05T10:00:00+00:00',
						bytes: 2048,
					},
				],
			},
		})

		const wrapper = await mountList()

		expect(axios.get).toHaveBeenCalledWith(URL)
		const items = wrapper.findAll('.text-disclosures__item')
		expect(items).toHaveLength(1)
		expect(items.at(0).find('.text-disclosures__service').text()).toBe(
			'presidio',
		)
		expect(items.at(0).find('.text-disclosures__host').text()).toBe(
			'presidio.example.org',
		)
		expect(items.at(0).find('time').attributes('datetime')).toBe(
			'2026-12-05T10:00:00+00:00',
		)
		expect(items.at(0).find('.text-disclosures__bytes').text()).toBe(
			new Intl.NumberFormat(undefined, {
				style: 'unit',
				unit: 'kilobyte',
				unitDisplay: 'short',
				maximumFractionDigits: 1,
			}).format(2),
		)
	})

	it('says so when the text never left the server', async () => {
		axios.get.mockResolvedValue({ data: { fileId: 9, disclosures: [] } })

		const wrapper = await mountList()

		expect(wrapper.findAll('.text-disclosures__item')).toHaveLength(0)
		expect(wrapper.text()).toContain(
			'The text of this file was not sent outside this server.',
		)
	})

	it('shows a failure instead of claiming nothing was sent', async () => {
		jest.spyOn(console, 'error').mockImplementation(() => {})
		axios.get.mockRejectedValue(new Error('403'))

		const wrapper = await mountList()

		expect(wrapper.text()).toContain(
			'Could not load where the text of this file was sent',
		)
		expect(wrapper.text()).not.toContain('was not sent outside this server')
	})

	it('reloads for another file', async () => {
		axios.get.mockResolvedValue({ data: { disclosures: [] } })
		const wrapper = await mountList()

		await wrapper.setProps({ fileId: 12 })
		await flushPromises()

		expect(axios.get).toHaveBeenLastCalledWith(
			'/index.php/apps/openregister/api/files/12/anonymisation/disclosures',
		)
	})
})
